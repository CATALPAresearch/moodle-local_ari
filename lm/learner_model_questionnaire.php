<?php
/**
 * Learner Model Assignment - Retrieves data from Moodle database about questionnaire activities
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class LearnerModelQuestionnaire extends LearnerModel{
    
    function build_model(){
        //$this->get_default_entries('mod_questionnaire');
        parent::$activity_array["mod_questionnaire"] = $this->get_questionnaire_data();
    }

    function get_questionnaire_data(){
        
        $dbfamily = $GLOBALS["DB"]->get_dbfamily(); // FixMe: could outsourced into the utils class
        
        if ($dbfamily === 'postgres') {
            $concat_start = "";
            $concat_middle = " || '-' || ";
            $concat_end = "";
            $cast_char = "VARCHAR(255)";
            $cast_text = "TEXT";
            $cast_short = "VARCHAR(50)";
        } else { // mysql, mariadb
            $concat_start = "CONCAT(";
            $concat_middle = ", '-', ";
            $concat_end = ")";
            $cast_char = "CHAR(255)";
            $cast_text = "CHAR(1000)";
            $cast_short = "CHAR(50)";
        }
        error_log($dbfamily);
        
        $query = "SELECT
                {$concat_start}s.id{$concat_middle}q.id{$concat_middle}resp_results.id{$concat_end} AS uid,
                s.id as questionnaire_id, 
                s.title AS questionnaire_name,
                r.questionnaireid,
                r.submitted AS timecreated,
                r.userid,
                q.id as question_id,
                q.surveyid,
                q.name AS question_title,
                q.type_id AS question_type,
                qtype.typeid, 
                qtype.type AS questiontype,
                resp_results.id as resp_item,
                resp_results.choice_id, 
                resp_results.response, 
                resp_results.rankvalue
            FROM {questionnaire_survey} s
            JOIN {questionnaire_response} r ON s.id = r.questionnaireid
            JOIN {questionnaire_question} q ON s.id = q.surveyid
            JOIN {questionnaire_question_type} qtype ON q.type_id = qtype.typeid
            JOIN (
                SELECT id, 'resp_single' as response_type, response_id, question_id,
                    CAST(choice_id AS {$cast_char}) as choice_id,
                    '-1' as rankvalue,
                    '' as response
                FROM {questionnaire_resp_single}
                UNION ALL
                SELECT id, 'response_text' as response_type, response_id, question_id,
                    '-1' as choice_id,
                    '-1' as rankvalue,
                    CAST(response AS {$cast_text}) as response
                FROM {questionnaire_response_text}
                UNION ALL
                SELECT id, 'resp_multiple' as response_type, response_id, question_id,
                    CAST(choice_id AS {$cast_char}) as choice_id,
                    '-1' as rankvalue,
                    '' as response
                FROM {questionnaire_resp_multiple}
                UNION ALL
                SELECT id, 'response_bool' as response_type, response_id, question_id,
                    CAST(choice_id AS {$cast_char}) as choice_id,
                    '-1' as rankvalue,
                    '' as response
                FROM {questionnaire_response_bool}
                UNION ALL
                SELECT id, 'response_date' as response_type, response_id, question_id,
                    '-1' as choice_id,
                    '-1' as rankvalue,
                    CAST(response AS {$cast_short}) as response
                FROM {questionnaire_response_date}
                UNION ALL
                SELECT id, 'response_other' as response_type, response_id, question_id,
                    '-1' as choice_id,
                    '-1' as rankvalue,
                    CAST(response AS {$cast_text}) as response
                FROM {questionnaire_response_other}
                UNION ALL
                SELECT id, 'response_rank' as response_type, response_id, question_id,
                    CAST(choice_id AS {$cast_char}) as choice_id,
                    CAST(rankvalue AS {$cast_short}) as rankvalue,
                    '' as response
                FROM {questionnaire_response_rank}
                ) resp_results ON r.id = resp_results.response_id 
                    AND q.id = resp_results.question_id 
                    AND qtype.response_table = resp_results.response_type
                WHERE s.courseid = :course_id 
                    AND r.userid = :user_id 
                    AND r.complete = 'y'
            ";

        // -- $TimePeriodToQuery $GLOBALS["DB"]->get_records_sql
        try {
            $res = $GLOBALS["DB"]->get_records_sql($query, array('course_id' => parent::$course_id, 'user_id' => parent::$user_id));
        } catch (dml_exception $e) {
            error_log('Database error in get_questionnaire_data: ' . $e->getMessage());
           return [];
        } catch (Exception $e) {
            error_log('Unexpected error in get_questionnaire_data: ' . $e->getMessage());
            return [];
        }
        
        return $this->transform_questionnaire_data($res);
    }


    /**
     * Transforms array list of questionnaire responses into a nested assoc. array structured by questionnaire, question, and response items
     */
    function transform_questionnaire_data($data){
        $qi = [];
        
        foreach($data as $item) {
            $item = (array)$item;
            $item_result = $item;
            error_log(2222);
            $q_key = 'questionnaire-'.$item['questionnaire_id'];
            $quest_key = 'question-'.$item['question_id'];
            
            // Initialize questionnaire if not exists
            if(!isset($qi[$q_key])){
                $qi[$q_key] = [
                    'questionnaire_id' => (int)$item['questionnaire_id'],
                    'questionnaire_name' => $item['questionnaire_name'],
                    'questions' => []
                ];
            }
            
            // Initialize question if not exists
            if(!isset($qi[$q_key]['questions'][$quest_key])){
                $qi[$q_key]['questions'][$quest_key] = [
                    'question_id' => (int)$item['question_id'],
                    'question_title' => $item['question_title'],
                    'question_type_id' => (int)$item['question_type'],
                    'question_type_name' => $item['questiontype'],
                    'items' => []
                ];
            }
            
            // Clean up item result
            unset($item_result['uid']);
            unset($item_result['userid']);
            unset($item_result['questionnaire_id']);
            unset($item_result['questionnaireid']);
            unset($item_result['question_id']);
            unset($item_result['questionnaire_name']);
            unset($item_result['surveyid']);
            unset($item_result['typeid']);
            unset($item_result['questiontype']);
            unset($item_result['question_type']);
            unset($item_result['question_title']);
            
            // Add item to question
            $qi[$q_key]['questions'][$quest_key]['items']['item-'.$item['resp_item']] = $item_result;
        }
        
        return $qi;
    }
}