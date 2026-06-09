<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Event observers for block_gamification.
 *
 * @package    block_gamification
 * @copyright  2026 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Hook for Daily Login XP and Streaks
    [
        'eventname'   => '\core\event\user_loggedin',
        'callback'    => '\block_gamification\observer::user_loggedin',
        'internal'    => false, 
    ],
    // Hook for Quiz Completion XP
    [
        'eventname'   => '\mod_quiz\event\attempt_submitted',
        'callback'    => '\block_gamification\observer::quiz_attempt_submitted',
        'internal'    => false,
    ],
    // Hook for Activity Completion (Manual and Automatic)
    [
        'eventname'   => '\core\event\course_module_completion_updated',
        'callback'    => '\block_gamification\observer::activity_completed',
        'internal'    => false,
    ],
];