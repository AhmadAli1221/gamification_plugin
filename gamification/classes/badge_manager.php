<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;
defined('MOODLE_INTERNAL') || die();

class badge_manager {

    private static function get_user_stats(int $userid): array {
        global $DB;
        $total_xp = (int)$DB->get_field_sql("SELECT SUM(totalxp) FROM {block_gamification_totals} WHERE userid = ?", [$userid]);
        $level = \block_gamification\level_manager::get_level_data($total_xp)->level;
        
        $streak_rec = $DB->get_record('block_gamification_streaks', ['userid' => $userid]);
        $streak = $streak_rec ? (int)$streak_rec->streak : 0;

        $start_time = $DB->get_field_sql("SELECT MIN(timecreated) FROM {block_gamification_xplog} WHERE userid = ?", [$userid]);
        $activities = (int)$DB->count_records_select('block_gamification_xplog', "userid = ? AND eventname != 'daily_attendance' AND eventname NOT LIKE '%login%'", [$userid]);
        
        $courses = 0;
        if ($start_time) {
            $courses = (int)$DB->count_records_select('course_completions', "userid = ? AND timecompleted >= ?", [$userid, $start_time]);
        }

        return ['xp' => $total_xp, 'level' => $level, 'streak' => $streak, 'activities' => $activities, 'courses' => $courses];
    }

    public static function evaluate_user(int $userid): void {
        global $DB, $SESSION;

        $current_season = get_config('block_gamification', 'current_season') ?: 1;
        $all_badges = $DB->get_records('block_gamification_badges');
        if (!$all_badges) return;

        $dbman = $DB->get_manager();
        if (!$dbman->field_exists(new \xmldb_table('block_gamification_bdg_awd'), new \xmldb_field('season_earned'))) return; 

        $earned_all_time = $DB->get_records('block_gamification_bdg_awd', ['userid' => $userid]);
        $earned_this_season_ids = [];
        $earned_all_time_ids = [];
        
        if ($earned_all_time) {
            foreach ($earned_all_time as $aw) {
                $earned_all_time_ids[] = $aw->badgeid;
                if ($aw->season_earned == $current_season) $earned_this_season_ids[] = $aw->badgeid;
            }
        }

        $stats = self::get_user_stats($userid);

        foreach ($all_badges as $b) {
            // FIX: Streaks are now PERMANENT to prevent instant re-awarding on Season change
            $is_permanent = in_array($b->criteriatype, ['course', 'activity', 'streak']);
            
            if ($is_permanent && in_array($b->id, $earned_all_time_ids)) continue;
            if (!$is_permanent && in_array($b->id, $earned_this_season_ids)) continue;

            $earned = false;
            switch ($b->criteriatype) {
                case 'rank':     $earned = ($stats['xp'] >= $b->criteriaval); break;
                case 'streak':   $earned = ($stats['streak'] >= $b->criteriaval); break;
                case 'activity': $earned = ($stats['activities'] >= $b->criteriaval); break;
                case 'course':   $earned = ($stats['courses'] >= $b->criteriaval); break;
            }

            if ($earned) {
                $award = new \stdClass();
                $award->badgeid = $b->id; $award->userid = $userid; $award->season_earned = $current_season; $award->timeawarded = time();
                $DB->insert_record('block_gamification_bdg_awd', $award);

                if ($b->criteriaval > 0) {
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    // Injecting the raw SVG directly into the session for the modal!
                    $svg = self::generate_badge_svg($b->criteriatype, $b->badgetype, false, $b->name);
                    $SESSION->gamification_alerts[] = ['type' => 'unlock', 'task' => $b->name, 'svg' => $svg];
                }
            }
        }
    }

    public static function get_dashboard_badges(int $userid): array {
        global $DB;
        $all_badges = $DB->get_records('block_gamification_badges', null, 'criteriatype ASC, criteriaval ASC');
        $raw_awards = $DB->get_records('block_gamification_bdg_awd', ['userid' => $userid], 'timeawarded ASC');
        
        $ledger = [];
        foreach($raw_awards as $aw) {
            $se = isset($aw->season_earned) ? (int)$aw->season_earned : 1;
            if(!isset($ledger[$aw->badgeid])) $ledger[$aw->badgeid] = ['count' => 0, 'latest' => 0, 'seasons' => []];
            $ledger[$aw->badgeid]['count']++;
            $ledger[$aw->badgeid]['latest'] = max($ledger[$aw->badgeid]['latest'], $aw->timeawarded);
            if (!in_array($se, $ledger[$aw->badgeid]['seasons'])) $ledger[$aw->badgeid]['seasons'][] = $se;
        }

        $stats = self::get_user_stats($userid);
        $categories = ['rank' => [], 'streak' => [], 'course' => [], 'activity' => [], 'special' => []];

        foreach ($all_badges as $b) {
            $has_earned = isset($ledger[$b->id]);
            $count = $has_earned ? $ledger[$b->id]['count'] : 0;
            $is_permanent = in_array($b->criteriatype, ['course', 'activity', 'streak']);
            
            $season_history = [];
            if ($has_earned && !$is_permanent) { 
                foreach ($ledger[$b->id]['seasons'] as $s) { $season_history[] = ['season_num' => $s]; } 
            }

            $criteria_text = '';
            if ($b->criteriatype === 'rank') { $criteria_text = 'Reach the ' . str_replace(' Scholar', '', $b->name) . ' Tier'; }
            if ($b->criteriatype === 'streak') { $criteria_text = 'Maintain a ' . $b->criteriaval . '-Day Streak'; }
            if ($b->criteriatype === 'course') { $criteria_text = 'Complete ' . $b->criteriaval . ' Courses'; }
            if ($b->criteriatype === 'activity') { $criteria_text = 'Complete ' . $b->criteriaval . ' Activities'; }
            if ($b->criteriatype === 'special') { $criteria_text = $b->description; }

            $badge_svg = self::generate_badge_svg($b->criteriatype, $b->badgetype, !$has_earned, $b->name);

            $badge_data = [
                'name'         => $b->name,
                'desc'         => $b->description,
                'criteria'     => $criteria_text,
                'badge_svg'    => $badge_svg,
                'count'        => $count,
                'is_multiple'  => $count > 1,
                'is_permanent' => $is_permanent,
                'history'      => $season_history,
                'has_history'  => !empty($season_history),
                'unlocked'     => $has_earned,
                'locked'       => !$has_earned,
            ];

            $categories[$b->criteriatype][] = $badge_data;
        }
        return ['categories' => $categories, 'stats' => $stats];
    }

