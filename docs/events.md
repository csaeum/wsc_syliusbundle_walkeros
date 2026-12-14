# Events und globals dieses Bundles

**Maßgeblich ist der Katalog im Sulu-Bundle:** `Sulu-Bundles/wsc_sulubundle_walkeros`, `docs/events.md`, Abschnitt
„Shop-Events“. Dort stehen alle Shop-Events mit Zuordnung zu GA4, Meta und Pinterest, und dort werden
Abweichungen entschieden. Diese Datei hält nur fest, **was dieses Bundle davon erzeugt** und wie es die
Felder füllt. Der Stack (`Docker-Stacks/analytics-walkeros`) hat ein Mapping je Ziel für beide Teile des Shops.

Die Storefront läuft headless in Sulu, der Checkout in Sylius. Dieses Bundle erzeugt deshalb die Events
mit Ort „Sylius“ und „Server“. Produkt-, Listen- und Warenkorb-Events der Storefront erzeugt Sulu. Die
Seiten von Sylius selbst (Produktseite, Kategorie, Warenkorb) tragen dieselben Events unter denselben Namen und
Feldern, falls sie genutzt werden, zum Beispiel der Warenkorb vor dem Checkout. Eine Seite wird nie von beiden
Seiten ausgezeichnet, weil sie nur in einem der beiden Systeme liegt.

Alles ist aus, solange das Tagging für den Channel nicht eingeschaltet ist: keine `data-elb`-Angabe, kein
Skript. Und ohne Einwilligung (Token von Sulu) lädt `walker.js` nicht, es geht kein Request an den Collector.

## Events

| Event | Ort | Auslöser | Route | Felder |
|---|---|---|---|---|
| `order start` | Sylius | Adressseite beim Laden | `sylius_shop_checkout_address` | `value`, `currency`, Positionen |
| `checkout step` `shipping` | Sylius | Zahlungsseite beim Laden (Versandart ist gewählt) | `sylius_shop_checkout_select_payment` | `step`, `method`, `value`, `currency`, Positionen |
| `checkout step` `payment` | Sylius | Zusammenfassung beim Laden (Zahlart ist gewählt) | `sylius_shop_checkout_complete` | `step`, `method`, `value`, `currency`, Positionen |
| `order complete` | Sylius | Danke-Seite, einmal pro Bestellung | `sylius_shop_order_thank_you` | `id`, `value`, `tax`, `shipping`, `currency`, `coupon`, Positionen |
| `order complete` | Server | Bestellung wird „bezahlt“ | – | wie im Browser, dazu `user`; siehe `docs/server-event.md` |
| `order refund` | Server | Zahlungsstatus der Bestellung wird „erstattet“ (volle Erstattung), nur wenn der Kauf vorher gesendet wurde | – | wie `order complete`; siehe `docs/server-event.md` |
| `product view` | Sylius | Produktseite beim Laden | `sylius_shop_product_show` | Produkt: `id`, `name`, `price`, `variant`, `category` |
| `list view` | Sylius | Kategorieseite beim Laden | `sylius_shop_product_index` | `name` (Name des Taxons) |
| `search view` | Sylius | Kategorieseite mit Suchbegriff beim Laden | `sylius_shop_product_index` mit `criteria[search][value]` | `term`, `hits` |
| `product impression` | Sylius | Produktkarte in einer Liste zur Hälfte sichtbar, einmal je Karte und Seite | Karten auf Startseite, Kategorie, Produktseite (Assoziationen) | Produkt: `id`, `name`, `price`, `variant`, `category`, `position` |
| `product click` | Sylius | Klick auf einen Link der Produktkarte | wie `product impression` | wie `product impression` |
| `cart view` | Sylius | Warenkorbseite beim Laden | `sylius_shop_cart_summary` | `value`, `currency`, Positionen |
| `product add` | Sylius | Artikel im Warenkorb, gemeldet mit der nächsten Seite | jede Seite mit Layout | Produkt: `id`, `name`, `price`, `variant` (gewählte), `category`, `quantity` |
| `product remove` | Sylius | Position entfernt, gemeldet mit der nächsten Seite | jede Seite mit Layout | wie `product add`, `quantity` = Menge der Position |
| `user login` | Sylius | Kunde meldet sich im Shop an, gemeldet mit der nächsten Seite ohne Personenbezug | jede Seite mit Layout | `method` (`password`) |
| `user signup` | Sylius | Kunde registriert sich, gemeldet mit der nächsten Seite ohne Personenbezug | jede Seite mit Layout | `method` (`password`) |
| `user data` | Sylius | wie `user login` und `user signup`, nur mit Marketing-Einwilligung und eingeschaltetem `user_data` | jede Seite mit Layout | `email` = SHA-256 der kleingeschriebenen, getrimmten Adresse (nie Klartext) |

