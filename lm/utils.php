<?php

/**
 * Convert Unix timestamp to human-readable time format
 * @param int $timeInU Time in seconds
 * @return string Formatted time string
 */
function time_to_hms($timeInU) {
    $hours = floor($timeInU / 3600);
    $minutes = floor(($timeInU - ($hours * 3600)) / 60);
    $seconds = $timeInU - (($hours * 3600) + ($minutes * 60));
    return $hours . "h " . $minutes . "m " . $seconds . "s";
}

/**
 * Get Unix timestamp for 7 days ago
 * @return int Unix timestamp
 */
function get_date_7days_ago() {
    $today = new DateTimeImmutable("now", new DateTimeZone('Europe/Berlin'));
    $sevenDaysAgo = $today->sub(new DateInterval('P7D'));
    return (int)$sevenDaysAgo->format("U");
}

/**
 * Generate time period SQL filter for queries
 * @param int $start_time Unix timestamp for start
 * @param int $end_time Unix timestamp for end
 * @param string $prefix Column prefix (e.g., "sqa.")
 * @return string SQL WHERE clause fragment
 */
function get_time_filter_sql($start_time, $end_time, $prefix = '') {
    if (!$start_time || !$end_time) {
        return '';
    }
    return " AND {$prefix}timecreated > {$start_time} AND {$prefix}timecreated < {$end_time}";
}