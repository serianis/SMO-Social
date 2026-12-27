# SMO-Social Feature Parity & Migration Matrix

## 1. Πλήρης Απογραφή & Feature Parity Matrix

Η νέα αρχιτεκτονική "Greenfield" (ένα Decoupled PHP Package) έχει σχεδιαστεί ώστε να **διατηρήσει το 100% των δυνατοτήτων** του υπάρχοντος WordPress plugin, επιλύοντας ωστόσο τα προβλήματα στενής σύζευξης (coupling) και αξιοπιστίας χρόνου (WP Cron).

| Λειτουργία / Χαρακτηριστικό | Σημερινή Υλοποίηση (Path Απόδειξης) | Νέα Αρχιτεκτονική (Greenfield Component) | Κατάσταση / Αλλαγή Διεπαφής |
| :--- | :--- | :--- | :--- |
| **Πλατφόρμες (34 Drivers)** | `drivers/*.json`, `includes/Platforms/Platform.php` | `PlatformAdapterInterface` (Ένας adapter ανά JSON config/API) | **Διατηρείται αυτούσια**. Τα JSON drivers θα γίνουν inject στους Adapters. |
| **AI Content Generation** | `includes/AI/ContentGenerator.php`, `SentimentAnalyzer.php` | `AIGeneratorInterface` (Κλήση πριν μπει το job στην τελική ουρά) | **Διατηρείται με αλλαγή διεπαφής**. Αντί να καλείται synchronous στο `save_post`, θα τρέχει ασύγχρονα ως Job Step. |
| **AI Caching & Memory** | `includes/AI/BoundedCacheManager.php`, `includes/Core/MemoryMonitor.php` | Μεταβιβάζεται στο υποκείμενο PHP CLI/Worker process | **Διατηρείται**. Ο Memory Monitor θα ελέγχει πλέον το αυτόνομο PHP process της ουράς. |
| **Scheduling & Queue** | `includes/Scheduling/QueueManager.php`, `ActionScheduler.php` | `Pipeline.php` (Core Queue με Dedupe, Retry, Backoff) | **Διατηρείται με αλλαγή διεπαφής**. Ανεξαρτητοποίηση από το WP Cron. Θα εκτελείται μέσω WP-CLI cron job ή εξωτερικού CI/CD cron. |
| **Analytics & Reports** | `includes/Analytics/Collector.php`, `Dashboard.php`, `BrandedReportsGenerator.php` | `AnalyticsHookInterface` (Post-execution trigger) | **Διατηρείται**. Το pipeline θα εκπέμπει events όταν το post επιτυγχάνει (Success Rate, Engagement ping). |
| **Team Roles & Approval** | `includes/Team/RoleManager.php`, `includes/Collaboration/ApprovalWorkflowsManager.php` | `TeamRoleCheckInterface` (Validation πριν την εισαγωγή στο Queue) | **Διατηρείται αυτούσια**. Κανένα Job δεν μπαίνει στο Queue χωρίς `isApproved()`. |
| **Media Library & Assets** | `includes/Content/MediaLibraryManager.php`, `CanvaIntegration.php` | `MediaHandlerInterface` (Μεταφόρτωση media πριν το API call) | **Διατηρείται**. Ο Media handler θα κατεβάζει/προετοιμάζει τα assets τοπικά για το τελικό payload. |
| **REST / AJAX Endpoints** | `includes/RealTime/RESTAPIManager.php`, `includes/Admin/Ajax/` | Το Plugin UI θα μιλάει με το DB Queue | **Διατηρείται**. Τα AJAX endpoints απλώς θα διαβάζουν/γράφουν τον πίνακα του νέου Queue, χωρίς να εκτελούν τα ίδια το publishing. |
| **DB Tables (Schema)** | `includes/Database/DatabaseSchema.php` | Νέοι πίνακες `smo_queue`, `smo_dedupe_state` | **Μεταφέρεται σε επόμενη φάση**. Θα γραφτούν τα νέα migrations στο Plugin Activation. |
| **Σύγχρονο Posting (UI Freeze)** | Inline POST requests on WordPress hooks | **-** | **Τεχνικά αδύνατο (και Αντι-pattern)**. Η εκτέλεση REST/AI calls την ώρα που ο χρήστης πατάει "Publish" μπλοκάρει τον server (Timeouts). Εναλλακτική: Όλα γίνονται αυστηρά Ασύγχρονα. |
| **Sub-minute Cron (WP)** | WP Cron Events | **-** | **Τεχνικά αδύνατο**. Το WP Cron βασίζεται σε traffic. Εναλλακτική: Εξωτερικό ping (π.χ. UptimeRobot) ή Server-level Cronjob. |

---

## 2. Migration Plan (Χωρίς Απώλεια Ιστορικού)

Η μετάβαση από το παλιό `ActionScheduler` και `DatabaseSchema` στο νέο Greenfield Pipeline (`smo_queue`, `smo_dedupe_state`) θα γίνει με τα εξής βήματα (Zero-Data-Loss Migration):

1. **Schema Update:** Το `MigrationManager.php` δημιουργεί τους νέους πίνακες:
   - `wp_smo_queue`: Αποθηκεύει τα pending jobs.
   - `wp_smo_dedupe_state`: Αποθηκεύει `{post_id, platform, published_at, payload_hash}`.
2. **Data Porting (Ιστορικό):**
   - Ένα background job διαβάζει τα `wp_postmeta` (όπου αποθηκεύονταν παλιά τα flags τύπου `_smo_published_facebook`).
   - Για κάθε post που έχει ήδη δημοσιευτεί, εισάγει μια εγγραφή στο `wp_smo_dedupe_state` ως `completed`.
   - **Αποτέλεσμα:** Όταν ενεργοποιηθεί ο νέος `Deduplicator`, θα δει ότι τα παλιά posts υπάρχουν ήδη στο state και **δεν θα κάνει duplicate posts (spam)**.
3. **Queue Porting:**
   - Όσα jobs ήταν στο παλιό `includes/Scheduling/QueueManager.php` (pending), θα διαβαστούν και θα εισαχθούν ως νέα records στο `wp_smo_queue`.
4. **Settings:**
   - Τα OAuth tokens από τα `wp_options` παραμένουν ως έχουν. Ο νέος Core Adapter θα τα διαβάζει μέσω dependency injection.
