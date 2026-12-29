<?php
// Loaded only by the disposable CI installation. Temporary tables shadow site data.
use SMO_Social\Core\QueryStore;
use SMO_Social\Content\ContentIdeasManager;
use SMO_Social\Collaboration\InternalNotesManager;

$store = QueryStore::on($wpdb);
try {
    $store->bind('SELECT * FROM {{id}}', ['not a table']);
    throw new RuntimeException('Invalid identifier accepted');
} catch (InvalidArgumentException $expected) {
}
$sample = "O'Reilly 50% «Δοκιμή»";
smo_verify($store->scalarBound('SELECT %s', [], $sample) === $sample, 'Text binding');
foreach (['content_ideas', 'internal_notes'] as $suffix) {
    $table = $wpdb->prefix . 'smo_' . $suffix;
    $store->executeBound('CREATE TEMPORARY TABLE {{id}} (
        user_id BIGINT, created_at DATETIME, status VARCHAR(16), priority VARCHAR(16),
        content_type VARCHAR(16), note_type VARCHAR(16)
    )', [$table]);
    foreach ([11, 12, 12] as $author) {
        smo_verify($store->insert($table, [
            'user_id' => $author, 'created_at' => gmdate('Y-m-d H:i:s'), 'status' => 'new',
            'priority' => 'normal', 'content_type' => 'text', 'note_type' => 'general',
        ]) === 1, 'Insert statistics fixture');
    }
}
$ideas = new ContentIdeasManager();
$notes = new InternalNotesManager();
foreach ([11 => 1, 12 => 2] as $author => $count) {
    $stats = $ideas->get_idea_statistics($author);
    smo_verify($stats['total_ideas'] === $count && $stats['recent_ideas'] === $count, 'Idea ownership');
    foreach (['status', 'priority', 'type'] as $group) {
        smo_verify((int) $stats[$group . '_breakdown'][0]['count'] === $count, 'Filtered ' . $group);
    }
    $stats = $notes->get_note_statistics($author);
    smo_verify($stats['total_notes'] === $count && $stats['recent_notes'] === $count &&
        (int) $stats['notes_by_type'][0]['count'] === $count, 'Note ownership');
}
smo_verify($ideas->get_idea_statistics()['recent_ideas'] === 3, 'Unfiltered ideas');
foreach (['content_ideas', 'internal_notes'] as $suffix) {
    $store->executeBound('DROP TEMPORARY TABLE {{id}}', [$wpdb->prefix . 'smo_' . $suffix]);
}
echo "SQL binding and per-user statistics OK\n";
