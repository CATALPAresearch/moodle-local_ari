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
 * Upgrade steps for local_ari.
 *
 * @package    local_ari
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_ari_upgrade($oldversion) {
    global $CFG, $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026081900) {
        $table = new xmldb_table('ari_response_rule_execution');

        // rule.php has always read/written a user_id column here (it scopes every
        // row to the current user), but install.xml never actually defined one —
        // every set_rule_execution() call was failing with a dml_exception.
        $field = new xmldb_field('user_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'course_id');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $key = new xmldb_key('user_id', XMLDB_KEY_FOREIGN, ['user_id'], 'user', ['id']);
        if (!$dbman->find_key_name($table, $key)) {
            $dbman->add_key($table, $key);
        }

        // status holds values like "condition_not_met" (17 chars); the column
        // was only 10 chars wide, so every status update was failing too.
        $statusfield = new xmldb_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'rule_id');
        if ($dbman->field_exists($table, $statusfield)) {
            $dbman->change_field_precision($table, $statusfield);
        }

        upgrade_plugin_savepoint(true, 2026081900, 'local', 'ari');
    }

    if ($oldversion < 2026081901) {
        // Lookup tables (operators, actors, timings, contexts, action types/
        // categories/augmentations) were never seeded on install — every
        // name-based lookup in setrule.php silently resolved to 0. See
        // local_ari_seed_lookup_tables() in lib.php.
        require_once($CFG->dirroot . '/local/ari/lib.php');
        local_ari_seed_lookup_tables();

        upgrade_plugin_savepoint(true, 2026081901, 'local', 'ari');
    }

    if ($oldversion < 2026081902) {
        // ari_rule_action's text/selector columns were far too narrow for what
        // the AdaptationBoard UI actually collects (a full <textarea> for
        // action_text, free-form CSS selectors) — action_text at 40 chars
        // couldn't hold more than a sentence fragment, and every save of a
        // real message would fail with "Data too long for column" (the same
        // class of bug fixed for ari_response_rule_execution.status above).
        $table = new xmldb_table('ari_rule_action');

        $titlefield = new xmldb_field('action_title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'actor_id');
        if ($dbman->field_exists($table, $titlefield)) {
            $dbman->change_field_precision($table, $titlefield);
        }

        $textfield = new xmldb_field('action_text', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null, 'action_title');
        if ($dbman->field_exists($table, $textfield)) {
            $dbman->change_field_type($table, $textfield);
        }

        foreach (['dom_content_selector', 'dom_indicator_selector', 'viewport_selector'] as $fieldname) {
            $selectorfield = new xmldb_field($fieldname, XMLDB_TYPE_CHAR, '100', null, false, null, null);
            if ($dbman->field_exists($table, $selectorfield)) {
                $dbman->change_field_precision($table, $selectorfield);
            }
        }

        upgrade_plugin_savepoint(true, 2026081902, 'local', 'ari');
    }

    // On every upgrade: the learner model card may have changed with the code, so AgentFlow's copy
    // (where flow authors choose keys) is replaced. Does nothing without mod_openchat or AgentFlow.
    if (class_exists(\mod_openchat\local\agentflow::class)) {
        \mod_openchat\local\agentflow::publish_learner_model_manifest();
    }

    return true;
}
