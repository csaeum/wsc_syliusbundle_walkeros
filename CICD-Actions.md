# CI/CD – WSC Sylius WalkerOS Bundle

Zwei Stufen, wie in den globalen Git-Regeln festgelegt. Aufbau und Regeln sind dieselben wie im
Schwester-Bundle `Sulu-Bundles/wsc_sulubundle_walkeros` (dort `CICD-Actions.md` ist maßgeblich für alle
Begründungen).

| Stufe | Wo | Datei | Wann |
|---|---|---|---|
| 1 | Forgejo (self-hosted Runner) | `.forgejo/workflows/ci.yml` | jeder Push (alle Branches) und Tags `v*` |
| 2 | GitHub (Push-Mirror) | `.github/workflows/release.yml` | nur Tags `v*` |

Stufe 1: Job `php` (composer audit, php-cs-fixer mit AGPL-Header, PHPStan Level 8, PHPUnit), Job `sicherheit`
(Gitleaks, Trivy, Semgrep, mit Prüfsummen und Runner-Cache), Job `build-release` (nur Tags, Paket per `git archive`).

Unterschiede zum Sulu-Bundle:

- Die Abhängigkeit ist `sylius/sylius ^2.0` (PHPStan braucht das Framework, `composer update` löst es auf). Dafür installiert der Job `php` zusätzlich die Erweiterungen `exif`, `gd` und `intl` (`php:8.4-cli` hat sie nicht).
- Das Release-Paket enthält `composer.json`, `src/`, `LICENSE` und `README.md`, sonst nichts (`.gitattributes`).
- Versionsformat `vYYYY-MM-X`, kein `version`-Feld in der `composer.json`.
- Vor dem Push lokal 1:1 nachstellen (siehe `docs/setup.md`).

> **Stand (2026-12-05):** Die Pipeline lief am 14. und 15. November 2026: 28 von 29 Läufen grün (Run 1 scheiterte an
> fehlenden PHP-Erweiterungen, behoben in Run 2). Seit PR #23 trugen alle Commits `[skip ci]`. Der Stand danach
> (PR #25 bis #31) ist geprüft: Lauf auf `feature/ci-lauf` und Lauf auf `main` grün (200 Tests, PHPStan Level 8,
> Gitleaks, Semgrep, `composer audit`).
>
> **Gegenprobe bestanden** (Wegwerf-Branch, danach gelöscht): Ein Stilfehler macht PHP-CS-Fixer rot, ein Aufruf
> einer nicht vorhandenen Methode macht PHPStan rot (Job `php`). Ein Token im Format `ghp_` plus 36 zufälligen
> Zeichen macht Gitleaks rot (`github-pat`, Job `sicherheit`, im Log geschwärzt). Der Job `build-release` (nur
> auf Tags) ist noch nicht gelaufen.

**Stolperfallen bei der Gegenprobe**

- **Der Marker `[skip ci]` im Text einer Commit-Nachricht** reicht, damit Forgejo den Lauf überspringt, auch wenn er
  nur erklärt wird. Das Wort „skip“ allein stört nicht.
- **Ein zweiter Push auf denselben Branch bricht den laufenden Lauf ab.** Die Jobs laufen nacheinander (`php`,
  dann `sicherheit`), ein Lauf braucht rund zwei bis drei Minuten.
- **Der Test-Token muss ein echtes Muster treffen.** `ghp_` mit einer Zahlenfolge oder weniger als 36 Zeichen wird
  nicht erkannt (zu wenig Entropie). Ein zufälliger Wert (`ghp_` plus 36 Zeichen aus `A-Za-z0-9`) wird erkannt.
  Vorher lokal prüfen: `gitleaks dir <Verzeichnis>`.
- **Der lokale Commit-Hook blockiert den Test-Token.** Er wird deshalb in der Weboberfläche von Forgejo angelegt,
  die der Hook nicht prüft.
- **Trivy scannt hier nichts** („Not scanned“): Das Bundle hat keine `composer.lock`. Die Abhängigkeiten deckt
  `composer audit` ab.

## Ausnahmen beim Audit

`composer audit` meldet drei als „abandoned“ markierte Pakete, die `sylius/sylius` selbst mitbringt
(`behat/transliterator`, `doctrine/common`, `php-http/message-factory`). Sie sind in der `composer.json`
unter `config.audit.ignore-abandoned` **einzeln mit Begründung** ausgenommen, der Audit selbst bleibt an.
Schwachstellen-Meldungen sind davon nicht betroffen. Beim Wechsel der Sylius-Version prüfen, ob die Ausnahmen noch nötig sind.
