<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => 'local_ari\task\learnermodel_task',
        'blocking' => 0,
        'minute' => '0',      // Run at minute 0
        'hour' => '*',        // Every hour
        'day' => '*',         // Every day
        'month' => '*',       // Every month
        'dayofweek' => '*',   // Every day of week
    ],
];