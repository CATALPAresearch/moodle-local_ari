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

namespace local_ari\external;

use externallib_advanced_testcase;
use required_capability_exception;
use require_login_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for local_ari\external\setrule.
 *
 * @package    local_ari
 * @category   test
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \local_ari\external\setrule
 */
final class setrule_test extends externallib_advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    private function minimal_rule(): array {
        return [
            'id' => 0,
            'title' => 'Test rule',
            'is_active' => true,
            'is_per_section_rule' => false,
            'Condition' => [],
            'Action' => [],
        ];
    }

    /**
     * @covers ::set_rule
     */
    public function test_student_cannot_author_rules(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(required_capability_exception::class);
        setrule::set_rule([
            'course_id' => $course->id,
            'rule' => json_encode($this->minimal_rule()),
        ]);
    }

    /**
     * @covers ::set_rule
     */
    public function test_teacher_can_create_a_rule_for_their_course(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = setrule::set_rule([
            'course_id' => $course->id,
            'rule' => json_encode($this->minimal_rule()),
        ]);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $DB->count_records('ari_rule', ['course_id' => $course->id]));
    }

    /**
     * A teacher's local/ari:managerules only covers courses they actually teach.
     * validate_context() rejects them for having no relationship to course2 at
     * all before the explicit capability check is even reached.
     *
     * @covers ::set_rule
     */
    public function test_teacher_cannot_author_rules_for_a_course_they_do_not_teach(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course1, 'editingteacher');
        $this->setUser($teacher);

        $this->expectException(require_login_exception::class);
        setrule::set_rule([
            'course_id' => $course2->id,
            'rule' => json_encode($this->minimal_rule()),
        ]);
    }
}
