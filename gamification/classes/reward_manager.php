<?php
// This file is part of Moodle - http://moodle.org/
namespace block_gamification;
defined('MOODLE_INTERNAL') || die();

class reward_manager {

    public static function get_user_buffs(int $userid): \stdClass {
        global $DB;
        $buffs = $DB->get_record('block_gamification_buffs', ['userid' => $userid]);
        if (!$buffs) {
            $buffs = new \stdClass(); $buffs->userid = $userid; $buffs->freeze_charges = 0; $buffs->double_xp_until = 0;
            $buffs->id = $DB->insert_record('block_gamification_buffs', $buffs);
        }
        if ($buffs->double_xp_until > 0 && time() > $buffs->double_xp_until) {
            $buffs->double_xp_until = 0; $DB->update_record('block_gamification_buffs', $buffs);
        }
        return $buffs;
    }

    public static function debug_grant_item(int $userid, int $rewardid, string $target_item = ''): void {
        global $DB;
        $inv = new \stdClass(); $inv->userid = $userid; $inv->rewardid = $rewardid; $inv->status = 0;   
        if ($target_item) $inv->target_item = $target_item;
        $inv->timecreated = time();
        $DB->insert_record('block_gamification_rwd_usr', $inv);
    }

    public static function consume_item(int $userid, int $inventory_id, string $action = 'use', string $extra_id = ''): bool {
        global $DB, $SESSION;

        $item = $DB->get_record('block_gamification_rwd_usr', ['id' => $inventory_id, 'userid' => $userid, 'status' => 0]);
        if (!$item) {
            if ($inventory_id === 0 && $action === 'use_vault') {
                $rdef = $DB->get_record('block_gamification_rewards', ['reward_type' => 'cheat_sheet']);
                $item = $DB->get_record('block_gamification_rwd_usr', ['rewardid' => $rdef->id, 'userid' => $userid, 'status' => 0], '*', IGNORE_MULTIPLE);
                if (!$item) return false;
            } else { return false; }
        }

        $reward_def = $DB->get_record('block_gamification_rewards', ['id' => $item->rewardid]);
        if (!$reward_def) return false;

        $buffs = self::get_user_buffs($userid);

        // --- THE RECHECK ROUTE ---
        if ($action === 'recheck') {
            if ($reward_def->reward_type !== 'vip_key') return false;
            
            $vip_courses = explode(',', get_config('block_gamification', 'vip_courses'));
            $unowned = [];
            foreach ($vip_courses as $cid) {
                $cid = (int)trim($cid);
                if ($cid > 0 && !self::is_user_enrolled($userid, $cid)) $unowned[] = $cid;
            }
            if (!empty($unowned)) {
                $item->target_item = $unowned[array_rand($unowned)];
                $DB->update_record('block_gamification_rwd_usr', $item);
                if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                $SESSION->gamification_alerts[] = ['points' => '🔑 Course Found', 'task' => 'Key successfully associated with a new VIP course!'];
                return true;
            }
            return false;
        }

        // --- THE SELL ROUTE ---
        if ($action === 'sell') {
            $points = ($reward_def->reward_type === 'vip_key') ? 500 : 50; 
            
            $now = time();
            $log = new \stdClass(); $log->userid = $userid; $log->courseid = 0; $log->eventname = 'sold_item'; $log->points = $points; $log->timecreated = $now;
            $DB->insert_record('block_gamification_xplog', $log);

            $totalrecord = $DB->get_record('block_gamification_totals', ['userid' => $userid, 'courseid' => 0]);
            if ($totalrecord) {
                $totalrecord->totalxp += $points; $totalrecord->timemodified = $now; $DB->update_record('block_gamification_totals', $totalrecord);
            } else {
                $newtotal = new \stdClass(); $newtotal->userid = $userid; $newtotal->courseid = 0; $newtotal->totalxp = $points; $newtotal->timemodified = $now;
                $DB->insert_record('block_gamification_totals', $newtotal);
            }
            if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
            $SESSION->gamification_alerts[] = ['points' => "+{$points} XP", 'task' => 'Sold: ' . $reward_def->name];
            
            $item->status = 2; 

        // --- THE USE ROUTE ---
        } else {
            switch ($reward_def->reward_type) {
                case 'freeze_coupon':
                    if ($buffs->freeze_charges >= 2) return false; 
                    $buffs->freeze_charges++; $DB->update_record('block_gamification_buffs', $buffs);
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    $SESSION->gamification_alerts[] = ['points' => '❄️ +1 Freeze', 'task' => 'Streak Freeze slot refilled! Slots: ' . $buffs->freeze_charges . '/2'];
                    break;

                case 'double_xp':
                    $current_end = ($buffs->double_xp_until > time()) ? $buffs->double_xp_until : time();
                    $buffs->double_xp_until = $current_end + 21600; // 6 Hours
                    $DB->update_record('block_gamification_buffs', $buffs);
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    $SESSION->gamification_alerts[] = ['points' => '⚗️ 2× XP', 'task' => 'Double XP active! +6 hours added.'];
                    break;

                case 'quiz_attempt':
                    $qid = (int)$extra_id;
                    if ($qid < 1 || !self::grant_extra_quiz_attempt($userid, $qid)) return false;
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    $quiz = $DB->get_record('quiz', ['id' => $qid]);
                    $SESSION->gamification_alerts[] = ['points' => '🔄 +1 Attempt', 'task' => 'Extra attempt granted on: ' . ($quiz ? $quiz->name : 'Quiz')];
                    break;

                case 'vip_key':
                    $vip_courseid = (int)$item->target_item;
                    if (!$vip_courseid || !self::grant_vip_access($userid, $vip_courseid)) return false;
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    $SESSION->gamification_alerts[] = ['points' => '🔑 VIP', 'task' => 'VIP course access unlocked! Welcome to the inner circle.'];
                    break;

                case 'cheat_sheet':
                    if (empty($extra_id) && empty($item->target_item)) {
                        $vault_raw = get_config('block_gamification', 'vault_links') ?: '';
                        $vault_lines = array_filter(explode("\n", str_replace("\r", "", $vault_raw)));
                        if (!empty($vault_lines)) {
                            $parts = explode('|', array_values($vault_lines)[0]);
                            $extra_id = md5(trim($parts[1]));
                        } else { return false; }
                    }
                    $item->target_item = $extra_id ?: $item->target_item; 
                    if (!isset($SESSION->gamification_alerts)) $SESSION->gamification_alerts = [];
                    $SESSION->gamification_alerts[] = ['points' => '📂 Vault', 'task' => 'Vault Link unlocked!'];
                    break;
            }
            $item->status = 1; 
        }

        $item->timeconsumed = time();
        return $DB->update_record('block_gamification_rwd_usr', $item);
    }

