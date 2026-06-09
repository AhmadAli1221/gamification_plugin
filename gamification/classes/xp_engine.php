<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;

defined('MOODLE_INTERNAL') || die();

class xp_engine {

    public static function process_event(\core\event\base $event): void {
        global $DB, $SESSION;

        $userid = isset($event->relateduserid) && $event->relateduserid != 0 ? $event->relateduserid : $event->userid;
        $courseid = $event->courseid;
        $eventname = $event->eventname;

        $log_event = $eventname;       
        $human_readable_task = "activity"; 
        $points = 0; 
        
        $action_type_for_challenge = ''; 
        $cmid_for_challenge = 0;

        if ($eventname === '\core\event\user_loggedin') {
            $today_midnight = usergetmidnight(time()); 
            $already_awarded = $DB->record_exists_select(
                'block_gamification_xplog', 
                "userid = ? AND eventname = ? AND timecreated >= ?", 
                [$userid, $eventname, $today_midnight]
            );

            if ($already_awarded) { 
                \block_gamification\streak_manager::process_activity($userid); 
                return; 
            }
            
            $points = (int)get_config('block_gamification', 'xp_login');
            $points = $points > 0 ? $points : 10;
            $human_readable_task = "Daily Login";
            $action_type_for_challenge = 'login';
        }

        elseif ($eventname === '\mod_quiz\event\attempt_submitted') {
            $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
            if ($attempt && $attempt->attempt > 1) { return; }
            
            $points = (int)get_config('block_gamification', 'xp_quiz_attempt');
            $points = $points > 0 ? $points : 50;
            $human_readable_task = "Quiz submission";
            $action_type_for_challenge = 'quiz';
            $cmid_for_challenge = $event->contextinstanceid;
        }

        elseif ($eventname === '\core\event\course_module_completion_updated') {
            $cmid = $event->contextinstanceid; 
            $cm = $DB->get_record('course_modules', ['id' => $cmid], 'module');
            $module = $DB->get_record('modules', ['id' => $cm->module], 'name');
            $modulename = $module->name; 
            
            $log_event = $eventname . ':' . $cmid; 
            
            if ($DB->record_exists('block_gamification_xplog', ['userid' => $userid, 'eventname' => $log_event])) { return; }
            
            $config_name = 'xp_mod_' . $modulename;
            $points = (int)get_config('block_gamification', $config_name);
            $points = $points > 0 ? $points : 20;
            $human_readable_task = ucfirst($modulename) . ' completion';
            
            $action_type_for_challenge = $modulename; 
            $cmid_for_challenge = $cmid;
        }

        if ($points > 0) {
            
            // --- NEW: DOUBLE XP BUFF CHECK ---
            $buffs = \block_gamification\reward_manager::get_user_buffs($userid);
            if ($buffs->double_xp_until > time()) {
                $points = $points * 2; // Double it!
                $human_readable_task .= " (2x Active!)";
            }

            $now = time();
            $transaction = $DB->start_delegated_transaction();
            
            try {
                $log = new \stdClass(); 
                $log->userid = $userid; 
                $log->courseid = $courseid; 
                $log->eventname = $log_event; 
                $log->points = $points; 
                $log->timecreated = $now;
                $DB->insert_record('block_gamification_xplog', $log);

                $totalrecord = $DB->get_record('block_gamification_totals', ['userid' => $userid, 'courseid' => $courseid]);
                
                if ($totalrecord) {
                    $totalrecord->totalxp += $points; 
                    $totalrecord->timemodified = $now;
                    $DB->update_record('block_gamification_totals', $totalrecord);
                } else {
                    $newtotal = new \stdClass(); 
                    $newtotal->userid = $userid; 
                    $newtotal->courseid = $courseid; 
                    $newtotal->totalxp = $points; 
                    $newtotal->timemodified = $now;
                    $DB->insert_record('block_gamification_totals', $newtotal);
                }

                \block_gamification\streak_manager::process_activity($userid);
                \block_gamification\badge_manager::evaluate_user($userid);
                
                $transaction->allow_commit();

                if (!isset($SESSION->gamification_alerts)) {
                    $SESSION->gamification_alerts = [];
                }
                
                $SESSION->gamification_alerts[] = [
                    'points' => "+{$points} XP", 
                    'task' => $human_readable_task
                ];

            } catch (\Exception $e) {
                $transaction->rollback($e);
            }
        }

        if (!empty($action_type_for_challenge)) {
            \block_gamification\challenge_manager::process_event($userid, $action_type_for_challenge, $points, $cmid_for_challenge);
        }
    }
}