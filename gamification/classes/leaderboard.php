<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;
defined('MOODLE_INTERNAL') || die();

class leaderboard {

    public static function get_global_board(): array {
        global $DB;
        $sql = "SELECT u.id as userid, COALESCE(SUM(t.totalxp), 0) as totalxp, 
                       u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email 
                FROM {user} u
                LEFT JOIN {block_gamification_totals} t ON t.userid = u.id
                WHERE u.deleted = 0 AND u.suspended = 0 AND u.username != 'guest'
                GROUP BY u.id, u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email
                ORDER BY totalxp DESC, u.id ASC";
        return $DB->get_records_sql($sql);
    }

    public static function get_weekly_board(): array {
        global $DB;
        $now = time();
        $start_of_week = strtotime('last monday midnight', $now);
        if (date('w', $now) == 1) $start_of_week = strtotime('today midnight', $now);

        $sql = "SELECT u.id as userid, COALESCE(SUM(x.points), 0) as totalxp, 
                       u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email 
                FROM {user} u
                LEFT JOIN {block_gamification_xplog} x ON x.userid = u.id AND x.timecreated >= ?
                WHERE u.deleted = 0 AND u.suspended = 0 AND u.username != 'guest'
                GROUP BY u.id, u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email
                ORDER BY totalxp DESC, u.id ASC";
        return $DB->get_records_sql($sql, [$start_of_week]);
    }

    public static function get_course_board(int $courseid): array {
        global $DB;
        $sql = "SELECT u.id as userid, COALESCE(SUM(x.points), 0) as totalxp, 
                       u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email 
                FROM {user} u
                JOIN {user_enrolments} ue ON ue.userid = u.id
                JOIN {enrol} e ON e.id = ue.enrolid
                LEFT JOIN {block_gamification_xplog} x ON x.userid = u.id AND x.courseid = ?
                WHERE e.courseid = ? AND u.deleted = 0 AND u.suspended = 0
                GROUP BY u.id, u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email
                ORDER BY totalxp DESC, u.id ASC";
        return $DB->get_records_sql($sql, [$courseid, $courseid]);
    }

    public static function get_hall_of_fame(): array {
        global $DB;
        $sql = "SELECT w.id, w.season_num, w.totalxp, u.id as userid, 
                       u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email 
                FROM {block_gamification_season_wnrs} w
                JOIN {user} u ON w.userid = u.id
                ORDER BY w.season_num DESC";
        return $DB->get_records_sql($sql);
    }

    public static function get_reigning_champs(): array {
        global $DB;
        $season_champ = $DB->get_record_sql("SELECT userid FROM {block_gamification_season_wnrs} ORDER BY timeended DESC LIMIT 1");
        $weekly_champ = $DB->get_record_sql("SELECT userid FROM {block_gamification_weekly_wnrs} ORDER BY timeawarded DESC LIMIT 1");
        return [
            'season' => $season_champ ? $season_champ->userid : 0,
            'weekly' => $weekly_champ ? $weekly_champ->userid : 0
        ];
    }

    public static function get_previous_weekly_winner() {
        global $DB;
        $sql = "SELECT w.totalxp, w.timeawarded, u.id as userid, u.picture, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, u.imagealt, u.email 
                FROM {block_gamification_weekly_wnrs} w
                JOIN {user} u ON w.userid = u.id
                ORDER BY w.timeawarded DESC LIMIT 1";
        return $DB->get_record_sql($sql);
    }

    public static function get_user_courses(int $userid): array {
        $courses = enrol_get_users_courses($userid, true, 'id, shortname');
        $result = [];
        foreach ($courses as $c) { $result[] = ['id' => $c->id, 'name' => $c->shortname]; }
        return $result;
    }

    public static function get_timers(): array {
        $now = time();
        $next_monday = strtotime('next monday midnight', $now);
        $time_left_week = $next_monday - $now;

        $days = floor($time_left_week / (60 * 60 * 24));
        $hours = floor(($time_left_week % (60 * 60 * 24)) / (60 * 60));
        
        $next_month = strtotime('first day of next month midnight', $now);
        $time_left_season = $next_month - $now;
        $s_days = floor($time_left_season / (60 * 60 * 24));
        
        return [
            'weekly_ends' => "{$days}d {$hours}h",
            'next_winner_date' => date('M jS, Y', $next_monday),
            'season_ends' => "{$s_days} Days",
            'next_season_date' => date('M jS, Y', $next_month)
        ];
    }
}