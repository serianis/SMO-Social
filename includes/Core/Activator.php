<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
    exit;
}

class Activator {
    public static function activate() {
        global $wpdb;
        // Include required schema classes
        require_once dirname(__FILE__) . '/../Database/DatabaseSchema.php';
        require_once dirname(__FILE__) . '/../Database/IntegrationSchema.php';
        
        // Create database tables
        self::create_tables();
        
        // Set default options
        self::create_missing_tables();
        self::set_default_options();
        // Ensure scheduled_time is nullable on smo_scheduled_posts and smo_posts for drafts under strict MySQL 8
        foreach (array('smo_scheduled_posts', 'smo_posts') as $nullable_table_suffix) {
            $nullable_table = $wpdb->prefix . $nullable_table_suffix;
            if (!self::table_exists($nullable_table)) {
                continue;
            }
            $is_nullable = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound(
                'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', [],
                $nullable_table,
                'scheduled_time'
            );
            if ($is_nullable === 'NO') {
                \SMO_Social\Core\QueryStore::on($wpdb)->executeBound("ALTER TABLE {{id}} MODIFY COLUMN `scheduled_time` datetime DEFAULT NULL", [$nullable_table]);
            }
        }

        update_option('smo_social_db_version', self::DB_VERSION);
        
        // Create upload directories
        self::create_directories();
    }

    private static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Create enhanced database tables using DatabaseSchema
        DatabaseSchema::create_enhanced_tables();

