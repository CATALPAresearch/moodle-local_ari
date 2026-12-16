<?php
/**
 * Learner Model Course - Retrieves data from Moodle database about the course itself
 *
 * @package moodle-local_ari
 * @copyright 2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class LearnerModelCourse extends LearnerModel{
    
    function build_model(){
        $this->get_default_entries('');
        parent::$activity_array["course"]["course_overview_page_visits"] = $this->get_course_page_visits();
        parent::$activity_array["course"]["goal_changes"] = $this->get_goal_changes();
        parent::$activity_array["course"]["goal_selected"] = null; // not available (format_ladtopics)

        // Progress and success over the graded activity types the course has (assignments, quizzes):
        // a type the course does not offer must not count as 0 %.
        $parts = [];
        $assign = parent::$activity_array['mod_assign'] ?? [];
        $quiz = parent::$activity_array['mod_quiz'] ?? [];
        if (($assign['total_existing_assignments'] ?? 0) > 0) {
            $parts[] = [(float)$assign['rel_submissions'], $assign['max_scores'] > 0 ? (float)$assign['mean_relative_score'] : null];
        }
        if (($quiz['total_existing_unique_quizes'] ?? 0) > 0) {
            $parts[] = [(float)$quiz['rel_quizes'], $quiz['max_scores'] > 0 ? (float)$quiz['mean_relative_score'] : null];
        }
        $progress = array_column($parts, 0);
        $success = array_filter(array_column($parts, 1), fn($v) => $v !== null);
        parent::$activity_array["course"]["relative_progress"] = $progress
            ? round(array_sum($progress) / count($progress) * 100, 1) : null;
        parent::$activity_array["course"]["relative_success"] = $success
            ? round(array_sum($success) / count($success) * 100, 1) : null;
    }

    /**
     * How often the person opened the course page (course_viewed events) in the period.
     */
    function get_course_page_visits(){
        return $GLOBALS["DB"]->count_records_sql(
            "SELECT COUNT(1) FROM {logstore_standard_log}
              WHERE userid = ? AND courseid = ? AND eventname = ?" . $this->period_condition(),
            [parent::$user_id, parent::$course_id, '\\core\\event\\course_viewed']);
    }

    /**
     * Determine how often a course-related goal has been changed by the user
     */
    function get_goal_changes(){
        $addTimePeriodToQuery = $this->period_condition();
        $query = "
            SELECT count(*) as count
            FROM {logstore_standard_log}
            WHERE userid = ? 
                AND courseid = ? 
                AND component='format_ladtopics' 
                AND action='change_goal' 
                $addTimePeriodToQuery
        ";
        
        try {
            // FIX: Correct parameter order - userid first, then courseid
            $res = $GLOBALS["DB"]->get_record_sql($query, array(parent::$user_id, parent::$course_id));
            return (int)$res->count;
        } catch (Exception $e) {
            error_log('Error in get_goal_changes: ' . $e->getMessage());
            return 0;
        }
    }
    
    // TODO: Implement this function properly
    function get_course_completion(){
        // Currently does nothing - needs implementation
        return [];
    }
}