<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Web services of the learner model: its manifest and the values of selected keys.
 *
 * Declared in db/services.php. Plugins in the same Moodle (mod_openchat) call
 * \local_ari\learner_model\registry directly instead.
 *
 * @package    local_ari
 * @copyright  2026 Niels Seidel <niels.seidel@fernuni-hagen.de>, CATALPA, FernUniversität Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

use local_ari\learner_model\registry;

/**
 * Learner model web services.
 */
class local_ari_ws_learner_model extends external_api {

    /**
     * Parameters of get_manifest.
     *
     * @return external_function_parameters
     */
    public static function get_manifest_parameters() {
        return new external_function_parameters([]);
    }

    /**
     * The learner model card: what the model is for, and each key with type, unit, description and
     * how it is computed.
     *
     * @return array
     */
    public static function get_manifest() {
        self::validate_context(context_system::instance());
        return registry::manifest();
    }

    /**
     * Return structure of get_manifest.
     *
     * @return external_single_structure
     */
    public static function get_manifest_returns() {
        return new external_single_structure([
            'version' => new external_value(PARAM_TEXT, 'Version of the manifest shape'),
            'title' => new external_value(PARAM_TEXT, 'Name of the learner model'),
            'purpose' => new external_value(PARAM_TEXT, 'What the model describes and from which data'),
            'intended_use' => new external_value(PARAM_TEXT, 'What the model is meant to be used for'),
            'limitations' => new external_value(PARAM_TEXT, 'What the model does not capture; uses it does not suit'),
            'keys' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_TEXT, 'Key, e.g. quiz.attempts'),
                'type' => new external_value(PARAM_ALPHA, 'int, float, timestamp or text'),
                'unit' => new external_value(PARAM_TEXT, 'Unit, e.g. count, min, percent'),
                'group' => new external_value(PARAM_ALPHANUMEXT, 'Group, e.g. course, quiz'),
                'source' => new external_value(PARAM_COMPONENT, 'Plugin that provides the data, or core'),
                'description_en' => new external_value(PARAM_TEXT, 'Description in English'),
                'description_de' => new external_value(PARAM_TEXT, 'Description in German'),
                'calculation' => new external_value(PARAM_TEXT, 'How the value is computed'),
                'range' => new external_value(PARAM_TEXT, 'Possible values, and when the value is null'),
                'caveats' => new external_value(PARAM_TEXT, 'What to keep in mind when reading the value'),
            ])),
        ]);
    }

    /**
     * Parameters of get_values.
     *
     * @return external_function_parameters
     */
    public static function get_values_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'userid' => new external_value(PARAM_INT, 'User id; 0 = the current user', VALUE_DEFAULT, 0),
            'keys' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Key from the manifest')),
        ]);
    }

    /**
     * Values of the requested keys for one user in one course, computed now.
     *
     * Users may read their own model; reading another user's needs local/ari:readlearnermodel.
     *
     * @param int $courseid
     * @param int $userid
     * @param string[] $keys
     * @return array
     */
    public static function get_values($courseid, $userid, $keys) {
        global $USER;
        $params = self::validate_parameters(self::get_values_parameters(),
            ['courseid' => $courseid, 'userid' => $userid, 'keys' => $keys]);
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        $userid = $params['userid'] ?: (int) $USER->id;
        if ($userid !== (int) $USER->id) {
            require_capability('local/ari:readlearnermodel', $context);
        }

        $values = (new registry($params['courseid'], $userid))->values($params['keys']);
        $result = [];
        foreach ($values as $key => $value) {
            $result[] = ['key' => $key, 'value' => $value === null ? null : (string) $value];
        }
        return ['values' => $result];
    }

    /**
     * Return structure of get_values.
     *
     * @return external_single_structure
     */
    public static function get_values_returns() {
        return new external_single_structure([
            'values' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_TEXT, 'Key'),
                'value' => new external_value(PARAM_RAW, 'Value as text; its type is in the manifest; null = no data',
                    VALUE_REQUIRED, null, NULL_ALLOWED),
            ])),
        ]);
    }
}
