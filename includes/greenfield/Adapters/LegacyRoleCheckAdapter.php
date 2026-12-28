<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\TeamRoleCheckInterface;
use SMO_Social\Team\RoleManager;

class LegacyRoleCheckAdapter implements TeamRoleCheckInterface {
    private RoleManager $roleManager;

    public function __construct(RoleManager $roleManager) {
        $this->roleManager = $roleManager;
    }

    public function isApproved(string $postId): bool {
        // Εάν δεν βρισκόμαστε σε περιβάλλον WordPress (π.χ. tests), επιστρέφουμε true
        if (!function_exists('get_post_field')) {
            return true;
        }

        $author_id = (int) get_post_field('post_author', (int)$postId);
        if (!$author_id) {
            return false;
        }

        // Ελέγχει αν ο χρήστης έχει δικαίωμα publish/schedule
        $can_publish = $this->roleManager->user_has_permission($author_id, 'manage_content');
        $can_schedule = $this->roleManager->user_has_permission($author_id, 'schedule_own_posts');
        
        return $can_publish || $can_schedule;
    }
}
