<?php
/**
 * Get the content-model instances (activities with extracted keywords) for a
 * specific course, to populate the Content Model page's instance dropdown.
 *
 * @package    local_ari
 * @copyright  2026 CATALPA, FernUniversität in Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * Test this script: http://<your-moodle-path>/local/ari/get_content_model_instances.php?cID=2
 */

define('AJAX_SCRIPT', true);

require_once('../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

$courseid = required_param('cID', PARAM_INT);

if (!$DB->record_exists('course', ['id' => $courseid])) {
    header('HTTP/1.1 404 Not Found');
    echo json_encode(['error' => 'Course not found']);
    die();
}

$sql = "
    SELECT DISTINCT
        instance_url_id,
        component,
        instance_id
    FROM {ari_content_model}
    WHERE course_id = :courseid
    ORDER BY component ASC, instance_id ASC
";

try {
    $instances = $DB->get_records_sql($sql, ['courseid' => $courseid]);

    $response = [];
    foreach ($instances as $instance) {
        $response[] = [
            'instance_url_id' => (int)$instance->instance_url_id,
            'component' => $instance->component,
            'instance_id' => (int)$instance->instance_id,
            'label' => $instance->component . ' (instance ' . $instance->instance_id . ')',
        ];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => 'Database error occurred']);
    debugging('Error fetching content model instances: ' . $e->getMessage(), DEBUG_DEVELOPER);
}
