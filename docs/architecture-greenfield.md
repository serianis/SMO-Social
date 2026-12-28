# SMO-Social Greenfield Architecture

## 1. Ανάλυση Τρέχουσας Κατάστασης
Το τρέχον αποθετήριο `SMO-Social` είναι ένα εξαιρετικά ογκώδες WordPress plugin. Διαθέτει συστήματα AI (Sentiment Analysis, SEO Optimizers), 30+ Social Media Drivers (από Facebook έως Mastodon), πολύπλοκα συστήματα Cache/Memory monitoring και Scheduling. 

**Αρχιτεκτονικά Προβλήματα της υπάρχουσας υλοποίησης:**
- **Σύζευξη (Coupling):** Η λογική δημοσίευσης είναι στενά συνδεδεμένη με τα WordPress hooks και την DB.
- **Αξιοπιστία Ουράς:** Βασίζεται στο WP Cron, το οποίο είναι αναξιόπιστο σε sites με χαμηλή επισκεψιμότητα (εκτός αν ρυθμιστεί server-level cron).
- **Διαχείριση Μνήμης:** Η ύπαρξη custom `MemoryMonitor` και `ResourceCleanupManager` υποδηλώνει ότι οι μαζικές δημοσιεύσεις προκαλούν memory leaks στη PHP.
- **Ασφάλεια Tokens:** Τα API keys/OAuth tokens (π.χ. Facebook, LinkedIn) πιθανότατα αποθηκεύονται σε plaintext ή απλό serialized format στα `wp_options`.

## 2. Αξιολόγηση: WordPress Plugin έναντι Windows App

| Κριτήριο | WordPress Plugin (Decoupled Greenfield) | Windows App (Desktop Client) |
| :--- | :--- | :--- |
| **Κόστος & Διανομή** | Χαμηλό. Οι χρήστες το εγκαθιστούν μέσω WP admin. | Υψηλό. Απαιτεί installers (MSI), code signing certs, και OS specific debugging (Windows 10/11). |
| **Uptime / Αυτοματισμός** | Ο server (VPS/Hosting) τρέχει 24/7. | Εξαρτάται από το αν ο υπολογιστής του χρήστη είναι ανοιχτός και συνδεδεμένος. |
| **Ασφάλεια Δεδομένων** | Tokens στο server. Χρειάζεται κρυπτογράφηση (AES-256) στη βάση. | Tokens τοπικά (καλό), αλλά αν χαλάσει ο δίσκος χάνονται τα credentials. |
| **Ενοποίηση (UX)** | Ο χρήστης γράφει το άρθρο και βλέπει τα social metrics στο ίδιο μέρος. | Ο χρήστης γράφει στο WP, ανοίγει άλλο app για το social posting (fragmented UX). |

**Επιλεγμένη Κατεύθυνση:** **WordPress Plugin (Refactored / Greenfield)**. 
Η δημιουργία Windows App θα καταστρέψει το User Experience και θα αυξήσει το κόστος υποστήριξης (support tickets για Windows issues). Ωστόσο, ο πυρήνας του plugin θα ξαναγραφτεί ως ένα εντελώς ανεξάρτητο, framework-agnostic PHP package (`includes/greenfield/`), το οποίο θα μπορούσε ιδανικά να τρέξει και από CLI, λύνοντας τα προβλήματα memory & cron.

## 3. Νέα Αρχιτεκτονική (Greenfield Pipeline)

### Βασικά Υποσυστήματα (Components)
1. **Deduplicator (Idempotency Manager):** 
   - Εξασφαλίζει ότι ένα Post ID δεν θα δημοσιευτεί 2 φορές στην ίδια πλατφόρμα.
   - Χρησιμοποιεί αυστηρά constraints, ανεξάρτητα από τα WP postmeta.
2. **Queue Pipeline:**
   - Λαμβάνει Jobs. Κάθε Job περιέχει `post_id`, `platform_name`, και `payload`.
   - Διαθέτει μηχανισμό **Dry-Run**. Αν ενεργοποιηθεί, η ουρά κάνει log τις ενέργειες χωρίς δίκτυο.
3. **Retry / Exponential Backoff:**
   - Αν ένα API επιστρέψει HTTP 429 (Too Many Requests) ή 5xx, το job μαρκάρεται για retry. 
   - Ο χρόνος αναμονής διπλασιάζεται (2s, 4s, 8s...) μέχρι το `max_retries`.
4. **Platform Adapters (Interfaces):**
   - Αυστηρό Interface (`post(payload)`). Τα mocks χρησιμοποιούνται στα tests.
5. **Secret & Rate Limit Management:**
   - Τα Rate Limits διαχειρίζονται ανά Adapter.
   - Τα secrets θα πρέπει να κρυπτογραφούνται πριν την αποθήκευση.

### Στρατηγική Migration χωρίς απώλεια ιστορικού
Για να μην σπαμάρει το σύστημα παλιά posts κατά την ενεργοποίηση της νέας αρχιτεκτονικής:
- Ένα script (`MigrationWorker`) θα κάνει query τα παλιά WordPress postmeta (π.χ. `_smo_published_facebook`).
- Θα γεμίσει τον νέο πίνακα του `Deduplicator` με status `completed`.
- Έτσι το νέο σύστημα θα νομίζει (σωστά) ότι αυτά έχουν ήδη δημοσιευτεί.
