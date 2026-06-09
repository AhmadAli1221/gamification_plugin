<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;

defined('MOODLE_INTERNAL') || die();

class streak_manager {

    public static function process_activity(int $userid): void {
        global $DB, $SESSION;

        $now            = time();
        $today_midnight = usergetmidnight($now);
        $yesterday_midnight = $today_midnight - 86400;

        $record = $DB->get_record('block_gamification_streaks', ['userid' => $userid]);

        if (!$record) {
            $new = new \stdClass(); $new->userid = $userid; $new->streak = 1; $new->last_activity = $now;
            $DB->insert_record('block_gamification_streaks', $new);
            return;
        }

        $last_activity_midnight = usergetmidnight($record->last_activity);

        // ── Case 1: Already active today ──
        if ($last_activity_midnight == $today_midnight) {
            $record->last_activity = $now;
            $DB->update_record('block_gamification_streaks', $record);
            return;
        }

        // ── Case 2: Consecutive day ──
        if ($last_activity_midnight == $yesterday_midnight) {
            $record->streak       += 1;
            $record->last_activity = $now;
            $DB->update_record('block_gamification_streaks', $record);
            return;
        }

        // ── Case 3: Missed exactly 1 day (yesterday) AND has a Freeze ──
        $days_missed = floor(($today_midnight - $last_activity_midnight) / 86400);
        $buffs = \block_gamification\reward_manager::get_user_buffs($userid);

        if ($days_missed == 2 && $buffs->freeze_charges > 0) {
            $buffs->freeze_charges--;
            $DB->update_record('block_gamification_buffs', $buffs);

            // FIXED: Log the freeze so the Duolingo UI knows yesterday was frozen
            $log = new \stdClass(); $log->userid = $userid; $log->courseid = 0; $log->eventname = 'streak_frozen'; $log->points = 0; 
            $log->timecreated = $yesterday_midnight + 3600; // Log it into yesterday
            $DB->insert_record('block_gamification_xplog', $log);

            $record->streak += 1; // Streak continues!
            $record->last_activity = $now;
            $DB->update_record('block_gamification_streaks', $record);

            if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
            $SESSION->gamification_alerts[] = ['points' => '❄️ Freeze Used!', 'task' => 'Your ' . $record->streak . '-day streak was saved by a Frost Core!'];
            return;
        }

        // ── Case 4: Streak Broken ──
        $old_streak            = $record->streak;
        $record->streak        = 1;
        $record->last_activity = $now;
        $DB->update_record('block_gamification_streaks', $record);

        if ($old_streak >= 3) {
            if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
            $SESSION->gamification_alerts[] = ['points' => '💔 Streak Lost', 'task' => 'Your ' . $old_streak . '-day streak ended. Earn Frost Cores to protect future streaks!'];
        }
    }
}