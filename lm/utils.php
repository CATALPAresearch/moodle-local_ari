<?php

/**
 * Utility functions for LearnerModel
 */
class LearnerModelUtils {
    
    /**
     * Convert Unix timestamp to human-readable time format
     * @param int $timeInU Time in seconds
     * @return string Formatted time string
     */
    public static function time_to_hms($timeInU) {
        $hours = floor($timeInU / 3600);
        $minutes = floor(($timeInU - ($hours * 3600)) / 60);
        $seconds = $timeInU - (($hours * 3600) + ($minutes * 60));
        return $hours . "h " . $minutes . "m " . $seconds . "s";
    }
    
    /**
     * Get Unix timestamp for 7 days ago
     * @return int Unix timestamp
     */
    public static function get_date_7days_ago() {
        $today = new DateTimeImmutable("now", new DateTimeZone('Europe/Berlin'));
        $sevenDaysAgo = $today->sub(new DateInterval('P7D'));
        return (int)$sevenDaysAgo->format("U");
    }

}