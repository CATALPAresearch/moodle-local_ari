<?php
/**
 * LearnerModel - Collects learner related data from submodules that retrieve data regarding specific moodle activities.
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * LearnerModel
 * 
 * TODO
 * - submodules
 *   - ensure all fields are computed
 *   - fully implement Safran
 *   - course-section-wise metrics
 *   - @course total progress and total rel scores
 * - api
 *   - let user select LM element at the request, e.g. request only safran and longpage data and nothing else
 *   - limit time range through request parameters  
 * - deployment
 *   - store LM in the DB using the existing task under ./classes/tasks/learnermodel_task.php
 *   - test ari integration
 * 
 * 
 * LATER TODO
 * - need description of the LM in German and english
 * - semantic layer: Not all provided resources and activties are relevant for learning. Example quizzes, syllabus, and other resources with a more organisational purpus need to be excluded from the learner model.
 * - distinguish productive and receptive LM elements to filter them at/after the request
 * 
 */

require('../../../config.php');
require_once('../lib.php');

if (!isloggedin()) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}
require_login();

require_once('utils.php');
require_once('learner_model_assignment.php');
require_once('learner_model_course.php');
require_once('learner_model_hypervideo.php');
require_once('learner_model_longpage.php');
require_once('learner_model_questionnaire.php');
require_once('learner_model_quiz.php');
require_once('learner_model_safran.php');
require_once('learner_model_serial.php');
require_once('learner_model_university.php');
require_once('output.php');

class LearnerModel{
    
    public static $activity_array = [];
    public $elapsedTime = 0;
    public static $debug_messages = [];
    public $actionview = "viewed";
    public $target = "course";
    public $session_timeout = 1800;  // 1800s = 30m
    // we use this to guess the time a user had interaction with a course within a single session when we dont have further data available
    public $assumedTimeSpent = 300; // = 300s = 5m 
    
    public static $course_id = 0;
    public static $user_id = 0;
    public $time_period_start = 0;
    public $time_period_end = 0;
    public $timePeriod;
    public static $addTimePeriodToQuery = ""; // FIXME should be replaced with $time_period_start
    public static $addTimePeriodToQuerySafran = ""; // FIXME should be replaced with $time_period_start
    
    public $periodArray;

    function __construct() {
        $this->check_permissions();
        $this->set_time_periods();
        $this->validate_http_parameters();
    }

    function init(){
        
        // prepare
        $this->declare_data_structure();
        
        // build model
        $start_time = microtime(true); // measuring time of db query
        
        self::$activity_array['api']["path"] = (empty($_SERVER['HTTPS']) ? 'http' : 'https') . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        self::$activity_array['api']["execution_time_utc"] = (int)microtime(true);
        self::$activity_array['api']["execution_time"] = Date("d.m.y, H:i:s", microtime(true));
        self::$activity_array['api']["execution_duration"] = $this->elapsedTime;
            
        self::$activity_array["user"]["user_id"] = (int)self::$user_id;
        self::$activity_array["user"]["course_id"] = (int)self::$course_id;
        self::$activity_array["user"]["semester"] = $this->timePeriod;
        
        $query = "
            SELECT 
                tp.currentversionid
            FROM {user} u
            JOIN {tool_policy_acceptances} pa ON pa.userid = u.id
            JOIN {tool_policy} tp ON tp.currentversionid = pa.policyversionid
            JOIN {user_enrolments} ur ON ur.userid = u.id
            JOIN {enrol} e ON e.id = ur.enrolid
            JOIN {course} m ON e.courseid = m.id
            WHERE 
            u.id=:user_id AND
            (tp.currentversionid > 0 OR tp.currentversionid=4 OR tp.currentversionid=1) AND 
            e.courseid IS NOT NULL
            ORDER BY 
            u.username
        ";

        $res = $GLOBALS["DB"]->get_records_sql($query, array("user_id" => self::$user_id));
        
        $accepted_policies = [];
        foreach($res as $key=>$val){
            array_push($accepted_policies, (int)$val->currentversionid);
        }
        
        self::$activity_array["user"]["accepted_policies"] = $accepted_policies;

        $this->build_model_components();
        
        self::$activity_array["debug"] = self::$debug_messages;
        $elapsedTime = microtime(true) - $start_time;

        
        // output learner model
        $lmo = new LearnerModelOutput(self::$activity_array, $elapsedTime);
        
    }

    function check_permissions(){
        // Ensure access only managers and teachers but also for users requesting their own data
        if(isset($_REQUEST["user_id"]) && (int)$_REQUEST["user_id"] != (int)$GLOBALS["USER"]->id){
            $systemContent = context_system::instance();
            require_capability('moodle/analytics:managemodels', $systemContent);
        }
    }

