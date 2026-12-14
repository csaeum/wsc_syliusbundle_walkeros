# WSC Sylius WalkerOS Bundle

Zeichnet den **Sylius-Checkout** mit walkerOS-Events aus, meldet den Kauf zusätzlich serverseitig an den
Collector und übernimmt Einwilligung und Besucher-Kennung von der Sulu-Website (Übergangs-Token).

> **Stand:** im Aufbau (Phase 1). Das Bundle gibt noch keine Events aus. Fertig sind Konfiguration, der Schalter je
> Channel und die Prüfung des Übergangs-Tokens. Der Plan steht in `Projekt.md`, der aktuelle Stand in `STATUS.md`.

## Voraussetzungen

- PHP 8.4, Sylius ^2.0
- Die Sulu-Website mit `wsc/sulu-walkeros-bundle` (Route `/shop-uebergang`), die den Token erzeugt
- Der walkerOS-Stack (`Docker-Stacks/analytics-walkeros`)

## Installation

```bash
composer require wsc/sylius-walkeros-bundle
```

```php
// config/bundles.php
WSC\SyliusWalkerOSBundle\WSCSyliusWalkerOSBundle::class => ['all' => true],
```

## Konfiguration

```yaml
# config/packages/wsc_sylius_walkeros.yaml
wsc_sylius_walkeros:
    enabled: false              # Standard für alle Channels: aus
    channels:
        FASHION_WEB: true       # je Channel überschreibbar
    handover:
        secrets:                # derselbe Schlüssel wie WSC_WALKEROS_HANDOVER_SECRET in Sulu
            - '%env(WSC_WALKEROS_HANDOVER_SECRET)%'
        token_parameter: wsc_t
        clock_skew: 30
        sulu_url: 'https://www.example.com/datenschutz'   # nur https; Seite mit dem Cookie-Banner, Ziel des Footer-Links „Cookie-Einstellungen“
    loader:                     # dieselben Werte wie im Sulu-Webspace
        walker_url: 'https://collect.example.com/walker.js'   # nur https; ohne Adresse wird nichts geladen
        ga4_measurement_id: 'G-XXXXXXXX'
        meta_pixel_id: '1234567890'
        pinterest_tag_id: '1234567890'
        meta_server: false      # Serverweg (Conversions API)
        pinterest_server: false
    channel_settings:           # je Shop-Domain ein eigener Collector und eigene IDs
        SHOP_DOMAIN1:           # Channel-Code
            walker_url: 'https://collect.domain1.example/walker.js'
            ga4_measurement_id: 'G-XXXXXXXX'
            sulu_url: 'https://www.domain1.example/datenschutz'
        SHOP_DOMAIN2:
            walker_url: 'https://collect.domain2.example/walker.js'
```

Jede Shop-Domain hat ihren eigenen Collector unter derselben Domain (`collect.domainN.example`, `domainN.example`, `shop.domainN.example`), damit `walker.js` und die Cookies First-Party bleiben. Alles, was ein Channel nicht setzt, kommt aus `loader` bzw. `handover.sulu_url`.

Der Schlüssel gehört in `.env.local`, nie ins Repository. Für einen Schlüsselwechsel trägt man den neuen Wert
vorn und den alten dahinter ein, solange Token mit dem alten Schlüssel noch leben (120 Sekunden).

## Einwilligung im Shop (Variante A, kein eigener Banner)

Der Shop zeigt **keinen** Cookie-Banner. Die Einwilligung der Sulu-Website reist als signierter Token (`wsc_t`) im Link
in den Shop (`/shop-uebergang` auf der Sulu-Seite). Das Bundle prüft ihn, legt Einwilligung und Besucher-Kennung in der
Shop-Sitzung ab und entfernt `wsc_t` per Umleitung aus der Adresse, `walker.js` sieht ihn nie. Nur mit Einwilligung
lädt `walker.js`, vorher und bei einem Direktaufruf des Checkouts geht kein Request an den Collector.

- **Widerruf:** Er läuft zurück über den Link „Cookie-Einstellungen“ im Footer zur Sulu-Seite. Im Shop wirkt er erst
  beim **nächsten Übergang**: Dann fällt die Einwilligung weg, `elbDeviceId` wird entfernt, `walker.js` lädt nicht mehr.
  Wer den Shop ohne neuen Übergang weiter benutzt, behält bis zum Ende der Sitzung den alten Stand.
