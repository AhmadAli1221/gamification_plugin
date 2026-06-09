<?php
// This file is part of Moodle - http://moodle.org/
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => '\block_gamification\task\conclude_week',
        'blocking' => 0,
        'minute' => '5',
        'hour' => '0',
        'day' => '*',
        'dayofweek' => '1',
        'month' => '*'
    ],
    [
        'classname' => '\block_gamification\task\conclude_season',
        'blocking' => 0,
        'minute' => '10',
        'hour' => '0',
        'day' => '1',      
        'dayofweek' => '*',
        'month' => '*'
    ]
];