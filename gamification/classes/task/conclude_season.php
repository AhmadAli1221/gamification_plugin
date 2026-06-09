<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification\task;

defined('MOODLE_INTERNAL') || die();

class conclude_season extends \core\task\scheduled_task {
    public function get_name() { return 'Conclude Gamification Season'; }
    
    public function execute() {
        global $DB;
        $now = time();
        $current_season = (int)(get_config('block_gamification', 'current_season') ?: 1);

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
    }
}