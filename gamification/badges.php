<?php
require_once('../../config.php');
require_login();

$PAGE->set_url(new moodle_url('/blocks/gamification/badges.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Trophy Cabinet');
$PAGE->set_heading('Badges & Seasons');
$PAGE->set_pagelayout('mydashboard'); 

\block_gamification\badge_manager::evaluate_user($USER->id);

$data = \block_gamification\badge_manager::get_dashboard_badges($USER->id);
$is_admin = has_capability('moodle/site:config', context_system::instance());
$current_season = get_config('block_gamification', 'current_season');

$total_xp = (int)$DB->get_field_sql("SELECT SUM(totalxp) FROM {block_gamification_totals} WHERE userid = ?", [$USER->id]);
$tier = \block_gamification\level_manager::get_level_data($total_xp)->tier;
$data['stats']['tier'] = $tier;

// FIXED: Looking for the explicit 'type' key to trigger the SVG Loot Reveal
$celebrations = [];
$kept_in_session = [];
if (!empty($SESSION->gamification_alerts)) {
    foreach ($SESSION->gamification_alerts as $alert) {
        if (isset($alert['type']) && $alert['type'] === 'unlock') {
            $celebrations[] = $alert; // Consume it for the SVG popup
        } else {
            $kept_in_session[] = $alert; // Keep standard alerts
        }
    }
    $SESSION->gamification_alerts = $kept_in_session;
}

$templatedata = [
    'rank_badges'      => $data['categories']['rank'],
    'streak_badges'    => $data['categories']['streak'],
    'course_badges'    => $data['categories']['course'],
    'activity_badges'  => $data['categories']['activity'],
    'special_badges'   => $data['categories']['special'],
    'stats'            => $data['stats'], 
    'celebrations'     => $celebrations,
    'has_celebrations' => !empty($celebrations),
    'is_admin'         => $is_admin,
    'current_season'   => $current_season ? $current_season : 1,
    'sesskey'          => sesskey(),
    'wwwroot'          => $CFG->wwwroot
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_gamification/badges', $templatedata);
echo $OUTPUT->footer();