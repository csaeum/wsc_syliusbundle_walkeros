# Serverseitiges `order complete`

Der Kauf zählt für die Ziele aus dem **Server-Event**, nicht aus dem Browser (Stack #1). Das Bundle sendet
es, sobald die Zahlung der Bestellung auf „bezahlt“ steht, auch wenn der Kunde längst weg ist (Überweisung,
Zahlungsanbieter mit Rückruf).

## Ablauf

1. **Bestellung abgeschickt** (Workflow `sylius_order_checkout`, Übergang `complete`): `OrderContextRecorder`
   legt eine Zeile in `wsc_walkeros_order_context` an: Einwilligung (analytics, marketing), Geräte-Kennung
   und die Klick-Cookies `_fbp`, `_fbc`, `_epik` sowie den User-Agent (mit Analyse- oder Marketing-Einwilligung). Die Einwilligung kommt aus dem Cookie `wsc_walkeros_consent`
   (`a1m0`), das der Übergang von Sulu **oder** ein Banner im Shop setzt (`wsc/sylius-orestbida-cookie-consent-bundle`); das Cookie
   hat Vorrang, weil es die letzte Entscheidung des Besuchers ist (Widerruf im Shop). Die Geräte-Kennung kommt aus `elbDeviceId`.
   Fehlt das Cookie, entscheidet das Übergabe-Token in der Sitzung. Ohne beides, ohne
   Einwilligung oder bei ausgeschaltetem Serverweg passiert nichts, dann geht später auch nichts raus.
   Der Recorder läuft mit Priorität 250, **vor** der Zahlungsprüfung von Sylius (Priorität 200). Bei einer Bestellung
   ohne Zahlung (Wert 0, übersprungene Zahlung, Musterbestellung) setzt Sylius „bezahlt“ schon beim Abschicken;
   mit späterer Priorität gäbe es dann noch keinen Kontext und der Kauf ginge nie raus. Solche Bestellungen
   werden bewusst mitgesendet (Entscheidung 2026-11-15, Musterbestellungen im Projekt).
2. **Zahlung bezahlt** (Workflow `sylius_order_payment`, Übergang `pay`): `PaidListener` stellt die Nachricht
   `SendOrderComplete` auf den Message-Bus. Ein Fehler dort wird nur geloggt und bricht die Zahlung nicht ab.
3. **Versand:** `SendOrderCompleteHandler` prüft Kontext, Zahlungsstatus `paid` und Kanal, schickt das Event per
   `POST` mit `Authorization: Bearer <Token>` und setzt bei 2xx `sent_at`. Ein zweiter Aufruf sendet nichts mehr.
   Bei einer Ablehnung wirft der Handler: mit einem asynchronen Transport wiederholt Messenger.

Gilt für den Symfony-Workflow (Standard in Sylius 2.x). Wer noch winzou nutzt, hängt den `PaidListener` an dessen
Callback.

## Konfiguration

```yaml
wsc_sylius_walkeros:
    server:
        enabled: true
        url: 'https://collect.example.com/purchase'   # Kauf-Pfad des Collectors
        token: '%env(WSC_WALKEROS_SERVER_TOKEN)%'     # nur aus der Umgebung
    channel_settings:
        WEB_KUNDE2:
            server_url: 'https://collect.kunde2.example/purchase'
            server_token: '%env(WSC_WALKEROS_SERVER_TOKEN_KUNDE2)%'
```

Asynchron (für die Produktion nötig): in `config/packages/messenger.yaml` beide Nachrichten des Bundles auf einen
Transport routen, `SendOrderComplete` (Kauf) und `SendOrderRefund` (Erstattung). Ohne Routing läuft der Versand
synchron beim Zahlungsübergang (Timeout 5 s, `server.timeout`) und wird nicht wiederholt.

```yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'   # z. B. doctrine://default
                retry_strategy:
                    max_retries: 6          # Versuche nach 5 s, 20 s, 80 s, 5 min, 21 min, 60 min
                    delay: 5000
                    multiplier: 4
                    max_delay: 3600000
            failed: 'doctrine://default?queue_name=failed'
        routing:
            'WSC\SyliusWalkerOSBundle\Server\SendOrderComplete': async
            'WSC\SyliusWalkerOSBundle\Server\SendOrderRefund': async
```

- **Worker:** `bin/console messenger:consume async --time-limit=3600 --memory-limit=128M`, dauerhaft unter
  Supervisor oder systemd (nach dem Zeitlimit startet der Dienst ihn neu). Nach einem Update des Shops den Worker
  neu starten (`messenger:stop-workers`).
- **Wiederholung:** Der Handler wirft bei jeder Antwort des Collectors außer 2xx, Messenger wiederholt dann nach
  der Strategie oben. Die Zeiten sind ein Vorschlag, sie decken einen Ausfall des Collectors von gut einer Stunde ab.
- **Aufgegeben:** Sind alle Versuche verbraucht, landet die Nachricht in `failed`. `sent_at` bleibt leer. Ansehen mit
  `bin/console messenger:failed:show`, erneut senden mit `messenger:failed:retry`. Der Versand ist idempotent, ein
  schon gesendeter Kauf geht nicht doppelt raus.
- **Ein bestehender Transport** `async` des Projekts kann mitbenutzt werden, dann nur die beiden `routing`-Zeilen ergänzen.
- Geprüft im DDEV: Die Konfiguration wird von Symfony angenommen, beide Nachrichten sind dem Handler zugeordnet. Das
  Nachsenden nach einem Ausfall wurde mit Doctrine-Transport belegt (`docs/testmatrix.md` S2).

## Proxy und Kunden-IP (`trusted_proxies`)

Das Event trägt die Kunden-IP der Bestellung (`customerIp`). Steht der Shop hinter einem Reverse-Proxy (Traefik,
nginx, Load-Balancer), sieht Symfony ohne Einstellung die Adresse des Proxys: Meta, Pinterest und Matomo bekämen dann
bei jedem Kauf dieselbe Adresse, die Zuordnung ist wertlos. Im Testshop (DDEV) ist das so gemessen: `customer_ip` war
die Adresse des Routers, mit dem Netz des Routers in `SYMFONY_TRUSTED_PROXIES` kam die Adresse aus
`X-Forwarded-For` an (und `X-Forwarded-Proto: https` wurde erkannt).

```dotenv
# .env.local bzw. Umgebung des Produktivshops: das feste Netz des Proxys, nicht mehr
SYMFONY_TRUSTED_PROXIES=172.18.0.0/16
```

- **Fest eintragen:** die Adresse oder das Netz des Proxys (bei Docker das Netz, in dem Traefik hängt; ermitteln mit
  `docker network inspect <netz>`). Mehrere Einträge mit Komma trennen.
- **Nicht `REMOTE_ADDR` und nicht `0.0.0.0/0`:** Dann gilt jeder Aufrufer als Proxy, und ein Kunde kann sich mit
  einem eigenen `X-Forwarded-For` eine beliebige IP geben. Die geht an Meta, Pinterest und Matomo.
- **Warnung im Log:** Ist die Kunden-IP der Bestellung eine private oder reservierte Adresse (Docker-Netz, `10.x`,
  `192.168.x`, Loopback), schreibt das Bundle beim Versand `walkerOS: the customer IP of the order is not a public
  address, check SYMFONY_TRUSTED_PROXIES` (nur mit der Bestellnummer, die Adresse steht nicht im Log). Der Kauf geht
  trotzdem raus. Im lokalen DDEV erscheint die Warnung immer, auf der Produktion ist sie ein Hinweis auf eine fehlende
  Einstellung.
- **Land und Sprache in Matomo:** Die Sprache sendet das Bundle aus dem Gebietsschema der Bestellung (`user.language`).
  Das Land bestimmt Matomo aus der IP. Dafür braucht Matomo eine GeoIP-Datenbank (Einstellungen, Geolocation) und die
  echte Kunden-IP. Ohne beides steht `xx` bzw. das Land aus der Sprache.
- Prüfen: Testbestellung abschicken und `customer_ip` in `sylius_order` ansehen. Dort muss die Adresse des Kunden
  stehen, nicht die des Proxys. Die echte Bestellung auf der Produktion ist noch offen, siehe `docs/produktion.md`.

## Tabelle

Die Tabelle legt die Migration des Projekts an (`doctrine:migrations:diff`), das Bundle bringt keine mit:

```sql
CREATE TABLE wsc_walkeros_order_context (id INT AUTO_INCREMENT NOT NULL, order_id INT NOT NULL, analytics TINYINT NOT NULL, marketing TINYINT NOT NULL, device_id VARCHAR(64) DEFAULT NULL, fbp VARCHAR(255) DEFAULT NULL, fbc VARCHAR(255) DEFAULT NULL, epik VARCHAR(255) DEFAULT NULL, created_at INT NOT NULL, sent_at INT DEFAULT NULL, user_agent VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_349DBE168D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4;
```

Wer die Tabelle schon aus der Fassung vom 2026-11-14 hat, ergänzt die Spalte `user_agent` (Migration des Projekts):

```sql
ALTER TABLE wsc_walkeros_order_context ADD user_agent VARCHAR(255) DEFAULT NULL;
```

## Event (Vertrag mit dem Stack, Stack #1)

```json
{
  "name": "order complete",
  "entity": "order", "action": "complete", "trigger": "server",
  "data": {"id": "SO-000000123", "value": 119.9, "tax": 19.14, "shipping": 5, "currency": "EUR", "coupon": "SOMMER10"},
  "nested": [{"entity": "product", "data": {"id": "TSHIRT-001", "name": "T-Shirt", "price": 39.97, "variant": "TSHIRT-001-M", "category": "Shirts", "quantity": 3}, "nested": [], "context": []}],
  "user": {"device": "…", "ip": "203.0.113.7", "userAgent": "Mozilla/5.0 …", "fbp": "…", "fbc": "…", "epik": "…"},
  "consent": {"analytics": true, "marketing": true, "ga4": false, "meta": false, "pinterest": false, "metaServer": true, "pinterestServer": false},
  "timestamp": 1700000000000,
  "source": {"type": "server", "id": "wsc_sylius_walkeros", "previous_id": ""}
}
```

- `id` und Beträge kommen aus derselben Funktion wie das Browser-Event (`CheckoutTagger`), `id` hat das Präfix `SO-`.
- **Kein Klartext-Kontakt:** keine E-Mail, kein Name, keine Adresse.
- **IP-Adresse und User-Agent gehen mit (Entscheidung 2026-11-14):** Meta und Pinterest brauchen beides für die Zuordnung, ohne laufen die Kampagnen schlechter. `user.ip` ist die Kunden-IP der Bestellung (`customerIp`, setzt Sylius beim Abschicken), `user.userAgent` der Browser-String, den der Recorder beim Abschicken speichert (Spalte `user_agent`, Steuerzeichen entfernt, höchstens 255 Zeichen). **Wann beide Felder mitgehen (Änderung 2026-11-14):** mit Analyse-Einwilligung (Matomo verwirft Aufrufe ohne User-Agent) **oder** mit Marketing-Einwilligung bei eingeschaltetem Serverweg für Meta oder Pinterest (`meta_server`/`pinterest_server`) im Channel; sonst fehlen beide Felder. Meta und Pinterest bekommen das Event im Stack trotzdem nur mit ihren Schlüsseln `metaServer`/`pinterestServer`, die Marketing-Einwilligung und den Schalter brauchen. Hinter einem Proxy muss das Projekt `trusted_proxies` setzen, sonst steht die IP des Proxys an der Bestellung.
- **Datenschutz:** IP und User-Agent gehen an Matomo (Analyse-Einwilligung) bzw. an Meta und Pinterest (Marketing-Einwilligung). Das gehört in die Datenschutzerklärung und in die Beschreibung des Dienstes im Cookie-Banner (keine Rechtsberatung).
- `ga4` und die Pixel-Schlüssel sind `false`: GA4 läuft über den Browser (`gtag`), der Serverweg braucht keinen Pixel.

## Erstattung (`order refund`)

Wird der Zahlungsstatus einer Bestellung „erstattet“ (Workflow `sylius_order_payment`, Übergang `refund`, das Refund-Plugin setzt ihn nach einer vollen Erstattung), stellt `RefundedListener` `SendOrderRefund` auf den Message-Bus. `SendOrderRefundHandler` sendet `order refund` an denselben Pfad und mit demselben Token wie den Kauf.

- **Nur nach gesendetem Kauf:** Ohne gespeicherten Kontext oder ohne `sent_at` geht nichts raus. Damit ist die Einwilligung bekannt, und die Erstattung erreicht kein Ziel, das den Kauf nie gesehen hat.
- **Inhalt:** wie `order complete` (Bestell-ID, Wert, Positionen), `name` = `order refund`.
- **Teilerstattung:** Der Übergang `partially_refund` sendet nichts. Die erstatteten Positionen und Beträge stehen nicht an der Bestellung, sondern im Refund-Plugin. Das ist ein eigener Schritt.
- **Wiederholung:** Das Bundle speichert für die Erstattung keinen Sendezeitpunkt (das bräuchte eine Schemaänderung). Antwortet der Collector mit einem Fehler, wiederholt ein asynchroner Transport die Nachricht. Matomo hat für Erstattungen keine eigene Funktion, der Stack schreibt ein Ereignis `Ecommerce` / `refund` mit der Bestell-ID als Namen.

## Sprache im Server-Kauf

`user.language` im Server-Event ist der Locale-Code der Bestellung als Sprach-Tag (`en_US` wird `en-US`), mit denselben Bedingungen wie IP und Browser-String (Analyse-Einwilligung oder Marketing mit Server-Weg). Matomo übernimmt ihn als `lang`, damit ein Kauf, der einen eigenen Besuch eröffnet, nicht mit Sprache `xx` erscheint. Gehört der Kauf zum selben Besucher wie ein früherer Browser-Besuch (gleiche Geräte-Kennung aus dem Cookie `elbDeviceId`), landet er in diesem Besuch.
