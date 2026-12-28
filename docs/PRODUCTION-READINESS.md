# SMO-Social — Production readiness: εμπόδια, λύσεις, αποδοχή

> Σκοπός: handoff για επόμενο agent. Κατάσταση: 2026-12-28, branch `feat/greenfield-architecture`, PR #7 ανοιχτό. **Δεν έγινε merge, δεν έγινε install σε WordPress.** Μην τα κάνεις χωρίς ρητή εντολή.
> Κανόνας τεκμηρίωσης: «επιβεβαιωμένο» = φαίνεται στο repo/CI· «προς έλεγχο» = δεν αποδείχθηκε σε πραγματικό WP/live API.

## Σύνοψη verdict

**Όχι production-ready ακόμη.** Το greenfield pipeline είναι unit-tested και CI-green σε PHP 8.2–8.6, αλλά (α) δεν έχει αποδειχθεί μέσα σε πραγματικό WordPress, (β) το repo περιέχει δεκάδες legacy diagnostic/setup/test scripts και artifacts που δεν πρέπει να μπουν σε distribution zip, (γ) metadata/readme είναι ασυνεπή, (δ) λείπουν uninstall, WP integration/Plugin Check CI και live platform verification.

## Τι είναι ήδη καλό (επιβεβαιωμένο)

