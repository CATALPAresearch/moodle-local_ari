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
        parent::$activity_array["course"]["course_overview_page_visits"] = "xxx";
        parent::$activity_array["course"]["goal_changes"] = $this->get_goal_changes();
        parent::$activity_array["course"]["goal_selected"] = "xxx";
        
        // Calculate relative progress with safe fallbacks
        $assign_rel = isset(parent::$activity_array['mod_assign']['rel_submissions']) 
            ? (float)parent::$activity_array['mod_assign']['rel_submissions'] : 0;
        $quiz_rel = isset(parent::$activity_array['mod_quiz']['rel_quizes']) 
            ? (float)parent::$activity_array['mod_quiz']['rel_quizes'] : 0;
        
        parent::$activity_array["course"]["relative_progress"] = 
            round((($assign_rel + $quiz_rel) / 2) * 100, 1);
        
        // Calculate relative success with safe fallbacks
        $assign_score = isset(parent::$activity_array['mod_assign']['mean_relative_score']) 
            ? (float)parent::$activity_array['mod_assign']['mean_relative_score'] : 0;
        $quiz_score = isset(parent::$activity_array['mod_quiz']['mean_relative_score']) 
            ? (float)parent::$activity_array['mod_quiz']['mean_relative_score'] : 0;
        
        parent::$activity_array["course"]["relative_success"] = 
            round((($assign_score + $quiz_score) / 2) * 100, 1);
    }
    
    /**
     * Determine how often a course-related goal has been changed by the user
     */
    function get_goal_changes(){
        $addTimePeriodToQuery = LearnerModel::$addTimePeriodToQuery;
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