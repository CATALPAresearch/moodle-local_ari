<?php
/**
 * Get users for a specific course
 *
 * @package    local_ari
 * @copyright  2025 CATALPA, FernUniversität in Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * 
 * Test this script: http://<your-moodle-path>/local/ari/get_users.php?cID=2
 * 
 */

define('AJAX_SCRIPT', true);

require_once('../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');

// Security: Require login
require_login();

// Check capability
$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

// Get and validate course ID
$courseid = required_param('cID', PARAM_INT);

// Verify course exists
if (!$DB->record_exists('course', ['id' => $courseid])) {
    header('HTTP/1.1 404 Not Found');
    echo json_encode(['error' => 'Course not found']);
    die();
}

// Check if user has access to this course (optional but recommended)
$coursecontext = context_course::instance($courseid);
if (!has_capability('moodle/course:view', $coursecontext) && 
    !has_capability('moodle/analytics:managemodels', $context)) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['error' => 'Access denied']);
    die();
}

// Query to get distinct users from course logs
$sql = "
    SELECT DISTINCT
        log.userid,
        u.username,
        u.firstname,
        u.lastname,
        u.email
    FROM {logstore_standard_log} log
    INNER JOIN {user} u ON u.id = log.userid
    WHERE log.courseid = :courseid
        AND u.deleted = 0
        AND u.suspended = 0
    ORDER BY u.lastname ASC, u.firstname ASC
";

$params = ['courseid' => $courseid];

try {
    $users = $DB->get_records_sql($sql, $params);
    
    // Format the response
    $response = [];
    foreach ($users as $user) {
        $response[] = [
            'userid' => (int)$user->userid,
            'username' => $user->username,
            'fullname' => fullname($user),
            'email' => $user->email
        ];
    }
    
    // Set proper JSON headers
    header('Content-Type: application/json');
    echo json_encode($response);
    
} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => 'Database error occurred']);
    
    // Log the error for debugging (visible to admins only)
    debugging('Error fetching users: ' . $e->getMessage(), DEBUG_DEVELOPER);
}