    public static function generate_badge_svg(string $shape_type, string $tier, bool $locked, string $name = ''): string {
        $defs = '<defs>
            <linearGradient id="gb" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#d97706"/><stop offset="100%" stop-color="#92400e"/></linearGradient>
            <linearGradient id="gs" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#f3f4f6"/><stop offset="100%" stop-color="#9ca3af"/></linearGradient>
            <linearGradient id="gg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#fef08a"/><stop offset="100%" stop-color="#d97706"/></linearGradient>
            <linearGradient id="gp" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#cffafe"/><stop offset="100%" stop-color="#0891b2"/></linearGradient>
            <linearGradient id="gl" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#f3f4f6"/><stop offset="100%" stop-color="#d1d5db"/></linearGradient>
        </defs>';

        $fill = $locked ? 'url(#gl)' : "url(#g".substr($tier, 0, 1).")";
        $filter = $locked ? 'grayscale(100%) opacity(40%)' : 'drop-shadow(0px 8px 12px rgba(0,0,0,0.15))';
        $svg = "<svg viewBox='0 0 100 100' width='100%' height='100%' style='filter: {$filter};'>{$defs}";

        if ($shape_type === 'rank') {
            $svg .= "<path d='M50 5 L85 15 V45 C85 75 50 95 50 95 C50 95 15 75 15 45 V15 Z' fill='{$fill}' stroke='rgba(255,255,255,0.4)' stroke-width='2'/>";
            if ($tier === 'platinum') $svg .= "<path d='M 30 35 L 40 60 L 60 60 L 70 35 L 50 50 Z' fill='#ffffff' opacity='0.8'/>";
            else $svg .= "<polygon points='50,30 55,45 70,45 58,55 62,70 50,60 38,70 42,55 30,45 45,45' fill='#ffffff' opacity='0.7'/>";
        } elseif ($shape_type === 'streak') {
            $svg .= "<circle cx='50' cy='50' r='45' fill='{$fill}'/>";
            $svg .= "<circle cx='50' cy='50' r='25' fill='#ffffff' opacity='0.5'/>";
            $svg .= "<circle cx='50' cy='50' r='10' fill='{$fill}'/>";
            $svg .= "<path d='M50 50 L80 20 L85 25 L85 15 L75 15 Z' fill='#ffffff' opacity='0.9'/>";
        } elseif ($shape_type === 'course') {
            $svg .= "<rect x='25' y='15' width='50' height='75' rx='5' fill='{$fill}'/>";
            $svg .= "<rect x='40' y='10' width='20' height='10' rx='2' fill='#ffffff' opacity='0.8'/>";
            $svg .= "<path d='M35 40 L45 50 L65 30' fill='none' stroke='#ffffff' stroke-width='6' stroke-linecap='round' opacity='0.9'/>";
        } elseif ($shape_type === 'activity') {
            $svg .= "<circle cx='50' cy='40' r='25' fill='{$fill}'/>";
            $svg .= "<path d='M35 55 L35 70 L65 70 L65 55 Z' fill='{$fill}'/>";
            $svg .= "<path d='M40 70 L40 85 L60 85 L60 70 Z' fill='#ffffff' opacity='0.6'/>";
            $svg .= "<path d='M50 5 L50 10 M80 40 L85 40 M20 40 L15 40 M75 15 L70 20 M25 15 L30 20' stroke='{$fill}' stroke-width='4' stroke-linecap='round'/>";
        } elseif ($shape_type === 'special') {
            if ($name === 'Season Victor') {
                // Diamond Crown
                $svg .= "<path d='M10 40 L30 80 L70 80 L90 40 L70 10 L50 30 L30 10 Z' fill='url(#gp)' stroke='#06b6d4' stroke-width='3'/>";
                $svg .= "<polygon points='40,50 50,70 60,50 50,30' fill='#ffffff' opacity='0.9'/>";
            } elseif ($name === 'Weekly Champion') {
                // Gold Crown
                $svg .= "<path d='M15 35 L25 75 L75 75 L85 35 L65 50 L50 20 L35 50 Z' fill='url(#gg)' stroke='#d97706' stroke-width='3'/>";
                $svg .= "<circle cx='50' cy='60' r='6' fill='#ffffff' opacity='0.8'/>";
            } else {
                // Perfect Score Rosette
                $svg .= "<path d='M50 10 L60 20 L75 15 L70 30 L85 40 L70 50 L85 60 L70 70 L75 85 L60 80 L50 90 L40 80 L25 85 L30 70 L15 60 L30 50 L15 40 L30 30 L25 15 L40 20 Z' fill='{$fill}'/>";
                $svg .= "<circle cx='50' cy='50' r='18' fill='#ffffff' opacity='0.7'/>";
            }
        }
        $svg .= "</svg>";
        return $svg;
    }
}