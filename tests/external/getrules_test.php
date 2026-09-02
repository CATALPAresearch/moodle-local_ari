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
use require_login_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for local_ari\external\getrules.
 *
 * get_rules() is called by every enrolled user's browser (the adaptation engine
 * fetches active rules client-side), not only by course managers, so these tests
 * focus on course-scoping rather than a manager-only capability.
 *
 * @package    local_ari
 * @category   test
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \local_ari\external\getrules
 */
final class getrules_test extends externallib_advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    private function create_rule(int $courseid, string $title): int {
        global $DB;
        return $DB->insert_record('ari_rule', (object)[
            'course_id' => $courseid,
            'title' => $title,
            'is_active' => 1,
            'is_per_section_rule' => 0,
        ]);
    }

    /**
     * Requesting one course's rules must not leak another course's rules.
     *
     * @covers ::get_rules
     */
    public function test_enrolled_student_only_sees_their_courses_rules(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course1, 'student');

        $this->create_rule($course1->id, 'Course 1 rule');
        $this->create_rule($course2->id, 'Course 2 rule');

        $this->setUser($student);

        $result = getrules::get_rules(['course_id' => $course1->id]);
        $result = external_api::clean_returnvalue(getrules::get_rules_returns(), $result);
        $rules = json_decode($result['data'], true);

        $this->assertCount(1, $rules);
        $titles = array_column($rules, 'title');
        $this->assertContains('Course 1 rule', $titles);
        $this->assertNotContains('Course 2 rule', $titles);
    }

    /**
     * The AdaptationBoard mounts with course_id 0 before a course is picked;
     * that must return an empty list rather than throwing or erroring.
     *
     * @covers ::get_rules
     */
    public function test_zero_course_id_returns_empty_without_error(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $result = getrules::get_rules(['course_id' => 0]);
        $result = external_api::clean_returnvalue(getrules::get_rules_returns(), $result);

        $this->assertSame([], json_decode($result['data'], true));
    }

    /**
     * A user with no access to the course at all must be rejected.
     *
     * @covers ::get_rules
     */
    public function test_user_without_course_access_is_rejected(): void {
        $course = $this->getDataGenerator()->create_course();
        $outsider = $this->getDataGenerator()->create_user();

        $this->setUser($outsider);

        $this->expectException(require_login_exception::class);
        getrules::get_rules(['course_id' => $course->id]);
    }
}
