<?php
require_once('../../config.php');
require_login();

$PAGE->set_url(new moodle_url('/blocks/gamification/leaderboard.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_title('Global Leaderboards');
$PAGE->set_heading('Server Leaderboards');
$PAGE->set_pagelayout('mydashboard');

function format_board_data($id, $name, $records, $champs, $is_active = false, $is_hof = false, $banner = null) {
    global $PAGE;
    
    $users = [];
    $rank = 1;
    if ($records) {
        foreach ($records as $rec) {
            $display_rank = $is_hof ? "S" . $rec->season_num : $rank;
            $has_participated = $rec->totalxp > 0 || $is_hof;
            
            $userobj = (object)[
                'id' => $rec->userid, 'picture' => $rec->picture, 'firstname' => $rec->firstname, 
                'lastname' => $rec->lastname, 'firstnamephonetic' => $rec->firstnamephonetic,
                'lastnamephonetic' => $rec->lastnamephonetic, 'middlename' => $rec->middlename,
                'alternatename' => $rec->alternatename, 'imagealt' => $rec->imagealt, 'email' => $rec->email
            ];
            $user_picture = new \user_picture($userobj);
            $user_picture->size = 100;
            $pic_url = $user_picture->get_url($PAGE)->out();
            $initials = mb_strtoupper(mb_substr($rec->firstname, 0, 1) . mb_substr($rec->lastname, 0, 1));
            
            $users[] = [
                'rank' => $display_rank, 'name' => fullname($rec), 'initials' => $initials,
                'pic_url' => $pic_url, 'xp' => $rec->totalxp, 'has_participated' => $has_participated,
                'xp_display' => $has_participated ? $rec->totalxp . " XP" : "Not Participated",
                'is_weekly_champ' => ($rec->userid == $champs['weekly']),
                'is_season_champ' => ($rec->userid == $champs['season']),
            ];
            $rank++;
        }
    }

    $has_podium = count($users) >= 1 && !$is_hof;
    $list = $is_hof ? $users : array_slice($users, 3);

    return [
        'board_id' => $id, 'board_name' => $name, 'is_active' => $is_active,
        'has_users' => count($users) > 0, 'has_podium' => $has_podium, 'is_hof' => $is_hof,
        'banner' => $banner, 'has_banner' => $banner !== null,
        'p1' => $has_podium && isset($users[0]) ? $users[0] : null, 
        'p2' => $has_podium && isset($users[1]) ? $users[1] : null, 
        'p3' => $has_podium && isset($users[2]) ? $users[2] : null,
        'list' => array_values($list), 'has_list' => count($list) > 0
    ];
}

$champs = \block_gamification\leaderboard::get_reigning_champs();
$boards = [];

// Prepare the Weekly Champion Banner
$weekly_banner = null;
$prev_winner = \block_gamification\leaderboard::get_previous_weekly_winner();
if ($prev_winner) {
    $uobj = clone $prev_winner; $uobj->id = $prev_winner->userid;
    $upic = new \user_picture($uobj); $upic->size = 100;
    $weekly_banner = [
        'name' => fullname($prev_winner),
        'pic_url' => $upic->get_url($PAGE)->out(),
        'xp' => $prev_winner->totalxp,
        'date' => userdate($prev_winner->timeawarded, get_string('strftimedateshort', 'langconfig'))
    ];
}

$boards[] = format_board_data('board-global', '🌍 Global Season Rankings', \block_gamification\leaderboard::get_global_board(), $champs, true);
// Pass the banner exclusively to the Weekly Board!
$boards[] = format_board_data('board-weekly', '🔥 Live Weekly Competition', \block_gamification\leaderboard::get_weekly_board(), $champs, false, false, $weekly_banner);

$my_courses = \block_gamification\leaderboard::get_user_courses($USER->id);
foreach ($my_courses as $c) {
    $boards[] = format_board_data('board-course-' . $c['id'], '📚 ' . $c['name'], \block_gamification\leaderboard::get_course_board($c['id']), $champs, false);
}

$boards[] = format_board_data('board-hof', '🏛️ Hall of Fame (Season Winners)', \block_gamification\leaderboard::get_hall_of_fame(), $champs, false, true);

$timers = \block_gamification\leaderboard::get_timers();

$templatedata = [
    'boards' => $boards,
    'weekly_ends' => $timers['weekly_ends'],
    'next_winner_date' => $timers['next_winner_date'],
    'is_admin' => has_capability('moodle/site:config', context_system::instance()),
    'sesskey' => sesskey(),
    'wwwroot' => $CFG->wwwroot
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_gamification/leaderboard', $templatedata);
echo $OUTPUT->footer();