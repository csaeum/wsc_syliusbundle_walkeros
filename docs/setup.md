# Setup: Testumgebung

Der Quellcode wird nur unter `~/Entwicklungsumgebung/Forgejo/Sylius-Bundles/wsc_syliusbundle_walkeros` bearbeitet.
Das DDEV-Projekt `~/Entwicklungsumgebung/ddev/sylius-shop/` dient nur zum Testen, dort wird nie editiert.

## Testshop

Sylius 2.3.0 (`sylius/sylius-standard`), Projekt `sylius-shop`, https://sylius-shop.ddev.site.

```bash
mkdir -p ~/Entwicklungsumgebung/ddev/sylius-shop && cd ~/Entwicklungsumgebung/ddev/sylius-shop
ddev config --project-type=symfony --php-version=8.4 --database=mariadb:11.8 --project-name=sylius-shop --docroot=public
ddev start
ddev composer create-project sylius/sylius-standard
ddev exec bin/console sylius:install -n
ddev exec bin/console sylius:fixtures:load default -n      # Beispieldaten
ddev exec yarn install && ddev exec yarn build              # Assets für Admin und Storefront
ddev mysql -e "update sylius_channel set hostname='sylius-shop.ddev.site' where code='FASHION_WEB';"
ddev exec bin/console cache:clear
```

Stolperfallen:

1. `sylius:install -n` lädt keine Beispieldaten, die Fixtures müssen extra geladen werden.
2. Der Channel wird über den Hostnamen aufgelöst. Passt keiner, antwortet die Shop-API mit `500 Expected the key "sylius_api_channel" to exist.`
3. `composer create-project` baut die Assets nicht; ohne `yarn build` antworten Admin und Storefront mit `500`.
4. `composer create-project` braucht ein leeres Verzeichnis (nur `.ddev`). Wird es unterbrochen, fehlt Symfony Runtime: `ddev composer install`.

## Bundle einbinden (Path-Repository)

```bash
rsync -a --delete --exclude vendor --exclude composer.lock --exclude .git --exclude .idea \
  ~/Entwicklungsumgebung/Forgejo/Sylius-Bundles/wsc_syliusbundle_walkeros/ \
  ~/Entwicklungsumgebung/ddev/sylius-shop/packages/wsc_syliusbundle_walkeros/
cd ~/Entwicklungsumgebung/ddev/sylius-shop
ddev composer config repositories.wsc-walkeros path packages/wsc_syliusbundle_walkeros
ddev composer require wsc/sylius-walkeros-bundle:@dev
```

`vendor/` und `composer.lock` des Bundles werden nie mitgespiegelt.

## Prüfungen wie in der CI

```bash
cd ~/Entwicklungsumgebung/ddev/sylius-shop
B=/var/www/html/packages/wsc_syliusbundle_walkeros
ddev exec sh -c "cd $B && composer install --no-interaction --prefer-dist"
ddev exec sh -c "cd $B && composer cs-check"
ddev exec sh -c "cd $B && composer phpstan"
ddev exec sh -c "cd $B && composer test"
```

Wichtig: `ddev exec` wertet `$`-Variablen in Inline-Code vorzeitig aus; mehrzeilige Befehle als Skriptdatei im Projekt ablegen.
