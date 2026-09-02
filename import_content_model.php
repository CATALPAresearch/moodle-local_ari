<?php
/**
 * Queue an import of the content-model CSV via Moodle's cron.
 *
 * Deliberately does not run the import inline, and never invokes Python or any
 * external process — it only queues \local_ari\task\import_content_model_adhoc_task,
 * which reads a CSV an admin has already placed at
 * local_ari_content_model_csv_path() the next time cron runs.
 *
 * @package    local_ari
 * @copyright  2026 CATALPA, FernUniversität in Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once('lib.php');
require_login();

$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

require_sesskey();

$truncate = optional_param('truncate', 0, PARAM_BOOL);
$path = local_ari_content_model_csv_path();
$returnurl = new moodle_url('/local/ari/content-model.php');

if (!is_readable($path)) {
    redirect($returnurl, "No file found at $path — place the CSV there first.", null, \core\output\notification::NOTIFY_ERROR);
}

$task = new \local_ari\task\import_content_model_adhoc_task();
$task->set_custom_data(['path' => $path, 'truncate' => $truncate]);
\core\task\manager::queue_adhoc_task($task);

redirect($returnurl, 'Import queued — it will run on the next cron cycle.', null, \core\output\notification::NOTIFY_SUCCESS);
