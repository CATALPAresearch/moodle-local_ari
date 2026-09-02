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
use core_external\external_api;
use required_capability_exception;
use require_login_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for local_ari\external\rule.
 *
 * @package    local_ari
 * @category   test
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \local_ari\external\rule
 */
final class rule_test extends externallib_advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Execution stats are course manager/teacher reporting data.
     *
     * @covers ::get_rule_execution
     */
    public function test_student_cannot_read_execution_stats(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(required_capability_exception::class);
        rule::get_rule_execution(['course_id' => $course->id]);
    }

    /**
     * Requesting one course's stats must not leak another course's rows.
     *
     * @covers ::get_rule_execution
     */
    public function test_teacher_reads_only_their_courses_execution_stats(): void {
        global $DB;

        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course1, 'editingteacher');

        $DB->insert_record('ari_response_rule_execution', (object)[
            'course_id' => $course1->id, 'rule_id' => 1, 'user_id' => $teacher->id,
            'status' => 'condition_met', 'count' => 3,
        ]);
        $DB->insert_record('ari_response_rule_execution', (object)[
            'course_id' => $course2->id, 'rule_id' => 2, 'user_id' => $teacher->id,
            'status' => 'condition_met', 'count' => 5,
        ]);

        $this->setUser($teacher);

        $result = rule::get_rule_execution(['course_id' => $course1->id]);
        $result = external_api::clean_returnvalue(rule::get_rule_execution_returns(), $result);
        $rows = json_decode($result['data'], true);

        $this->assertCount(1, $rows);
        $this->assertEquals(3, reset($rows)['count']);
    }

    /**
     * @covers ::get_rule_execution
     */
    public function test_zero_course_id_returns_empty_without_error(): void {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = rule::get_rule_execution(['course_id' => 0]);
        $result = external_api::clean_returnvalue(rule::get_rule_execution_returns(), $result);

        $this->assertSame([], json_decode($result['data'], true));
    }

    /**
     * Every enrolled user's browser calls this to record their own rule firing;
     * it must stay open to plain students, unlike get_rule_execution() above.
     *
     * @covers ::set_rule_execution
     */
    public function test_set_rule_execution_records_first_condition_met(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        rule::set_rule_execution([
            'course_id' => $course->id,
            'rule_id' => 42,
            'status' => 'condition_met',
        ]);

        $record = $DB->get_record('ari_response_rule_execution', [
            'user_id' => $student->id, 'course_id' => $course->id, 'rule_id' => 42,
        ]);
        $this->assertNotFalse($record);
        $this->assertEquals(1, $record->count);
        $this->assertEquals('condition_met', $record->status);
    }

    /**
     * A user with no access to the course at all must be rejected.
     *
     * @covers ::set_rule_execution
     */
    public function test_set_rule_execution_rejects_user_without_course_access(): void {
        $course = $this->getDataGenerator()->create_course();
        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);

        $this->expectException(require_login_exception::class);
        rule::set_rule_execution(['course_id' => $course->id, 'rule_id' => 1, 'status' => 'condition_met']);
    }
}
