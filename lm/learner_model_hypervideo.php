<?php
/**
 * Learner Model Assignment - Retrievs data from Moodle database about mod_hypervideo activities
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class LearnerModelHypervideo extends LearnerModel {

    function build_model(){
        //echo core_plugin_manager::get_enabled_plugins('mod');
        // return if mod_longpage is not installed
        if(true){
            if(core_plugin_manager::instance()->get_plugins_of_type('mod')['hypervideo']->name != 'hypervideo'){
                return;
            }
        }
        

        $this->get_default_entries('mod_hypervideo');

        //$this->get_progress_per_section();
        parent::$activity_array['mod_hypervideo'] = array_merge(parent::$activity_array['mod_hypervideo'], $this->get_progress_per_section());

    }

    /**
     * Playback per video from mod_hypervideo's log, for this person and period. The player logs a
     * "playback" row per new 2-second interval (val = the interval), and play, pause, seeked, ended.
     */
    function get_progress_per_section(){
        global $DB;
        $interval = 2;
        $videos = $DB->get_records_sql(
            "SELECT h.id, h.name, cm.id module_id, cm.section, cs.name section_title
               FROM {hypervideo} h
               JOIN {course_modules} cm ON cm.instance = h.id AND cm.visible = 1 AND cm.deletioninprogress = 0
               JOIN {modules} m ON m.id = cm.module AND m.name = 'hypervideo'
               JOIN {course_sections} cs ON cs.id = cm.section
              WHERE h.course = :course_id", ['course_id' => parent::$course_id]);
        $rows = $DB->get_recordset_sql(
            "SELECT id, hypervideo, " . $DB->sql_compare_text('actions', 32) . " AS action, " .
                    $DB->sql_compare_text('val', 32) . " AS val, duration, timemodified
               FROM {hypervideo_log}
              WHERE course = :course_id AND userid = :user_id
           ORDER BY timemodified", ['course_id' => parent::$course_id, 'user_id' => parent::$user_id]);
        $per = [];
        foreach ($rows as $r) {
            if (!isset($videos[$r->hypervideo])) {
                continue;
            }
            // The player sends milliseconds.
            $t = (int)$r->timemodified;
            $t = $t > 100000000000 ? intdiv($t, 1000) : $t;
            if ($t < $this->time_period_start || $t >= $this->time_period_end) {
                continue;
            }
            $v = &$per[$r->hypervideo];
            $v ??= ["steps" => 0, "intervals" => [], "pause" => 0, "play" => 0, "seeked" => 0, "ended" => 0,
                "duration" => 0, "first" => $t, "last" => $t];
            $v["duration"] = max($v["duration"], (int)$r->duration);
            $v["last"] = $t;
            switch ($r->action) {
                case 'playback':
                    $v["steps"]++;
                    $v["intervals"][$r->val] = ($v["intervals"][$r->val] ?? 0) + 1;
                    break;
                case 'pause':
                case 'play':
                case 'seeked':
                case 'ended':
                    $v[$r->action]++;
                    break;
            }
            unset($v);
        }
        $rows->close();

        $blank = [
            "count_videos" => 0,
            "total_playback_time" => 0,
            "relative_playback_time" => 0,
            "duration" => 0,
            "total_pause_events" => 0,
            "total_play_events" => 0,
            "total_seeked_events" => 0,
            "total_ended_events" => 0,
            "complete_playbacks" => 0,
            "time_spent" => 0,
            "first_attempt" => 0,
        ];
        $arr = $blank + ["sections" => []];
        foreach ($per as $id => $v) {
            $video = $videos[$id];
            $covered = count($v["intervals"]) * $interval;
            $item = [
                "count_videos" => 1,
                "total_playback_time" => $v["steps"] * $interval,                        // seconds played, repeats included
                "relative_playback_time" => $v["duration"] > 0 ? min(1, $covered / $v["duration"]) : 0,  // share played at least once
                "duration" => $v["duration"],
                "total_pause_events" => $v["pause"],
                "total_play_events" => $v["play"],
                "total_seeked_events" => $v["seeked"],
                "total_ended_events" => $v["ended"],
                // Times the whole video was played: the least played interval, once every interval was played.
                "complete_playbacks" => $v["duration"] > 0 && $covered >= $v["duration"] ? min($v["intervals"]) : 0,
                "time_spent" => round(($v["last"] - $v["first"]) / 60, 1),             // minutes from first to last event
            ];
            $key = "section-" . $video->section;
            $arr["sections"][$key] ??= ["title" => $video->section_title] + $blank;
            foreach ($item as $field => $value) {
                $arr[$field] += $value;
                $arr["sections"][$key][$field] += $value;
            }
            if ($arr["first_attempt"] == 0) {
                $arr["first_attempt"] = $v["first"];
            }
            if ($arr["sections"][$key]["first_attempt"] == 0) {
                $arr["sections"][$key]["first_attempt"] = $v["first"];
            }
        }
        return $arr;
    }
}