- **Rückkehr vom Zahlungsanbieter:** Die Einwilligung der Bestellung steht in `wsc_walkeros_order_context`, der Versand bei
  „bezahlt“ läuft ohne Sitzung. Der echte Rückruf eines Anbieters ist erst auf der Produktion prüfbar (`docs/produktion.md`).
- **Wann Variante B nötig wird:** Wenn Kunden den Checkout direkt aufrufen und dort einwilligen sollen, oder wenn ein
  Widerruf im Shop sofort wirken muss. Dann kommt `wsc_syliusbundle_orestbidacookieconsent` mit eigenem Banner dazu; der
  Vertrag zwischen Sulu und Shop bleibt gleich.

## Laden von walker.js

Das Bundle hängt das Skript über einen Twig Hook (`sylius_shop.base#javascripts`) in den Layout, kein Template wird überschrieben. Beim Übergang setzt der Shop zwei Cookies: `wsc_walkeros_consent` (`a1m0` = Analytics ja, Marketing nein, Sitzungs-Cookie) und `elbDeviceId` (die Geräte-Kennung der Website, 30 Tage, nur mit Einwilligung). Das externe Skript `walkeros-shop.js` liest nur das Einwilligungs-Cookie und lädt `walker.js` bei Analytics **oder** Marketing; ohne Cookie oder bei beidem „nein“ wird nichts geladen. Im HTML steht nichts Personenbezogenes, die Seiten bleiben cachebar. `bin/console assets:install` legt das Skript unter `/bundles/wscsyliuswalkeros/` ab.

## Checkout-Events

Das Bundle zeichnet die Checkout-Seiten über Twig Hooks aus (`wsc_walkeros_checkout()` im Layout, `wsc_walkeros_order_complete()` auf der Danke-Seite); kein Template wird überschrieben. Namen und Felder folgen dem Katalog in `wsc_sulubundle_walkeros` (`docs/events.md`). Was dieses Bundle davon erzeugt, die Felder und die globals (`channel`, `language`, `currency`, `pagetype` über `wsc_walkeros_globals()`) stehen in `docs/events.md`. **Seiten mit Personenbezug** (Passwort-Reset, E-Mail-Bestätigung, Bestellung per Token, Zahlung erneut versuchen, Kundenkonto) bekommen weder `walker.js` noch Markup, weil der Pfad im `page view` stünde; die Liste steht dort ebenfalls.

| Seite | Event | Felder |
|---|---|---|
| Adresse | `order start` | `value`, `currency`, Positionen |
| Zahlungsseite (Versandart gewählt) | `checkout step` mit `step:shipping` | `method` = Versandart-Code, `value`, `currency`, Positionen |
| Zusammenfassung (Zahlart gewählt) | `checkout step` mit `step:payment` | `method` = Zahlart-Code, `value`, `currency`, Positionen |
| Danke-Seite | `order complete` | `id`, `value`, `tax`, `shipping`, `currency`, `coupon` (Code), Positionen |

- **Schritt-Namen:** `step` nennt die Angabe, die gerade gemacht wurde (GA4 `add_shipping_info` gehört nach der Wahl, nicht zur Anzeige der Auswahl). Einen Schritt `confirm` gibt es nicht, die Bestätigung ist `order complete`.
- **Positionen** sind verschachtelte `product`-Entitäten mit `id` (Produkt-Code), `name`, `price` (brutto je Stück), `variant`, `category`, `quantity`.
- **Beträge** in Einheiten mit Punkt, brutto (Sylius rechnet in Cent). Keine Namen, Adressen, E-Mail, Gutschein-Freitext.
- **Bestellnummer:** `order_id_prefix` (Standard `SO-`) steht vor der Sylius-Nummer, weil `walker.js` reine Ziffern in eine Zahl umwandelt (`000000123` → `123`). Browser- und Server-Event nutzen dieselbe Funktion `CheckoutTagger::orderId()`.
- **Einzeln abschaltbar:** `events: {order_start: true, checkout_step: true, order_complete: true, product_view: true, list_view: true, cart_view: true, product_add: true, product_remove: true, search_view: true, product_impression: true, product_click: true}`.
- **Danke-Seite einmal pro Bestellung:** Sylius leert die Bestell-ID nach dem ersten Aufruf, ein Reload leitet um.

