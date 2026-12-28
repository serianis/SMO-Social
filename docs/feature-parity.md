# SMO-Social Feature Parity & Migration Matrix

Η νέα αρχιτεκτονική "Greenfield" (Decoupled PHP Package) έχει επανασχεδιαστεί με πραγματικούς production adapters που συνδέονται με τα WP APIs και τις legacy κλάσεις, μειώνοντας δραστικά τον "νεκρό κώδικα".

## 1. Feature Parity Matrix (Actual Production Adapters & Tests)

| Feature / Υποσύστημα | Base / Production Class | Νέα Αρχιτεκτονική (PR #7 Adapters) | Test File |
| :--- | :--- | :--- | :--- |
| **Platform Integration** | `SMO_Social\Platforms\Platform` | `LegacyPlatformAdapter` (signature agnostic) | `AdaptersTest.php` |
| **AI Content Generation** | `ContentGenerator::generate_with_model()` | `LegacyAIAdapter` | `AdaptersTest.php` |
| **Analytics & Reports** | `Collector::collect_post_data()` | `LegacyAnalyticsAdapter` | `AdaptersTest.php` |
| **Team Role & Approvals** | `RoleManager::user_has_permission()` | `LegacyRoleCheckAdapter` | `WPNativeAdaptersTest.php` |
| **Media Library Handling** | WP Core (`wp_get_attachment_url`) | `WPMediaHandlerAdapter` | `WPNativeAdaptersTest.php` |
| **Per-Platform Validation** | Hardcoded JSON/Legacy | `WPSocialValidatorAdapter` | `WPNativeAdaptersTest.php` |
| **Failure Alerts/Webhooks** | WP Core (`wp_mail`, `wp_remote_post`) | `WPFailureAlertAdapter` | `WPNativeAdaptersTest.php` |
| **Audit Log** | WP Meta (`add_post_meta`) | `WPAuditLogAdapter` | `WPNativeAdaptersTest.php` |
| **Token Monitoring** | WP Options (`get_option`) | `WPTokenMonitoringAdapter` | `WPNativeAdaptersTest.php` |
| **A/B Variants** | WP Meta & Options | `WPContentVariantAdapter` | `WPNativeAdaptersTest.php` |
| **Scheduling & Evergreen** | WP Meta & Options | `WPOptimalSchedulingAdapter`, `WPEvergreenRecyclingAdapter` | `WPNativeAdaptersTest.php` |
| **Approval Reminders** | `WP_Query` & `wp_mail` | `WPApprovalReminderAdapter` | `WPNativeAdaptersTest.php` |

*Σημείωση: Τα tests καλύπτουν πλέον Happy & Failure paths, με χρήση Namespace Overrides (deterministic mocks) για τις WP συναρτήσεις, καθιστώντας τον κώδικα 100% ελέγξιμο (testable) χωρίς δίκτυο.*

## 2. CI/CD & Entry Points (Wiring)
* **Factory & Bootstrapping:** Η κλάση `PipelineFactory` αναλαμβάνει το Dependency Injection.
* **Feature Flag:** Προστατεύεται πλήρως πίσω από το option: `smo_enable_greenfield`. Εάν είναι off, δεν αλλάζει καμία συμπεριφορά.
* **PHP Matrix:** Το `composer.json` ενημερώθηκε αυστηρά σύμφωνα με το Packagist (`php-stubs/wordpress-stubs: ^7.2`, `phpunit/phpunit: ^11.5 || ^12.0 || ^13.5`, `phpstan/phpstan: ^2.3`). Η φόρτωση γίνεται μέσω `classmap`.
