<?php
// This file is part of Moodle - http://moodle.org/

class block_gamification extends block_base {
    
    public function init() {
        $this->title = get_string('gamification', 'block_gamification');
    }
    
    public function has_config() { 
        return true; 
    }

    public function get_content() {
        if ($this->content !== null) return $this->content;

        global $USER, $DB, $OUTPUT, $SESSION, $PAGE, $CFG;
        $this->content = new stdClass();
        
        if (!isloggedin() || isguestuser()) { $this->content->text = ''; return $this->content; }

        $current_xp_sum = $DB->get_field_sql('SELECT SUM(totalxp) FROM {block_gamification_totals} WHERE userid = ?', [$USER->id]);
        $current_xp = $current_xp_sum ? (int)$current_xp_sum : 0;
        $level_data = \block_gamification\level_manager::get_level_data($current_xp);
        
        $streak_record = $DB->get_record('block_gamification_streaks', ['userid' => $USER->id]);
        $current_streak = $streak_record ? (int)$streak_record->streak : 0;

        $buffs = \block_gamification\reward_manager::get_user_buffs($USER->id);
        $has_double_xp = ($buffs->double_xp_until > time());

        // --- DUOLINGO 7-DAY STREAK TRACKER ---
        $midnight = usergetmidnight(time());
        $attendance_marked = $DB->record_exists_select('block_gamification_xplog', "userid = ? AND eventname = 'daily_attendance' AND timecreated >= ?", [$USER->id, $midnight]);

        $week_days = [];
        $start_of_week = strtotime('last monday midnight', $midnight);
        if (date('w', $midnight) == 1) $start_of_week = $midnight;
        
        $day_names = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
        
        // Ensure "Protected" UI only shows if a freeze was explicitly consumed in the last 48 hours
        $has_frozen_streak = $DB->record_exists_select('block_gamification_xplog', "userid = ? AND eventname = 'streak_frozen' AND timecreated >= ?", [$USER->id, time() - 172800]);

        for ($i = 0; $i < 7; $i++) {
            $day_mid = $start_of_week + ($i * 86400);
            $is_today = ($day_mid == $midnight);
            $is_future = ($day_mid > $midnight);
            
            $status = 'missed';
            if ($is_future) $status = 'future';
            elseif ($is_today) $status = 'pending';

            $has_activity = $DB->record_exists_select('block_gamification_xplog', "userid = ? AND timecreated >= ? AND timecreated < ? AND eventname != 'streak_frozen'", [$USER->id, $day_mid, $day_mid + 86400]);
            $has_freeze = $DB->record_exists_select('block_gamification_xplog', "userid = ? AND timecreated >= ? AND timecreated < ? AND eventname = 'streak_frozen'", [$USER->id, $day_mid, $day_mid + 86400]);

            if ($has_activity) $status = 'done';
            elseif ($has_freeze) $status = 'frozen';
            if ($is_today && $status == 'pending' && $has_activity) $status = 'done'; 

            $week_days[] = [
                'name' => $day_names[$i], 'is_done' => $status === 'done', 'is_frozen' => $status === 'frozen',
                'is_missed' => $status === 'missed', 'is_today' => $is_today, 'is_pending' => $status === 'pending'
            ];
        }

        // --- CANDY CRUSH LEVEL MAP LOGIC ---
        // Dynamically shift the map so unclaimed rewards are always visible
        $start_level = $level_data->level;
        $unclaimed_rewards = [];
        for ($l = 5; $l <= $level_data->level; $l += 5) {
            if (!$DB->record_exists('block_gamification_lvl_rwds', ['userid' => $USER->id, 'level' => $l])) {
                $unclaimed_rewards[] = $l;
            }
        }
        if (!empty($unclaimed_rewards)) {
            $start_level = min($unclaimed_rewards); // Frame view around the pending claim!
        } else {
            $rem = $level_data->level % 5;
            $start_level = max(1, $level_data->level - $rem);
        }

        $path_nodes = [];
        for ($i = 0; $i < 5; $i++) {
            $lvl = $start_level + $i;
            if ($lvl > 100) break;
            
            $is_reward = ($lvl % 5 == 0);
            $is_claimed = $is_reward ? $DB->record_exists('block_gamification_lvl_rwds', ['userid' => $USER->id, 'level' => $lvl]) : false;
            $is_current = ($lvl == $level_data->level);
            $is_passed = ($lvl < $level_data->level);
            $is_locked = ($lvl > $level_data->level);
            
            // A node is strictly "Claimable" if it's a reward, within your level, and not claimed yet
            $is_claimable = ($is_reward && !$is_locked && !$is_claimed);
            if ($is_claimable) { $is_current = false; $is_passed = false; } // Override UI states so it glows

            $path_nodes[] = [
                'level' => $lvl, 'is_current' => $is_current, 'is_passed' => $is_passed, 'is_locked' => $is_locked,
                'is_reward' => $is_reward, 'is_claimable' => $is_claimable, 'is_last' => ($i == 4 || $lvl == 100)
            ];
        }

        // --- HISTORY & LOG PARSING ---
        $sql = "SELECT id, eventname, points, timecreated, courseid FROM {block_gamification_xplog} WHERE userid = ? ORDER BY timecreated DESC";
        $raw_logs = $DB->get_records_sql($sql, [$USER->id], 0, 8); 
        $history = [];
        
        foreach ($raw_logs as $log) {
            $clean_task = 'Activity Completed'; $icon = 'fa-star'; $icon_bg = 'bg-secondary'; $mod_badge = '';
            
            if (strpos($log->eventname, '\core\event\user_loggedin') !== false) { $clean_task = 'Daily Login'; $icon = 'fa-sign-in'; $icon_bg = 'bg-info'; } 
            elseif ($log->eventname === 'daily_attendance') { $clean_task = 'Daily Attendance'; $icon = 'fa-hand-paper-o'; $icon_bg = 'bg-success'; } 
            elseif ($log->eventname === 'daily_quest_claim') { $clean_task = 'Daily Quest Reward'; $icon = 'fa-map-o'; $icon_bg = 'bg-warning text-dark'; } 
            elseif ($log->eventname === 'daily_treasure_box') { $clean_task = 'Treasure Box Unlocked'; $icon = 'fa-gift'; $icon_bg = 'bg-warning text-dark'; } 
            elseif ($log->eventname === 'streak_frozen') { $clean_task = 'Streak Frozen'; $icon = 'fa-snowflake-o'; $icon_bg = 'bg-info'; } 
            elseif ($log->eventname === 'sold_item') { $clean_task = 'Item Sold'; $icon = 'fa-money'; $icon_bg = 'bg-dark'; } 
            // New Explicit Loot Drop Logging
            elseif (strpos($log->eventname, 'loot_drop_') === 0) {
                $item_type = str_replace('loot_drop_', '', $log->eventname);
                $clean_task = 'Reward Item Found'; $icon = 'fa-gift'; $icon_bg = 'bg-primary';
                if ($item_type == 'freeze_coupon') { $clean_task = 'Found Frost Core'; $icon = 'fa-snowflake-o'; }
                if ($item_type == 'double_xp') { $clean_task = 'Found Scholar\'s Elixir'; $icon = 'fa-flask'; $icon_bg = 'bg-warning text-dark'; }
                if ($item_type == 'cheat_sheet') { $clean_task = 'Found Vault Pass'; $icon = 'fa-folder-open'; }
                if ($item_type == 'quiz_attempt') { $clean_task = 'Found Second Wind'; $icon = 'fa-refresh'; }
                if ($item_type == 'vip_key') { $clean_task = 'Found Master Key'; $icon = 'fa-key'; $icon_bg = 'bg-danger'; }
            }
            elseif (strpos($log->eventname, '\mod_quiz\event\attempt_submitted') !== false) { $clean_task = 'Quiz Submission'; $icon = 'fa-check-square-o'; $icon_bg = 'bg-success'; $mod_badge = 'Quiz'; } 
            elseif (strpos($log->eventname, ':') !== false) {
                list($event_namespace, $cmid) = explode(':', $log->eventname);
                if ($log->courseid > 0) {
                    $modinfo = get_fast_modinfo($log->courseid);
                    if (isset($modinfo->cms[$cmid])) {
                        $cm = $modinfo->cms[$cmid]; $clean_task = $cm->name;
                        if ($cm->modname === 'assign') { $icon = 'fa-file-text'; $icon_bg = 'bg-primary'; $mod_badge = 'Assignment'; }
                        elseif ($cm->modname === 'quiz') { $icon = 'fa-check-square-o'; $icon_bg = 'bg-success'; $mod_badge = 'Quiz'; }
                        else { $icon = 'fa-check'; $icon_bg = 'bg-success'; $mod_badge = 'Activity'; }
                    }
                }
            }

            $history[] = [ 
                'points' => $log->points, 'is_zero' => ($log->points == 0), 
                'task' => $clean_task, 'icon' => $icon, 'icon_bg' => $icon_bg, 
                'mod_badge' => $mod_badge, 'has_mod_badge' => !empty($mod_badge), 
                'time' => userdate($log->timecreated, get_string('strftimedatetimeshort', 'langconfig')) 
            ];
        }

        // ... (Keep Quests and Map Node formatting exactly as is) ...
        $quests = \block_gamification\challenge_manager::get_daily_challenges($USER->id);
        $quests_formatted = []; $completed_count = 0; $claimed_count = 0;   
        
        foreach ($quests as $q) {
            if ($q->status >= 1) $completed_count++;
            if ($q->status == 2) $claimed_count++;
            $url = ''; $course_name = '';
            if ($q->cmid > 0) {
                $cm = $DB->get_record('course_modules', ['id' => $q->cmid]);
                if ($cm) {
                    $course = $DB->get_record('course', ['id' => $cm->course]);
                    if ($course) $course_name = $course->shortname;
                    $modname = str_replace('_review', '', $q->action_type);
                    $moodleurl = new \moodle_url('/mod/' . $modname . '/view.php', ['id' => $q->cmid]);
                    $url = $moodleurl->out(false);
                }
            }
            $quests_formatted[] = [ 'name' => $q->task_name, 'course_name' => $course_name, 'has_course' => !empty($course_name), 'url' => $url, 'has_url' => !empty($url), 'progress' => $q->progress, 'target' => $q->target_val, 'is_done' => $q->status > 0 ];
        }

        $map_nodes = [
            'n1' => ['locked' => true, 'ready' => false, 'claimed' => false],
            'n2' => ['locked' => true, 'ready' => false, 'claimed' => false],
            'n3' => ['locked' => true, 'ready' => false, 'claimed' => false]
        ];

        if ($claimed_count >= 1) $map_nodes['n1'] = ['locked' => false, 'ready' => false, 'claimed' => true];
        elseif ($completed_count >= 1 && $claimed_count == 0) $map_nodes['n1'] = ['locked' => false, 'ready' => true, 'claimed' => false];
        if ($claimed_count >= 2) $map_nodes['n2'] = ['locked' => false, 'ready' => false, 'claimed' => true];
        elseif ($completed_count >= 2 && $claimed_count == 1) $map_nodes['n2'] = ['locked' => false, 'ready' => true, 'claimed' => false];
        if ($claimed_count == 3) $map_nodes['n3'] = ['locked' => false, 'ready' => false, 'claimed' => true];
        elseif ($completed_count == 3 && $claimed_count == 2) $map_nodes['n3'] = ['locked' => false, 'ready' => true, 'claimed' => false];

        $alerts = []; $celebrations = [];
        if (!empty($SESSION->gamification_alerts)) {
            foreach ($SESSION->gamification_alerts as $alert) {
                if (isset($alert['type']) && $alert['type'] === 'unlock') $celebrations[] = $alert; else $alerts[] = $alert; 
            }
            $SESSION->gamification_alerts = [];
        }

        $templatedata = [
            'xp'               => $level_data->xp,
            'level'            => $level_data->level,
            'tier'             => $level_data->tier,
            'progress_percent' => $level_data->progress_percent,
            'has_next_tier'    => $level_data->next_tier_xp !== null,
            'next_tier_xp'     => $level_data->next_tier_xp,
            'streak'           => $current_streak,
            'has_streak'       => $current_streak > 0,
            'has_frozen_streak'=> $has_frozen_streak, 
            'week_days'        => $week_days,         
            'level_path'       => $path_nodes,        
            'has_double_xp'    => $has_double_xp,
            'double_xp_until'  => $buffs->double_xp_until,
            'attendance_marked'=> $attendance_marked,
            'quests'           => $quests_formatted,
            'map'              => $map_nodes,
            'history'          => $history,
            'has_history'      => !empty($history),
            'alerts'           => $alerts,
            'has_alerts'       => !empty($alerts),
            'celebrations'     => $celebrations,
            'has_celebrations' => !empty($celebrations),
            'wwwroot'          => $CFG->wwwroot,
            'sesskey'          => sesskey()
        ];

        $this->content->text = $OUTPUT->render_from_template('block_gamification/block_content', $templatedata);
        return $this->content;
    }
}