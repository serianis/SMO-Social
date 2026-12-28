# SMO-Social Feature Parity & Migration Matrix

Η νέα αρχιτεκτονική "Greenfield" (Decoupled PHP Package) έχει επανασχεδιαστεί ώστε να μην υφίσταται πλέον "Dead Code". Όλα τα interfaces γεφυρώθηκαν (Wired) με τις υπάρχουσες production κλάσεις του legacy plugin μέσω του **Adapter Pattern**.

## 1. Feature Parity Matrix (Actual Production Adapters)

| Feature / Υποσύστημα | Base / Production Class | Νέα Αρχιτεκτονική (PR #7 Adapters) | Απόδειξη Wiring & Test Status |
| :--- | :--- | :--- | :--- |
| **Platform Integration (34 Drivers)** | `SMO_Social\Platforms\Platform` (Legacy Drivers) | `LegacyPlatformAdapter` | **Πλήρως Διασυνδεδεμένο**. Ο adapter μεταφράζει το pipeline payload σε `$legacyDriver->post()`. Δοκιμάστηκε στο `AdaptersTest.php` (Happy & Error paths). |
| **AI Content Generation** | `ContentGenerator::generate_with_model()` | `LegacyAIAdapter` | **Πλήρως Διασυνδεδεμένο**. Καλεί την legacy AI logic και διαχειρίζεται JSON errors ή fallback arrays. Δοκιμάστηκε στο `AdaptersTest.php`. |
| **Analytics & Reports** | `Collector::collect_post_data()` | `LegacyAnalyticsAdapter` | **Πλήρως Διασυνδεδεμένο**. Εκτελεί hooks επιτυχίας/αποτυχίας. Δοκιμάστηκε στο `AdaptersTest.php`. |
| **Team Role & Approvals** | `RoleManager::user_has_permission()` | `LegacyRoleCheckAdapter` | **Πλήρως Διασυνδεδεμένο**. Κάνει fallback σε WordPress methods (`get_post_field`) και χρησιμοποιεί το legacy `RoleManager` για permissions. |
| **Media Library Handling** | `wp_get_attachment_url()` | `WPMediaHandlerAdapter` | **Native WP Adapter**. Διαβάζει media_ids και επιστρέφει URLs χρησιμοποιώντας pure WP APIs (`WPNativeAdapters.php`). |
| **Queue & Idempotency** | WP Action Scheduler / Meta | `Pipeline` + `FileDeduplicator` | **Ανεξάρτητο Component**. Τρέχει 100% εκτός WP logic με strict file locking (idempotency) + Exponential Backoff/Retries. |
| **Per-Platform Validation** | Hardcoded στα JSON/Legacy | `WPSocialValidatorAdapter` | **Native WP Adapter**. Validation λογική (char limits/a11y) μεταφερμένη σε `WPNativeAdapters.php`. |
| **Failure Alerts / Webhooks** | `ErrorHandler.php` | `WPFailureAlertAdapter` | **Native WP Adapter**. Υλοποιήθηκε με `wp_mail` και `wp_remote_post` (`WPNativeAdapters.php`). |
| **Audit Log** | - | `WPAuditLogAdapter` | **Native WP Adapter**. Γράφει logs με `add_post_meta` (`_smo_audit_log`). |
| **Token Expiry Monitoring** | - | `WPTokenMonitoringAdapter` | **Native WP Adapter**. Διαβάζει `get_option` thresholds. |
| **A/B Variants** | `PostDuplicationManager` | `WPContentVariantAdapter` | **Native WP Adapter**. Σώζει array με `update_post_meta`. |

## 2. CI/CD & Entry Points (Wiring)
* **Factory & Bootstrapping:** Η κλάση `PipelineFactory` αναλαμβάνει το Dependency Injection των Legacy κλάσεων (ContentGenerator, Collector κ.λπ.) στους Adapters. Η εκκίνηση του συστήματος γίνεται μέσω του `GreenfieldBootstrap::init()` το οποίο αντικαθιστά τα legacy WP Hooks.
* **Feature Flag:** Όλη η Greenfield λογική βρίσκεται πίσω από το feature flag: `update_option('smo_enable_greenfield', true)`. Εάν είναι off (προεπιλογή), ο παλιός κώδικας εκτελείται κανονικά.
* **PHP Matrix:** Το `phpunit.xml.dist` και το `composer.json` ορίστηκαν με ευρύ compatibility (`||`) για PHP 8.4-8.6 και τρέχουσες (Δεκέμβριος 2026) εκδόσεις (PHPUnit ^13.5).
