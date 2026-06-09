<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification\task;

defined('MOODLE_INTERNAL') || die();

class conclude_week extends \core\task\scheduled_task {
    public function get_name() { return 'Conclude Gamification Week'; }
    
    public function execute() {
        global $DB;
        $now = time();
        $start_of_week = strtotime('last monday midnight', $now);
        if (date('w', $now) == 1) { $start_of_week = strtotime('today midnight', $now) - 604800; }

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
                $award = new \stdClass(); $award->badgeid = $weekly_badge->id; $award->userid = $winner->userid; $award->season_earned = (int)$current_season; $award->timeawarded = $now;
                $DB->insert_record('block_gamification_bdg_awd', $award);
            }
        }
    }
}