    private static function grant_extra_quiz_attempt(int $userid, int $quizid): bool {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $quizid]);
        if (!$quiz || $quiz->attempts == 0) return false;

        $override = $DB->get_record('quiz_overrides', ['quiz' => $quizid, 'userid' => $userid]);
        if ($override) {
            $override->attempts = ((int) $override->attempts) + 1; $DB->update_record('quiz_overrides', $override);
        } else {
            $new_override = new \stdClass(); $new_override->quiz = $quizid; $new_override->userid = $userid; $new_override->attempts = (int) $quiz->attempts + 1;
            $DB->insert_record('quiz_overrides', $new_override);
        }
        return true;
    }

    public static function is_user_enrolled(int $userid, int $courseid): bool {
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return ($context && is_enrolled($context, $userid));
    }

    private static function grant_vip_access(int $userid, int $courseid): bool {
        global $DB;
        
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) return false;

        $enrol_plugin = enrol_get_plugin('manual');
        if (!$enrol_plugin) return false;

        $enrol_instances = enrol_get_instances($courseid, true);
        $manual_instance = null;
        foreach ($enrol_instances as $instance) {
            if ($instance->enrol === 'manual') { $manual_instance = $instance; break; }
        }
        
        if (!$manual_instance) {
            $course_record = $DB->get_record('course', ['id' => $courseid]);
            if (!$course_record) return false;
            $enrol_plugin->add_default_instance($course_record);
            $manual_instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        }

        // --- CRITICAL FIX: EXPLICIT ROLE ASSIGNMENT ---
        // Grab the manual enrolment role, but fallback to 'student' if the admin left it blank.
        $roleid = $manual_instance->roleid;
        if (empty($roleid) || $roleid == 0) {
            $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        }
        
        // 1. Enrol the user and force the role assignment
        if (!is_enrolled($context, $userid)) {
            $enrol_plugin->enrol_user($manual_instance, $userid, $roleid);
        } else {
            // If they are enrolled but lack the role (from previous buggy attempts)
            if ($roleid) {
                role_assign($roleid, $userid, $context->id);
            }
        }

        // 2. Grant 'viewhiddencourses' specifically to that Role in this Course Context
        if ($roleid) {
            assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $roleid, $context->id, true);
            $context->mark_dirty(); // Force Moodle to reload permissions instantly
        }
        
        return true;
    }

    public static function get_quizzes_with_no_attempts(int $userid): array {
        global $DB;
        $sql = "SELECT q.id AS quizid, MAX(q.name) AS name, MAX(q.attempts) AS base_max, MAX(cm.id) AS cmid, MAX(c.shortname) AS course_name, COUNT(qa.id) AS used_attempts, MAX(COALESCE(qo.attempts, q.attempts)) AS effective_max
                FROM {quiz} q
                JOIN {course_modules} cm ON cm.instance = q.id
                JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                JOIN {course} c ON c.id = q.course
                JOIN {enrol} e ON e.courseid = c.id
                JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = :uid1
                LEFT JOIN {quiz_attempts} qa ON qa.quiz = q.id AND qa.userid = :uid2 AND qa.state <> 'abandoned'
                LEFT JOIN {quiz_overrides} qo ON qo.quiz = q.id AND qo.userid = :uid3
                WHERE q.attempts > 0 AND cm.visible = 1 AND cm.deletioninprogress = 0 AND c.visible = 1
                GROUP BY q.id
                HAVING COUNT(qa.id) >= MAX(COALESCE(qo.attempts, q.attempts))
                ORDER BY course_name, name";

        $records = $DB->get_records_sql($sql, ['uid1' => $userid, 'uid2' => $userid, 'uid3' => $userid]);
        $quizzes = [];
        if ($records) {
            foreach ($records as $r) {
                $quizzes[] = ['quizid' => (int)$r->quizid, 'cmid' => (int)$r->cmid, 'name' => $r->name, 'course_name' => $r->course_name, 'used' => (int)$r->used_attempts, 'max' => (int)$r->effective_max];
            }
        }
        return $quizzes;
    }

    public static function get_rewards_ui_data(int $userid): array {
        global $DB, $CFG, $SESSION;

        $catalog   = $DB->get_records('block_gamification_rewards', null, 'id ASC');
        $buffs     = self::get_user_buffs($userid);

        $sql = "SELECT ru.*, r.name, r.description, r.reward_type, r.icon
                FROM {block_gamification_rwd_usr} ru
                JOIN {block_gamification_rewards} r ON r.id = ru.rewardid
                WHERE ru.userid = ? AND ru.status = 0 ORDER BY ru.timecreated DESC";
        $inventory = $DB->get_records_sql($sql, [$userid]);

        $quizzes_no_attempts = self::get_quizzes_with_no_attempts($userid);

        $shop_items = [];
        foreach ($catalog as $c) {
            $shop_items[] = ['id' => $c->id, 'name' => $c->name, 'desc' => $c->description, 'icon' => $c->icon];
        }

        $grouped_inv = [];
        $vault_passes_count = 0;

        foreach ($inventory as $i) {
            $is_vip = ($i->reward_type === 'vip_key');
            $is_vault = ($i->reward_type === 'cheat_sheet');
            
            if ($is_vault) $vault_passes_count++;

            $group_key = $is_vip ? 'vip_' . $i->id : $i->reward_type;

            if (!isset($grouped_inv[$group_key])) {
                $grouped_inv[$group_key] = [
                    'invid' => (int)$i->id, 
                    'name' => $i->name,
                    'desc' => $i->description,
                    'icon' => $i->icon,
                    'reward_type' => $i->reward_type,
                    'target_item' => $i->target_item,
                    'count' => 0,
                    'is_freeze_coupon' => false,
                    'is_quiz_token' => false,
                    'is_vip_key' => false,
                    'is_elixir' => false,
                    'is_cheat_sheet' => false,
                ];
            }
            $grouped_inv[$group_key]['count']++;
            
            if ($i->reward_type === 'freeze_coupon') $grouped_inv[$group_key]['is_freeze_coupon'] = true;
            if ($i->reward_type === 'double_xp') $grouped_inv[$group_key]['is_elixir'] = true;
            if ($i->reward_type === 'quiz_attempt') $grouped_inv[$group_key]['is_quiz_token'] = true;
            if ($i->reward_type === 'vip_key') $grouped_inv[$group_key]['is_vip_key'] = true;
            if ($i->reward_type === 'cheat_sheet') $grouped_inv[$group_key]['is_cheat_sheet'] = true;
        }

        $inv_items = [];
        foreach ($grouped_inv as $k => $item) {
            $can_use = true; $can_sell = false; $sell_points = 50;

            if ($item['is_freeze_coupon']) {
                if ($buffs->freeze_charges >= 2) $can_use = false;
                $can_sell = true;
            }
            if ($item['is_elixir']) $can_sell = true;
            if ($item['is_quiz_token']) $can_use = !empty($quizzes_no_attempts);
            
            if ($item['is_vip_key']) {
                $can_sell = true;
                $sell_points = 500; 
                $cid = (int)$item['target_item'];
                
                $item['name'] = "Master Key";
                if ($cid > 0) {
                    $cname = $DB->get_field('course', 'fullname', ['id' => $cid]);
                    if ($cname) $item['name'] .= ": " . $cname;
                } else {
                    $item['name'] .= " (Blank)";
                }
                
                $item['vip_course_url'] = $cid > 0 ? (new \moodle_url('/course/view.php', ['id' => $cid]))->out(false) : '';
                $item['vip_enrolled'] = false;
                $item['vip_no_course'] = ($cid <= 0);

                if (!$item['vip_no_course']) {
                    $vip_ctx = \context_course::instance($cid, IGNORE_MISSING);
                    if ($vip_ctx && is_enrolled($vip_ctx, $userid)) {
                        $item['vip_enrolled'] = true;
                        $can_use = false; 
                    }
                }
            }

            $item['can_use'] = $can_use;
            $item['can_sell'] = $can_sell;
            $item['sell_points'] = $sell_points;
            $item['has_multiple'] = $item['count'] > 1;
            
            if ($item['is_quiz_token']) {
                $item['has_quizzes'] = !empty($quizzes_no_attempts);
                $item['no_quizzes'] = empty($quizzes_no_attempts);
                $item['quizzes'] = array_values($quizzes_no_attempts);
            }

            if (!$item['is_cheat_sheet']) $inv_items[] = $item;
        }

        $vault_raw = get_config('block_gamification', 'vault_links') ?: '';
        $vault_lines = array_filter(explode("\n", str_replace("\r", "", $vault_raw)));
        
        $consumed_vault_sql = "SELECT ru.id, ru.target_item FROM {block_gamification_rwd_usr} ru
                               JOIN {block_gamification_rewards} r ON r.id = ru.rewardid
                               WHERE ru.userid = ? AND ru.status = 1 AND r.reward_type = 'cheat_sheet'";
        $unlocked_raw = $DB->get_records_sql($consumed_vault_sql, [$userid]);
        $unlocked_hashes = [];
        foreach ($unlocked_raw as $ur) { $unlocked_hashes[] = $ur->target_item; }

        $vault_links = [];
        $total_vault_items = 0; $unlocked_vault_items = 0;

        foreach ($vault_lines as $line) {
            $parts = explode('|', $line);
            if (count($parts) >= 2) {
                $total_vault_items++;
                $name = trim($parts[0]);
                $url = trim($parts[1]);
                $hash = md5($url); 
                
                $is_unlocked = in_array($hash, $unlocked_hashes);
                if ($is_unlocked) $unlocked_vault_items++;

                $vault_links[] = [
                    'name' => $name, 'url' => $url, 'hash' => $hash, 'unlocked' => $is_unlocked, 'locked' => !$is_unlocked
                ];
            }
        }

        $all_vault_unlocked = ($total_vault_items > 0 && $unlocked_vault_items >= $total_vault_items);
        $vault_pass_inv_id = isset($grouped_inv['cheat_sheet']) ? $grouped_inv['cheat_sheet']['invid'] : 0;

        $courses = enrol_get_users_courses($userid, true, 'id, fullname, visible');
        $certs   = [];
        foreach ($courses as $c) {
            if ($c->id == 1 || !$c->visible) continue;
            $completed = $DB->get_field('course_completions', 'timecompleted', ['course' => $c->id, 'userid' => $userid]);
            $certs[] = [
                'courseid' => (int)$c->id, 'name' => $c->fullname, 'unlocked' => ($completed > 0), 'locked' => empty($completed),
            ];
        }

        $alerts = []; $celebrations = [];
        if (!empty($SESSION->gamification_alerts)) {
            foreach ($SESSION->gamification_alerts as $alert) {
                if (isset($alert['type']) && $alert['type'] === 'unlock') $celebrations[] = $alert; else $alerts[] = $alert; 
            }
            $SESSION->gamification_alerts = [];
        }

        return [
            'shop_items'         => $shop_items,
            'inventory'          => $inv_items,
            'has_inventory'      => !empty($inv_items),
            'certificates'       => $certs,
            'has_certs'          => !empty($certs),
            'freeze_count'       => (int) $buffs->freeze_charges,
            'has_double_xp'      => ($buffs->double_xp_until > time()),
            'double_xp_until'    => (int) $buffs->double_xp_until,
            'vault_links'        => $vault_links,
            'has_vault_links'    => !empty($vault_links),
            'vault_passes'       => $vault_passes_count,
            'has_vault_passes'   => $vault_passes_count > 0,
            'vault_pass_invid'   => $vault_pass_inv_id,
            'all_vault_unlocked' => $all_vault_unlocked,
            'total_vault'        => $total_vault_items,
            'unlocked_vault'     => $unlocked_vault_items,
            
            'alerts'             => $alerts,
            'has_alerts'         => !empty($alerts),
            'celebrations'       => $celebrations,
            'has_celebrations'   => !empty($celebrations),
            
            'wwwroot'            => $CFG->wwwroot,
            'sesskey'            => sesskey(),
        ];
    }
}