Jedes Event lässt sich in `events` abschalten (`order_start`, `checkout_step`, `order_complete`, `product_view`, `list_view`, `search_view`, `product_impression`, `product_click`, `cart_view`, `product_add`, `product_remove`, `login`, `sign_up`, `user_data`). `user_data` ist standardmäßig aus.

- **`step` nennt die Angabe, die gerade gemacht wurde.** `shipping` kommt beim Laden der Zahlungsseite,
  `payment` beim Laden der Zusammenfassung (GA4 `add_shipping_info` gehört nach der Wahl, nicht zur
  Anzeige der Auswahl). Die Adresse ist `order start`. Einen Schritt `confirm` gibt es nicht, die
  Bestätigung ist `order complete`. Die Versandseite selbst erzeugt kein Event.
- **Kein Event bei leerer Bestellung** und nicht auf anderen Routen. Auf gewöhnlichen Seiten wird kein Warenkorb angelegt.

## Felder

Beträge: Zahl mit Punkt in **Einheiten** (Sylius zählt Cent, das Bundle teilt durch 100), **brutto**, ohne
Tausendertrenner und Währungszeichen, auf zwei Stellen gerundet. Währung als ISO-Code.

| Feld | Typ | Beispiel | Herkunft in Sylius |
|---|---|---|---|
| `id` (Bestellung) | Text | `SO-000000123` | `order_id_prefix` + Bestellnummer. Das Präfix steht, weil `walker.js` reine Ziffern in eine Zahl umwandelt (`000000123` wird `123`) und die Nummer dann nicht mehr zum Server-Event passt |
| `value` | Zahl | `119.90` | Summe der Bestellung |
| `tax` | Zahl | `19.14` | Steuer der Bestellung |
| `shipping` | Zahl | `8.80` | Versandkosten |
| `currency` | Text | `EUR` | Währung der Bestellung |
| `coupon` | Text | `SOMMER10` | Gutschein-**Code**, nur wenn gültig |
| `name` (Liste) | Text | `T-Shirts` | Name des Taxons der Kategorieseite |
| `term` (Suche) | Text | `stellar` | Suchbegriff wie eingegeben, Leerraum zusammengefasst, auf 100 Zeichen gekürzt. Kein Event bei leerem Begriff |
| `hits` (Suche) | Zahl | `11` | Gesamtzahl der Treffer (nicht nur die der ersten Seite); fehlt, wenn die Zahl nicht zu ermitteln ist |
| `step` | Text | `shipping` | siehe oben |
| `method` | Text | `ups` | **Code** der gewählten Versand- bzw. Zahlart, nicht die Bezeichnung |
| Position: `id` | Text | `TSHIRT-001` | Produkt-Code (derselbe Wert wie `id` im Produkt-Feed) |
| Position: `name` | Text | `T-Shirt` | Name der Position |
| Position: `price` | Zahl | `19.90` | Stückpreis, brutto, mit Rabatten (Summe der Position geteilt durch Menge) |
| Position: `variant` | Text | `TSHIRT-001-M` | Varianten-Code |
| Position: `category` | Text | `Shirts` | Hauptkategorie (Taxon-Name) |
| Position: `quantity` | Zahl | `2` | Menge |

**Preis auf der Produktseite:** der Preis, den der Shop für den Channel anzeigt (Preisrechner von Sylius), in
Einheiten. Er ist brutto, wenn die Preise im Channel die Steuer enthalten. Als `variant` steht die vorgewählte
Variante (die erste aktive), ein Wechsel der Variante auf der Seite erzeugt **kein** zweites `product view`.

