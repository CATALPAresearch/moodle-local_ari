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

namespace local_ari\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Imports the content-model CSV via Moodle's cron, so the Content Model page's
 * "Import" button doesn't have to do the (10,000+ row) import inline in a web
 * request. Never invokes Python or any external process — it only reads a CSV
 * that an admin has already placed at local_ari_content_model_csv_path().
 *
 * @package    local_ari
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_content_model_adhoc_task extends \core\task\adhoc_task {

    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/local/ari/lib.php');

        $data = $this->get_custom_data();
        $path = $data->path ?? local_ari_content_model_csv_path();
        $truncate = !empty($data->truncate);

        mtrace("Importing content model from $path" . ($truncate ? ' (truncating first)' : '') . '...');
        $result = local_ari_import_content_model_csv($path, $truncate);
        mtrace("Imported {$result['imported']} rows, skipped {$result['skipped']} malformed rows.");
    }
}