    # Load request parameters
    function validate_http_parameters(){
        // Validate required parameters using Moodle's secure input functions
        if (!isset($_REQUEST["user_id"])) {
            throw new moodle_exception('missingparam', '', '', 'user_id');
        }
        self::$user_id = required_param('user_id', PARAM_INT);
        
        if (!isset($_REQUEST["course_id"])) {
            throw new moodle_exception('missingparam', '', '', 'course_id');
        }
        self::$course_id = required_param('course_id', PARAM_INT);
        
        // Validate optional period parameter
        if (isset($_REQUEST["period"])) {
            $this->timePeriod = clean_param($_REQUEST["period"], PARAM_ALPHANUMEXT);
            
            // Check if it's a semester code (WS22, SS23, etc.)
            if (preg_match('/^(WS|SS)\d{2}$/', $this->timePeriod)) {
                // Same bounds as everywhere in local_ari: SS 1 April - 1 October, WS 1 October - 1 April (Berlin).
                $period = local_ari_semester_bounds($this->timePeriod);
                $this->time_period_start = $period['from']->format("U");
                $this->time_period_end = $period['to']->format("U");
                
            } else {
                // Check if it's a date range (2021-04-01:2021-09-30)
                $spl = explode(':', $this->timePeriod);
                
                if (count($spl) !== 2) {
                    $msg = 'Invalid period format. Use semester code (WS22, SS23) or date range (2021-04-01:2021-09-30)';
                    error_log($msg);
                    throw new moodle_exception('error', '', '', $msg);
                }
                
                // Validate date format
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $spl[0]) || 
                    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $spl[1])) {
                        $msg = 'Invalid date format. Use YYYY-MM-DD format';
                        error_log($msg);
                        throw new moodle_exception('error', '', '', $msg);
                }
                
