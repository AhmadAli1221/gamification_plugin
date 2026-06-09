<?php
// This file is part of Moodle - http://moodle.org/

defined('MOODLE_INTERNAL') || die;

if ($ADMIN->fulltree) {
    global $DB;

    // --- GENERAL XP SETTINGS ---
    $settings->add(new admin_setting_heading('block_gamification/general', get_string('settings_general', 'block_gamification'), get_string('settings_general_desc', 'block_gamification')));
    $settings->add(new admin_setting_configtext('block_gamification/xp_login', get_string('xp_login', 'block_gamification'), get_string('xp_login_desc', 'block_gamification'), 10, PARAM_INT));
    $settings->add(new admin_setting_configtext('block_gamification/xp_quiz_attempt', get_string('xp_quiz', 'block_gamification'), get_string('xp_quiz_desc', 'block_gamification'), 50, PARAM_INT));

    $modules = $DB->get_records('modules', ['visible' => 1]);
    $defaults = ['assign' => 100, 'scorm' => 100, 'forum' => 30, 'lesson' => 50, 'quiz' => 50];

    foreach ($modules as $mod) {
        $modname = $mod->name;
        $defaultxp = isset($defaults[$modname]) ? $defaults[$modname] : 20; 
        $displayname = get_string_manager()->string_exists('pluginname', 'mod_' . $modname) ? get_string('pluginname', 'mod_' . $modname) : ucfirst($modname);
        $settings->add(new admin_setting_configtext('block_gamification/xp_mod_' . $modname, $displayname . ' Completion XP', 'Points awarded when a user fully completes a ' . $displayname . '.', $defaultxp, PARAM_INT));
    }

    // --- REWARD CENTER SETTINGS ---
    $settings->add(new admin_setting_heading('block_gamification/rewards_head', get_string('rewards', 'block_gamification'), get_string('rewards_desc', 'block_gamification')));
    
    $settings->add(new admin_setting_configtext('block_gamification/cert_authority', get_string('cert_authority', 'block_gamification'), get_string('cert_authority_desc', 'block_gamification'), 'System Administrator', PARAM_TEXT));
    $settings->add(new admin_setting_configtext('block_gamification/cert_portal', get_string('cert_portal', 'block_gamification'), get_string('cert_portal_desc', 'block_gamification'), 'E-Learning Portal', PARAM_TEXT));
    
    // Updated to handle multiple entries
    $settings->add(new admin_setting_configtext('block_gamification/vip_courses', get_string('vip_courses', 'block_gamification'), get_string('vip_courses_desc', 'block_gamification'), '', PARAM_TEXT));
    $settings->add(new admin_setting_configtextarea('block_gamification/vault_links', get_string('vault_links', 'block_gamification'), get_string('vault_links_desc', 'block_gamification'), '', PARAM_RAW));
}