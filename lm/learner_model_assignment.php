<?php 
/**
 * Learner Model Assignment - Retrievs data from Moodle database about assignment activities
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class LearnerModelAssignment extends LearnerModel {
    
    function build_model(){    
        // return if mod_assign is not installed
        if(core_plugin_manager::instance()->get_plugins_of_type('mod')['assign']->name != 'assign'){
            return;
        }
        $this->get_default_entries('mod_assign');
        parent::$activity_array['mod_assign'] = array_merge(parent::$activity_array['mod_assign'], $this->get_progress_per_section());
    }

    function get_progress_per_section(){
        // One row per assignment: the person's latest submitted submission and the grade of that attempt.
        $query = "  SELECT
                        asub.id,
                        a.id activity_id,
                        a.duedate,
                        cm.id module_id,
                        cm.section,
                        cs.name AS section_title,
                        (SELECT COUNT(1) FROM {course_modules} cmm JOIN {modules} mm ON mm.id = cmm.module
                          WHERE mm.name = 'assign' AND cmm.course = cm.course AND cmm.section = cm.section
                                AND cmm.visible = 1 AND cmm.deletioninprogress = 0) number_of_assignments,
                        a.grade max_score,
                        ag.grade achieved_score,
                        asub.timemodified submission_time,
                        ag.timemodified grading_time
                    FROM {assign} a
                    JOIN {assign_submission} asub ON asub.assignment = a.id AND asub.userid = :user_id
                         AND asub.status = 'submitted' AND asub.latest = 1
               LEFT JOIN {assign_grades} ag ON ag.assignment = a.id AND ag.userid = asub.userid
                         AND ag.attemptnumber = asub.attemptnumber AND ag.grade >= 0
                    JOIN {course_modules} cm ON cm.instance = a.id
                    JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                    JOIN {course_sections} cs ON cs.id = cm.section
                   WHERE a.course = :course_id AND
                         cm.visible = 1 AND cm.visibleoncoursepage = 1 AND cm.deletioninprogress = 0 AND
                         m.visible = 1 AND cs.visible = 1 AND
                         asub.timemodified >= :period_start AND
                         asub.timemodified < :period_end
                ORDER BY asub.timemodified";

        $res = $GLOBALS["DB"]->get_records_sql($query, array(
            "course_id" => parent::$course_id,
            "user_id" => parent::$user_id,
            "period_start" => $this->time_period_start,
            "period_end" => $this->time_period_end,
        ));
        $existing = $GLOBALS["DB"]->count_records_sql(
            "SELECT COUNT(1) FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
              WHERE cm.course = ? AND cm.visible = 1 AND cm.deletioninprogress = 0", [parent::$course_id]);

        $blank = [
            "first_submission" => 0,
            "total_submissions" => 0,
            "rel_submissions" => 0,
            "achieved_scores" => 0,
            "max_scores" => 0,
            "mean_relative_score" => 0,
            "duedate" => 0,
        ];
        $arr = $blank + ["sections" => []];
        // Adds one submission to the totals of the course or of a section.
        $add = function (array &$t, $item) {
            if ($t["first_submission"] == 0) {
                $t["first_submission"] = (int)$item->submission_time;
            }
            $t["total_submissions"]++;
            // Only graded submissions enter the score: an ungraded one would count as 0 points.
            if ($item->achieved_score !== null && (float)$item->max_score > 0) {
                $t["achieved_scores"] += (float)$item->achieved_score;
                $t["max_scores"] += (float)$item->max_score;
            }
            $t["duedate"] = max($t["duedate"], (int)$item->duedate);
        };
        foreach ($res as $item) {
            $key = "section-" . $item->section;
            $arr["sections"][$key] ??= ["title" => $item->section_title] + $blank;
            $add($arr, $item);
            $add($arr["sections"][$key], $item);
            $section = &$arr["sections"][$key];
            $section["rel_submissions"] = $item->number_of_assignments > 0
                ? $section["total_submissions"] / $item->number_of_assignments : 0;
            unset($section);
        }
        $arr["total_existing_assignments"] = $existing;
        $arr["rel_submissions"] = $existing > 0 ? $arr["total_submissions"] / $existing : 0;
        $arr["mean_relative_score"] = $arr["max_scores"] > 0 ? $arr["achieved_scores"] / $arr["max_scores"] : 0;
        foreach ($arr["sections"] as $key => $section) {
            $arr["sections"][$key]["mean_relative_score"] = $section["max_scores"] > 0
                ? $section["achieved_scores"] / $section["max_scores"] : 0;
        }
        return $arr;
    }
}
