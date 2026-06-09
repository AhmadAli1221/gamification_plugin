<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;

defined('MOODLE_INTERNAL') || die();

class challenge_manager {

    public static function get_daily_challenges(int $userid): array {
        global $DB;
        $today_midnight = usergetmidnight(time());

        $active_quests = $DB->get_records('block_gamification_chal_usr', ['userid' => $userid, 'date_assigned' => $today_midnight], 'id ASC');

        if (empty($active_quests)) {
            $xp_target = rand(3, 8) * 10;
            $source_target = rand(2, 4);

            $uni_types = [
                ['type' => 'universal_xp', 'name' => "Earn {$xp_target} XP today", 'val' => $xp_target],
                ['type' => 'universal_sources', 'name' => "Earn XP from {$source_target} distinct sources", 'val' => $source_target],
                ['type' => 'attendance', 'name' => 'Mark Daily Attendance', 'val' => 1]
            ];
            
            $uni = $uni_types[array_rand($uni_types)];
            self::insert_quest($userid, $uni['type'], $uni['name'], $uni['val'], 0, $today_midnight);

            $sql = "SELECT cm.id as cmid, m.name as modtype, cm.course as courseid, COALESCE(cmc.completionstate, 0) as state
                    FROM {course_modules} cm
                    JOIN {modules} m ON m.id = cm.module
                    JOIN {course} c ON c.id = cm.course
                    JOIN {enrol} e ON e.courseid = c.id
                    JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = ?
                    LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = ue.userid
                    WHERE cm.visible = 1 AND cm.deletioninprogress = 0 AND c.visible = 1 AND cm.completion > 0 
                      AND m.name IN ('assign', 'quiz', 'scorm', 'lesson', 'page', 'forum', 'url')";
            
            $all_mods = $DB->get_records_sql($sql, [$userid]);
            $incomplete = []; $completed = [];
            
            foreach ($all_mods as $m) {
                if ($m->state == 0) $incomplete[] = $m; else $completed[] = $m;
            }
            shuffle($incomplete); shuffle($completed);

            self::assign_sniper_slot($userid, $incomplete, $completed, $today_midnight, 'Earn 50 XP today', 50);
            self::assign_sniper_slot($userid, $incomplete, $completed, $today_midnight, 'Earn XP from 3 distinct sources', 3);

            $active_quests = $DB->get_records('block_gamification_chal_usr', ['userid' => $userid, 'date_assigned' => $today_midnight], 'id ASC');
        }
        return $active_quests;
    }

    private static function assign_sniper_slot($userid, &$incomplete, &$completed, $date, $fallback_name, $fallback_val) {
        if (!empty($incomplete)) {
            $target = array_shift($incomplete);
            $modinfo = get_fast_modinfo($target->courseid);
            $instancename = $modinfo->get_cm($target->cmid)->name;
            self::insert_quest($userid, $target->modtype, "Complete " . ucfirst($target->modtype) . ": " . $instancename, 1, $target->cmid, $date);
        } elseif (!empty($completed)) {
            $target = array_shift($completed);
            $modinfo = get_fast_modinfo($target->courseid);
            $instancename = $modinfo->get_cm($target->cmid)->name;
            self::insert_quest($userid, $target->modtype . '_review', "Review " . ucfirst($target->modtype) . ": " . $instancename, 1, $target->cmid, $date);
        } else {
            self::insert_quest($userid, 'universal_xp', $fallback_name, $fallback_val, 0, $date);
        }
    }

    private static function insert_quest($userid, $type, $name, $val, $cmid, $date) {
        global $DB;
        $q = new \stdClass(); $q->userid = $userid; $q->action_type = $type; $q->task_name = $name; $q->target_val = $val; $q->progress = 0; $q->status = 0; $q->cmid = $cmid; $q->date_assigned = $date;
        $DB->insert_record('block_gamification_chal_usr', $q);
    }

