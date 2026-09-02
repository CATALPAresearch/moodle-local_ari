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
 * Install a handful of basic, working example adaptation rules for a course.
 *
 * These deliberately only use source contexts that exist on essentially any
 * Moodle course (mod_quiz, mod_assign — not the optional CATALPA plugins like
 * mod_longpage/mod_safran), and only integer-valued learner-model fields,
 * because {ari_rule_condition}.lm_value is an INT column — a condition like
 * "mean_relative_score < 0.5" can't be expressed today (see the discussion in
 * chat for why, and what fixing it properly would take).
 *
 * Usage:
 *   php cli/install_example_rules.php --course=2
 *   php cli/install_example_rules.php --course=2 --replace
 *
 * @package    local_ari
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'course' => false,
        'replace' => false,
    ],
    ['h' => 'help']
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'core_admin', $unrecognized));
}

if ($options['help'] || empty($options['course'])) {
    echo "Install basic example adaptation rules for a course.

Options:
  --course=ID     The course to install the example rules into (required).
  --replace       Delete this script's previously-installed example rules for
                   that course first (matched by title), instead of skipping
                   titles that already exist.
  -h, --help      Show this help.

Example:
  php cli/install_example_rules.php --course=2 --replace
";
    exit($options['help'] ? 0 : 1);
}

$courseid = (int)$options['course'];
if (!$DB->record_exists('course', ['id' => $courseid])) {
    cli_error("Course $courseid does not exist.");
}

/**
 * Look up a lookup-table id by name, erroring clearly if it's missing (which
 * would mean local_ari_seed_lookup_tables() hasn't been run — see upgrade.php).
 */
function local_ari_cli_lookup_id($table, $name) {
    global $DB;
    $id = $DB->get_field($table, 'id', ['name' => $name]);
    if ($id === false) {
        cli_error("'$name' not found in {$table} — has the local_ari upgrade run (local_ari_seed_lookup_tables)?");
    }
    return $id;
}

// Each example: a course-agnostic condition on a core-Moodle-safe, integer
// learner-model field, paired with a different actor to show the range of
// what the engine can do. All fire once (repetitions=1) with timing=now,
// except the idle-nudge example.
$examples = [
    [
        'title' => 'Encourage more quiz practice',
        'condition' => ['source_context' => 'mod_quiz', 'key' => 'total_attempts', 'operator' => '<', 'value' => 3],
        'action' => [
            'actor' => 'alert',
            'target_context' => 'mod_quiz',
            'timing' => 'now',
            'action_title' => 'Quiz practice',
            'action_text' => "You've attempted {mod_quiz.total_attempts} quiz(zes) so far this course. "
                . "A bit more practice tends to help retention — consider trying another attempt.",
            'category' => 'competency',
            'type' => 'scope_activity_type',
        ],
    ],
    [
        'title' => 'Nudge toward first assignment',
        'condition' => ['source_context' => 'mod_assign', 'key' => 'total_submissions', 'operator' => '<', 'value' => 1],
        'action' => [
            'actor' => 'htmlPrompt',
            'target_context' => 'course_overview_page',
            'timing' => 'when_idle',
            'delay' => 30,
            'action_title' => 'Assignments waiting',
            'action_text' => "Hi {user.firstname} — you haven't submitted an assignment in this course yet. "
                . "Take a look at what's due when you get a chance.",
            'category' => 'progress',
            'type' => 'scope_course',
            'dom_content_selector' => 'body',
            'dom_indicator_selector' => 'body',
        ],
    ],
    [
        'title' => 'Assignment deadline approaching',
        'condition' => ['source_context' => 'mod_assign', 'key' => 'duedate', 'operator' => 'days distance <', 'value' => 3],
        'action' => [
            'actor' => 'modal',
            'target_context' => 'course_overview_page',
            'timing' => 'now',
            'action_title' => 'Deadline reminder',
            'action_text' => 'An assignment in this course is due within the next few days — '
                . "don't forget to submit on time.",
            'category' => 'time_management',
            'type' => 'scope_activity',
        ],
    ],
];

if ($options['replace']) {
    foreach ($examples as $example) {
        $existing = $DB->get_records('ari_rule', ['course_id' => $courseid, 'title' => $example['title']]);
        foreach ($existing as $rule) {
            $conditionids = $DB->get_fieldset_select('ari_rule_condition', 'id', 'rule_id = ?', [$rule->id]);
            $actionids = $DB->get_fieldset_select('ari_rule_action', 'id', 'rule_id = ?', [$rule->id]);
            if ($conditionids) {
                $DB->delete_records_list('ari_rule_condition', 'id', $conditionids);
            }
            if ($actionids) {
                $DB->delete_records_list('ari_rule_action', 'id', $actionids);
            }
            $DB->delete_records('ari_rule', ['id' => $rule->id]);
        }
    }
}

$installed = 0;
$skipped = 0;

foreach ($examples as $example) {
    if ($DB->record_exists('ari_rule', ['course_id' => $courseid, 'title' => $example['title']])) {
        cli_writeln("Skipping '{$example['title']}' — already exists for course $courseid (use --replace to reinstall).");
        $skipped++;
        continue;
    }

    $ruleid = $DB->insert_record('ari_rule', (object)[
        'title' => $example['title'],
        'course_id' => $courseid,
        'is_active' => true,
        'is_per_section_rule' => false,
    ]);

    $cond = $example['condition'];
    $DB->insert_record('ari_rule_condition', (object)[
        'rule_id' => $ruleid,
        'source_context_id' => local_ari_cli_lookup_id('ari_rule_source_context', $cond['source_context']),
        'lm_key' => $cond['key'],
        'lm_value' => $cond['value'],
        'operator_id' => local_ari_cli_lookup_id('ari_rule_operator', $cond['operator']),
    ]);

    $act = $example['action'];
    $DB->insert_record('ari_rule_action', (object)[
        'course_id' => $courseid,
        'rule_id' => $ruleid,
        'section' => 'main',
        'actor_id' => local_ari_cli_lookup_id('ari_rule_actor', $act['actor']),
        'action_title' => $act['action_title'],
        'action_text' => $act['action_text'],
        'action_type_id' => local_ari_cli_lookup_id('ari_rule_action_type', $act['type']),
        'action_category_id' => local_ari_cli_lookup_id('ari_rule_action_category', $act['category']),
        'target_context_id' => local_ari_cli_lookup_id('ari_rule_target_context', $act['target_context']),
        'dom_content_selector' => $act['dom_content_selector'] ?? null,
        'dom_indicator_selector' => $act['dom_indicator_selector'] ?? null,
        'viewport_selector' => $act['viewport_selector'] ?? null,
        'timing_id' => local_ari_cli_lookup_id('ari_rule_timing', $act['timing']),
        'delay' => $act['delay'] ?? null,
        'priority' => $act['priority'] ?? null,
        'repetitions' => $act['repetitions'] ?? 1,
    ]);

    cli_writeln("Installed '{$example['title']}' (rule id $ruleid) for course $courseid.");
    $installed++;
}

cli_writeln("Done: $installed installed, $skipped skipped.");
