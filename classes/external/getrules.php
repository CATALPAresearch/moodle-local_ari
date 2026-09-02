<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 *
 * @package     local_ari
 * @copyright   2022 Chiara Sandführ <chiara.sandfuehr@fernuni-hagen.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_ari\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use required_capability_exception;
use stdClass;
use context_course;

defined('MOODLE_INTERNAL') || die();

/**
 * Class local_ari_get_rules
 *
 * @package     local_ari
 * @copyright   2022 Chiara Sandführ <chiara.sandfuehr@fernuni-hagen.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class getrules extends external_api
{    
    /**
     * Function to fetch rule executions from database
     * @return array
     * @throws required_capability_exception
     * @throws coding_exception
     * @throws dml_exception
     * @throws invalid_parameter_exception
     * @throws moodle_exception
     * @throws restricted_context_exception
     */
    public static function get_rules($param) {
        global $CFG, $DB;
        $debug = 'nix';

        $course_id = $param['course_id'] ?? null;
        if (empty($course_id)) {
            // The AdaptationBoard mounts with course_id 0 before the user picks a
            // course from its dropdown — nothing to check access against yet.
            return array('data' => json_encode([]));
        }

        // Rules are consumed by every enrolled user's browser (the adaptation engine
        // evaluates them client-side), not only by course managers, so this checks
        // course access rather than the manager-only moodle/analytics:managemodels
        // capability used for authoring rules in setrule.php.
        require_login($course_id, false, null, false, true);
        $context = context_course::instance($course_id);
        self::validate_context($context);

        // extract and load data
        $query_rules = "
            SELECT *
            FROM {ari_rule} r
            WHERE r.course_id = :course_id
            ;";
        $query_conditions = "
            SELECT rc.id, rc.rule_id, rc.source_context_id, rc.lm_key, rc.lm_value, o.name as operator
            FROM {ari_rule_condition} rc
            JOIN {ari_rule_source_context} sc ON CAST(rc.source_context_id AS float) = CAST(sc.id  AS float)
            JOIN {ari_rule_operator} o ON CAST(o.id AS float) = CAST(rc.operator_id AS float)
            ;";
        $query_actions = "
            SELECT 
                ra.id, 
                ra.section,
                ra.rule_id, 
                a.name as actor,
                ra.action_title,	
                ra.action_text,
                att.name as action_type,
                ac.name as action_category,	
                ra.course_id,
                tc.name as target_context,	
                ra.dom_content_selector,	
                ra.dom_indicator_selector,	
                ra.viewport_selector,
                t.name as timing,
                ra.delay,
                ra.priority,	
                ra.repetitions
            FROM {ari_rule_action} ra 
            JOIN {ari_rule_action_type} att ON att.id = ra.action_type_id
            JOIN {ari_rule_action_category} ac ON ac.id = ra.action_category_id
            JOIN {ari_rule_actor} a ON ra.actor_id = a.id
            JOIN {ari_rule_target_context} tc ON ra.target_context_id = tc.id
            JOIN {ari_rule_timing} t ON t.id = ra.timing_id
            ;";

        
        $rules = $DB->get_records_sql($query_rules, array('course_id' => $course_id));
        $conditions = $DB->get_records_sql($query_conditions);
        $actions = $DB->get_records_sql($query_actions);
        
        // transform resulting data
        $result = [];
        foreach($rules as $key => $r){
            $result['rule' . $r->id] = [
                "id" => $r->id,
                "is_active" => $r->is_active,
                "is_per_section_rule" => $r->is_per_section_rule,
                "title" => $r->title,
                "course_id"  => $r->course_id,
                "Condition" => [],
                "Action" => [],
            ];
        }

        foreach($conditions as $key => $c){
            // Conditions/actions are fetched unfiltered by course above, so skip anything
            // whose rule_id wasn't in this course's $rules — otherwise another course's
            // conditions/actions would leak into $result for a rule id that collides.
            if (!isset($result['rule' . $c->rule_id])) {
                continue;
            }
            $source_context = $DB->get_record_sql("SELECT name FROM {ari_rule_source_context} WHERE id=:id", ['id' => $c->source_context_id]);
            $condition = [
                "id" => $c->id,
                "source_context" => $source_context->name == null ? 0 : $source_context->name,
                "key" => $c->lm_key,
                "value" => $c->lm_value,
                "operator" => $c->operator,
            ];
            array_push($result['rule' . $c->rule_id]["Condition"], $condition);
        }
        // TODO: Some DB fields are missing
        foreach($actions as $key => $a){
            if (!isset($result['rule' . $a->rule_id])) {
                continue;
            }
            $action = [
                "id" => $a->id,
                "actor" => $a->actor,
                "type" => $a->action_type,
                "category" => $a->action_category,
                "action_text" => $a->action_text,
                "action_title" => $a->action_title,
                "target_context" => $a->target_context,
                "moodle_course" => $a->course_id,
                "viewport_selector" => $a->viewport_selector,
                "dom_content_selector" => $a->dom_content_selector,
                "dom_indicator_selector" => $a->dom_indicator_selector,
                "timing" => $a->timing,
                "delay" =>  $a->delay,
                "priority" =>  $a->priority,
                "repetitions" => $a->repetitions,
            ];
            array_push($result['rule' . $a->rule_id]["Action"], $action);
        }
        //return array('data' => json_encode($debug));
        return array(
            'data' => json_encode($result),
            //'debug' => json_encode($rules)
        );
        
    }



    /**
     * Function to define parameters for get_rule_execution query
     * @return external_function_parameters
     */
    public static function get_rules_parameters() {
        return new external_function_parameters(
            array('data' => new external_single_structure(
                array('course_id' => new external_value(PARAM_INTEGER, '', VALUE_OPTIONAL),)
            )));
    }


    /**
     * Function to define return type for get_rule_execution query
     * @return external_single_structure
     */
    public static function get_rules_returns() {
        return new external_single_structure(
            array( 
                'data' => new external_value(PARAM_RAW, ''), 
                'debug' => new external_value(PARAM_RAW, '', VALUE_OPTIONAL),
            ));
    }

    
    /**
     * Function to enable ajax calls for get_rule_execution
     * @return bool
     */
    public static function get_rules_is_allowed_from_ajax() {
        return true;
    }
}