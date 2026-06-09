<?php
// This file is part of Moodle - http://moodle.org/
// Action handler for block_gamification

require_once('../../config.php');
require_login();
require_sesskey();

global $DB, $USER, $CFG, $SESSION, $PAGE;

// CRITICAL FIX: Set the context so Moodle's Welcome Email engine doesn't crash during manual enrolment!
$PAGE->set_url('/blocks/gamification/action.php');
$PAGE->set_context(\context_system::instance());

$action = required_param('action', PARAM_ALPHAEXT);

// ═══════════════════════════════════════════════════════════
// REWARDS ROUTES
// ═══════════════════════════════════════════════════════════

if ($action === 'debug_grant_reward') {
    $rewardid = required_param('rewardid', PARAM_INT);
    \block_gamification\reward_manager::debug_grant_item($USER->id, $rewardid);
    redirect(new moodle_url('/blocks/gamification/rewards.php'), 'Debug: Item added to your backpack!', null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'debug_loot_drop') {
    \block_gamification\challenge_manager::simulate_loot_drop($USER->id);
    redirect(new moodle_url('/blocks/gamification/rewards.php'));
}

if ($action === 'consume_reward') {
    $invid   = required_param('invid',  PARAM_INT);
    $do      = required_param('do',     PARAM_ALPHANUMEXT);  
    $extraid = optional_param('extraid', '', PARAM_RAW); 

    $item_check = $DB->get_record('block_gamification_rwd_usr', ['id' => $invid, 'userid' => $USER->id, 'status' => 0]);
    $reward_type = '';
    if ($item_check) {
        $rdef = $DB->get_record('block_gamification_rewards', ['id' => $item_check->rewardid]);
        $reward_type = $rdef ? $rdef->reward_type : '';
    }

    if ($reward_type === 'quiz_attempt' && $do === 'use' && empty($extraid)) {
        redirect(new moodle_url('/blocks/gamification/rewards.php'), 'Please select a quiz before using the Second Wind token.', null, \core\output\notification::NOTIFY_WARNING);
    }

    $result = \block_gamification\reward_manager::consume_item($USER->id, $invid, $do, $extraid);

    if (!$result) {
        $err_msg = 'Could not use item. Check requirements (e.g. Frost Core slots may be full).';
        if ($do === 'recheck') $err_msg = 'No new hidden VIP courses are currently available.';
        redirect(new moodle_url('/blocks/gamification/rewards.php'), $err_msg, null, \core\output\notification::NOTIFY_ERROR);
    }

    if ($reward_type === 'vip_key' && $do === 'use') {
        $vip_courseid = (int)($item_check->target_item);
        if ($vip_courseid > 0) {
            redirect(new moodle_url('/course/view.php', ['id' => $vip_courseid]), '🔑 VIP Access Granted! Welcome to the exclusive course.', null, \core\output\notification::NOTIFY_SUCCESS);
        }
    }
    
    redirect(new moodle_url('/blocks/gamification/rewards.php'));
}

// ═══════════════════════════════════════════════════════════
// MAP / QUEST / LEVEL CLAIMING
// ═══════════════════════════════════════════════════════════
if ($action === 'claim_quest') {
    \block_gamification\challenge_manager::claim_next_reward($USER->id);
    redirect($CFG->wwwroot . '/my/');
}

if ($action === 'claim_level_reward') {
    $level = required_param('level', PARAM_INT);
    \block_gamification\challenge_manager::claim_level_reward($USER->id, $level);
    redirect($CFG->wwwroot . '/my/');
}

if ($action === 'attendance') {
    $midnight = usergetmidnight(time());
    $already_marked = $DB->record_exists_select('block_gamification_xplog', "userid = ? AND eventname = 'daily_attendance' AND timecreated >= ?", [$USER->id, $midnight]);

    if (!$already_marked) {
        $points = 20; $now = time();
        $transaction = $DB->start_delegated_transaction();
        try {
            $log = new \stdClass(); $log->userid = $USER->id; $log->courseid = 0; $log->eventname = 'daily_attendance'; $log->points = $points; $log->timecreated = $now;
            $DB->insert_record('block_gamification_xplog', $log);

            $totalrecord = $DB->get_record('block_gamification_totals', ['userid' => $USER->id, 'courseid' => 0]);
            if ($totalrecord) {
                $totalrecord->totalxp += $points; $totalrecord->timemodified = $now; $DB->update_record('block_gamification_totals', $totalrecord);
            } else {
                $newtotal = new \stdClass(); $newtotal->userid = $USER->id; $newtotal->courseid = 0; $newtotal->totalxp = $points; $newtotal->timemodified = $now;
                $DB->insert_record('block_gamification_totals', $newtotal);
            }
            \block_gamification\streak_manager::process_activity($USER->id);
            \block_gamification\badge_manager::evaluate_user($USER->id);
            $transaction->allow_commit();

            if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
            $SESSION->gamification_alerts[] = ['points' => "+{$points} XP", 'task' => 'Attendance Marked!'];
            \block_gamification\challenge_manager::process_event($USER->id, 'attendance', $points, 0);

        } catch (\Exception $e) { $transaction->rollback($e); }
    }
    redirect($CFG->wwwroot . '/my/');
}

// ═══════════════════════════════════════════════════════════
// ADMIN-ONLY ROUTES
// ═══════════════════════════════════════════════════════════
require_capability('moodle/site:config', context_system::instance());

if ($action === 'conclude_week') {
    $now = time(); $start_of_week = strtotime('last monday midnight', $now);
    if (date('w', $now) == 1) { $start_of_week = strtotime('today midnight', $now); }

    $sql = "SELECT userid, SUM(points) as totalxp FROM {block_gamification_xplog} WHERE timecreated >= ? GROUP BY userid ORDER BY totalxp DESC LIMIT 1";
    $winner = $DB->get_record_sql($sql, [$start_of_week]);

    if ($winner && $winner->totalxp > 0) {
        if (!$DB->record_exists('block_gamification_weekly_wnrs', ['week_start' => $start_of_week])) {
            $record = new \stdClass(); $record->week_start = $start_of_week; $record->userid = $winner->userid; $record->totalxp = $winner->totalxp; $record->timeawarded = $now;
            $DB->insert_record('block_gamification_weekly_wnrs', $record);
        }
        $current_season = get_config('block_gamification', 'current_season') ?: 1;
        $weekly_badge = $DB->get_record('block_gamification_badges', ['name' => 'Weekly Champion']);
        if ($weekly_badge) {
            $award = new \stdClass(); $award->badgeid = $weekly_badge->id; $award->userid = $winner->userid; $award->season_earned = (int) $current_season; $award->timeawarded = $now;
            $DB->insert_record('block_gamification_bdg_awd', $award);
        }
        redirect(new moodle_url('/blocks/gamification/leaderboard.php'), 'Weekly champion crowned and badge awarded!', null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect(new moodle_url('/blocks/gamification/leaderboard.php'), 'No participants with XP this week yet.', null, \core\output\notification::NOTIFY_WARNING);
}

if ($action === 'new_season') {
    $now = time(); $current_season = (int)(get_config('block_gamification', 'current_season') ?: 1);
    $sql = "SELECT userid, SUM(totalxp) as totalxp FROM {block_gamification_totals} GROUP BY userid ORDER BY totalxp DESC LIMIT 1";
    $winner = $DB->get_record_sql($sql);

    if ($winner && $winner->totalxp > 0) {
        if (!$DB->record_exists('block_gamification_season_wnrs', ['season_num' => $current_season])) {
            $record = new \stdClass(); $record->season_num = $current_season; $record->userid = $winner->userid; $record->totalxp = $winner->totalxp; $record->timeended = $now;
            $DB->insert_record('block_gamification_season_wnrs', $record);
        }
        $victor_badge = $DB->get_record('block_gamification_badges', ['name' => 'Season Victor']);
        if ($victor_badge) {
            $award = new \stdClass(); $award->badgeid = $victor_badge->id; $award->userid = $winner->userid; $award->season_earned = $current_season; $award->timeawarded = $now;
            $DB->insert_record('block_gamification_bdg_awd', $award);
        }
    }
    $new_season = $current_season + 1;
    set_config('current_season', $new_season, 'block_gamification');
    $DB->delete_records('block_gamification_totals');
    $DB->delete_records('block_gamification_xplog');
    redirect(new moodle_url('/blocks/gamification/leaderboard.php'), "Season {$current_season} concluded! Season {$new_season} has begun.", null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'hard_reset') {
    $DB->delete_records('block_gamification_totals'); $DB->delete_records('block_gamification_xplog'); $DB->delete_records('block_gamification_bdg_awd');
    $DB->delete_records('block_gamification_season_wnrs'); $DB->delete_records('block_gamification_weekly_wnrs'); $DB->delete_records('block_gamification_chal_usr');
    $DB->delete_records('block_gamification_rwd_usr'); $DB->delete_records('block_gamification_buffs'); $DB->delete_records('block_gamification_lvl_rwds');
    set_config('current_season', 1, 'block_gamification');
    redirect(new moodle_url('/blocks/gamification/badges.php'), 'HARD RESET COMPLETE. All data wiped.', null, \core\output\notification::NOTIFY_WARNING);
}