    public static function process_event(int $userid, string $action_type, int $points, int $cmid = 0): void {
        global $DB;
        $active_quests = self::get_daily_challenges($userid);
        if (empty($active_quests)) return;

        foreach ($active_quests as $q) {
            if ($q->status > 0) continue; 
            $matched = false;
            
            if ($q->action_type === 'universal_xp') { $q->progress += $points; $matched = true; }
            elseif ($q->action_type === 'universal_sources') {
                $midnight = usergetmidnight(time());
                $distinct_sources = $DB->count_records_sql("SELECT COUNT(DISTINCT eventname) FROM {block_gamification_xplog} WHERE userid = ? AND timecreated >= ?", [$userid, $midnight]);
                if ($q->progress < $distinct_sources) { $q->progress = $distinct_sources; $matched = true; }
            }
            elseif ($q->cmid > 0 && $q->cmid == $cmid) { $q->progress = $q->target_val; $matched = true; }
            elseif ($q->action_type === $action_type && $q->cmid == 0) { $q->progress += 1; $matched = true; }

            if ($matched) {
                if ($q->progress >= $q->target_val) { $q->progress = $q->target_val; $q->status = 1; }
                $update = new \stdClass(); $update->id = $q->id; $update->progress = $q->progress; $update->status = $q->status;
                $DB->update_record('block_gamification_chal_usr', $update);
            }
        }
    }

    public static function claim_level_reward(int $userid, int $level): void {
        global $DB;
        $current_xp = $DB->get_field_sql('SELECT SUM(totalxp) FROM {block_gamification_totals} WHERE userid = ?', [$userid]);
        $level_data = \block_gamification\level_manager::get_level_data($current_xp ?: 0);
        
        if ($level_data->level >= $level && $level % 5 == 0) {
            $exists = $DB->record_exists('block_gamification_lvl_rwds', ['userid' => $userid, 'level' => $level]);
            if (!$exists) {
                $r = new \stdClass(); $r->userid = $userid; $r->level = $level; $r->timeclaimed = time();
                $DB->insert_record('block_gamification_lvl_rwds', $r);
                
                // Level Milestone ALWAYS guarantees an epic item drop (skips the 60% empty chance)
                self::execute_loot_table($userid, false, true); 
            }
        }
    }

    public static function simulate_loot_drop(int $userid): void {
        self::execute_loot_table($userid, true, false);
    }

    public static function claim_next_reward(int $userid): bool {
        global $DB, $SESSION;
        // ... (Keep existing quest counting logic)
        $quests = self::get_daily_challenges($userid);
        $claims_made = 0; $ready_quest = null;

        foreach ($quests as $q) {
            if ($q->status == 2) $claims_made++;
            if ($q->status == 1 && !$ready_quest) $ready_quest = $q;
        }

        if ($ready_quest) {
            $ready_quest->status = 2;
            $DB->update_record('block_gamification_chal_usr', $ready_quest);
            $claims_made++; 

            $reward_xp = 0; $human_task = "";
            if ($claims_made == 1) { $reward_xp = 5; $human_task = "Daily Quest Reward 1"; } 
            elseif ($claims_made == 2) { $reward_xp = 10; $human_task = "Daily Quest Reward 2"; }

            if ($claims_made < 3) { self::award_xp($userid, $reward_xp, 'daily_quest_claim', $human_task); }
            if ($claims_made == 3) { self::execute_loot_table($userid, false, false); }
            return true;
        }
        return false;
    }

