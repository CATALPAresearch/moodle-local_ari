<?php
/**
 * Render the keywords related to a specific content-model instance, for the
 * Content Model page's "Fetch keywords" button.
 *
 * @package    local_ari
 * @copyright  2026 CATALPA, FernUniversität in Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * Test this script: http://<your-moodle-path>/local/ari/get_content_model_data.php?cID=2&instanceUrlID=185
 */

define('AJAX_SCRIPT', true);

require_once('../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');

require_login();

$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

$courseid = required_param('cID', PARAM_INT);
$instanceurlid = required_param('instanceUrlID', PARAM_INT);

if (!$DB->record_exists('course', ['id' => $courseid])) {
    header('HTTP/1.1 404 Not Found');
    echo '<div class="alert alert-danger">Course not found.</div>';
    die();
}

$candidatesql = "
    SELECT a1.course_id, a1.keyword, a1.id, a1.document_frequency, a1.instance_url_id
    FROM {ari_content_model} a1
    WHERE
        a1.course_id = :course_id AND
        a1.instance_url_id = :instance_url_id
    ORDER BY a1.document_frequency DESC
    LIMIT 20
";

try {
    $records = local_ari_find_similar_content($candidatesql, [
        'course_id' => $courseid,
        'instance_url_id' => $instanceurlid,
    ], 5);
} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo '<div class="alert alert-danger">Database error occurred.</div>';
    debugging('Error fetching content model data: ' . $e->getMessage(), DEBUG_DEVELOPER);
    die();
}

if (empty($records)) {
    echo '<div class="alert alert-info">No related keywords found for this instance.</div>';
    die();
}

echo '<table class="table"><thead><tr>' .
    '<th>Keyword</th><th>Component</th><th>Frequency here</th><th>Frequency there</th>' .
    '</tr></thead><tbody>';
foreach ($records as $record) {
    echo '<tr>' .
        '<td>' . htmlspecialchars($record->search_term) . '</td>' .
        '<td>' . htmlspecialchars($record->component) . '</td>' .
        '<td>' . (int)$record->freq1 . '</td>' .
        '<td>' . (int)$record->freq2 . '</td>' .
        '</tr>';
}
echo '</tbody></table>';
