<?php
require_once('../../config.php');

// Security Check: Only Admins can do this
require_admin();
require_sesskey();

global $DB;

// The Season Wipe
$DB->delete_records('block_gamification_totals');
$DB->delete_records('block_gamification_xplog');

// Send them back to the dashboard with a success message
$url = new moodle_url('/my/');
redirect($url, "Season Reset Successful! All XP cleared. Badges and Streaks remain intact.", null, \core\output\notification::NOTIFY_SUCCESS);