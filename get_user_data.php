<?php
/**
 * Get detailed user activity data for a specific course
 *
 * @package    local_ari
 * @copyright  2025 CATALPA, FernUniversität in Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * 
 * * Test this script: http://<your-moodle-path>/local/ari/get_users_data.php?cID=2&uID=2&tperiod=SS22
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');
require_login();

$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

global $DB;

// Get parameters (keeping original validation style)
$user_id = required_param("uID", PARAM_INT);
$course_id = required_param("cID", PARAM_INT);
$timePeriod = optional_param("tperiod", "none", PARAM_ALPHANUMEXT);

$blank = "---";
$session_timeout = 1800;
$assumedTimeSpent = 300;
$dayInSeconds = 86400;

$activity_array = array(
    "course_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
        "total_sessions" => $blank,
        "total_time_spent" => $blank,
        "ratio_active_days" => $blank,
        "activity_sequence_last7days" => $blank,
        "selected_goal" => $blank,
        "course_unit_completion" => $blank,
        "course_unit_success" => $blank
    ),
    "assign_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
        "sessions" => $blank,
        "time_spent" => $blank,
        "submissions_per_instance" => $blank,
        "scores" => $blank
    ),
    "quiz_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
        "sessions" => $blank,
        "time_spent" => $blank,
        "count_attempts" => $blank,
        "count_unique_quizes" => $blank,
        "count_unique_repeated_quizes" => $blank,
        "count_attempts_per_quiz" => $blank,
        "avg_attempt_time_per_task" => $blank,
        "reattempt_delay" => $blank,
        "scores" => $blank
    ),
    "safran_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
        "sessions" => $blank,
        "time_spent" => $blank,
    ),
    "longpage_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
        "sessions" => $blank,
        "time_spent" => $blank,
        "ratio_read_text" => $blank,
        "count_opened_quizzes" => $blank,
        "count_marks" => $blank,
        "count_bookmarks" => $blank,
        "count_public_comments" => $blank,
        "count_private_comments" => $blank
    ),
    "dashboard_activity" => array(
        "count_goal_changes" => $blank,
        "count_reflection_attempts" => $blank,
        "count_reflection_submissions" => $blank,
        "count_bookmark_additions" => $blank
    ),
    "hypervideo_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank,
    ),
    "format_ladtopics_activity" => array(
        "first_access" => $blank,
        "last_access" => $blank
    )
);

$periodArray = [
    new DateTimeImmutable("2018-03-01"),
    new DateTimeImmutable("2018-09-01"),
    new DateTimeImmutable("2019-03-01"),
    new DateTimeImmutable("2019-09-01"),
    new DateTimeImmutable("2020-03-01"),
    new DateTimeImmutable("2020-09-01"),
    new DateTimeImmutable("2021-03-01"),
    new DateTimeImmutable("2021-09-01"),
    new DateTimeImmutable("2022-03-01"),
    new DateTimeImmutable("2022-09-01"),
    new DateTimeImmutable("2023-03-01"),
    new DateTimeImmutable("2023-09-01"),
    new DateTimeImmutable("2024-03-01")
];

$addTimePeriodToQuery = "";
$addTimePeriodToQuerySafran = "";

function timePeriodToSemesterInterval($startDate, $periodArray, $timeCreatedPrefix = "") {
    $from = $periodArray[$startDate];
    $fromInU = $from->format("U");
    $to = $periodArray[$startDate + 1]->sub(new DateInterval('P1D'));
    $toInU = $to->format("U");
    
    return " AND " . $timeCreatedPrefix . "timecreated > " . $fromInU . 
           " AND " . $timeCreatedPrefix . "timecreated < " . $toInU;
}

function timeUtoHMS($timeInU) {
    $hours = floor($timeInU / 3600);
    $minutes = floor(($timeInU - ($hours * 3600)) / 60);
    $seconds = ($timeInU - (($hours * 3600) + ($minutes * 60)));
    return $hours . " h " . $minutes . " m " . $seconds . " s";
}

if ($timePeriod !== "none") {
    $addTimePeriodToQuery = timePeriodToSemesterInterval($timePeriod, $periodArray);
    $addTimePeriodToQuerySafran = timePeriodToSemesterInterval($timePeriod, $periodArray, "sqa.");
}

// Define all queries (keeping original queries exactly as they were)
$query_course_fa_la = "
SELECT 
    MIN(timecreated) AS first_access,
    MAX(timecreated) AS last_access
FROM {logstore_standard_log}
WHERE 
    courseid = ? AND
    userid = ? AND
    timecreated > 1000" . $addTimePeriodToQuery;

$query_course_access = "
SELECT
    id,
    timecreated,
    component,
    contextid
FROM {logstore_standard_log}
WHERE 
    courseid = ? AND
    userid = ?$addTimePeriodToQuery
ORDER BY timecreated ASC";

$query_activity_fa_la = "
SELECT 
    MIN(timecreated) AS first_access,
    MAX(timecreated) AS last_access 
FROM {logstore_standard_log}
WHERE 
    courseid = ? AND
    userid = ? AND
    component = ? AND
    timecreated > 1000$addTimePeriodToQuery";

$query_activity_access = "
SELECT 
    id,
    timecreated
FROM {logstore_standard_log}
WHERE 
    courseid = ? AND
    userid = ? AND
    component = ?
    $addTimePeriodToQuery
ORDER BY timecreated ASC";

$query_submissions = "
SELECT 
    ag.grade AS scores
FROM {assign} AS assign
JOIN {assign_grades} AS ag
    ON ag.assignment = assign.id
WHERE 
    course = ? AND
    userid = ?
    $addTimePeriodToQuery
ORDER BY timecreated ASC";

$query_quiz_attempts = "
SELECT
    AVG(qua.timefinish - qua.timestart) AS avgTime,
    MAX(qua.attempt) AS attempts,
    qu.name
FROM {quiz} AS qu
JOIN {quiz_attempts} AS qua
    ON qu.id = qua.quiz
WHERE 
    qu.course = ? AND
    qua.userid = ? AND
    qua.state = 'finished'
    $addTimePeriodToQuery
GROUP BY qu.name";

$query_quiz_scores = "
SELECT
    qu.name,
    qug.grade
FROM {quiz} AS qu
JOIN {quiz_grades} AS qug
    ON qu.id=qug.quiz
WHERE  
    qu.course = ? AND
    qug.userid = ?";

$query_course_modules_completion = "
SELECT
    coursemoduleid,
    completionstate
FROM {course_modules_completion} AS cmc,
    {course_modules} AS cm,
    {modules} AS m
WHERE  
    cm.course = ? AND
    cmc.userid = ? AND
    cmc.coursemoduleid=cm.id AND
    cm.module=m.id AND
    cmc.completionstate=1 AND
    (m.name='assign' OR
    m.name='quiz' OR
    m.name='safran')
ORDER BY added ASC";

$query_safran_fa_la = "
SELECT 
MIN(sqa.timecreated) AS first_access,
MAX(sqa.timecreated) AS last_access 
FROM {safran_q_attempt} AS sqa,
    {safran_question} AS sq,
    {safran} AS s
WHERE 
sqa.userid = ? AND
sqa.questionid = sq.id AND
sq.course = s.id AND
s.course = ?";

$query_safran_access = "
SELECT 
    sqa.id,
    sqa.timecreated
FROM {safran_q_attempt} AS sqa,
    {safran_question} AS sq,
    {safran} AS s
WHERE 
sqa.userid = ? AND
sqa.questionid = sq.id AND
sq.course = s.id AND
s.course = ?
ORDER BY sqa.timecreated ASC";

$query_activity_ladtopics_access = "
SELECT 
    other
FROM {logstore_standard_log}
WHERE 
    courseid = ? AND
    userid = ? AND
    component = ?";

$query_longpage_posts = "
SELECT
    SUM(lp.ispublic) AS sum,
    COUNT(lp.id) AS count
FROM {longpage_posts} AS lp,
    {longpage} AS l
WHERE l.course = ? AND
    lp.creatorid = ? AND
    lp.longpageid = l.id
    $addTimePeriodToQuery";

$query_longpage_annotations = "
SELECT la.id,
        type,
        ispublic,
        longpageid
FROM {longpage_annotations} AS la,
    {longpage} AS l
WHERE l.course = ? AND
    la.creatorid = ? AND
    la.longpageid = l.id
    $addTimePeriodToQuery";

$query_longpage_instances = "
SELECT
    id,
    name
FROM
    {longpage}
WHERE
    course = ?";

$query_longpage_reading_progress = "
SELECT
    COUNT(DISTINCT section) AS count,
    sectioncount,
    longpageid
FROM {longpage_reading_progress}
WHERE course = ? AND
    userid = ?
GROUP BY
    longpageid, sectioncount";

$query_course_sections = "
SELECT 
    id, sequence, 
    CASE WHEN name IS NULL
    THEN 'NoName'
    ELSE name
END AS name
FROM {course_sections}
WHERE 
    course = ?";

$recordsActivityFaLa = array();
$recordsActivityAccess = array();
$recordsCourseAccess = array();

$dbman = $DB->get_manager();
$start = microtime(true);

// Fetch common records
foreach ($activity_array as $activityName => $activityArr) {
    $convertComponent = "mod_" . explode("_", $activityName)[0];
    
    if ($convertComponent === "mod_course") {
        try {
            $recordsActivityFaLa[$activityName] = $DB->get_record_sql($query_course_fa_la, array($course_id, $user_id));
            $recordsCourseAccess = $DB->get_records_sql($query_course_access, array($course_id, $user_id));
        } catch (Exception $e) {
            echo "DB error: " . $e->getMessage();
        }
        continue;
    }
    
    if ($dbman->table_exists(explode("_", $activityName)[0])) {
        try {
            $recordsActivityFaLa[$activityName] = $DB->get_record_sql($query_activity_fa_la, array($course_id, $user_id, $convertComponent));
            $recordsActivityAccess[$activityName] = $DB->get_records_sql($query_activity_access, array($course_id, $user_id, $convertComponent));
        } catch (Exception $e) {
            echo "DB error: " . $e->getMessage();
        }
    }
}

// Fetch uncommon records
try {
    $records_subs = $DB->get_records_sql($query_submissions, array($course_id, $user_id));
    $records_course_sections = $DB->get_records_sql($query_course_sections, array($course_id));
    $records_course_modules_completion = $DB->get_records_sql($query_course_modules_completion, array($course_id, $user_id));
    $records_quiz_scores = $DB->get_records_sql($query_quiz_scores, array($course_id, $user_id));
    $records_quiz_attempts = $DB->get_records_sql($query_quiz_attempts, array($course_id, $user_id));
    
    if ($dbman->table_exists("safran_q_attempt")) {
        $records_safran_fa_la = $DB->get_record_sql($query_safran_fa_la, array((int)$user_id, (int)$course_id));
        $records_safran_access = $DB->get_records_sql($query_safran_access, array((int)$user_id, (int)$course_id));
    }
    
    $records_format_ladtopics_fa_la_access = $DB->get_records_sql($query_activity_ladtopics_access, array($course_id, $user_id, "format_ladtopics"));
    
    if ($dbman->table_exists("longpage")) {
        $records_longpage_posts = $DB->get_record_sql($query_longpage_posts, array($course_id, $user_id));
        $records_longpage_annotations = $DB->get_records_sql($query_longpage_annotations, array($course_id, $user_id));
        $records_longpage_reading_progress = $DB->get_records_sql($query_longpage_reading_progress, array($course_id, $user_id));
        $records_longpage_instances = $DB->get_records_sql($query_longpage_instances, array($course_id));
    }
} catch (Exception $e) {
    echo "DB error: " . $e->getMessage();
}

$elapsedTime = microtime(true) - $start;
echo "<div>ElapsedTime(DBfetch): " . number_format($elapsedTime, 6) . " seconds</div>";

// Process submissions
if (count($records_subs) > 0) {
    $tmparr = array();
    foreach ($records_subs as $singleRecord) {
        $tmparr[] = number_format($singleRecord->scores, 0);
    }
    $activity_array["assign_activity"]["submissions_per_instance"] = count($records_subs);
    $activity_array["assign_activity"]["scores"] = $tmparr;
}

// Process quiz attempts
if (count($records_quiz_attempts) > 0) {
    $tmparr = array();
    $tmparr2 = array();
    $tmp = 0;
    $tmp2 = 0;
    
    foreach ($records_quiz_attempts as $singleRecord) {
        $tmp += $singleRecord->attempts;
        if ($singleRecord->attempts != 1) $tmp2++;
        $tmparr[] = $singleRecord->name . ": " . $singleRecord->attempts;
        $tmparr2[] = $singleRecord->name . ": " . timeUtoHMS(floor($singleRecord->avgtime));
    }
    $activity_array["quiz_activity"]["count_attempts"] = $tmp;
    $activity_array["quiz_activity"]["count_unique_quizes"] = count($records_quiz_attempts);
    $activity_array["quiz_activity"]["count_unique_repeated_quizes"] = $tmp2;
    $activity_array["quiz_activity"]["avg_attempt_time_per_task"] = $tmparr2;
    $activity_array["quiz_activity"]["count_attempts_per_quiz"] = $tmparr;
}

// Process course sections completion
if (count($records_course_sections) > 0) {
    $tmparr1 = array();
    $tmparr2 = array();
    
    foreach ($records_course_sections as $singleRecord) {
        $completions = 0;
        $completions_success = 0;
        $modulesInSection = count(explode(",", $singleRecord->sequence));
        
        foreach ($records_course_modules_completion as $singleRecord2) {
            if ($singleRecord2->completionstate == 0) continue;
            if (strpos($singleRecord->sequence, $singleRecord2->coursemoduleid)) {
                $completions++;
                if ($singleRecord2->completionstate == 2) $completions_success++;
            }
        }
        
        if ($modulesInSection != 0) {
            $tmparr1[] = $singleRecord->name . ": " . number_format($completions / $modulesInSection, 2);
        }
        if ($completions != 0) {
            $tmparr2[] = $singleRecord->name . ": " . number_format($completions_success / $completions, 2);
        }
    }
    $activity_array["course_activity"]["course_unit_completion"] = $tmparr1;
    $activity_array["course_activity"]["course_unit_success"] = $tmparr2;
}

// Process quiz scores
if (count($records_quiz_scores) > 0) {
    $tmparr = array();
    foreach ($records_quiz_scores as $singleRecord) {
        $tmparr[] = $singleRecord->name . ": " . number_format($singleRecord->grade, 2);
    }
    $activity_array["quiz_activity"]["scores"] = $tmparr;
}

// Process Safran data
if (isset($records_safran_fa_la) && $records_safran_fa_la) {
    $activity_array["safran_activity"]["first_access"] = date("d.m.y, H:i:s", $records_safran_fa_la->first_access);
    $activity_array["safran_activity"]["last_access"] = date("d.m.y, H:i:s", $records_safran_fa_la->last_access);
}

if (isset($records_safran_access) && count($records_safran_access) > 0) {
    $sessionsSafran = 0;
    $timeSpentSafran = 0;
    $lastRecordSafran = 0;
    
    foreach ($records_safran_access as $singleRecord) {
        if ($singleRecord->timecreated < 1000) continue;
        if (($lastRecordSafran + $session_timeout) < $singleRecord->timecreated) {
            $sessionsSafran++;
            $timeSpentSafran += $assumedTimeSpent;
        } else {
            $timeSpentSafran += $singleRecord->timecreated - $lastRecordSafran;
        }
        $lastRecordSafran = $singleRecord->timecreated;
    }
    
    $activity_array["safran_activity"]["sessions"] = $sessionsSafran;
    $activity_array["safran_activity"]["time_spent"] = timeUToHMS($timeSpentSafran);
}

// Process LADTopics
if (count($records_format_ladtopics_fa_la_access) > 0) {
    $tmparr = array();
    foreach ($records_format_ladtopics_fa_la_access as $singleRecord) {
        $tmparr[] = explode(":", $singleRecord->other)[1];
    }
    
    sort($tmparr);
    
    $activity_array["format_ladtopics_activity"]["first_access"] = date("d.m.y, H:i:s", $tmparr[0]);
    $activity_array["format_ladtopics_activity"]["last_access"] = date("d.m.y, H:i:s", $tmparr[count($tmparr) - 1]);
}

// Process Longpage annotations
if (isset($records_longpage_annotations) && count($records_longpage_annotations) > 0 && isset($records_longpage_instances)) {
    $tmparr = array();
    
    foreach ($records_longpage_instances as $singleRecord) {
        $tmparr[$singleRecord->id]["marks"] = 0;
        $tmparr[$singleRecord->id]["bookmarks"] = 0;
        $tmparr[$singleRecord->id]["publicComments"] = 0;
        $tmparr[$singleRecord->id]["privateComments"] = 0;
        $tmparr[$singleRecord->id]["name"] = $singleRecord->name;
        $tmparr[$singleRecord->id]["count"] = 0;
        $tmparr[$singleRecord->id]["sectionCount"] = 0;
    }
    
    foreach ($records_longpage_annotations as $singleRecord) {
        if ($singleRecord->type == 0) $tmparr[$singleRecord->longpageid]["marks"] += 1;
        if ($singleRecord->type == 1) {
            if ($singleRecord->ispublic == 1) $tmparr[$singleRecord->longpageid]["publicComments"] += 1;
            if ($singleRecord->ispublic == 0) $tmparr[$singleRecord->longpageid]["privateComments"] += 1;
        }
        if ($singleRecord->type == 2) $tmparr[$singleRecord->longpageid]["bookmarks"] += 1;
    }
    
    if (isset($records_longpage_reading_progress)) {
        foreach ($records_longpage_reading_progress as $singleRecord) {
            $tmparr[$singleRecord->longpageid]["count"] = $singleRecord->count;
            $tmparr[$singleRecord->longpageid]["sectionCount"] = $singleRecord->sectioncount;
        }
    }
    
    $countMarks = array();
    $countBookmarks = array();
    $countPublicComments = array();
    $countPrivateComments = array();
    $ratioReadText = array();
    
    foreach ($tmparr as $singleRecord) {
        $countMarks[] = $singleRecord["name"] . ": " . $singleRecord["marks"];
        $countBookmarks[] = $singleRecord["name"] . ": " . $singleRecord["bookmarks"];
        $countPublicComments[] = $singleRecord["name"] . ": " . $singleRecord["publicComments"];
        $countPrivateComments[] = $singleRecord["name"] . ": " . $singleRecord["privateComments"];
        if ($singleRecord["sectionCount"] != 0) {
            $ratioReadText[] = $singleRecord["name"] . ": " . number_format($singleRecord["count"] / $singleRecord["sectionCount"], 2) . " %";
        }
    }
    
    $activity_array["longpage_activity"]["count_marks"] = $countMarks;
    $activity_array["longpage_activity"]["count_bookmarks"] = $countBookmarks;
    $activity_array["longpage_activity"]["count_public_comments"] = $countPublicComments;
    $activity_array["longpage_activity"]["count_private_comments"] = $countPrivateComments;
    $activity_array["longpage_activity"]["ratio_read_text"] = $ratioReadText;
}

// Insert first/last access data
foreach ($recordsActivityFaLa as $activityName => $activityArr) {
    foreach ($activityArr as $dataKey => $data) {
        if ($data != 0) {
            $activity_array[$activityName][$dataKey] = date("d.m.y, H:i:s", $data);
        }
    }
}

// Calculate course sessions and time
$lastRecord = 0;
$sessions = 0;
$timeSpent = 0;
$activeDays = 0;
$lastDay = 0;

$today = new DateTimeImmutable("now", new DateTimeZone('Europe/Berlin'));
$sevenDaysAgo = $today->sub(new DateInterval('P7D'));
$sevenDaysAgoInU = $sevenDaysAgo->format("U");
$activitySequenceLast7Days = array();

foreach ($recordsCourseAccess as $singleRecord) {
    if ($singleRecord->timecreated < 1000) continue;
    if ((int)date("z", $singleRecord->timecreated) != (int)$lastDay) $activeDays++;
    if ($singleRecord->timecreated > $sevenDaysAgoInU && $singleRecord->component != "core") {
        $activitySequenceLast7Days[] = $singleRecord->component . ":" . $singleRecord->contextid;
    }
    if (($lastRecord + $session_timeout) < $singleRecord->timecreated) {
        $sessions++;
        $timeSpent += $assumedTimeSpent;
    } else {
        $timeSpent += $singleRecord->timecreated - $lastRecord;
    }
    $lastRecord = $singleRecord->timecreated;
    $lastDay = date("z", $lastRecord);
}

$totalTimeSpent = timeUtoHMS($timeSpent);

if ($timePeriod !== 'none') {
    $from = $periodArray[$timePeriod];
    $diff = $today->diff($from);
    $semesterDays = (int)$diff->format("%a");
    if ($semesterDays > 180) $semesterDays = 180;
    $ratioActiveDays = $activeDays . " / " . $semesterDays . " = " . number_format($activeDays / $semesterDays, 4);
} else {
    $ratioActiveDays = "---";
}

$activity_array["course_activity"]["total_sessions"] = $sessions;
$activity_array["course_activity"]["total_time_spent"] = $totalTimeSpent;
$activity_array["course_activity"]["ratio_active_days"] = $ratioActiveDays;
$activity_array["course_activity"]["activity_sequence_last7days"] = $activitySequenceLast7Days;

// Calculate sessions for individual activities
foreach ($recordsActivityAccess as $activityName => $activityArr) {
    $lastRecord = 0;
    $sessions = 0;
    $timeSpent = 0;
    
    foreach ($activityArr as $data) {
        if ($data->timecreated < 1000) continue;
        if (($lastRecord + $session_timeout) < $data->timecreated) {
            $sessions++;
            $timeSpent += $assumedTimeSpent;
        } else {
            $timeSpent += $data->timecreated - $lastRecord;
        }
        $lastRecord = $data->timecreated;
    }
    
    $timeSpentFormatted = timeUtoHMS($timeSpent);
    if ($sessions != 0) $activity_array[$activityName]["sessions"] = $sessions;
    if ($timeSpent != 0) $activity_array[$activityName]["time_spent"] = $timeSpentFormatted;
}

// Output HTML
echo "<style>
    th {border: 1px solid #dddddd; padding: 4px;}
    td {border: 1px solid #dddddd; padding: 4px;}
    .arrayInTableStyle {max-height: 4em; overflow: auto;}
</style>";

foreach ($activity_array as $key1 => $activity) {
    echo "<strong class='activityDescription'>" . htmlspecialchars($key1) . "</strong><br>";
    
    $table_headers = "<thead><tr>";
    $table_data = "<tbody><tr>";
    
    foreach ($activity as $key2 => $entry) {
        $table_headers .= "<th>" . htmlspecialchars($key2) . " </th>";
        if (is_array($entry)) {
            $arrayInTable = "<div class='arrayInTableStyle'>";
            foreach ($entry as $arrayEntry) {
                $arrayInTable .= "<div>" . htmlspecialchars($arrayEntry) . "</div>";
            }
            $arrayInTable .= "</div>";
            $table_data .= "<td>" . $arrayInTable . " </td>";
        } else {
            $table_data .= "<td>" . htmlspecialchars($entry) . " </td>";
        }
    }
    echo "<div><table>" . $table_headers . "</tr></thead>" . $table_data . "</tr></tbody></table></div><br>";
}