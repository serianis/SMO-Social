<?php
namespace SMO_Social\Scheduling;

class QueueManager {
    private $table_name;

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'smo_queue';
    }

    /**
     * Get pending items from the queue
     */
    public function get_pending_items($limit = 10) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
            "SELECT * FROM {{id}} 
             WHERE status IN ('pending','retry') 
             AND scheduled_for <= %s
             ORDER BY priority DESC, created_at ASC 
             LIMIT %d", [$this->table_name],
            current_time('mysql'),
            $limit
        );
    }

    /**
     * Add item to queue
     */
    public function add_to_queue($scheduled_post_id, $platform_slug, $priority = 'normal', $scheduled_for = null) {
        global $wpdb;
        
        if ($scheduled_for === null) {
            $scheduled_for = current_time('mysql');
        }
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->insert(
            $this->table_name,
            array(
                'scheduled_post_id' => $scheduled_post_id,
                'platform_slug' => $platform_slug,
                'priority' => $priority,
                'scheduled_for' => $scheduled_for,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => 3,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s')
        );
    }

    /**
     * Update queue item status
     */
    public function update_status($queue_id, $status, $error_message = null, $processed_at = null) {
        global $wpdb;
        
        if ($status === 'processing') {
            return \SMO_Social\Core\QueryStore::on($wpdb)->executeBound(
                "UPDATE {{id}} SET status = 'processing' WHERE id = %d AND status IN ('pending','retry') AND scheduled_for <= %s", [$this->table_name],
                $queue_id, current_time('mysql')
            );
        }
        $data = array('status' => $status);
        $format = array('%s');
        
        if ($error_message !== null) {
            $data['error_message'] = $error_message;
            $format[] = '%s';
        }
        
        if ($processed_at !== null) {
            $data[$status === 'retry' ? 'scheduled_for' : 'processed_at'] = $processed_at;
            $format[] = '%s';
        }
        
        $data['updated_at'] = current_time('mysql');
        $format[] = '%s';
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->update(
            $this->table_name,
            $data,
            array('id' => $queue_id),
            $format,
            array('%d')
        );
    }

    /**
     * Increment attempts for a queue item
     */
    public function increment_attempts($queue_id) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->executeBound(
            "UPDATE {{id}} 
             SET attempts = attempts + 1 
             WHERE id = %d", [$this->table_name],
            $queue_id
        );
    }

    /**
     * Get queue statistics
     */
    public function get_queue_stats() {
        global $wpdb;
        
        $stats = \SMO_Social\Core\QueryStore::on($wpdb)->rows(
            \SMO_Social\Core\QueryStore::on($wpdb)->bind("SELECT status, COUNT(*) as count 
             FROM {{id}} 
             GROUP BY status", [$this->table_name]),
            ARRAY_A
        );
        
        if (!is_array($stats)) {
            $stats = [];
        }
        
        $result = array();
        foreach ($stats as $stat) {
            if (isset($stat['status']) && isset($stat['count'])) {
                $result[$stat['status']] = (int) $stat['count'];
            }
        }
        
        return array(
            'pending' => $result['pending'] ?? 0,
            'processing' => $result['processing'] ?? 0,
            'completed' => $result['completed'] ?? 0,
            'failed' => $result['failed'] ?? 0,
            'retry' => $result['retry'] ?? 0
        );
    }

    /**
     * Get queue items by status
     */
    public function get_items_by_status($status, $limit = 50, $offset = 0) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
            "SELECT q.*, sp.title, sp.content, sp.scheduled_time as post_scheduled_time
             FROM {{id}} q
             LEFT JOIN {{id}} sp ON q.scheduled_post_id = sp.id
             WHERE q.status = %s
             ORDER BY q.priority DESC, q.scheduled_for ASC
             LIMIT %d OFFSET %d", [$this->table_name, $wpdb->prefix . 'smo_scheduled_posts'],
            $status,
            $limit,
            $offset
        );
    }

    /**
     * Get failed items for retry
     */
    public function get_failed_items_for_retry() {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound("SELECT q.*, sp.title, sp.content
             FROM {{id}} q
             LEFT JOIN {{id}} sp ON q.scheduled_post_id = sp.id
             WHERE q.status = 'retry' 
             AND q.scheduled_for <= NOW()
             ORDER BY q.priority DESC, q.scheduled_for ASC", [$this->table_name, $wpdb->prefix . 'smo_scheduled_posts']);
    }

    /**
     * Clear completed items older than specified days
     */
    public function cleanup_completed_items($days = 7) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->executeBound(
            "DELETE FROM {{id}} 
             WHERE status IN ('completed', 'failed') 
             AND processed_at < DATE_SUB(NOW(), INTERVAL %d DAY)", [$this->table_name],
            $days
        );
    }

    /**
     * Get queue processing time statistics
     */
    public function get_processing_stats($days = 30) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
            "SELECT 
                DATE(created_at) as date,
                COUNT(*) as total_items,
                AVG(TIMESTAMPDIFF(SECOND, created_at, processed_at)) as avg_processing_time
             FROM {{id}} 
             WHERE status = 'completed' 
             AND created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             GROUP BY DATE(created_at)
             ORDER BY date DESC", [$this->table_name],
            $days
        );
    }

    /**
     * Get platform queue statistics
     */
    public function get_platform_stats($days = 30) {
        global $wpdb;
        
        $results = \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
            "SELECT 
                platform_slug,
                status,
                COUNT(*) as count
             FROM {{id}}
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             GROUP BY platform_slug, status
             ORDER BY platform_slug, status", [$this->table_name],
            $days
        );

        return is_array($results) ? $results : array();
    }

    /**
     * Reschedule failed items
     */
    public function reschedule_failed_items($new_scheduled_for) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->executeBound(
            "UPDATE {{id}} 
             SET status = 'pending', 
                 scheduled_for = %s,
                 attempts = 0,
                 error_message = NULL
             WHERE status = 'failed'", [$this->table_name],
            $new_scheduled_for
        );
    }

    /**
     * Cancel queue items for a scheduled post
     */
    public function cancel_post_queue_items($scheduled_post_id) {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->update(
            $this->table_name,
            array('status' => 'cancelled'),
            array('scheduled_post_id' => $scheduled_post_id),
            array('%s'),
            array('%d')
        );
    }

    /**
     * Get next item in queue (for single processing)
     */
    public function get_next_item() {
        global $wpdb;
        
        return \SMO_Social\Core\QueryStore::on($wpdb)->rowBound("SELECT * FROM {{id}} 
             WHERE status = 'pending' 
             AND scheduled_for <= NOW()
             ORDER BY priority DESC, created_at ASC 
             LIMIT 1", [$this->table_name]);
    }

    /**
     * Mark queue item as processing (with locking to prevent double processing)
     */
    public function lock_and_process($queue_id, $lock_timeout = 300) {
        global $wpdb;
        
        // Try to lock the item for processing
        $updated = \SMO_Social\Core\QueryStore::on($wpdb)->executeBound(
            "UPDATE {{id}} 
             SET status = 'processing',
                 processed_at = %s
             WHERE id = %d 
             AND status = 'pending' 
             AND (processed_at IS NULL OR processed_at < DATE_SUB(NOW(), INTERVAL %d SECOND))", [$this->table_name],
            current_time('mysql'),
            $queue_id,
            $lock_timeout
        );
        
        return $updated > 0;
    }

    /**
     * Get queue health metrics
     */
    public function get_health_metrics() {
        global $wpdb;
        
        $metrics = array();
        
        // Total items in queue
        $metrics['total_items'] = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status IN ('pending', 'processing')", [$this->table_name]);
        
        // Oldest pending item
        $metrics['oldest_pending'] = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT MIN(TIMESTAMPDIFF(MINUTE, created_at, NOW())) 
             FROM {{id}} 
             WHERE status = 'pending'", [$this->table_name]);
        
        // Failed items count
        $metrics['failed_items'] = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'failed'", [$this->table_name]);
        
        // Average processing time (last 24 hours)
        $metrics['avg_processing_time'] = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT AVG(TIMESTAMPDIFF(SECOND, created_at, processed_at)) 
             FROM {{id}} 
             WHERE status = 'completed' 
             AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)", [$this->table_name]);
        
        return $metrics;
    }
}