Positionen sind je Zeile ein verschachteltes `product` im Element des Events, `walker.js` schickt sie
mit. **Keine personenbezogenen Daten:** keine E-Mail, Namen, Adressen, Kundennummern und kein
Gutschein-Freitext.

## globals

Ein verstecktes Element am Ende der Seite (`wsc_walkeros_globals()` im Twig Hook
`sylius_shop.base#javascripts`) trägt `data-elbglobals`. `walker.js` hängt die Werte an jedes Event der Seite,
auch an `page view`.

| Key | Quelle | Beispiel |
|---|---|---|
| `channel` | Code des Sylius-Channels (Gegenstück zu `webspace` in Sulu) | `FASHION_WEB` |
| `language` | Locale der Anfrage | `en_US` |
| `currency` | Währung der Sitzung | `USD` |
| `pagetype` | genau ein Wert je Seite, aus der Route | `cart` |

Ein Wert, der sich nicht ermitteln lässt, fehlt, die Seite läuft trotzdem.

### Seitentypen (`pagetype`)

| Wert | Routen |
|---|---|
| `home` | `sylius_shop_homepage` |
| `category` | `sylius_shop_product_index` |
| `product` | `sylius_shop_product_show` |
| `cart` | `sylius_shop_cart_summary` |
| `checkout` | `sylius_shop_checkout_*`, `sylius_shop_order_pay` |
| `thankyou` | `sylius_shop_order_thank_you` |
| `account` | `sylius_shop_login`, `sylius_shop_login_check`, `sylius_shop_register*`, `sylius_shop_account_*`, `sylius_shop_order_show` |
| `other` | alles andere |

Der Seitentyp kommt aus dem Namen der Route, nicht aus der Adresse. Die Adresse ist dafür nicht geeignet, sie
kann Suchbegriffe oder Kennungen enthalten.

## Seiten mit Personenbezug (kein Tagging)

`walker.js` schickt den Pfad jeder Seite im `page view` (`id`). Auf Seiten, deren Adresse ein Token oder eine
Bestellnummer enthält oder die das Kundenkonto zeigen, lädt das Bundle deshalb **weder `walker.js` noch
setzt es `data-elb`-Angaben oder globals**. Entschieden wird am Namen der Route (`PersonalPages`), nie an der Adresse.

| Route | Warum |
|---|---|
| `sylius_shop_password_reset` | Token zum Zurücksetzen des Passworts steht im Pfad |
| `sylius_shop_user_verification` | Token der E-Mail-Bestätigung steht im Pfad |
| `sylius_shop_register_after_checkout` | Token der Registrierung nach dem Kauf steht im Pfad |
| `sylius_shop_order_show` | Bestellung per Token, das Token steht im Pfad und öffnet die Bestellung |
| `sylius_shop_order_pay` | Zahlung erneut versuchen, das Token steht im Pfad |
| `sylius_shop_account_*` | Kundenkonto: Bestellnummern im Pfad, Namen und Adressen im Inhalt |

Der Link „Cookie-Einstellungen“ bleibt dort sichtbar. Die Danke-Seite (`sylius_shop_order_thank_you`) hat kein Token
in der Adresse und bleibt ausgezeichnet.

## `data-elbcontext`

Entfällt in diesem Bundle: Es gibt im Checkout keine Listen, Suchen oder Slider. Für Listen auf der
Sulu-Storefront gilt der Katalog dort.

## `product add` und `product remove`: Weg über die Sitzung

Beides passiert auf dem Server (Sylius-Ereignisse `sylius.cart_item_add` und `sylius.cart_item_remove`), die
Variante steht nur dort fest. Der Browser erfährt es deshalb mit der **nächsten vollständigen Seite**:

1. `CartEventListener` legt Produktfelder und Menge in eine kleine Warteschlange in der Sitzung (`PendingEvents`).
   **Nur mit Einwilligung** aus dem Token, nur bei eingeschaltetem Tagging und Event. Ein Fehler wird geloggt, der
   Warenkorb läuft weiter.
