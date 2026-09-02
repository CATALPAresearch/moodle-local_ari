#!/usr/bin/env php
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
 * Import a content-model CSV into {ari_content_model}.
 *
 * Keyword extraction itself stays in scripts/keyword_extraction.py: it needs a
 * German NLP pipeline (spaCy's de_core_news_lg model, compound-noun splitting)
 * that has no equivalent library in PHP, and is never invoked by Moodle itself
 * — run it separately, then import its CSV output with this script (or queue
 * \local_ari\task\import_content_model_adhoc_task from the Content Model page,
 * which does the same import via Moodle's cron instead of a CLI session).
 *
 * Usage:
 *   php cli/import_content_model.php
 *   php cli/import_content_model.php --file=/path/to/content-model.csv --truncate
 *
 * With no --file, imports from local_ari_content_model_csv_path() — the same
 * fixed location ($CFG->dataroot . '/local_ari/content-model.csv') the
 * Content Model page's "Import" button uses.
 *
 * @package    local_ari
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');
require_once($CFG->libdir . '/clilib.php');

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'file' => false,
        'truncate' => false,
    ],
    ['h' => 'help']
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'core_admin', $unrecognized));
}

if ($options['help']) {
    echo "Import a content-model CSV (course_id,component,instance_url_id,instance_id,
instance_section_num,keyword,document_frequency) into {ari_content_model}.

Options:
  --file=PATH     Path to the CSV file to import (default: " . local_ari_content_model_csv_path() . ")
  --truncate      Delete all existing ari_content_model rows before importing.
  -h, --help      Show this help.

Example:
  php cli/import_content_model.php --truncate
";
    exit(0);
}

$path = $options['file'] ?: local_ari_content_model_csv_path();

try {
    $result = local_ari_import_content_model_csv($path, (bool)$options['truncate']);
} catch (\Exception $e) {
    cli_error($e->getMessage());
}

cli_writeln("Imported {$result['imported']} rows, skipped {$result['skipped']} malformed rows.");