## Produkt, Kategorie und Warenkorb (Sylius-Seiten)

Die Seiten von Sylius selbst tragen `product view` (Produktseite), `list view` (Kategorie) und `cart view` (Warenkorb), als versteckte Marker über Twig Hooks (`wsc_walkeros_product()`, `wsc_walkeros_list()`, `wsc_walkeros_cart_view()`), dieselben Namen und Felder wie im Sulu-Bundle. Felder und Grenzen: `docs/events.md`. `product add` und `product remove` meldet der Server über die Sitzung mit der nächsten Seite (nur mit Einwilligung, Ablauf in `docs/events.md`). `search view` kommt auf der Kategorieseite mit Suchbegriff (`term`, `hits`). `product impression` und `product click` meldet `walkeros-shop.js` für die Produktkarten in Listen (Marker über Twig Hook, nur mit Einwilligung, `position` im Raster).

## Kauf serverseitig

Bei Zahlungsstatus „bezahlt“ sendet das Bundle `order complete` vom Shop-Backend an den Collector (Token, Message-Bus, einmal pro Bestellung). Aus, bis `server.enabled` gesetzt ist; braucht eine Tabelle (Migration des Projekts). Ablauf, Konfiguration und Event: `docs/server-event.md`. **Hinter einem Reverse-Proxy** muss das Projekt `SYMFONY_TRUSTED_PROXIES` auf das feste Netz des Proxys setzen (nicht `REMOTE_ADDR`), sonst geht die IP des Proxys statt der des Kunden an Meta, Pinterest und Matomo; Begründung und Beispiel im Abschnitt „Proxy und Kunden-IP“ der `docs/server-event.md`.

> **Wichtig hinter einem Reverse-Proxy:** `SYMFONY_TRUSTED_PROXIES` muss gesetzt sein (festes Netz des Proxys, nicht `0.0.0.0/0`).
> Sonst steht die Adresse des Proxys als Kunden-IP an der Bestellung und geht so an Matomo, Meta und Pinterest. Das Bundle
> schreibt dann bei jedem Versand eine Warnung ins Log (ohne die Adresse selbst). Siehe `docs/server-event.md`, Abschnitt „Proxy und Kunden-IP“.

## Link „Cookie-Einstellungen“

Mit `handover.sulu_url` setzt das Bundle über den Hook `sylius_shop.base.footer.content` einen Link in den Footer. Der Shop hat keinen Banner; Einwilligung ändern oder widerrufen geht nur auf der Sulu-Website, der nächste Übergang bringt den neuen Stand. Das Consent-Bundle öffnet sein Fenster nur per Klick, nicht per Adresse, der Link führt deshalb auf eine Sulu-Seite, auf der der Banner-Link liegt. Ohne `sulu_url` oder bei ausgeschaltetem Tagging gibt es keinen Link. Ist im Shop das Bundle `wsc/sylius-orestbida-cookie-consent-bundle` installiert, entfällt der Link, weil der Besucher die Einwilligung dort selbst ändert.

## Klick-Cookies (Serverweg)

Bei Marketing-Einwilligung und eingeschaltetem Serverweg (`meta_server` / `pinterest_server`) ohne Pixel setzt `walkeros-shop.js` `_fbc`, `_fbp` und `_epik` aus den Klick-IDs der Adresse, wie der Sulu-Loader. Die Cookies gehören zur Domain des Collectors, wenn der Shop darunter liegt (Eltern-Domain); liegt der Shop auf einer fremden Domain, bleiben sie Cookies des Shops und der Collector sieht sie nicht.

## Der Token

Format, Prüfreihenfolge und Pflichten stehen im Vertrag „Sulu und Shop (Version 1)“ im Sulu-Bundle
(`docs/architecture.md`). Hier gilt: Jeder Fehler heißt Token verwerfen und ohne Einwilligung weiterlaufen. Die
Kennung wird nur mit Einwilligung übernommen.

## Entwicklung

```bash
composer install
composer cs-check && composer phpstan && composer test
```

Einrichtung des DDEV-Testshops: `docs/setup.md`. Prüfplan und Stand je Szenario: `docs/testmatrix.md`. Vor dem Livegang: `docs/produktion.md`.

## Lizenz

AGPL-3.0-or-later, siehe `LICENSE`.
