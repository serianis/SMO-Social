<?php
namespace SMO_Social\API;

class API {
    public function __construct() {
        // API endpoints initialization
        \SMO_Social\Core\Logger::error('SMO Debug: API constructor called');

        // Initialize Chat API Controller
        if (class_exists('\SMO_Social\Chat\ChatAPIController')) {
            new \SMO_Social\Chat\ChatAPIController();
            \SMO_Social\Core\Logger::error('SMO Debug: ChatAPIController instantiated');
        } else {
            \SMO_Social\Core\Logger::error('SMO Debug: ChatAPIController class not found');
        }
    }
}