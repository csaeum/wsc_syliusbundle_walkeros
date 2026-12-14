# STATUS – WSC Sylius WalkerOS Bundle

> Beschreibt immer nur den **aktuellen Moment**. Geschichte steht in Git und in den Issues.
> Hintergrund: `Projekt.md`, Pipeline: `CICD-Actions.md`.

## Aktueller Stand — 2026-12-05

**Aktives Issue:** #7 (Prüfung und Release), ohne den GitHub-Mirror (für heute zurückgestellt).
**Nächster Schritt:** Release-Tag nur auf Anforderung (Format `vJJJJ-MM-X`, siehe `git.md`); danach läuft der Job `build-release` zum ersten Mal, das ist ungeprüft. Danach GitHub-Mirror und die CI-Punkte des Setup-Checks (`.github/`-Workflow, Dependabot), je ein Schritt mit Bestätigung.
**Blocker / Offene Fragen:**
- **#4** bleibt auf, bis der Stack `product impression` zuordnet (das Event steht nicht im Katalog des Sulu-Bundles, kommt am Collector an und wird nicht weitergegeben). Im Bundle ist alles umgesetzt.
- **S7** (echter Zahlungsanbieter mit Rückruf) lässt sich erst auf der Produktion prüfen (#19, `docs/produktion.md`).
- Das Skript `walkeros-shop.js` hat keine JS-Tests im Repo und keinen CI-Schritt dafür. Entscheidung offen, ob einer kommen soll.
- Der Testshop `sylius-shop` ist neu aufgesetzt (Sylius 2.3.0), Installation und Beispieldaten siehe `docs/setup.md`.
- Das Headless-Bundle `wsc_sulubundle_syliusheadless` wird parallel in einer anderen Sitzung bearbeitet und nicht in die Testprojekte gespiegelt.
- In `wsc_syliusbundle_suluintegration` arbeitet ein anderer Agent; dort wird von dieser Seite nichts geändert.

**Fertig auf `main`:**
- Gerüst, Schalter, Token (`TokenVerifier`, `HandoverListener`, `HandoverStore`), Cookies, Loader und `walkeros-shop.js`, Footer-Link „Cookie-Einstellungen“, Klick-Cookies, Collector/IDs je Channel (PR #9 bis #13)
- Checkout-Events im Browser: `order start`, `checkout step` (shipping auf der Zahlungsseite, payment auf der Zusammenfassung), `order complete`, je Event abschaltbar (PR #14)
- Serverseitiges `order complete` (PR #15, #16): Recorder beim Abschicken, `PaidListener` beim Übergang `pay`, Handler mit Wiederholung, Tabelle `wsc_walkeros_order_context`, `docs/server-event.md`
- IP und User-Agent im Event (PR #17, #18): mit Analyse-Einwilligung (Matomo verwirft Aufrufe ohne User-Agent) oder mit Marketing-Einwilligung und Serverweg für Meta/Pinterest; Klick-Cookies nur mit Marketing
- Recorder-Priorität 250 (PR #21): Der Kontext liegt vor der Zahlungsprüfung von Sylius (Priorität 200). Bestellungen ohne Zahlung (Wert 0, übersprungene Zahlung, Musterbestellung) setzen „bezahlt“ schon beim Abschicken und gingen vorher nie raus. Sie werden bewusst mitgesendet.
- Katalog-Events auf den Sylius-Seiten (PR #29, #30, #35, #36): `product view`, `list view`, `search view`, `cart view`, `product add`/`remove` über die Sitzung, `product impression`/`click` über Marker und `walkeros-shop.js`; Details und Felder in `docs/events.md`, Prüfung in `docs/testmatrix.md` (C1 bis C10)
- Testmatrix komplett geprüft bis auf S7; Pipeline grün, Gegenprobe bestanden (`CICD-Actions.md`)

**Im DDEV geprüft (Stand 2026-11-14):** Echte Bestellungen im Browser (Übergang aus Sulu mit Token, Checkout, Zahlung im Admin) gegen den lokalen Stack (Stack #1, `POST /purchase` über HTTPS): Meta und Pinterest bekommen Bestell-ID, Betrag, Artikel, `fbp`/`fbc`, IP und User-Agent des Kunden (Test mit Marketing); bei reiner Analyse-Einwilligung bekommt Matomo die Ecommerce-Bestellung, Meta und Pinterest nichts. Migrationen im Testshop sind ausgeführt, Testbestellungen 21 bis 26 bleiben als Testdaten. 119 Tests, PHPStan Level 8, cs-fixer grün.

**Erledigt in #19:** Datenschutztexte (Consent-Bundle PR #77: walkerOS, Matomo, Meta, Pinterest nennen den Kauf vom Shop-Server mit IP und User-Agent) und Rückkehr vom Zahlungsanbieter (Kontext beim Abschicken, Versand bei „bezahlt“ ohne Sitzung; der echte Anbieter-Rückruf lässt sich erst auf der Produktion prüfen).

**Stolperfallen:**
- **Server-Event ohne Wiederholung:** Ohne Messenger-Routing für `SendOrderComplete` läuft der Versand synchron und wird bei einem Ausfall des Collectors nicht wiederholt, der Kauf geht verloren (`docs/testmatrix.md` S2, `docs/produktion.md`). Mit Doctrine-Transport sendet der Worker nach. Der Testshop hat kein Routing; wer die Wiederholung prüft, stellt `config/packages/messenger.yaml` danach zurück.
- **S6 nachstellen:** Ein Tab, der kurz nach „Place order“ schließt, genügt nicht, die Danke-Seite lädt da meist schon. Zuverlässig ist das Abschicken per `fetch` mit `redirect: 'manual'`; dann gibt es auch kein Browser-Event.
- **Testdaten im Testshop:** Bestellungen 21 bis 30 sind Testdaten. Das Sulu-Einwilligungs-Cookie im Test-Browser steht auf `a1m1`.
- PHPStan im DDEV meldet `missingType.generics` zu `CompletedEvent` (neuere Symfony-Fassung dort); die CI mit ihrem Stand ist maßgeblich.
- `composer create-project sylius/sylius-standard` bricht ab, wenn das Verzeichnis nicht leer ist; wird er unterbrochen, fehlt Symfony Runtime (`composer install` nachholen).
- Der Channel `FASHION_WEB` hört auf `localhost`; für den Testshop den Hostnamen auf `sylius-shop.ddev.site` setzen (siehe `docs/setup.md`).
