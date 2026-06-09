<?php
// This file is part of Moodle - http://moodle.org/

namespace block_gamification;

defined('MOODLE_INTERNAL') || die();

class observer {

    public static function user_loggedin(\core\event\user_loggedin $event): void {
        xp_engine::process_event($event);
    }

    public static function quiz_attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        xp_engine::process_event($event);
    }

    public static function activity_completed(\core\event\course_module_completion_updated $event): void {
        // completionstate: 0 = incomplete, 1 = complete, 2 = complete pass, 3 = complete fail
        $state = $event->other['completionstate'] ?? 0;
        
        // Only process XP if the activity was successfully marked as complete
        if ($state >= 1) {
            xp_engine::process_event($event);
        }
    }
}