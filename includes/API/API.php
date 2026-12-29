<?php
namespace SMOSocial\API;

class API {
    public function __construct() {
        // API endpoints initialization
        \SMOSocial\Core\Logger::error('SMO Debug: API constructor called');

        // Initialize Chat API Controller
        if (class_exists('\SMOSocial\Chat\ChatAPIController')) {
            new \SMOSocial\Chat\ChatAPIController();
            \SMOSocial\Core\Logger::error('SMO Debug: ChatAPIController instantiated');
        } else {
            \SMOSocial\Core\Logger::error('SMO Debug: ChatAPIController class not found');
        }
    }
}