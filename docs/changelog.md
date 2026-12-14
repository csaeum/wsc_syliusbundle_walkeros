# Changelog (erledigte Issues aus dem alten Forgejo)

Die Historie vor dem Umzug auf die neue Forgejo-Instanz (Stand 2026-12-14) steht nur hier.
Die Nummern sind die alten Issue-Nummern; offene Issues wurden neu angelegt (Roadmap #1, Release #2, Produktivprüfung #3).

| Alt-Nr. | Geschlossen | Thema |
|---|---|---|
| #2 | 2026-12-06 | Grundgerüst: Bundle-Skeleton, Doku, CI und Schalter pro Channel |
| #3 | 2026-12-05 | Grundattribute: globals, context und Event-Katalog |
| #4 | 2026-12-06 | Produkt und Warenkorb: product view, impression, click, search, add, remove, cart view |
| #5 | 2026-12-05 | Checkout und Bestellung: order start, checkout step, order complete und serverseitige Bestellung |
| #6 | 2026-12-06 | Besucher-Kennung von der Sulu-Website übernehmen |
| #8 | 2026-12-06 | Einwilligung und Token-Annahme im Shop (Variante A, ohne eigenen Banner) |
| #24 | 2026-12-05 | `elbDeviceId` im Shop nach Widerruf beim Übergang entfernen |
| #39 | 2026-12-06 | Sylius solo: Einwilligung ohne Sulu ermöglichen (Cookie `wsc_walkeros_consent` aus `wsc_syliusbundle_orestbidacookieconsent`) |
| #40 | 2026-12-06 | Server-Kauf: echte Besucher-IP (`SYMFONY_TRUSTED_PROXIES`) und Besucherdaten mitsenden |
| #41 | 2026-12-06 | Fehlende GA4-Events im Shop: search, user data, login, sign_up, wishlist, refund; product impression ohne Preis |

## Weitere Stationen (Pull Requests im alten Forgejo)

- 2026-11-14: Token-Annahme, `walker.js` nach Einwilligung, Link „Cookie-Einstellungen“, Klick-Cookies, Collector je Channel, Checkout-Events, serverseitiges `order complete` bei „bezahlt“, IP und User-Agent im Server-Event.
- 2026-11-15: Kontext vor der Zahlungsprüfung von Sylius anlegen (Bestellungen ohne Zahlung), `trusted_proxies` dokumentiert.
- 2026-12-05: Testmatrix und Datenschutz-Test, Tagging-Ausnahmen für Token- und Kontoseiten, Katalog-Events, Produktiv-Checkliste, CI-Gegenprobe.
