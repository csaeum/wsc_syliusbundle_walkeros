# Projekt: WSC Sylius WalkerOS Bundle

**Repository:** `Sylius-Bundles/wsc_syliusbundle_walkeros`
**Autor:** Christian Säum – Christian.Saeum@Web-SEO-Consulting.eu
**Lizenz:** AGPL-3.0-or-later
**Roadmap:** Issue #1, Phasen als Issues #2 bis #8

---

## Zweck

Der Shop besteht aus zwei Teilen: Die Storefront läuft headless in Sulu (`wsc_sulubundle_syliusheadless`), der **Checkout läuft in Sylius selbst**. Dieses Bundle

1. nimmt den **Übergangs-Token** der Sulu-Website an (Einwilligung und walkerOS-Besucher-Kennung) und lädt `walker.js` im Shop **nur mit Einwilligung**,
2. zeichnet den Checkout mit walkerOS-Events aus (`order start`, `checkout step`, `order complete`),
3. meldet den Kauf zusätzlich **serverseitig** an den Collector (Stack #1).

```
Sulu-Website ── /shop-uebergang ── 302 ?wsc_t=<token> ── Shop (dieses Bundle)
dieses Bundle ── Einwilligung aus dem Token in der Sitzung ── walker.js nur mit Einwilligung
walker.js ── POST /collect ── walkerOS-Stack ── GA4, Meta, Pinterest, Matomo
Shop-Backend ── Bestellung (bezahlt) ── Stack (serverseitig, Entdopplung im Stack)
```

## Verbindliche Quellen (nicht hier doppelt pflegen)

- **Vertrag Sulu und Shop (Token, Schlüssel, Prüfreihenfolge, Sitzung, Widerruf):** `Sulu-Bundles/wsc_sulubundle_walkeros`, `docs/architecture.md`, Abschnitt „Vertrag Sulu und Shop (Version 1)“.
- **Event-Katalog (Namen, Felder, Zuordnung zu den Zielen):** dort `docs/events.md`, Abschnitt „Shop-Events“. Dieses Bundle erzeugt nur die Events mit Ort „Sylius“ und „Server“.

## Eckdaten

| Merkmal | Wert |
|---|---|
| Bundle-Klasse | `WSCSyliusWalkerOSBundle` |
| Namespace | `WSC\SyliusWalkerOSBundle` |
| Composer-Name | `wsc/sylius-walkeros-bundle` |
| Konfigurations-Alias | `wsc_sylius_walkeros` |
| Sylius | ^2.0 (DDEV-Testshop: 2.3.0) |
| PHP | 8.4 (`strict_types=1`) |
| Code-Qualität | PHP-CS-Fixer (@PSR-12 + AGPL-Header), PHPStan Level 8, PHPUnit |
| CI | Forgejo Actions, siehe `CICD-Actions.md` |
| Versionsformat | `vYYYY-MM-X`, **nicht** `v1.0.0` (ersetzt die Angabe in den ersten Issues) |

## Entscheidungen

- **Variante A: kein eigener Banner im Shop.** Die Einwilligung kommt über den Token von Sulu, der Widerruf läuft über einen Link zurück zur Sulu-Seite. `wsc_syliusbundle_orestbidacookieconsent` (eigener Banner) ist nur eine spätere Option, wenn Direktaufrufe des Checkouts oder ein Widerruf im Shop es verlangen. Der Vertrag bleibt dabei gleich.
- **Tagging ist standardmäßig aus**, je Channel schaltbar. Aus heißt: keine einzige `data-elb`-Angabe, kein Skript, HTML identisch mit dem ohne Bundle.
- **Ohne Token oder ohne Einwilligung geht kein Request an den Collector**, auch nicht beim Direktaufruf des Checkouts.
- **Jeder Fehler beim Prüfen des Tokens heißt: verwerfen, ohne Einwilligung weiterlaufen.** Unbekannte Version wird nie geraten.
- **Die Kennung wird nur mit Einwilligung übernommen und gespeichert**, auch an der Bestellung.
- **Keine Secrets im Repo.** Schlüssel und Collector-Token nur in `.env.local` bzw. der Umgebung.
- **Keine echten Domains:** Platzhalter wie `example.com`, `shop.example.eu`.
- **Templates nur über Twig Hooks** erweitern, keine Kopien ganzer Templates; keine Inline-Skripte (CSP).
- **Nie dasselbe Ziel doppelt beliefern.**

## Phasen

| Issue | Inhalt |
|---|---|
| #2 | Grundgerüst: Skeleton, Doku, CI, Schalter je Channel |
| #3 | Grundattribute: globals, Katalog des Checkouts |
| #8 | Einwilligung und Token-Annahme (Variante A) |
| #5 | Checkout und Bestellung: Browser und serverseitig |
| #6 | Besucher-Kennung von Sulu übernehmen, an der Bestellung speichern |
| #7 | Prüfung und Release |
| #4 | Produkt und Warenkorb, nur falls Sylius-eigene Seiten sie brauchen |
