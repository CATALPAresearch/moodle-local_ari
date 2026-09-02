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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for local_ari\external\getcourses.
 *
 * @package    local_ari
 * @category   test
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \local_ari\external\getcourses
 */
final class getcourses_test extends externallib_advanced_testcase {

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A course teacher (local/ari:managerules) only sees courses they can manage.
     *
     * @covers ::get_courses
     */
    public function test_course_teacher_only_sees_their_own_courses(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course1, 'editingteacher');

        $this->setUser($teacher);

        $result = getcourses::get_courses();
        $result = external_api::clean_returnvalue(getcourses::get_courses_returns(), $result);
        $courses = json_decode($result['data'], true);
        $ids = array_map('intval', array_column($courses, 'id'));

        $this->assertContains((int)$course1->id, $ids);
        $this->assertNotContains((int)$course2->id, $ids);
    }

    /**
     * A site-wide analytics manager sees every course, not just ones they teach.
     *
     * @covers ::get_courses
     */
    public function test_site_wide_manager_sees_every_course(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();

        $this->setAdminUser();

        $result = getcourses::get_courses();
        $result = external_api::clean_returnvalue(getcourses::get_courses_returns(), $result);
        $courses = json_decode($result['data'], true);
        $ids = array_map('intval', array_column($courses, 'id'));

        $this->assertContains((int)$course1->id, $ids);
        $this->assertContains((int)$course2->id, $ids);
    }

    /**
     * A plain student holds neither capability, so the course list is empty.
     *
     * @covers ::get_courses
     */
    public function test_student_sees_no_courses(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($student);

        $result = getcourses::get_courses();
        $result = external_api::clean_returnvalue(getcourses::get_courses_returns(), $result);
        $courses = json_decode($result['data'], true);

        $this->assertEmpty($courses);
    }
}
