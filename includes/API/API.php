<?php
namespace SMO_Social\API;

class API {
    public function __construct() {
        // Initialize Chat API Controller
        if (class_exists('\SMO_Social\Chat\ChatAPIController')) {
            new \SMO_Social\Chat\ChatAPIController();
        }
    }
}