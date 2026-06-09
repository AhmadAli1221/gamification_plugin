<?php
// This file is part of Moodle - http://moodle.org/

function xmldb_block_gamification_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026060400) {
        $table1 = new xmldb_table('block_gamification_badges');
        $table1->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table1->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table1->add_field('badgetype', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'bronze');
        $table1->add_field('criteriatype', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('criteriaval', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table1->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table1)) { $DB->get_manager()->create_table($table1); }

        $table2 = new xmldb_table('block_gamification_bdg_awd');
        $table2->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table2->add_field('badgeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('timeawarded', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table2->add_key('badgeid_fk', XMLDB_KEY_FOREIGN, ['badgeid'], 'block_gamification_badges', ['id']);
        $table2->add_key('userid_fk', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table2->add_index('badge_user_unique_idx', XMLDB_INDEX_UNIQUE, ['badgeid', 'userid']);
        if (!$DB->get_manager()->table_exists($table2)) { $DB->get_manager()->create_table($table2); }

        upgrade_block_savepoint(true, 2026060400, 'gamification');
    }

    if ($oldversion < 2026060500) {
        $DB->execute("UPDATE {block_gamification_badges} SET name = 'The Initiate' WHERE name = 'First Blood'");
        $table = new xmldb_table('block_gamification_bdg_awd');
        $index = new xmldb_index('badge_user_unique_idx', XMLDB_INDEX_UNIQUE, ['badgeid', 'userid']);
        if ($DB->get_manager()->index_exists($table, $index)) { $DB->get_manager()->drop_index($table, $index); }
        upgrade_block_savepoint(true, 2026060500, 'gamification');
    }

    if ($oldversion < 2026060600) {
        $table = new xmldb_table('block_gamification_season_wnrs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('season_num', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('totalxp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table)) { $DB->get_manager()->create_table($table); }
        if (get_config('block_gamification', 'current_season') === false) { set_config('current_season', 1, 'block_gamification'); }
        upgrade_block_savepoint(true, 2026060600, 'gamification');
    }

    if ($oldversion < 2026060700) {
        $table = new xmldb_table('block_gamification_bdg_awd');
        $field = new xmldb_field('season_earned', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1', 'userid');
        if (!$DB->get_manager()->field_exists($table, $field)) { $DB->get_manager()->add_field($table, $field); }
        upgrade_block_savepoint(true, 2026060700, 'gamification');
    }

    if ($oldversion < 2026060800) {
        $DB->delete_records('block_gamification_badges');
        $DB->delete_records('block_gamification_bdg_awd');
        $now = time();
        $badges = [
            ['name' => 'Beginner Scholar', 'desc' => 'Achieved the Beginner tier.', 'type' => 'bronze', 'ctype' => 'rank', 'cval' => 0],
            ['name' => 'Intermediate Scholar', 'desc' => 'Achieved the Intermediate tier.', 'type' => 'silver', 'ctype' => 'rank', 'cval' => 101],
            ['name' => 'Advanced Scholar', 'desc' => 'Achieved the Advanced tier.', 'type' => 'gold', 'ctype' => 'rank', 'cval' => 301],
            ['name' => 'Expert Scholar', 'desc' => 'Achieved the highest academic tier.', 'type' => 'platinum', 'ctype' => 'rank', 'cval' => 701],
            ['name' => 'Warming Up', 'desc' => 'Maintain a 3-Day login streak.', 'type' => 'bronze', 'ctype' => 'streak', 'cval' => 3],
            ['name' => 'Consistent Focus', 'desc' => 'Maintain a 30-Day login streak.', 'type' => 'silver', 'ctype' => 'streak', 'cval' => 30],
            ['name' => 'Relentless', 'desc' => 'Maintain a 180-Day login streak.', 'type' => 'gold', 'ctype' => 'streak', 'cval' => 180],
            ['name' => 'Unstoppable', 'desc' => 'Maintain a full 365-Day streak.', 'type' => 'platinum', 'ctype' => 'streak', 'cval' => 365],
            ['name' => 'First Step', 'desc' => 'Complete your first course.', 'type' => 'bronze', 'ctype' => 'course', 'cval' => 1],
            ['name' => 'Avid Learner', 'desc' => 'Complete 5 total courses.', 'type' => 'silver', 'ctype' => 'course', 'cval' => 5],
            ['name' => 'Knowledge Seeker', 'desc' => 'Complete 10 total courses.', 'type' => 'gold', 'ctype' => 'course', 'cval' => 10],
            ['name' => 'Course Master', 'desc' => 'Complete 25 total courses.', 'type' => 'platinum', 'ctype' => 'course', 'cval' => 25],
            ['name' => 'Participant', 'desc' => 'Complete 10 learning activities.', 'type' => 'bronze', 'ctype' => 'activity', 'cval' => 10],
            ['name' => 'Contributor', 'desc' => 'Complete 50 learning activities.', 'type' => 'silver', 'ctype' => 'activity', 'cval' => 50],
            ['name' => 'Workhorse', 'desc' => 'Complete 100 learning activities.', 'type' => 'gold', 'ctype' => 'activity', 'cval' => 100],
            ['name' => 'Overachiever', 'desc' => 'Complete 500 learning activities.', 'type' => 'platinum', 'ctype' => 'activity', 'cval' => 500],
            ['name' => 'Perfect Score', 'desc' => 'Score 100% on a Quiz assessment.', 'type' => 'gold', 'ctype' => 'special', 'cval' => 1],
            ['name' => 'Weekly Champion', 'desc' => 'Finish #1 on the weekly leaderboard.', 'type' => 'platinum', 'ctype' => 'special', 'cval' => 1],
            ['name' => 'Season Victor', 'desc' => 'Win an entire Gamification Season.', 'type' => 'platinum', 'ctype' => 'special', 'cval' => 1]
        ];

        foreach ($badges as $b) {
            $record = new \stdClass();
            $record->name = $b['name']; $record->description = $b['desc']; $record->badgetype = $b['type'];
            $record->criteriatype = $b['ctype']; $record->criteriaval = $b['cval']; $record->timecreated = $now;
            $DB->insert_record('block_gamification_badges', $record);
        }
        upgrade_block_savepoint(true, 2026060800, 'gamification');
    }

    if ($oldversion < 2026060900) {
        $table = new xmldb_table('block_gamification_weekly_wnrs');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('week_start', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('totalxp', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeawarded', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table)) { $DB->get_manager()->create_table($table); }
        upgrade_block_savepoint(true, 2026060900, 'gamification');
    }

    if ($oldversion < 2026061100) { upgrade_block_savepoint(true, 2026061100, 'gamification'); }

    if ($oldversion < 2026061200) {
        $table = new xmldb_table('block_gamification_chal_usr');
        if ($DB->get_manager()->table_exists($table)) { $DB->get_manager()->drop_table($table); }

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('action_type', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('target_val', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('progress', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('task_name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('date_assigned', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('user_date_idx', XMLDB_INDEX_NOTUNIQUE, ['userid', 'date_assigned']);
        
        $DB->get_manager()->create_table($table);

        $old_pool = new xmldb_table('block_gamification_chals');
        if ($DB->get_manager()->table_exists($old_pool)) { $DB->get_manager()->drop_table($old_pool); }

        upgrade_block_savepoint(true, 2026061200, 'gamification');
    }

    if ($oldversion < 2026061300) {
        $table1 = new xmldb_table('block_gamification_rewards');
        $table1->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table1->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table1->add_field('reward_type', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table1->add_field('icon', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'fa-gift');
        $table1->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table1)) { $DB->get_manager()->create_table($table1); }

        $table2 = new xmldb_table('block_gamification_rwd_usr');
        $table2->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table2->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('rewardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('status', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table2->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table2->add_field('timeconsumed', XMLDB_TYPE_INTEGER, '10', null, false, null, null);
        $table2->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table2)) { $DB->get_manager()->create_table($table2); }

        $table3 = new xmldb_table('block_gamification_buffs');
        $table3->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table3->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table3->add_field('freeze_charges', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table3->add_field('double_xp_until', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table3->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table3->add_index('userid_idx', XMLDB_INDEX_UNIQUE, ['userid']);
        if (!$DB->get_manager()->table_exists($table3)) { $DB->get_manager()->create_table($table3); }

        $rewards = [
            ['name' => 'Frost Core', 'desc' => 'Refills 1 Streak Freeze slot. (Can be sold for 50 XP if slots are full).', 'type' => 'freeze_coupon', 'icon' => 'fa-snowflake-o'],
            ['name' => 'Scholar\'s Elixir', 'desc' => 'Grants double XP from all sources for 6 hours.', 'type' => 'double_xp', 'icon' => 'fa-flask'],
            ['name' => 'Second Wind', 'desc' => 'Grants +1 additional attempt on any locked Quiz.', 'type' => 'quiz_attempt', 'icon' => 'fa-refresh'],
            ['name' => 'The Master Key', 'desc' => 'Grants permanent access to a hidden VIP Course.', 'type' => 'vip_key', 'icon' => 'fa-key'],
            ['name' => 'The Vault Pass', 'desc' => 'Unlocks 1 specific link in the Premium Cheat Sheet Archive.', 'type' => 'cheat_sheet', 'icon' => 'fa-folder-open']
        ];

        foreach ($rewards as $r) {
            $record = new \stdClass();
            $record->name = $r['name'];
            $record->description = $r['desc'];
            $record->reward_type = $r['type'];
            $record->icon = $r['icon'];
            $DB->insert_record('block_gamification_rewards', $record);
        }
        upgrade_block_savepoint(true, 2026061300, 'gamification');
    }

    // --- UPGRADE: 2026061400 (Add target_item tracking for Vault & VIP) ---
    if ($oldversion < 2026061400) {
        $table = new xmldb_table('block_gamification_rwd_usr');
        $field = new xmldb_field('target_item', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'timeconsumed');
        if (!$DB->get_manager()->field_exists($table, $field)) {
            $DB->get_manager()->add_field($table, $field);
        }
        upgrade_block_savepoint(true, 2026061400, 'gamification');
    }



    // --- UPGRADE: 2026061500 (Level Milestone Rewards) ---
    if ($oldversion < 2026061500) {
        $table = new xmldb_table('block_gamification_lvl_rwds');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('level', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeclaimed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$DB->get_manager()->table_exists($table)) {
            $DB->get_manager()->create_table($table);
        }
        upgrade_block_savepoint(true, 2026061500, 'gamification');
    }



    return true;
}