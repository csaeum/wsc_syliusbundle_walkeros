# Testmatrix

Jedes Event aus `docs/events.md` und jede Einwilligungs-Lage mit Seite, Schritten und erwartetem Ergebnis.
Testumgebung: DDEV (`sylius-shop`, Sulu `sulu-bundles`, lokaler Stack `walkeros-local`), Chrome. Die Spalte
„Stand“ nennt Datum und Beleg. **Nicht geprüft** steht dort, wo es nur Unit-Tests gibt oder noch aussteht.

Abkürzungen: **EW** = Einwilligung (`a1m1` = Analytics und Marketing, `a0m0` = keine). **Sulu** = Einstieg über
`/shop-uebergang?ziel=…` auf der Sulu-Seite, **direkt** = Aufruf des Shops ohne Token.

## Einwilligung und Token

| Nr | Szenario | Schritte | Erwartet | Stand |
|---|---|---|---|---|
| E1 | Sulu, EW ja | In Sulu alles akzeptieren, `/shop-uebergang` aufrufen | Cookies `wsc_walkeros_consent=a1m1` und `elbDeviceId` (dieselbe Kennung wie in Sulu), `walker.js` lädt, `wsc_t` nicht in der Adresse | ok, 2026-11-14 (#8), 2026-12-05 (#24); 2026-12-06: Matomo-Besuch 20 trägt Sulu-Seiten und Shop-Seite unter derselben Besucher-ID, `wsc_t` nicht in der Adressleiste, nicht im Collector-Log, nicht in Matomo |
| E2 | Sulu, EW nein | In Sulu ablehnen, Übergang | `a0m0`, kein `elbDeviceId`, kein `walker.js`, kein Request an den Collector, keine Zeile in `wsc_walkeros_order_context` | ok, 2026-11-15 (#6) |
| E3 | Widerruf | E1, dann in Sulu ablehnen, erneut Übergang | `a0m0`, **`elbDeviceId` ist weg**, kein `walker.js`, kein Request | ok, 2026-12-05 (#24, PR #25) |
| E4 | Direkteinstieg | Shop ohne Token und ohne Cookies aufrufen, Startseite und Warenkorb | kein `walker.js`, `elb` nicht definiert, kein Request an den Collector, keine Cookies | ok, 2026-12-05 |
| E5 | Token manipuliert, abgelaufen, fremder Schlüssel | Übergang mit verändertem Token | keine EW, kein Request, Seite läuft normal weiter | ok, 2026-11-14 (#8); Unit-Tests `TokenVerifierTest` |
| E6 | Tagging für den Channel aus | `enabled: false` | kein `data-elb`, kein Skript, kein Footer-Link: HTML wie ohne Bundle | ok, 2026-12-05: `FASHION_WEB: false` gemessen auf Startseite, Produkt, Kategorie und Warenkorb: `data-elb`, `data-elbglobals`, Loader und Footer-Link überall 0 (an: 1 bis 4). Im Entwicklungsmodus bleiben HTML-Kommentare der Twig Hooks (`hook: "…", name: "wsc_walkeros…"`), die nicht vom Bundle stammen; Unit-Tests `TaggingSwitchTest`, `*ExtensionTest`; 2026-12-06: Vergleich mit entferntem Bundle (HTML ohne Token, Nonces und Hook-Kommentare der Entwicklung): kein Unterschied durch das Bundle |

## Browser-Events (mit EW)

| Nr | Event | Seite und Schritte | Erwartet | Stand |
|---|---|---|---|---|
| B1 | `order start` | Produkt in den Warenkorb, Adressseite laden | genau ein Event, `value`, `currency`, Positionen mit Code, Name, Preis, Variante, Kategorie, Menge | ok, 2026-11-14 (#5), 2026-12-05 (#24) |
| B2 | `checkout step` `shipping` | Versandart wählen, Zahlungsseite laden | `step:shipping`, `method` = Code der Versandart | ok, 2026-11-14, 2026-12-05 |
| B3 | `checkout step` `payment` | Zahlart wählen, Zusammenfassung laden | `step:payment`, `method` = Code der Zahlart | ok, 2026-11-14, 2026-12-05 |
| B4 | Versandseite | Versandseite laden | kein Event | ok, 2026-11-14 |
| B5 | `order complete` | Bestellung abschicken, Danke-Seite | `id` mit Präfix `SO-`, `value`, `tax`, `shipping`, `currency`, Positionen | ok, 2026-11-14, 2026-12-05 |
| B6 | Danke-Seite neu laden | F5 auf der Danke-Seite | Weiterleitung, **kein** zweites `order complete` | ok, 2026-11-14 |
| B7 | `page view` | beliebige Seite | trägt die globals `channel`, `language`, `currency`, `pagetype` | ok, 2026-12-05 (Collector-Log) |
| B8 | Ereignis einzeln abschalten | `events.order_start: false` und so weiter | dieses Event fehlt, die anderen bleiben | ok, 2026-12-05: `product_view`, `list_view`, `order_start` auf `false`: Marker `product`, `list` und `order` fehlen, `cart view` und `product add` kommen im Collector an, die globals bleiben; Unit-Tests `CheckoutTaggerTest`, `CatalogExtensionTest` |

## Katalog-Seiten von Sylius (mit EW)

| Nr | Event | Seite | Erwartet | Stand |
|---|---|---|---|---|
| C1 | `product view` | Produktseite laden | genau ein Event, `id` (Produkt-Code), `name`, `price` (Shop-Preis in Einheiten), `variant`, `category`; globals mit `pagetype:product` | ok, 2026-12-05 (Collector-Log) |
| C2 | `list view` | Kategorieseite laden | `name` des Taxons | ok, 2026-12-05 (HTML); **Nicht geprüft** im Collector-Log |
| C3 | `cart view` | Warenkorb mit einem Produkt laden | `value`, `currency`, Position als verschachteltes `product` mit `quantity` | ok, 2026-12-05 (Collector-Log) |
| C4 | leerer Warenkorb | Warenkorb ohne Positionen | kein Event | ok, Unit-Test (`CheckoutTaggerTest`) |
| C5 | `product add` | Produkt mit Menge 2 in den Warenkorb | Weiterleitung auf den Warenkorb, ein Event mit gewählter Variante, `quantity:2`, `pagetype:cart` | ok, 2026-12-05 (Collector-Log) |
| C6 | `product remove` | Position im Warenkorb entfernen, Seite neu laden | ein Event mit `quantity` der Position, nur einmal | ok, 2026-12-05 (Collector-Log) |
| C7 | `product add`/`remove` ohne Einwilligung | Aktion ohne Token | kein Marker, Warteschlange leer | ok, 2026-12-05 (Browser, Einwilligung `a0m0`): nach Hinzufügen und Entfernen kein `load:add`- und kein `load:remove`-Marker, weder auf der Warenkorbseite noch auf der Folgeseite, `walker.js` wird nicht angefordert; Unit-Tests `CartEventListenerTest`, `PendingExtensionTest` |
| C8 | `search view` | Kategorieseite mit `?criteria[search][value]=stellar` | ein Event mit `term` und `hits` (Gesamtzahl), kein Event ohne Begriff, Sonderzeichen bleiben im Attribut | ok, 2026-12-05 (Collector-Log: `term:stellar`, `hits:1`; HTML für `shirt`, `zzzzqq`, leer und Sonderzeichen); Unit-Tests `CatalogTaggerTest`, `CatalogExtensionTest` |
| C9 | `product impression`, `product click` | Kategorieseite mit Einwilligung laden, scrollen, eine Karte anklicken | je Karte genau eine Impression mit `position` 1 bis 9, ein Klick mit `position` der Karte, danach `product view` desselben Produkts | ok, 2026-12-05 (Collector-Log: 9 Impressions, Positionen 1 bis 9, je einmal; Klick auf Position 6 kam trotz Seitenwechsel an); Skript-Logik mit Node-Skript, Marker mit PHP-Tests |
| C10 | `product impression`, `product click` ohne Einwilligung | Cookie `a0m0`, laden, scrollen, auf eine Karte klicken | kein Event am Collector | ok, 2026-12-05 (0 Events im Collector-Log) |

## Serverseitig (`order complete`)

| Nr | Szenario | Schritte | Erwartet | Stand |
|---|---|---|---|---|
| S1 | mit EW | Bestellung abschicken, Zahlung auf „bezahlt“ | ein POST mit Bearer-Token, gleiche Bestellnummer und Kennung wie im Browser, `sent_at` gesetzt | ok, 2026-11-14 (#5, Attrappe) und gegen den lokalen Stack (#19) |
| S2 | Wiederholung | Collector antwortet mit Fehler | Messenger wiederholt, `sent_at` bleibt leer, Checkout nicht betroffen | ok, 2026-11-14 (Attrappe); ok bei laufendem Checkout, 2026-12-05. **Ohne Routing** (synchron): Collector-Container gestoppt, Zahlung im Admin auf „bezahlt“: Zahlung geht durch, `sent_at` leer, Log `collector refused order complete` 502, **keine Wiederholung**. **Mit Routing** auf einen Doctrine-Transport (Testshop, `SendOrderComplete: main`): Versuch bei gestopptem Collector schlägt fehl (502) und wird als Wiederholung eingeplant, nach dem Start des Collectors sendet der Worker nach, `sent_at` gesetzt, genau ein `order complete` (`trigger: server`), Queue leer |
| S3 | ohne EW | Bestellung ohne Übergabe-Token | kein Kontext, kein Event | ok, 2026-11-15 (#6) |
| S4 | nur Analytics | `a1m0` | Matomo bekommt den Kauf, Meta und Pinterest nicht; IP und User-Agent im Event | ok, 2026-11-14 (#19) |
| S5 | Bestellung ohne Zahlung | Wert 0 oder Musterbestellung | Kontext liegt vor der „bezahlt“-Prüfung, Event geht raus | ok, 2026-11-15 (PR #21) |
| S6 | Tab vor der Danke-Seite geschlossen | Bestellung abschicken, Danke-Seite nie laden | serverseitiges Event kommt trotzdem | ok, 2026-12-05 (Bestellung per `fetch` mit `redirect: 'manual'` abgeschickt, Danke-Seite nie geladen, kein Browser-Event; nach „bezahlt“ im Admin genau ein `order complete` mit `trigger: server`, `sent_at` gesetzt). Ein Tab, der nach einer Sekunde geschlossen wird, genügt nicht: die Danke-Seite hatte sich da schon geladen |
| S7 | echter Zahlungsanbieter | externe Zahlung mit Rückruf | Versand bei „bezahlt“ ohne Sitzung | im DDEV über den Admin nachgestellt; **echter Rückruf erst auf Produktion** (#19) |

## Datenschutz

| Nr | Prüfung | Erwartet | Stand |
|---|---|---|---|
| D1 | Kein Personenbezug in Attributen und Server-Event | Eine Testbestellung mit E-Mail, Vor- und Nachname, Straße, Ort, PLZ, Telefon, Firma und Notiz: nichts davon in den Tags der Checkout-Seiten, der Danke-Seite und im Server-Event, mit jeder Einwilligungs-Kombination | ok, 2026-12-05 (`tests/PrivacyTest.php`) |
| D2 | Seiten mit Token oder Konto | `/order/<Token>`, Passwort-Reset, E-Mail-Bestätigung, Registrierung nach dem Kauf, Zahlung erneut, Kundenkonto: weder `walker.js` noch Markup noch globals, Footer-Link bleibt | ok, 2026-12-05 (`/order/<Token>` im DDEV; die übrigen Routen durch `PersonalPagesTest`) |
| D3 | IP und User-Agent | nur mit Analyse-EW (Matomo) oder mit Marketing-EW und Serverweg (Meta, Pinterest); Hinweis in der Datenschutzerklärung | ok, 2026-11-14 (#17, #18); Texte im Consent-Bundle (#19) |
| D4 | Kennung nur mit EW gespeichert | ohne EW weder Cookie noch Zeile in der Tabelle; nach Widerruf Cookie weg | ok, 2026-11-15 (#6), 2026-12-05 (#24) |
| D5 | Gutschein | im Event steht der Code, nie ein Freitext | ok (Code des Gutscheins). Ein persönlicher Gutscheincode (z. B. mit Namen) wäre ein Personenbezug: Gutscheine ohne Namen anlegen |

## Kein Ziel doppelt (Regel aus Issue #1)

| Nr | Prüfung | Ergebnis |
|---|---|---|
| Z1 | Im Shop läuft nur dieses Bundle als Tracking. Andere Tracking-Skripte (GA4, Meta, Pinterest, Matomo) lädt der Shop nicht, im HTML stehen nur die Zahlungsanbieter | ok, 2026-12-05 (installierte Pakete und HTML des Warenkorbs) |
| Z2 | Browser und Server melden denselben Kauf mit derselben Bestellnummer, der Stack zählt ihn je Ziel einmal (Stack #1) | im Stack umgesetzt, Prüfung gegen die echten Schnittstellen in #19 |
| Z3 | Den GA4-Kauf kann der Stack nicht unterdrücken, er läuft im Browser. Das Server-Event trägt `consent.ga4 = false` | bekannte Grenze (siehe `docs/server-event.md`) |
| Z4 | `cart checkout` (Klick in Sulu) wird nicht auf `begin_checkout` gemappt, `order start` im Shop meldet den Beginn | Vorgabe im Katalog des Sulu-Bundles |

## Offen vor dem Release

- Echte Domains mit `Secure`-Cookies, `trusted_proxies`, Token und Migration im Produktivshop (Issue #19)
- Browser-Vergleich bei ausgeschaltetem Tagging (E6), Checkout bei ausgefallenem Collector (S2), Tab-Schließen (S6)
- Gemeinsamer CI-Lauf auf dem Runner mit Gegenprobe (absichtlich rot auf einem Wegwerf-Branch)
- GitHub-Mirror und Release-Workflow-Lauf, danach Tag nach `git.md`