- CI: [`.github/workflows/php.yml`](../.github/workflows/php.yml) — matrix PHP 8.2/8.3/8.4/8.5/8.6, `composer validate`, php -l σε όλα τα PHP, PHPUnit, PHPStan level 5 σε `includes/greenfield` + `tests` ([`phpstan.neon.dist`](../phpstan.neon.dist)). Τελευταίο πράσινο run πριν από αυτό το report: 5/5 (βλ. PR #7 Checks).
- Tests: [`phpunit.xml.dist`](../phpunit.xml.dist) με `failOnRisky`/`failOnWarning`, bootstrap με WP stubs ([`tests/bootstrap.php`](../tests/bootstrap.php)) — δηλαδή **όχι** πραγματικό WP.
- Αρχιτεκτονική/parity: [`docs/architecture.md`](architecture.md), [`docs/feature-parity.md`](feature-parity.md) — 5 στάδια pipeline, JSON drivers ([`drivers/`](../drivers)), feature flag `smo_social_greenfield_enabled` default OFF.
- Packaging (νέο, αυτό το run): [`.distignore`](../.distignore) αποκλείει dev/diagnostic/artifact αρχεία από distribution· CI χτίζει και ελέγχει dist zip (βλ. §7).

## P0 — blockers πριν από οποιοδήποτε production install/release

### 1. Καμία απόδειξη σε πραγματικό WordPress
- Τεκμήριο: CI τρέχει μόνο lint/unit με stubs· κανένα job δεν σηκώνει WP+DB, δεν ενεργοποιεί το plugin, δεν τρέχει Plugin Check/WPCS.
- Κίνδυνος: activation fatal, hook/capability/nonce λάθη, admin UI/JS σφάλματα, cron/REST/AJAX regressions περνούν απαρατήρητα.
- Λύση: CI job με `wp-env` ή WP test suite (WP latest + προηγούμενη major, PHP 8.2 + 8.4), activation/deactivation smoke, `wp plugin check`, PHPCS WordPress standard. Acceptance: πράσινο job + screenshot/log activation χωρίς PHP warnings με `WP_DEBUG=true`.

### 2. Legacy scripts στο root = επιφάνεια επίθεσης αν πακεταριστούν
- Τεκμήριο (δείγματα στο root): `activate_plugin.php`, `manual_activate.php`, `direct-database-fix.php`, `setup-database.php`, `production_api_keys_setup.php`, `set_huggingface_key.php`, `api-credentials-setup.php`, `credentials_validation_script.php`, `generated_wp_config_template.php`, `master_production_setup.php`, `run_diagnostics.php`, πολλά `*diagnostic*.php`, `*debug*.php`, `*test*.php`, `fix_*.php`, `.smo-social-config.php`, `SMO-Social.zip`, `SMO_BRANDING_403_T`, δεκάδες `*_REPORT.md/html`.
- Κίνδυνος: direct web access σε setup/diagnostic endpoints, διαρροή config/keys, Plugin Check/WP.org απόρριψη, σύγχυση ποιος κώδικας είναι runtime.
- Λύση (σειρά): (1) `.distignore` + CI zip assertion — **έγινε/γίνεται σε αυτό το run**· (2) audit κάθε root script: αν περιέχει πραγματικά secrets, **rotate τα keys** (το repo είναι public — μην αντιγράφεις τιμές σε reports)· (3) μετακίνηση σε `tools/legacy/` εκτός distribution ή διαγραφή με ξεχωριστό PR· (4) κανένα runtime αρχείο να μην κάνει `require` από αυτά (grep απόδειξη).
- Acceptance: dist zip listing χωρίς κανένα από τα παραπάνω· secret scanning (GitHub secret scanning/gitleaks) καθαρό· απόφαση owner για διαγραφή vs αρχειοθέτηση.

### 3. Metadata ασυνέπεια (ψευδής συμβατότητα)
- Τεκμήριο: [`smo-social.php`](../smo-social.php) + [`readme.txt`](../readme.txt) δηλώνουν `Requires PHP: 7.4`, ενώ [`composer.json`](../composer.json) απαιτεί `php >=8.2` και CI ελέγχει 8.2–8.6. `Tested up to: 6.4` (παλιό), `Requires at least: 5.0` (ατεκμηρίωτο με PHP 8.2), `Contributors: SMO Social Team` (όχι έγκυρο WP.org username).
- Λύση: ευθυγράμμιση PHP σε 8.2 σε header+readme (**γίνεται σε αυτό το run**)· `Tested up to` μόνο αφού δοκιμαστεί σε εκείνη την έκδοση WP· contributors = πραγματικό WP.org username (απόφαση owner, μην εφεύρεις)· CI validation ότι Version = Stable tag = `SMO_SOCIAL_VERSION` και Requires PHP συμφωνεί παντού (**γίνεται σε αυτό το run**).
- Acceptance: CI metadata check πράσινο· καμία δήλωση συμβατότητας χωρίς αντίστοιχο test.

### 4. Feature flag OFF = greenfield δεν είναι το προϊόν ακόμη
- Τεκμήριο: [`docs/feature-parity.md`](feature-parity.md) — flag default OFF, legacy path ενεργό· parity checklist ανοιχτό (admin UI, platform adapters, migration).
- Λύση: parity matrix ανά feature με owner + test· σταδιακό rollout flag σε staging· rollback plan. Acceptance: κάθε legacy feature είτε parity-tested είτε ρητά deprecated στο readme/changelog.

### 5. Live platform/OAuth/AI verification ανύπαρκτη
- Τεκμήριο: drivers είναι JSON ορισμοί ([`drivers/`](../drivers))· κανένα CI/live sandbox evidence για Facebook/Instagram/X/LinkedIn/Pinterest/YouTube/TikTok/Reddit/Telegram/Discord/Mastodon/Bluesky/Threads ούτε AI providers· API versions/policies αλλάζουν συχνά.
- Κίνδυνος: token expiry/refresh, rate limits, media upload, webhook signature, error mapping αδοκίμαστα.
- Λύση: sandbox/test accounts ανά πλατφόρμα (secrets μόνο σε GitHub Environments, ποτέ στο repo), contract tests με recorded fixtures, manual QA script ανά driver. Acceptance: πίνακας driver × (auth, publish, media, delete, error) με ημερομηνία/evidence· ό,τι δεν δοκιμάστηκε δηλώνεται «experimental».

### 6. Ασφάλεια/privacy audit εκκρεμεί
- Προς έλεγχο (δεν αποδείχθηκε ούτε το αντίθετο): capability+nonce σε κάθε AJAX/REST/admin-post handler, sanitization/escaping (WPCS), token storage (encryption at rest; ποτέ plaintext σε options/logs), SSRF σε user-supplied URLs (`wp_remote_*` allowlist), webhook HMAC verification, file upload validation, GDPR: privacy policy text, data export/erase hooks, retention logs με PII/tokens.
- Λύση: PHPCS WordPress + Plugin Check στο CI, χειροκίνητο audit ανά entry point με πίνακα (endpoint → capability → nonce → sanitization), `uninstall.php` (βλ. §8). Acceptance: μηδέν critical/high ευρήματα· tokens ποτέ σε logs (grep + test).

## P1 — απαραίτητα για αξιόπιστο release

### 7. Release packaging/CI σκληρύνση
- Ήταν: κανένα dist zip, κανένας έλεγχος περιεχομένου, floating dev deps (χωρίς `composer.lock`), `setup-php@v2` παλιό, χωρίς `permissions:`/`concurrency:` στο workflow.
- Γίνεται σε αυτό το run: `.distignore`, CI metadata validation, CI `package` job που χτίζει `smo-social.zip` από `.distignore`, assert-άρει required files παρόντα και forbidden απόντα, ανεβάζει artifact· `permissions: contents: read`, `concurrency` cancel-in-progress.
- Εκκρεμεί: απόφαση για `composer.lock` (reproducible CI) ή pinned versions· αναβάθμιση actions με SHA pinning· tag/release workflow μόνο με εντολή owner· checksum/SBOM αν διανεμηθεί εκτός WP.org.

### 8. Uninstall/deactivation καθαριότητα
- Τεκμήριο: δεν υπάρχει `uninstall.php` στο tree· άγνωστο inventory από options/transients/cron hooks/custom tables/user meta.
- Λύση: inventory grep (`get_option/update_option`, `wp_schedule_event`, `dbDelta`, transients) → `uninstall.php` με `WP_UNINSTALL_PLUGIN` guard, multisite-aware, διαγραφή μόνο δικών του δεδομένων, επιλογή «keep data» αν το προϊόν το υπόσχεται. Acceptance: install→activate→uninstall σε wp-env αφήνει μηδέν `smo_social_*` υπολείμματα (εκτός ρητής επιλογής).

### 9. Queue/cron/αξιοπιστία δημοσίευσης
- Προς έλεγχο: WP-Cron μόνο ή Action Scheduler; idempotency keys ώστε retry να μην διπλο-ποστάρει· backoff/rate-limit ανά πλατφόρμα· dead-letter + admin ορατότητα σφαλμάτων· timezone/DST scheduling tests.
- Acceptance: test διπλής εκτέλεσης job = ένα post· simulated 429/500 = retry με backoff, όχι απώλεια/διπλό.

### 10. i18n/a11y/admin UX
- Τεκμήριο: δεν φαίνεται `languages/` ούτε `.pot` στο tree· text domain `smo-social` δηλωμένο χωρίς αποδεδειγμένες μεταφράσεις.
- Λύση: `wp i18n make-pot`, φόρτωση text domain, έλεγχος hardcoded strings· keyboard/focus/contrast audit admin· responsive QA ήδη μερικώς τεκμηριωμένο στα root reports (να μεταφερθούν σε `docs/`).

## P2 — ποιότητα/συντήρηση

- PHPStan μόνο level 5 και μόνο greenfield+tests· legacy `includes/` εκτός static analysis — ανέβασε κάλυψη σταδιακά με baseline, όχι big-bang.
- Κανένα coverage gate· πρόσθεσε coverage report (όχι αυθαίρετο threshold) για να φαίνεται τι δεν ελέγχεται.
- Διπλή πηγή αλήθειας drivers (JSON vs legacy hardcoded adapters) — μία πηγή, codegen ή runtime loader με schema validation στο CI (JSON schema για `drivers/*.json`).
- Docs διασκορπισμένα σε root `*_REPORT.md` — μεταφορά σε `docs/`, index, ημερομηνίες· τα παλιά reports να σημειώνονται superseded.
- Branch protection/CODEOWNERS/review requirement: άγνωστο από το PR· ρύθμιση owner στο GitHub Settings (δεν αλλάζει από agent χωρίς εντολή).

## Αποφάσεις που χρειάζονται owner (μην εφεύρεις)

1. WP.org username για `Contributors` και αν στόχος είναι WP.org ή private distribution.
2. Διαγραφή ή αρχειοθέτηση legacy root scripts· rotation τυχόν πραγματικών keys που υπήρξαν σε public repo.
3. Ελάχιστες εκδόσεις WP/PHP που πραγματικά υποστηρίζονται (προτείνεται PHP ≥8.2· WP μόνο ό,τι δοκιμαστεί).
4. Sandbox accounts/keys ανά πλατφόρμα για live verification.
5. Πολιτική uninstall: πλήρης διαγραφή δεδομένων ή keep-data επιλογή.
6. Πότε επιτρέπεται merge του PR #7 και install σε staging/production.

## Προτεινόμενη σειρά επόμενων βημάτων

1. CI packaging+metadata (αυτό το run) → πράσινο σε όλα τα jobs.
2. Secret audit/rotation + legacy scripts εκτός repo/distribution.
3. wp-env integration job + Plugin Check + PHPCS.
4. Metadata/readme τελική ευθυγράμμιση μετά από WP test· `uninstall.php`.
5. Driver contract tests + sandbox QA πίνακας.
6. Parity κλείσιμο, flag rollout σε staging, μόνο τότε merge/install με εντολή owner.