        // Scheduled posts table
        $table_name = $wpdb->prefix . 'smo_scheduled_posts';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL DEFAULT '',
            post_type varchar(50) DEFAULT 'post',
            content longtext NOT NULL,
            media_urls text,
            platforms text NOT NULL,
            scheduled_time datetime DEFAULT NULL,
            status enum('draft','scheduled','publishing','published','failed','cancelled') DEFAULT 'scheduled',
            priority enum('low','normal','high','urgent') DEFAULT 'normal',
            post_id varchar(255) DEFAULT NULL,
            platform_responses text,
            error_message text,
            created_by bigint(20) unsigned DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY scheduled_time (scheduled_time),
            KEY created_at (created_at),
            KEY created_by (created_by)
        ) $charset_collate;";

        // Load dbDelta function - with fallback for standalone mode
        if (file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        } else {
            // Fallback dbDelta function for standalone mode
            if (!function_exists('dbDelta')) {
                function dbDelta($sql) {
                    // Simple implementation for testing
                    return ['created' => true];
                }
            }
        }
        $result = \dbDelta($sql);
        

        // Platform tokens table (encrypted)
        $table_name = $wpdb->prefix . 'smo_platform_tokens';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            platform_slug varchar(50) NOT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            access_token longtext NOT NULL,
            refresh_token longtext DEFAULT NULL,
            token_expires datetime DEFAULT NULL,
            extra_data longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY platform_user (platform_slug, user_id),
            KEY platform_slug (platform_slug)
        ) $charset_collate;";
        \dbDelta($sql);

        // Analytics table
        $table_name = $wpdb->prefix . 'smo_analytics';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            scheduled_post_id bigint(20) unsigned NOT NULL,
            platform_slug varchar(50) NOT NULL,
            platform_post_id varchar(255) DEFAULT NULL,
            metric_type varchar(50) NOT NULL,
            metric_value bigint(20) unsigned DEFAULT 0,
            metric_data longtext,
            fetched_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scheduled_post_id (scheduled_post_id),
            KEY platform_slug (platform_slug),
            KEY fetched_at (fetched_at)
        ) $charset_collate;";
        \dbDelta($sql);

        // Content variants table
        $table_name = $wpdb->prefix . 'smo_content_variants';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            scheduled_post_id bigint(20) unsigned NOT NULL,
            variant_type varchar(50) NOT NULL,
            title varchar(255),
            content longtext NOT NULL,
            hashtags text,
            created_by enum('ai', 'user') DEFAULT 'user',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scheduled_post_id (scheduled_post_id),
            KEY variant_type (variant_type)
        ) $charset_collate;";
        \dbDelta($sql);

        // Activity logs table
        $table_name = $wpdb->prefix . 'smo_activity_logs';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned DEFAULT NULL,
            action varchar(100) NOT NULL,
            resource_type varchar(50) DEFAULT NULL,
            resource_id bigint(20) unsigned DEFAULT NULL,
            details longtext,
            ip_address varchar(45) DEFAULT NULL,
            user_agent text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset_collate;";
        \dbDelta($sql);

        // Content templates table
        $table_name = $wpdb->prefix . 'smo_content_templates';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            description text,
            template_content longtext NOT NULL,
            platforms text NOT NULL,
            tags text,
            is_evergreen tinyint(1) DEFAULT 0,
            usage_count int(11) DEFAULT 0,
            created_by bigint(20) unsigned DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY platforms (platforms),
            KEY tags (tags),
            KEY is_evergreen (is_evergreen)
        ) $charset_collate;";
        \dbDelta($sql);

        // Queue management table
        $table_name = $wpdb->prefix . 'smo_queue';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            scheduled_post_id bigint(20) unsigned NOT NULL,
            platform_slug varchar(50) NOT NULL,
            priority enum('low','normal','high','urgent') DEFAULT 'normal',
            scheduled_for datetime NOT NULL,
            attempts int(11) DEFAULT 0,
            max_attempts int(11) DEFAULT 3,
            status enum('pending','processing','completed','failed','retry') DEFAULT 'pending',
            error_message text,
            processed_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scheduled_post_id (scheduled_post_id),
            KEY platform_slug (platform_slug),
            KEY status (status),
            KEY scheduled_for (scheduled_for)
        ) $charset_collate;";
        \dbDelta($sql);

        // Post platforms table (for managing platforms per post)
        $table_name = $wpdb->prefix . 'smo_post_platforms';
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            platform_slug varchar(50) NOT NULL,
            status enum('pending', 'published', 'failed') DEFAULT 'pending',
            platform_post_id varchar(255) DEFAULT NULL,
            published_at datetime DEFAULT NULL,
            error_message text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY platform_slug (platform_slug),
            KEY status (status),
            UNIQUE KEY post_platform (post_id, platform_slug)
        ) $charset_collate;";
        \dbDelta($sql);

        // Branding settings table
        $branding_table = $wpdb->prefix . 'smo_branding_settings';
        $sql = "CREATE TABLE $branding_table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            setting_key varchar(100) NOT NULL,
            setting_value longtext DEFAULT '',
            setting_type varchar(20) NOT NULL DEFAULT 'string',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY setting_key (setting_key)
        ) $charset_collate;";
        \dbDelta($sql);
    }

    /**
     * Schema version written after a successful create/migrate run.
     */
    const DB_VERSION = '1.4.1';

    /**
     * Tables created only when absent. Definitions are compact; they are split
     * into one-field-per-line before dbDelta (which requires that format).
     */
    private static function missing_table_definitions() {
        return array(
            'smo_ai_providers' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, provider varchar(100) DEFAULT '', api_key text, model varchar(191) DEFAULT '', config longtext, is_active tinyint(1) DEFAULT 1, created_at datetime DEFAULT CURRENT_TIMESTAMP, updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY name (name)",
            'smo_posts' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, title varchar(255) DEFAULT '', content longtext, platform varchar(100) DEFAULT '', post_type varchar(50) DEFAULT 'post', status varchar(50) DEFAULT 'draft', user_id bigint(20) unsigned DEFAULT NULL, created_by bigint(20) unsigned DEFAULT NULL, created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY status (status)",
            'smo_analytics' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, platform varchar(100) DEFAULT '', metric varchar(100) DEFAULT '', value bigint(20) DEFAULT 0, recorded_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY platform (platform)",
            'smo_social_accounts' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, platform varchar(100) DEFAULT '', account_id varchar(191) DEFAULT '', username varchar(191) DEFAULT '', access_token text, refresh_token text, expires_at datetime DEFAULT NULL, created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY platform (platform)",
            'smo_team_members' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned DEFAULT NULL, role varchar(50) DEFAULT 'member', created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY user_id (user_id)",
            'smo_post_templates' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(191) DEFAULT '', content longtext, platform varchar(100) DEFAULT '', category varchar(100) DEFAULT '', user_id bigint(20) unsigned DEFAULT NULL, is_global tinyint(1) DEFAULT 0, usage_count bigint(20) DEFAULT 0, status varchar(50) DEFAULT 'active', created_by bigint(20) unsigned DEFAULT NULL, created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id)",
            'smo_url_shorteners' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(100) DEFAULT '', user_id bigint(20) unsigned DEFAULT NULL, api_key text, clicks bigint(20) DEFAULT 0, is_active tinyint(1) DEFAULT 1, created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id)",
            'smo_collaboration_users' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned DEFAULT NULL, role varchar(50) DEFAULT 'member', status varchar(50) DEFAULT 'active', created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY user_id (user_id)",
            'smo_internal_notes' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, post_id bigint(20) unsigned DEFAULT NULL, user_id bigint(20) unsigned DEFAULT NULL, note longtext, created_at datetime DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), KEY post_id (post_id)",
        );
    }

    /**
     * Columns that older installs may lack: table => column => definition.
     */
    private static function expected_columns() {
        return array(
            'smo_platform_tokens' => ['status' => "varchar(20) DEFAULT 'active'"],
            'smo_queue' => ['updated_at' => 'datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
            'smo_posts' => array(
                'title'          => "varchar(255) DEFAULT ''",
                'platform'       => "varchar(100) DEFAULT ''",
                'platforms'      => 'longtext',
                'post_type'      => "varchar(50) DEFAULT 'post'",
                'user_id'        => 'bigint(20) unsigned DEFAULT NULL',
                'created_by'     => 'bigint(20) unsigned DEFAULT NULL',
                'status'         => "varchar(50) DEFAULT 'draft'",
                'scheduled_time' => 'datetime DEFAULT NULL',
                'media_urls'     => 'longtext',
                'updated_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ),
            'smo_scheduled_posts' => array(
                'import_hash' => 'char(64) DEFAULT NULL UNIQUE',
                'post_type' => "varchar(50) DEFAULT 'post'",
            ),
            'smo_post_templates' => array(
                'platforms'   => 'longtext',
                'variables'   => 'longtext',
                'metadata'    => 'longtext',
                'user_id'     => 'bigint(20) unsigned DEFAULT NULL',
                'is_global'   => 'tinyint(1) DEFAULT 0',
                'usage_count' => 'bigint(20) DEFAULT 0',
                'status'      => "varchar(50) DEFAULT 'active'",
            ),
            'smo_url_shorteners' => array(
                'user_id' => 'bigint(20) unsigned DEFAULT NULL',
            ),
            'smo_collaboration_users' => array(
                'status' => "varchar(50) DEFAULT 'active'",
            ),
        );
    }

    private static function table_exists($table) {
        global $wpdb;
        return \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $table) === $table;
    }

    /**
     * Create tables that do not exist yet, then add any missing columns.
     */
    public static function create_missing_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        foreach (self::missing_table_definitions() as $name => $definition) {
            $table = $wpdb->prefix . $name;
            if (self::table_exists($table)) {
                continue; // never re-diff tables owned by DatabaseSchema; migrate_schema() handles columns
            }
            // Split on commas that are not inside parentheses -> one field per line (dbDelta format).
            $parts = preg_split('/,\s*(?![^()]*\))/', $definition);
            $parts = array_map(function ($p) {
                return str_replace('PRIMARY KEY (', 'PRIMARY KEY  (', trim($p));
            }, $parts);
            \dbDelta("CREATE TABLE {$table} (\n" . implode(",\n", $parts) . "\n) {$charset_collate};");
        }

        self::migrate_schema();
    }

    /**
     * Idempotent ALTER migration: adds only columns that are missing.
     * Safe to run repeatedly; returns the list of added "table.column" names.
     */
    public static function migrate_schema() {
        global $wpdb;
        $added = array();

        foreach (self::expected_columns() as $name => $columns) {
            $table = $wpdb->prefix . $name;
            if (!self::table_exists($table)) {
                continue;
            }
            foreach ($columns as $column => $definition) {
                $exists = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound(
                    'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', [],
                    $table,
                    $column
                );
                if ($exists) {
                    continue;
                }
                // Identifiers come from the hard-coded maps above, never from user input.
                $result = \SMO_Social\Core\QueryStore::on($wpdb)->executeBound("ALTER TABLE {{id}} ADD COLUMN {{id}} {$definition}", [$table, $column]);
                if ($result === false) {
                    \SMO_Social\Core\Logger::error("SMO Social: failed to add column {$table}.{$column}: " . $wpdb->last_error);
                } else {
                    $added[] = "{$table}.{$column}";
                }
            }
        }

        // Ensure scheduled_time is nullable on smo_scheduled_posts and smo_posts for drafts under strict MySQL 8
        foreach (array('smo_scheduled_posts', 'smo_posts') as $nullable_table_suffix) {
            $nullable_table = $wpdb->prefix . $nullable_table_suffix;
            if (!self::table_exists($nullable_table)) {
                continue;
            }
            $is_nullable = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound(
                'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', [],
                $nullable_table,
                'scheduled_time'
            );
            if ($is_nullable === 'NO') {
                \SMO_Social\Core\QueryStore::on($wpdb)->executeBound("ALTER TABLE {{id}} MODIFY COLUMN `scheduled_time` datetime DEFAULT NULL", [$nullable_table]);
            }
        }

        update_option('smo_social_db_version', self::DB_VERSION);
        return $added;
    }

    /**
     * Run the migration on existing installs after a plugin update (no re-activation needed).
     */
    public static function maybe_upgrade() {
        if (version_compare((string) get_option('smo_social_db_version', '0'), self::DB_VERSION, '<')) {
            self::migrate_schema();
        }
    }

    private static function set_default_options() {
        // Ensure WordPress functions are available
        if (!function_exists('add_option')) {
            require_once(ABSPATH . 'wp-admin/includes/plugin.php');
        }
        
        // Default settings
        \add_option('smo_social_enabled_platforms', array('facebook', 'twitter', 'mastodon'));
        \add_option('smo_social_default_settings', array(
            'auto_schedule' => 0,
            'best_time_optimization' => 1,
            'ai_enabled' => 1,
            'queue_priority' => 'normal',
            'max_daily_posts' => 50,
            'enable_analytics' => 1,
            'cache_duration' => 3600, // 1 hour
            'gdpr_compliance' => 1
        ));

        // Version tracking
        \add_option('smo_social_db_version', '1.0.0');
        \add_option('smo_social_installed_date', \current_time('mysql'));
    }

    private static function create_directories() {
        $upload_dir = \wp_upload_dir();
        $smo_dir = $upload_dir['basedir'] . '/smo-social/';

        if (!file_exists($smo_dir)) {
            \wp_mkdir_p($smo_dir);
            
            // Create subdirectories
            $subdirs = array('media', 'cache', 'logs', 'temp');
            foreach ($subdirs as $subdir) {
                \wp_mkdir_p($smo_dir . $subdir);
                
                // Add .htaccess for security
                if ($subdir !== 'media') {
                    file_put_contents($smo_dir . $subdir . '/.htaccess', 'deny from all');
                }
            }
        }
    }
}