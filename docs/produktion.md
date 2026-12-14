# Checkliste: Produktivbetrieb

Was vor dem Livegang zu prüfen ist und was nur auf der Produktion geprüft werden kann. Die technischen Abläufe stehen
in `docs/server-event.md` (Kauf serverseitig), `docs/events.md` (Events, Felder, Seiten mit Personenbezug) und im
README (Konfiguration, Loader). Der Kauf-Pfad ist im DDEV mit einer echten Bestellung gegen den lokalen Stack geprüft
(Stack #1, hier PR #15 bis #18, #21, #23); Issue #19 führt den Stand. Diese Datei ist die Abhakliste dafür, **ohne
Schlüssel, Token, echte Domains oder Adressen**: Die Werte stehen nur in der Umgebung des Produktivshops.

## Im Shop (Betreiber des Shops)

| Punkt | Wie prüfen | Stand |
|---|---|---|
| Echte Domains mit Reverse-Proxy und Secure-Cookies | Übergang von Sulu in den Shop: Cookies `wsc_walkeros_consent` und `elbDeviceId` sind gesetzt (`Secure`, kein JavaScript-Zugriff nötig), `walker.js` lädt nur mit Einwilligung, der Recorder legt den Kontext an der Bestellung an | offen, nur auf der Produktion |
| `SYMFONY_TRUSTED_PROXIES` | feste Adresse oder festes Netz des Proxys (nicht `REMOTE_ADDR`, nicht `0.0.0.0/0`), Begründung und Beispiel in `docs/server-event.md`. Prüfen: Testbestellung, `customer_ip` in `sylius_order` ist die Adresse des Kunden | im Testshop gemessen, auf der Produktion offen |
| `wsc_sylius_walkeros.handover.secrets` | derselbe Schlüssel wie `WSC_WALKEROS_HANDOVER_SECRET` in Sulu, nur aus der Umgebung. Wechsel: neuer Wert vorn, alter dahinter, solange alte Token leben (120 Sekunden) | offen |
| `server.url` und `server.token` | `url` ist `https`, `token` nur als Umgebungsvariable (`WSC_WALKEROS_SERVER_TOKEN`), derselbe Wert wie `PURCHASE_TOKEN` im Stack. Je Channel mit eigenem Collector `channel_settings` mit `server_url` und `server_token` | offen |
| `loader.walker_url` und IDs | `https`, je Shop-Domain ein Collector unter derselben registrierbaren Domain, damit `walker.js` und die Cookies First-Party bleiben | offen |
| Tagging je Channel | `enabled` ist standardmäßig `false`, je Channel in `channels` einschalten. Aus heißt: kein `data-elb`, kein Skript | offen |
| Tabelle `wsc_walkeros_order_context` | **Migration des Projekts** einmalig ausführen, **nur nach Freigabe**. SQL und Hinweis für Altbestände: `docs/server-event.md`, Abschnitt „Tabelle“ | offen |
| Messenger für den Versand | `SendOrderComplete` und `SendOrderRefund` auf einen Transport routen (fertiger Block mit Wiederholung und `failed`-Transport: `docs/server-event.md`), Worker läuft unter Supervisor oder systemd. **Ohne Routing gibt es keine Wiederholung:** der Versand läuft synchron beim Zahlungsübergang (Timeout `server.timeout`), fällt der Collector in dem Moment aus, geht der Kauf verloren (im DDEV gemessen, `docs/testmatrix.md` S2; mit Routing sendet der Worker nach, sobald der Collector wieder antwortet) | offen |
| Rückruf eines Zahlungsanbieters | Der Versand bei „bezahlt“ läuft ohne Sitzung aus dem gespeicherten Kontext. Im DDEV über den Admin nachgestellt, den echten Rückruf lässt nur die Produktion prüfen | offen |
| Datenschutz | IP und User-Agent gehen mit Analyse-Einwilligung an Matomo, mit Marketing-Einwilligung und Serverweg an Meta und Pinterest. Diensttexte im Consent-Bundle sind ergänzt (PR #77 dort). Bestehende Installationen pflegen sie im Admin nach (der Standard-Import läuft nur auf leere Tabellen), die Datenschutzerklärung ist anzupassen (keine Rechtsberatung) | Betreiber |
| Gleichzeitig prüfen | `bin/console cache:clear` und `assets:install` nach dem Update, `composer audit` im Projekt | offen |

## Beim Betreiber des Stacks

- [ ] In der Produktions-Matomo-Site ist Ecommerce eingeschaltet.
- [ ] Meta und Pinterest zeigen den Kauf im Test-Modus (Testcode bzw. `PINTEREST_1_TEST`), die Dublettenerkennung über
  `event_id` und `order_id` ist gegen die echten APIs geprüft.
- [ ] Der Traefik-Router `/purchase` steht auf dem Produktionsserver (Host, Methode POST, Rate-Limit).

## Bekannte Grenzen

- Ein fehlgeschlagener Versand wird nur mit asynchronem Transport wiederholt (Messenger). Ohne Routing bleibt `sent_at` leer und niemand versucht es erneut. Sind alle Versuche verbraucht, bleibt `sent_at` ebenfalls leer.
- Bestellungen ohne Kontext (Sitzung ohne Übergabe-Token aus Sulu) senden nichts.
- Den GA4-Kauf kann der Stack nicht unterdrücken, er läuft im Browser.
- `product add` und `product remove` kommen mit der nächsten Seite (siehe `docs/events.md`). Verlässt der Besucher den
  Shop vorher, geht das Event verloren.
- Seiten mit Personenbezug (Passwort-Reset, Bestellung per Token, Kundenkonto) bekommen kein Tagging.

## Probelauf nach dem Livegang

1. Von der Sulu-Website mit Einwilligung (Analytics und Marketing) in den Shop wechseln.
2. Produkt in den Warenkorb legen, Checkout durchlaufen, bezahlen.
3. Im Collector: `product view`, `product add`, `cart view`, `order start`, `checkout step` (zweimal), `order complete`.
4. Im Backend: ein `order complete` vom Server, `customer_ip` ist die Adresse des Kunden, die `id` entspricht dem
   Browser-Event (Präfix `SO-`).
5. Dasselbe **ohne** Einwilligung: kein Request an den Collector, kein Eintrag in `wsc_walkeros_order_context`
   mit Analyse- oder Marketing-Freigabe, kein Versand.
