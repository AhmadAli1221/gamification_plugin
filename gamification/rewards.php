<?php
// This file is part of Moodle - http://moodle.org/

require_once('../../config.php');
require_login();

$url = new moodle_url('/blocks/gamification/rewards.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Reward Center');
$PAGE->set_heading('The Vault & Rewards');
$PAGE->set_pagelayout('mydashboard');

$data = \block_gamification\reward_manager::get_rewards_ui_data($USER->id);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_gamification/rewards', $data);
echo $OUTPUT->footer();