2. Der Hook `sylius_shop.base#javascripts` gibt die wartenden Einträge einmal als versteckte Marker aus
   (`data-elbaction="load:add"` bzw. `load:remove`) und leert die Warteschlange.

- „In den Warenkorb“ leitet auf die Warenkorbseite weiter, `product add` kommt dort zusammen mit `cart view`.
- „Position entfernen“ ist eine Live-Aktion ohne Seitenwechsel: `product remove` kommt erst beim nächsten Seitenaufruf.
  Verlässt der Besucher den Shop vorher, geht das Event verloren (die Sitzung bleibt, bis er zurückkommt).
- Die Warteschlange hat höchstens 20 Einträge, Einträge älter als 30 Minuten werden verworfen.
- Auf Seiten mit Personenbezug (siehe oben) wird nichts ausgegeben und nichts geleert, die Einträge bleiben für die nächste Seite.
- Ohne Einwilligung oder bei ausgeschaltetem Tagging wird die Warteschlange geleert, es geht nichts an den Collector.
- Mengenänderung im Warenkorb (Feld ändern) und „Warenkorb leeren“ erzeugen **kein** Event.

## `search view`

Die Suche von Sylius ist ein Filter der Produktliste (`criteria[search][value]`, Teil der Kategorieseite). Der Marker
hängt am selben Hook wie `list view` und kommt nur, wenn die Anfrage einen nicht leeren Suchbegriff hat. Name und
Feld `term` folgen dem Katalog im Sulu-Bundle (dort `search view`); `hits` ist dort nur optional und hier die
Gesamtzahl des Filters. **Datenschutz:** Ein Suchbegriff kann Personenbezug haben (jemand tippt einen Namen).
Das Bundle kürzt ihn auf 100 Zeichen und lässt ihn nicht weg. Wer das nicht will, schaltet `events.search_view` ab.

## `product impression` und `product click`: Weg über das Skript

Die Produktkarte steckt in einem Link, den die Twig Hooks nicht umschließen können; ein `data-elb` mit
`data-elbaction="click"` oder `visible` ließe sich nur mit einer Kopie der Sylius-Templates setzen. Deshalb gilt:

1. Ein Hook in der Karte (`sylius_shop.shared.product.card`, Priorität -100) gibt einen versteckten Marker aus:
   `<div hidden data-wsc-card="{JSON mit dem Produkt}" data-wsc-card-events="impression click">`. Der Marker trägt
   **kein** `data-elb`, `walker.js` sieht ihn nicht. Ohne Tagging für den Channel oder mit beiden Events aus fehlt er.
2. `walkeros-shop.js` liest die Marker, aber **erst nach der Einwilligungsprüfung**. Ohne Einwilligung (oder bei
   `a0m0`) läuft nichts: keine Beobachtung, kein Event.
3. **Impression:** `IntersectionObserver`, Schwelle 50 %, einmal je Karte und Seite. Fehlt der Observer im
   Browser, gibt es keine Impressions. **Klick:** ein Klick auf einen Link innerhalb der Karte (Bild, Name);
   die Preisangabe der Karte liegt außerhalb des Links.
4. **`position`** ist der Platz der Karte in ihrem Raster (`.products-grid`), 1-basiert, im Browser aus der
   Reihenfolge im HTML bestimmt. Mehrere Raster auf einer Seite (Startseite) zählen je für sich.
5. Die Felder sind dieselben wie bei `product view` (gleiche Funktion `productData`), dazu `position`.

**Stack:** `product click` ist im Katalog (Zuordnung `select_item`). `product impression` steht nicht im Katalog
und braucht im Stack noch eine Zuordnung (GA4 `view_item_list` o. Ä.), sonst kommt das Event an und wird nicht
weitergegeben. Ein Klick, der die Seite verlässt, kam im DDEV-Test an.

## Offene Punkte