                try {
                    $start = new DateTimeImmutable($spl[0]);
                    $end = new DateTimeImmutable($spl[1]);
                    
                    if ($start >= $end) {
                        $msg = 'Start date must be before end date';
                        error_log($msg);
                        throw new moodle_exception('error', '', '', $msg);
                    }
                    
                    $this->time_period_start = $start->format("U");
                    $this->time_period_end = $end->format("U");
                    
                } catch (Exception $e) {
                    $msg = 'Invalid date values: ' . $e->getMessage();
                    error_log($msg);
                    throw new moodle_exception('error', '', '', $msg);
                }
            }
            
            self::$activity_array["user"]["semester_from"] = (int)$this->time_period_start;
            self::$activity_array["user"]["semester_to"] = (int)$this->time_period_end;
        } else {
            // No period: everything (the components filter on time_period_start <= t < time_period_end).
            $this->time_period_start = 0;
            $this->time_period_end = PHP_INT_MAX;
        }
    }

    function declare_data_structure(){
        self::$activity_array = array("debug" => []);
    }

    
    private function set_time_periods($start_year = 2018, $end_year = 2030) {
        $this->periodArray = [];
        
        $summer_start = '-04-01';  // April 1st
        $summer_end = '-09-30';    // September 30th
        $winter_start = '-10-01';  // October 1st
        $winter_end = '-03-31';    // March 31st (next year)
        
        for ($year = $start_year; $year <= $end_year; $year++) {
            $year_short = substr((string)$year, 2, 2);
            
            // Summer semester (SS)
            $this->periodArray["SS{$year_short}"] = [
                'from' => new DateTimeImmutable("{$year}{$summer_start}"),
                'to' => new DateTimeImmutable("{$year}{$summer_end}")
            ];
            
            // Winter semester (WS)
            $this->periodArray["WS{$year_short}"] = [
                'from' => new DateTimeImmutable("{$year}{$winter_start}"),
                'to' => new DateTimeImmutable(($year + 1) . $winter_end)
            ];
        }

        # TODO: Concat string for filter queries for time ranges
        //if ($this->timePeriod !== "none") {
        //    self::$addTimePeriodToQuery = $this->timePeriodToSemesterInterval($this->timePeriod);
        //    self::$addTimePeriodToQuerySafran = $this->timePeriodToSemesterInterval($this->timePeriod, "sqa.");
        //}
    }
    

    function timePeriodToSemesterInterval($timePeriod, $timeCreatedPrefix = ""){
        //$this->time_period_start = $this->periodArray[$timePeriod]["from"]->format("U");
        $this->time_period_start = $this->periodArray[$timePeriod]["from"]->format("U");
        $this->time_period_end = $this->periodArray[$timePeriod]["to"]->format("U");

        
        $addTimePeriodToQuery = " AND " .
            $timeCreatedPrefix . "timecreated > " . $this->time_period_start . " AND " .
            $timeCreatedPrefix . "timecreated < " . $this->time_period_end . "";
    
        return $addTimePeriodToQuery;
    }

    /**
     * Assembles default entries of the learner model for a single component or the overall course
     */
    function get_default_entries($component_name){

        [$first_access, $last_access] = $this->get_first_last_access($component_name);
        $logs = $this->get_log_records($component_name);
        [$number_of_sessions, $time_spent, $active_days, $activity_span, $activity_sequence_last_7_days,
            $mean_session_length, $sd_session_length] = $this->get_activity_stats($logs);
        $last_activity = $this->get_last_activity($component_name);

        if($component_name == ""){
            $component_name = "course";
        }
        // Without any event there is no first or last access: null, not the Unix epoch.
        $date = fn($t) => $t ? Date("d.m.y, H:i:s", $t) : null;
        self::$activity_array[$component_name]["first_access"] = $first_access ?: null;
        self::$activity_array[$component_name]["first_access_date"] = $date($first_access);
        self::$activity_array[$component_name]["last_access"] = $last_access ?: null;
        self::$activity_array[$component_name]["last_access_date"] = $date($last_access);
        self::$activity_array[$component_name]["last_access_days_ago"] = $last_access
            ? (int)(new DateTime())->diff(new DateTime(Date("d.m.Y", $last_access)))->format("%a") : null;
        self::$activity_array[$component_name]["number_of_sessions"] = (int)$number_of_sessions;
        self::$activity_array[$component_name]["mean_session_length"] = $mean_session_length;
        self::$activity_array[$component_name]["sd_session_length"] = $sd_session_length;
        self::$activity_array[$component_name]["total_time_spent"] = $time_spent;
        self::$activity_array[$component_name]["total_time_spent_hms"] = sprintf('%d:%02d:%02d',
            intdiv($time_spent, 3600), intdiv($time_spent % 3600, 60), $time_spent % 60);
        self::$activity_array[$component_name]["active_days"] = $active_days;
        self::$activity_array[$component_name]["activity_span"] = $activity_span;
        self::$activity_array[$component_name]["activity_sequence_last7days"] = $activity_sequence_last_7_days;
        self::$activity_array[$component_name]["last_activity"] = $last_activity;
    }

    /**
     * Condition on timecreated for the requested period (empty without a period).
     */
    function period_condition($prefix = ""){
        if ($this->time_period_end >= PHP_INT_MAX && $this->time_period_start <= 0) {
            return "";
        }
        return " AND {$prefix}timecreated >= " . (int)$this->time_period_start .
            " AND {$prefix}timecreated < " . (int)$this->time_period_end . " ";
    }


    // Define which model components to build
    private function get_model_components() {
        return [
            // moodle core plugins
            'assignment' => ['class' => 'LearnerModelAssignment', 'required' => true],
            'quiz' => ['class' => 'LearnerModelQuiz', 'required' => true],
            'questionnaire' => ['class' => 'LearnerModelQuestionnaire', 'required' => true],
            'course' => ['class' => 'LearnerModelCourse', 'required' => true],
            
            // third party activity plugins
            'longpage' => ['class' => 'LearnerModelLongpage', 'plugin' => 'mod_longpage'],
            // Disabled for now (2026-12-16): Safran is not used in the course; set 'enabled' => true to restore.
            'safran' => ['class' => 'LearnerModelSafran', 'plugin' => 'mod_safran', 'enabled' => false],
            'hypervideo' => ['class' => 'LearnerModelHypervideo', 'plugin' => 'mod_hypervideo'],
            'serial' => ['class' => 'LearnerModelSerial', 'plugin' => 'format_serial3'],

            // non-Moodle date
            // Enrolment data from the university, disabled for now (2026-12-16); set 'enabled' => true to restore.
            'university' => ['class' => 'LearnerModelUniversityData', 'required' => true, 'enabled' => false],
        ];
    }

    private function build_model_components() {
        foreach ($this->get_model_components() as $key => $config) {
            if (($config['enabled'] ?? true) === false) {
                continue;
            }
            // Third-party components only where their plugin is installed.
            if (isset($config['plugin']) && core_plugin_manager::instance()->get_plugin_info($config['plugin']) === null) {
                continue;
            }

            $class = $config['class'];
            if (class_exists($class)) {
                $instance = new $class();
                $instance->build_model();
            }
        }
    }


    /**
     * Returns the UTC timestampe of the first and last access to the course respective to a given component of the course
     */
    function get_first_last_access($component = ''){

        if($component != ""){
            $component = " AND component='". $component . "'";
        }
        $addTimePeriodToQuery = $this->period_condition();
        $query_course_fa_la = "
            SELECT 
                MIN(timecreated) AS first_access,
                MAX(timecreated) AS last_access
            FROM {logstore_standard_log}
            WHERE 
                courseid = ? AND
                userid = ? AND
                timecreated > 1000 $addTimePeriodToQuery $component     
            ;
        ";

        $res = $GLOBALS["DB"]->get_record_sql($query_course_fa_la, array(self::$course_id, self::$user_id));
        
        return [(int)$res->first_access, (int)$res->last_access];
    }

    /**
     * 
     */
    function get_log_records($component = ""){
        if($component != ""){
            $component = " AND component='". $component . "'";
        }
        $addTimePeriodToQuery = $this->period_condition();
        $query_course_records = "
            SELECT
                id,
                timecreated,
                component,
                contextid,
                contextinstanceid
            FROM {logstore_standard_log}
            WHERE 
                courseid = :course_id AND
                userid = :user_id AND
                timecreated > 1000 $addTimePeriodToQuery $component
            ORDER BY timecreated ASC
        ";
        $res = $GLOBALS["DB"]->get_records_sql($query_course_records, array(
            'course_id' => self::$course_id, 
            'user_id' => self::$user_id
        ));
        return $res;
    }

    /**
     * 
     */
    function get_last_activity($component = ""){
        if($component != ""){
            $component = " AND component='". $component . "'";
        }
        $addTimePeriodToQuery = $this->period_condition();
        $query_course_records = "
            SELECT
                contextinstanceid,
                component
            FROM {logstore_standard_log}
            WHERE 
                courseid = :course_id AND
                userid = :user_id AND
                component <> 'core' AND
                timecreated > 1000 $addTimePeriodToQuery $component
            ORDER BY timecreated DESC
        ";
        $res = $GLOBALS["DB"]->get_record_sql($query_course_records, array(
            'course_id' => self::$course_id, 
            'user_id' => self::$user_id
        ), IGNORE_MULTIPLE);

        $url = '';
        // Only activity modules have a view page.
        if($res && str_starts_with($res->component, 'mod_') && $res->contextinstanceid){
            $url = new moodle_url('/mod/'. explode('_', $res->component)[1] .'/view.php', array('id' => $res->contextinstanceid));
        }
        return (string) $url;
    }

    /**
     * 
     */
    function get_activity_stats($recordsCourseAccess){
        $number_of_sessions = 0;
        $time_spent = 0;
        $days = [];
        $activity_sequence_last_7_days = [];
        $sessions = [];   // length of each session in seconds
        $last_record_time = 0;
        $first_time = 0;
        $weekago = LearnerModelUtils::get_date_7days_ago();

        foreach ($recordsCourseAccess as $singleRecord) {
            // there are events in the DB which dont have a proper timestamp, usually somewhere below 1000 (those are system logs, not relevant to user data)
            $time = (int)$singleRecord->timecreated;
            if ($time < 1000){
                continue;
            }
            $first_time = $first_time ?: $time;
            $days[Date("Y-m-d", $time)] = true;
            if ($time > $weekago && $singleRecord->component != "core"){
                $activity_sequence_last_7_days[] = $singleRecord->component . ":" . $singleRecord->contextid;
            }
            // time difference between 2 events is larger than $session_timeout ? must be a new session
            if ($last_record_time === 0 || ($last_record_time + $this->session_timeout) < $time) {
                $number_of_sessions++;
                $sessions[] = 0;
            } else {
                // 2 events in the same session: the time between them counts as time spent. The time after
                // the last event of a session is unknown and not counted.
                $time_spent += $time - $last_record_time;
                $sessions[count($sessions) - 1] += $time - $last_record_time;
            }
            $last_record_time = $time;
        }

        // Whole days between the first and the last event (0 if on the same day).
        $activity_span = $first_time ? (int)(new DateTime(Date("Y-m-d", $first_time)))->diff(
            new DateTime(Date("Y-m-d", $last_record_time)))->format("%a") : 0;
        $mean = $sessions ? array_sum($sessions) / count($sessions) : null;
        $sd = $sessions ? sqrt(array_sum(array_map(fn($x) => ($x - $mean) ** 2, $sessions)) / count($sessions)) : null;

        return [$number_of_sessions, $time_spent, count($days), $activity_span, $activity_sequence_last_7_days,
            $mean === null ? null : round($mean), $sd === null ? null : round($sd)];
    }

    // Collect debug messages and store them in the array $debug_messages to become a part of the output
    public static function debug($msg){
        array_push(self::$debug_messages, $msg);
    }
}



$lm = new LearnerModel();
$lm->init();