    private static function execute_loot_table(int $userid, bool $is_debug, bool $force_item) {
        global $DB, $SESSION;

        $roll = rand(1, 100);
        if ($force_item) $roll = rand(61, 100); 

        $drop_type = ''; $drop_msg = ''; $is_epic = false; $target_item = '';
        
        if ($roll <= 60) {
        } elseif ($roll <= 75) {
            $drop_type = 'freeze_coupon'; $drop_msg = 'You found a Frost Core in the chest!';
        } elseif ($roll <= 85) {
            $drop_type = 'double_xp'; $drop_msg = 'You found a Scholar\'s Elixir in the chest!';
        } elseif ($roll <= 93) {
            $drop_type = 'cheat_sheet'; $drop_msg = 'You found a Premium Vault Pass in the chest!';
        } elseif ($roll <= 98) {
            $drop_type = 'quiz_attempt'; $drop_msg = 'You found a Second Wind Token in the chest!';
        } else {
            // FIXED: If all VIP courses are owned, drop a "Blank" Master Key so the user can still sell it for 500 XP!
            $vip_courses = explode(',', get_config('block_gamification', 'vip_courses'));
            $unowned = [];
            foreach ($vip_courses as $cid) {
                $cid = (int)trim($cid);
                if ($cid > 0 && !\block_gamification\reward_manager::is_user_enrolled($userid, $cid)) $unowned[] = $cid;
            }
            $drop_type = 'vip_key';
            $is_epic = true;
            if (!empty($unowned)) {
                $target_item = $unowned[array_rand($unowned)]; 
                $course_name = $DB->get_field('course', 'fullname', ['id' => $target_item]);
                $drop_msg = 'LEGENDARY LOOT! You found the Master Key for: ' . $course_name;
            } else {
                $drop_msg = 'LEGENDARY LOOT! You found a Blank Master Key (Sell for 500 XP)!';
            }
        }

        $base_xp = $is_debug ? 0 : 50;
        if (!$drop_type && !$is_debug) $base_xp += 30; 

        if ($base_xp > 0) self::award_xp($userid, $base_xp, 'daily_treasure_box', "Daily Treasure Looted!");

        $item_svg = '';
        if ($drop_type) {
            $reward_def = $DB->get_record('block_gamification_rewards', ['reward_type' => $drop_type]);
            if ($reward_def) {
                \block_gamification\reward_manager::debug_grant_item($userid, $reward_def->id, $target_item);
                
                $log = new \stdClass(); $log->userid = $userid; $log->courseid = 0; $log->eventname = 'loot_drop_' . $drop_type; $log->points = 0; $log->timecreated = time();
                $DB->insert_record('block_gamification_xplog', $log);

                if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                $SESSION->gamification_alerts[] = ['points' => '🎁 LOOT DROP!', 'task' => $drop_msg];
                $item_svg = self::get_icon_svg($reward_def->icon, $is_epic);
            }
        }

        if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
        $svg_to_show = $item_svg ? $item_svg : self::get_chest_svg();
        $SESSION->gamification_alerts[] = ['type' => 'unlock', 'task' => $is_epic ? 'LEGENDARY ITEM!' : 'Treasure Opened', 'svg' => $svg_to_show, 'is_epic' => $is_epic];
    }

    private static function award_xp(int $userid, int $points, string $eventname, string $human_task): void {
        global $DB, $SESSION;
        $now = time();
        $log = new \stdClass(); $log->userid = $userid; $log->courseid = 0; $log->eventname = $eventname; $log->points = $points; $log->timecreated = $now;
        $DB->insert_record('block_gamification_xplog', $log);

        $totalrecord = $DB->get_record('block_gamification_totals', ['userid' => $userid, 'courseid' => 0]);
        if ($totalrecord) {
            $totalrecord->totalxp += $points; $totalrecord->timemodified = $now;
            $DB->update_record('block_gamification_totals', $totalrecord);
        } else {
            $newtotal = new \stdClass(); $newtotal->userid = $userid; $newtotal->courseid = 0; $newtotal->totalxp = $points; $newtotal->timemodified = $now;
            $DB->insert_record('block_gamification_totals', $newtotal);
        }
        
        if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
        $SESSION->gamification_alerts[] = ['points' => "+{$points} XP", 'task' => $human_task];
    }

    private static function get_icon_svg(string $fa_icon, bool $is_epic): string {
        $color = $is_epic ? '#fbbf24' : '#4361ee';
        $glow = $is_epic ? 'drop-shadow(0 0 15px rgba(251,191,36,0.8))' : 'drop-shadow(0 4px 6px rgba(0,0,0,0.2))';
        // Generates a sleek circle with the item icon inside
        return "<svg viewBox='0 0 100 100' style='filter: {$glow};'>
            <circle cx='50' cy='50' r='45' fill='{$color}'/>
            <circle cx='50' cy='50' r='38' fill='none' stroke='#ffffff' stroke-width='2' stroke-dasharray='4 4' opacity='0.5'/>
            <text x='50' y='65' font-family='FontAwesome' font-size='40' fill='#ffffff' text-anchor='middle'>&#xf06b;</text>
        </svg>"; // Note: Fallback to gift icon natively in SVG.
    }

    private static function get_chest_svg(): string {
        return "<svg viewBox='0 0 100 100' style='filter: drop-shadow(0px 8px 12px rgba(251,191,36,0.4));'>
            <path d='M15 45 L85 45 L80 85 L20 85 Z' fill='#b45309'/>
            <path d='M10 45 C 10 20, 90 20, 90 45 Z' fill='#d97706'/>
            <rect x='42' y='40' width='16' height='10' rx='2' fill='#fef08a'/>
            <circle cx='50' cy='45' r='2' fill='#92400e'/>
            <path d='M25 45 L25 85 M40 45 L40 85 M60 45 L60 85 M75 45 L75 85' stroke='#92400e' stroke-width='2'/>
            <path d='M25 25 C35 15, 65 15, 75 25' stroke='#fef08a' stroke-width='2' fill='none'/>
        </svg>";
    }
}