<?php
namespace SMOSocial\Admin\Controllers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ajax Controller
 * 
 * Manages registration of all AJAX handlers in the plugin.
 */
class AjaxController {
    
    /**
     * Registered handler instances
     * @var array
     */
    private $handlers = [];

    /**
     * Initialize AJAX handlers
     */
    public function init() {
        // Only load if doing AJAX
        if (!\wp_doing_ajax()) {
            return;
        }

        $this->register_handlers();
    }

    /**
     * Register individual handler classes
     */
    private function register_handlers() {
        $handlers = [
            \SMOSocial\Admin\Ajax\DashboardAjax::class,
            \SMOSocial\Admin\Ajax\PlatformAjax::class,
            \SMOSocial\Admin\Ajax\AiProviderAjax::class,
            \SMOSocial\Admin\Ajax\ContentOrganizerAjax::class,
            \SMOSocial\Admin\Ajax\WorkflowAjax::class,
            \SMOSocial\Admin\Ajax\PostAjax::class,
        ];

        foreach ($handlers as $handler_class) {
            if (class_exists($handler_class)) {
                $handler = new $handler_class();
                if (method_exists($handler, 'register')) {
                    $handler->register();
                    $this->handlers[] = $handler;
                }
            }
        }
    }
}