- **Wunschliste:** Standard-Sylius hat keine Wunschliste, deshalb kein `add_to_wishlist`.
- **Anmeldung nach Registrierung:** Sylius schaltet neue Konten erst nach der E-Mail-Bestätigung frei, die Registrierung meldet nicht an. `user signup` kommt also ohne `user login`.
- **Preis brutto:** gilt im ganzen Katalog (Sulu und Sylius). Ändert sich das, dann dort entscheiden.
- **Shopware-Plugin (`SW-Plugins/wsc_swplugin_walkeros`):** Das Repo ist noch leer (Stand 2026-12-05). Der
  Abgleich der Feldnamen steht aus, sobald dort Code liegt. Der Stack-Katalog bleibt die gemeinsame Vorgabe.
- **`id` der Position:** Produkt-Code, bis der Produkt-Feed für Meta und Pinterest etwas anderes verlangt
  (Vorgabe aus dem Sulu-Katalog).

## Abgleich mit dem Shopware-Plugin (Stand 2026-12-06)

Verglichen mit `SW-Plugins/wsc_swplugin_walkeros`, `docs/events.md`. Der Stack (`Docker-Stacks/analytics-walkeros`)
hat ein Mapping für beide Shops. Gleich in Namen und Feldern sind: `product view`, `list view`, `search view`,
`product impression`, `product click`, `cart view`, `product add`, `product remove`, `order start`, `checkout step`
(`step` = `shipping` oder `payment`), `order complete` (Browser und Server), `user login`, `user signup`, `user data`,
dazu die Positionsfelder `id`, `name`, `price` (brutto), `category`, `quantity` und `position`.

| Punkt | Sylius (dieses Bundle) | Shopware-Plugin | Wirkung im Stack | Stand |
|---|---|---|---|---|
| `method` bei `checkout step` | **Code** der Versand- bzw. Zahlart (`ups`), wie im Katalog | `technicalName` der Methode (`shipping_standard`), Name nur als Rückfall | `e_n` in Matomo: ein Shop liefert Codes, der andere Namen. Nur ein Problem, wenn beide in dieselbe Site gehen | angeglichen 2026-12-06 (`SW-Plugins/wsc_swplugin_walkeros` #30) |
| `variant` | **Varianten-Code** (`TSHIRT-001-M`), wie im Katalog | Produktnummer der Variante (gleich `id`), nur bei Produkten mit Optionen | Der Stack gibt `variant` an GA4 (`item_variant`) weiter, beide Shops senden einen Code | angeglichen 2026-12-06 (`SW-Plugins/wsc_swplugin_walkeros` #30) |
| Global für den Kanal | `channel` (Code) | `sales_channel` (Name) | Der Stack wertet beide nicht aus | Name vereinheitlichen, sobald der Stack ihn braucht |
| `pagetype` Danke-Seite | `thankyou` | `finish` | nicht ausgewertet | Name vereinheitlichen, sobald der Stack ihn braucht |
| `pagetype` Suche und Landingpage | gibt es nicht (die Suche ist ein Filter der Kategorie, `category`) | `search`, `landing` | nicht ausgewertet | verschieden, weil die Shops verschieden sind |
| Preisbasis | immer brutto, kein Feld | `price_basis` (`gross`, `net`, `tax-free`), Beträge so, wie der Kunde sie sieht | Stack: nicht `gross` heißt netto | Abweichung gewollt (Shopware-B2B), hier nicht nötig |
| Bestell-`id` | Text mit Präfix (`SO-000000123`) | Text mit Nicht-Ziffer in der Nummer | Der Stack macht reine Ziffern zu Text ohne führende Nullen (Stack #26), beide Wege sind abgesichert | gleich |
| `order refund` | ja (volle Erstattung, Server) | nein | im Stack gemappt | Lücke im Shopware-Plugin, nur falls gebraucht |
| `cart checkout`, `product wishlist_*`, Inhalts-Events | nein (Sylius hat keinen Merkzettel, die Inhalte liegen in Sulu) | ja | im Stack gemappt | verschieden, weil die Shops verschieden sind |

`method` und `variant` sind seit 2026-12-06 in beiden Shops gleich (Code statt Name). Im Shopware-Plugin ist `variant`
nur ein Kennzeichen für „Variante“, weil dort jede Variante ein eigenes Produkt mit eigener Nummer ist.
