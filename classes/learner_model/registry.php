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

namespace local_ari\learner_model;

/**
 * The learner model as a list of keys: each with type, unit, description and its own computation.
 *
 * Other systems (an AgentFlow flow, a chat) ask for a few keys at a time, so a key is computed
 * from the database when it is requested, and only the requested ones are computed. Keys of the
 * same source share one query per request (see source()).
 *
 * The manifest (manifest()) is the menu of keys: what a flow author can choose from. A key whose
 * plugin is not installed is left out of it.
 *
 * Adding a key: one entry in definitions() and, if it needs a new query, one source method.
 *
 * @package    local_ari
 * @copyright  2026 Niels Seidel <niels.seidel@fernuni-hagen.de>, CATALPA, FernUniversität Hagen
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {

    /** @var int Two events further apart than this belong to different sessions (seconds). */
    const SESSION_GAP = 1800;

    /** @var string Version of the manifest's shape: 2 added the card fields and null for "no data". */
    const MANIFEST_VERSION = '2';

    /** @var array Results of the source queries of this request, by source and user/course. */
    protected array $cache = [];

    /**
     * Constructor.
     *
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(
        /** @var int Course of the model. */
        protected int $courseid,
        /** @var int User of the model. */
        protected int $userid,
    ) {
    }

    /**
     * What the learner model as a whole is for and where it falls short: the head of the card.
     *
     * @return array title, purpose, intended_use, limitations (English)
     */
    public static function card(): array {
        return [
            'title' => 'Moodle learner model (local_ari)',
            'purpose' => 'Describes the activity of one person in one course from data Moodle already stores: '
                . 'the standard log, activity completion, quiz attempts, assignment submissions and grades, and - '
                . 'where these plugins are installed - reading, annotations and discussion in long pages, video playback in hypervideos and '
                . 'completed (not anonymous) questionnaires. '
                . 'Every value is computed from the database at the moment it is requested; nothing is stored or predicted.',
            'intended_use' => 'Context for a tutoring chat or an agent, so that it can refer to what the person has '
                . 'done in the course, and for teachers and researchers inspecting what such a system receives. '
                . 'A flow receives only the keys its author chose.',
            'limitations' => 'Counts what Moodle logs, not what the person learned: reading offline, downloaded '
                . 'files, work outside Moodle and group work are invisible or only partly visible. Values are '
                . 'not compared with other people or with the course schedule. Not suitable for grading, '
                . 'diagnosis or decisions about a person. A value of null means that there is no data to '
                . 'compute it from, which is different from 0.',
        ];
    }

    /**
     * All keys: key => description of the key.
     *
     * type is int, float, timestamp (Unix seconds) or text; every type may be null, meaning "no data"
     * (see range). source names the query that computes the key; plugin, if set, must be installed
     * for the key to exist. en and de are the short descriptions that also go into prompts;
     * calculation, range and caveats are the key's entry in the card, for people.
     *
     * @return array[]
     */
    public static function definitions(): array {
        $log = 'Events of the person in this course in Moodle\'s standard log (logstore_standard_log), '
            . 'all of them since the course began, including page views.';
        $loglimit = 'Only actions that Moodle logs count; reading a page that stays open, downloaded files and '
            . 'work outside Moodle leave no trace. Depends on the log store being enabled and on how long logs are kept.';
        $sessiongap = 'A new session begins after more than 30 minutes without an event.';
        $views = 'Number of "course module viewed" events of the person in Moodle\'s standard log for the '
            . 'longpages that are visible in the course. Every opening counts, also of the same longpage.';
        $viewslimit = 'Reloading a page counts again; a page left open counts once. ' . $loglimit;
        return [
            // Course.
            'course.first_access' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'course_log', 'plugin' => null,
                'en' => 'First access to the course', 'de' => 'Erster Zugriff auf den Kurs',
                'calculation' => $log . ' Time of the earliest event.',
                'range' => 'Unix time; null if the person has no event in the course.',
                'caveats' => 'Older events may have been deleted by the log retention setting, which moves this value later.',
            ],
            'course.last_access' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Last access to the course', 'de' => 'Letzter Zugriff auf den Kurs',
                'calculation' => $log . ' Time of the latest event.',
                'range' => 'Unix time; null if the person has no event in the course.',
                'caveats' => $loglimit,
            ],
            'course.days_since_last_access' => [
                'type' => 'int', 'unit' => 'days', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Days since the last access to the course', 'de' => 'Tage seit dem letzten Zugriff auf den Kurs',
                'calculation' => $log . ' Whole days (rounded down) between the latest event and the moment of the request.',
                'range' => '0 or more (0 = less than 24 hours ago); null if the person has no event in the course.',
                'caveats' => $loglimit,
            ],
            'course.sessions' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Number of learning sessions in the course (a pause of 30 minutes starts a new one)',
                'de' => 'Anzahl der Lernsitzungen im Kurs (eine Pause von 30 Minuten beginnt eine neue)',
                'calculation' => $log . ' ' . $sessiongap . ' Number of sessions.',
                'range' => '0 or more; 0 if the person has no event in the course.',
                'caveats' => 'A long stretch of reading without clicks splits one sitting into two sessions. ' . $loglimit,
            ],
            'course.time_spent' => [
                'type' => 'int', 'unit' => 'min', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Estimated time spent in the course', 'de' => 'Geschätzte Zeit im Kurs',
                'calculation' => $log . ' ' . $sessiongap . ' Sum of the gaps between consecutive events within '
                    . 'a session, in whole minutes (rounded down).',
                'range' => '0 or more; 0 if the person has no event in the course.',
                'caveats' => 'An underestimate: the time after the last event of each session is not counted, '
                    . 'so a session with a single event counts as 0 minutes. ' . $loglimit,
            ],
            'course.active_days' => [
                'type' => 'int', 'unit' => 'days', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Days with activity in the course', 'de' => 'Tage mit Aktivität im Kurs',
                'calculation' => $log . ' Number of distinct calendar days (server time zone) with at least one event.',
                'range' => '0 or more; 0 if the person has no event in the course.',
                'caveats' => $loglimit,
            ],
            'course.events_last_7_days' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'course_log', 'plugin' => null,
                'en' => 'Actions in the course during the last 7 days', 'de' => 'Aktionen im Kurs in den letzten 7 Tagen',
                'calculation' => $log . ' Number of events in the 7 × 24 hours before the request.',
                'range' => '0 or more.',
                'caveats' => 'Counts every logged event, so one page with many logged actions weighs more than '
                    . 'an hour of reading. ' . $loglimit,
            ],
            'course.completion_progress' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'completion', 'plugin' => null,
                'en' => 'Share of completed activities (activity completion), 0 to 100',
                'de' => 'Anteil abgeschlossener Aktivitäten (Aktivitätsabschluss), 0 bis 100',
                'calculation' => 'Moodle\'s course progress (core_completion\\progress): activities the person '
                    . 'has completed divided by the activities with completion tracking, times 100.',
                'range' => '0 to 100; null if completion tracking is off in the course, no activity is tracked, '
                    . 'or the person is not tracked (e.g. not enrolled as a student).',
                'caveats' => 'Depends entirely on which activities the teacher tracks and with which conditions '
                    . '(viewing, a grade, manual ticking). Every tracked activity weighs the same.',
            ],

            // Quiz.
            'quiz.available' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Visible quizzes in the course', 'de' => 'Sichtbare Tests im Kurs',
                'calculation' => 'Number of quiz activities in the course that are visible and not being deleted.',
                'range' => '0 or more; the same for everyone in the course.',
                'caveats' => 'Access restrictions and open/close dates are not taken into account, so a quiz the '
                    . 'person cannot open yet still counts.',
            ],
            'quiz.attempted' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Quizzes with at least one finished attempt',
                'de' => 'Tests mit mindestens einem abgeschlossenen Versuch',
                'calculation' => 'Number of quizzes in the course with at least one finished attempt by the person; '
                    . 'previews do not count.',
                'range' => '0 or more.',
                'caveats' => 'Attempts that were started but not submitted do not count. Includes quizzes that are hidden now.',
            ],
            'quiz.attempts' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Finished quiz attempts', 'de' => 'Abgeschlossene Testversuche',
                'calculation' => 'Number of finished attempts by the person over all quizzes of the course; '
                    . 'previews do not count.',
                'range' => '0 or more.',
                'caveats' => 'Many attempts can mean practice or guessing; the number alone does not say which.',
            ],
            'quiz.mean_score' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Mean score of the best attempt per quiz, 0 to 100',
                'de' => 'Mittlere Punktzahl des besten Versuchs je Test, 0 bis 100',
                'calculation' => 'For each quiz with a finished attempt: the points of the best attempt divided by '
                    . 'the quiz\'s maximum points, times 100. The mean of these values, every quiz weighing the same.',
                'range' => '0 to 100; null if no finished attempt has points yet.',
                'caveats' => 'Uses the best attempt, whatever grading method the quiz has. Attempts waiting for '
                    . 'manual grading and quizzes with 0 maximum points are left out. Quizzes not attempted '
                    . 'do not lower the mean.',
            ],
            'quiz.repeated' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Quizzes with more than one finished attempt', 'de' => 'Tests mit mehr als einem abgeschlossenen Versuch',
                'calculation' => 'Number of quizzes in the course with at least two finished attempts by the person; '
                    . 'previews do not count.',
                'range' => '0 to quiz.attempted.',
                'caveats' => 'Repeating can be practice or a second try after a poor result; the number alone does not say which. '
                    . 'Only possible where the quiz allows more than one attempt.',
            ],
            'quiz.unfinished_attempts' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Quiz attempts started but not submitted', 'de' => 'Begonnene, nicht abgegebene Testversuche',
                'calculation' => 'Number of attempts by the person in the quizzes of the course that are in progress, overdue '
                    . 'or abandoned (never submitted); previews do not count.',
                'range' => '0 or more.',
                'caveats' => 'An attempt in progress may still be submitted later. Moodle allows one open attempt per quiz at a time.',
            ],
            'quiz.viewed_not_attempted' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Visible quizzes the person opened without starting an attempt',
                'de' => 'Sichtbare Tests, die die Person geöffnet, aber nie begonnen hat',
                'calculation' => 'Number of visible quizzes of the course with at least one "course module viewed" event of the '
                    . 'person in Moodle\'s standard log and no attempt of the person (in any state, previews excluded).',
                'range' => '0 to quiz.available.',
                'caveats' => 'Opening a quiz to read its instructions or check its dates also counts. ' . $loglimit,
            ],
            'quiz.mean_first_score' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Mean score of the first finished attempt per quiz, 0 to 100',
                'de' => 'Mittlere Punktzahl des ersten abgeschlossenen Versuchs je Test, 0 bis 100',
                'calculation' => 'For each quiz with a finished attempt: the points of the person\'s first finished attempt '
                    . 'divided by the quiz\'s maximum points, times 100. The mean of these values, every quiz weighing the same.',
                'range' => '0 to 100; null if no finished attempt has points yet.',
                'caveats' => 'Compare with quiz.mean_score (best attempt) to see improvement. Attempts waiting for manual '
                    . 'grading and quizzes with 0 maximum points are left out.',
            ],
            'quiz.mean_score_gain' => [
                'type' => 'float', 'unit' => 'percentage_points', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Mean improvement from the first to the best attempt in repeated quizzes, in percentage points',
                'de' => 'Mittlere Verbesserung vom ersten zum besten Versuch bei wiederholten Tests, in Prozentpunkten',
                'calculation' => 'For each quiz with at least two finished attempts with points: the best attempt\'s score minus '
                    . 'the first attempt\'s score, both in percent of the maximum points. The mean of these differences.',
                'range' => '0 to 100 percentage points; null if no quiz has two finished attempts with points.',
                'caveats' => 'Questions may differ between attempts (random questions, shuffled variants). A gain after many '
                    . 'quick attempts can come from remembering answers rather than understanding.',
            ],
            'quiz.mean_attempt_duration' => [
                'type' => 'float', 'unit' => 'min', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Mean duration of a finished quiz attempt', 'de' => 'Mittlere Dauer eines abgeschlossenen Testversuchs',
                'calculation' => 'For each finished attempt of the person (previews excluded): submission time minus start time. '
                    . 'The mean, in minutes.',
                'range' => '0 or more; null if the person has no finished attempt.',
                'caveats' => 'Wall-clock time: an attempt left open overnight counts in full, so one such attempt can dominate '
                    . 'the mean.',
            ],
            'quiz.short_attempts' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Finished quiz attempts shorter than 10 seconds per question',
                'de' => 'Abgeschlossene Testversuche mit weniger als 10 Sekunden je Frage',
                'calculation' => 'Number of finished attempts of the person (previews excluded) whose duration (submission minus '
                    . 'start) divided by the number of questions in the attempt is below 10 seconds.',
                'range' => '0 to quiz.attempts.',
                'caveats' => 'A hint at guessing or clicking through, not proof: very short questions, or answers prepared in '
                    . 'an earlier attempt, can be answered this fast.',
            ],
            'quiz.mean_reattempt_delay' => [
                'type' => 'float', 'unit' => 'h', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Mean time between finishing a quiz attempt and starting the next one at the same quiz',
                'de' => 'Mittlere Zeit zwischen dem Ende eines Testversuchs und dem Beginn des nächsten im selben Test',
                'calculation' => 'For each attempt of the person that follows a finished attempt at the same quiz (previews '
                    . 'excluded): its start time minus the previous attempt\'s submission time. The mean, in hours.',
                'range' => '0 or more; null if no quiz was attempted again after a finished attempt.',
                'caveats' => 'Says nothing about what the person did in between (e.g. reading the feedback or the course text).',
            ],
            'quiz.reviewed_share' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'Share of finished quiz attempts whose review the person opened, 0 to 100',
                'de' => 'Anteil abgeschlossener Testversuche, deren Überprüfung die Person geöffnet hat, 0 bis 100',
                'calculation' => 'Finished attempts of the person (previews excluded) with at least one "attempt reviewed" event '
                    . 'of the person for that attempt in Moodle\'s standard log, divided by all finished attempts, times 100.',
                'range' => '0 to 100; null if the person has no finished attempt.',
                'caveats' => 'Depends on the quiz\'s review options: where review is not allowed, the value stays low through '
                    . 'no fault of the person. Moodle shows the review right after submitting in many setups, which also counts. '
                    . $loglimit,
            ],
            'quiz.last_attempt' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'quiz', 'plugin' => 'mod_quiz',
                'en' => 'End of the last finished quiz attempt', 'de' => 'Ende des letzten abgeschlossenen Testversuchs',
                'calculation' => 'Time at which the most recent finished attempt (not a preview) was submitted.',
                'range' => 'Unix time; null if the person has no finished attempt.',
                'caveats' => '',
            ],

            // Assignment.
            'assign.available' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Visible assignments in the course', 'de' => 'Sichtbare Aufgaben im Kurs',
                'calculation' => 'Number of assignment activities in the course that are visible and not being deleted.',
                'range' => '0 or more; the same for everyone in the course.',
                'caveats' => 'Access restrictions and due dates are not taken into account.',
            ],
            'assign.submitted' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Assignments submitted', 'de' => 'Eingereichte Aufgaben',
                'calculation' => 'Number of assignments whose latest submission by the person has the status "submitted".',
                'range' => '0 or more.',
                'caveats' => 'Drafts do not count. Group submissions are stored for the group, not the person, '
                    . 'and do not count either.',
            ],
            'assign.mean_grade' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Mean grade of the graded assignments, 0 to 100',
                'de' => 'Mittlere Bewertung der bewerteten Aufgaben, 0 bis 100',
                'calculation' => 'For each grade the person has in an assignment with points: the grade divided by '
                    . 'the assignment\'s maximum grade, times 100. The mean of these values, every grade weighing the same.',
                'range' => '0 to 100; null if the person has no grade yet.',
                'caveats' => 'Includes grades that have not been released to the person yet (marking workflow, '
                    . 'hidden grades). Assignments graded with a scale are left out. With several attempts '
                    . 'per assignment, each graded attempt counts.',
            ],
            'assign.last_submission' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Time of the last submission', 'de' => 'Zeitpunkt der letzten Einreichung',
                'calculation' => 'Latest modification time of the person\'s submitted submissions.',
                'range' => 'Unix time; null if the person has submitted nothing.',
                'caveats' => 'The modification time also changes when a teacher reverts a submission to draft '
                    . 'and the person submits again.',
            ],

            'assign.viewed_not_submitted' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Visible assignments the person opened but has not submitted',
                'de' => 'Sichtbare Aufgaben, die die Person geöffnet, aber nicht eingereicht hat',
                'calculation' => 'Number of visible assignments of the course with at least one "course module viewed" event of '
                    . 'the person in Moodle\'s standard log and no latest submission with the status "submitted".',
                'range' => '0 to assign.available.',
                'caveats' => 'Includes assignments that are not due yet and drafts in progress. Group submissions are not '
                    . 'recognised (see assign.submitted). ' . $loglimit,
            ],
            'assign.pending_grading' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Submitted assignments not graded yet', 'de' => 'Eingereichte, noch nicht bewertete Aufgaben',
                'calculation' => 'Number of assignments whose latest submission by the person has the status "submitted" and '
                    . 'no grade for that submission attempt.',
                'range' => '0 to assign.submitted.',
                'caveats' => 'Assignments without grading (e.g. "no grade") stay pending for ever. A grade the teacher has '
                    . 'entered but not released (marking workflow) counts as graded.',
            ],
            'assign.mean_feedback_delay' => [
                'type' => 'float', 'unit' => 'days', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Mean time from submission to grade', 'de' => 'Mittlere Zeit von der Einreichung bis zur Bewertung',
                'calculation' => 'For each graded latest submission of the person: time the grade was last changed minus time '
                    . 'of the submission, in days. The mean of these values.',
                'range' => '0 or more; null if no submission of the person is graded.',
                'caveats' => 'Describes the teachers, not the person. A grade changed later (regrading) lengthens the delay.',
            ],
            'assign.feedback_viewed_share' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Share of graded assignments whose feedback the person looked at, 0 to 100',
                'de' => 'Anteil bewerteter Aufgaben, deren Feedback die Person angesehen hat, 0 bis 100',
                'calculation' => 'Graded latest submissions of the person with a "feedback viewed" event of the person for that '
                    . 'assignment in Moodle\'s standard log at or after the grade time, divided by all graded latest '
                    . 'submissions, times 100.',
                'range' => '0 to 100; null if no submission of the person is graded.',
                'caveats' => 'Feedback read in a notification e-mail or the gradebook leaves no "feedback viewed" event. ' . $loglimit,
            ],
            'assign.mean_days_before_due' => [
                'type' => 'float', 'unit' => 'days', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Mean time between submission and due date (negative = late)',
                'de' => 'Mittlerer Abstand zwischen Einreichung und Fälligkeit (negativ = verspätet)',
                'calculation' => 'For each latest submitted submission of the person to an assignment with a due date: the '
                    . 'person\'s due date (a user override or an extension replaces the assignment\'s) minus the submission '
                    . 'time, in days. The mean of these values.',
                'range' => 'Any number; null if no submitted assignment has a due date.',
                'caveats' => 'Group overrides are not taken into account. The submission time changes when a teacher reverts '
                    . 'a submission to draft and the person submits again.',
            ],
            'assign.late_submissions' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Assignments submitted after their due date', 'de' => 'Nach der Fälligkeit eingereichte Aufgaben',
                'calculation' => 'Number of latest submitted submissions of the person made after the person\'s due date '
                    . '(as in assign.mean_days_before_due).',
                'range' => '0 to assign.submitted.',
                'caveats' => 'Assignments without a due date never count as late. Group overrides are not taken into account.',
            ],
            'assign.mean_days_to_submit' => [
                'type' => 'float', 'unit' => 'days', 'source' => 'assign', 'plugin' => 'mod_assign',
                'en' => 'Mean time from first opening an assignment to submitting it',
                'de' => 'Mittlere Zeit vom ersten Öffnen einer Aufgabe bis zur Einreichung',
                'calculation' => 'For each latest submitted submission of the person: submission time minus the person\'s first '
                    . '"course module viewed" event for that assignment in Moodle\'s standard log, in days. The mean.',
                'range' => '0 or more; null if no submitted assignment was opened before submitting.',
                'caveats' => 'The work itself happens outside Moodle, so a long time can mean either steady work or a late start. '
                    . $loglimit,
            ],

            // Longpage (mod_longpage).
            'longpage.available' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Visible long-page texts (reading activities) in the course',
                'de' => 'Sichtbare Longpages (Lesetexte) im Kurs',
                'calculation' => 'Number of longpage activities in the course that are visible and not being deleted.',
                'range' => '0 or more; the same for everyone in the course.',
                'caveats' => 'Access restrictions are not taken into account.',
            ],
            'longpage.views' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Times the person opened one of the long-page texts of the course',
                'de' => 'Wie oft die Person eine der Longpages des Kurses aufgerufen hat',
                'calculation' => $views,
                'range' => '0 or more.',
                'caveats' => $viewslimit,
            ],
            'longpage.opened' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Number of the long-page texts of the course the person has scrolled in, out of longpage.available',
                'de' => 'Anzahl der Longpages des Kurses, in denen die Person gescrollt hat, von longpage.available',
                'calculation' => 'Number of longpage activities in the course with at least one stored reading position '
                    . 'of the person (mod_longpage stores one when a new part of the text reaches the screen). '
                    . 'Each longpage counts once, however often it was opened (see longpage.views).',
                'range' => '0 to longpage.available.',
                'caveats' => 'Opening a page without scrolling may leave no reading position. Says nothing about how much '
                    . 'of a text was read (see longpage.text_read_share).',
            ],
            'longpage.text_read_share' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Share of the text of all long pages of the course the person has read rather than scanned, 0 to 100',
                'de' => 'Anteil des Texts aller Longpages des Kurses, den die Person gelesen statt überflogen hat, 0 bis 100',
                'calculation' => 'Each visible longpage is cut into ten sections by position (0-10 %, 10-20 %, ... of the '
                    . 'page\'s length), as in the teacher dashboard\'s reading position distribution. A section counts '
                    . 'as read when the reading tracker labelled at least one text element in it read, study or '
                    . 'regression for the person. Read sections divided by ten times longpage.available, times 100.',
                'range' => '0 to 100; null if the course has no visible longpage.',
                'caveats' => 'Coarse: one element read closely makes a whole tenth of the page count. Longpages not '
                    . 'opened count as 0. Reading before the tracker existed is missing.',
            ],
            'longpage.reading_time' => [
                'type' => 'int', 'unit' => 'min', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Time text of the long pages was on screen', 'de' => 'Zeit, in der Text der Longpages auf dem Bildschirm war',
                'calculation' => 'mod_longpage\'s reading tracker records how long each text element held the middle of '
                    . 'the screen. Sum of these times over all longpages of the course, in whole minutes (rounded down).',
                'range' => '0 or more.',
                'caveats' => 'Time on screen, not attention: a page left open while doing something else counts until '
                    . 'the tracker stops. Pages read before the tracker existed are missing.',
            ],
            'longpage.reading_sessions' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Reading sessions in the long pages', 'de' => 'Lesesitzungen in den Longpages',
                'calculation' => 'mod_longpage\'s reading tracker starts a new session when a page is opened and when the '
                    . 'person returns after turning away from the text (other tab, idle). Number of distinct sessions '
                    . 'with tracked reading over all longpages of the course.',
                'range' => '0 or more.',
                'caveats' => 'Switching tabs briefly starts a new session, so the number can be high for one sitting. '
                    . 'Reading before the tracker existed is missing.',
            ],
            'longpage.careful_reading_share' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Share of the reading time spent reading closely rather than scanning, 0 to 100',
                'de' => 'Anteil der Lesezeit mit genauem Lesen statt Überfliegen, 0 bis 100',
                'calculation' => 'mod_longpage labels each tracked element by reading pace, compared with the element\'s '
                    . 'length: scan, read, study (slower than reading), regression (scrolling back to re-read) or '
                    . 'preview. Time labelled read, study or regression divided by all tracked time, times 100.',
                'range' => '0 to 100; null if no reading time is tracked.',
                'caveats' => 'The labels come from reading speed alone, so slow reading of an easy passage and careful '
                    . 'study look alike. Scanning can be the right strategy, e.g. when looking something up.',
            ],
            'longpage.rereading_share' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Share of the reading time spent scrolling back to re-read, 0 to 100',
                'de' => 'Anteil der Lesezeit, in der die Person zurückgescrollt und erneut gelesen hat, 0 bis 100',
                'calculation' => 'Time the reading tracker labelled regression (returning to an element read before) '
                    . 'divided by all tracked time in the longpages of the course, times 100. Part of '
                    . 'longpage.careful_reading_share.',
                'range' => '0 to 100; null if no reading time is tracked.',
                'caveats' => 'Re-reading can mean a difficult passage or deliberate review; the value does not say which.',
            ],
            'longpage.last_reading' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Last time the person scrolled in a long page', 'de' => 'Letztes Scrollen in einer Longpage',
                'calculation' => 'Time of the most recent stored reading position in any longpage of the course.',
                'range' => 'Unix time; null if the person has opened no longpage.',
                'caveats' => '',
            ],
            'longpage.highlights' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Text passages highlighted in long pages', 'de' => 'Markierte Textstellen in Longpages',
                'calculation' => 'Number of highlights the person has made in the longpages of the course and not deleted.',
                'range' => '0 or more.',
                'caveats' => 'Depends on the highlight feature being switched on in the longpage.',
            ],
            'longpage.bookmarks' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Bookmarks set in long pages', 'de' => 'Gesetzte Lesezeichen in Longpages',
                'calculation' => 'Number of bookmarks the person has set in the longpages of the course and not deleted.',
                'range' => '0 or more.',
                'caveats' => 'Depends on the bookmark feature being switched on in the longpage.',
            ],
            'longpage.notes' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Private notes written on text passages of long pages',
                'de' => 'Private Notizen zu Textstellen in Longpages',
                'calculation' => 'Number of threads on a text passage that the person started and that are private '
                    . '(only visible to the person), in the longpages of the course.',
                'range' => '0 or more.',
                'caveats' => 'Says nothing about length or content. Depends on the comment feature being switched on.',
            ],
            'longpage.comments' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Public comments started on text passages of long pages',
                'de' => 'Öffentliche Kommentare, die die Person zu Textstellen in Longpages begonnen hat',
                'calculation' => 'Number of threads on a text passage that the person started and that are public '
                    . '(visible to the course), in the longpages of the course.',
                'range' => '0 or more.',
                'caveats' => 'Says nothing about length or quality. Replies are counted in longpage.replies.',
            ],
            'longpage.replies' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Replies written in comment threads of long pages',
                'de' => 'Antworten in Kommentar-Threads der Longpages',
                'calculation' => 'Number of posts of the person in the longpages of the course that are not the first '
                    . 'post of their thread.',
                'range' => '0 or more.',
                'caveats' => 'Includes follow-ups in the person\'s own threads and private notes.',
            ],
            'longpage.replies_received' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Replies by others in threads the person started in long pages',
                'de' => 'Antworten anderer in Threads, die die Person in Longpages begonnen hat',
                'calculation' => 'Number of posts by other people in threads whose first post is by the person, in the '
                    . 'longpages of the course.',
                'range' => '0 or more.',
                'caveats' => 'Depends on how active the course is, not only on the person.',
            ],
            'longpage.posts_read' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Comments and replies by others the person has read in long pages',
                'de' => 'Gelesene Kommentare und Antworten anderer in Longpages',
                'calculation' => 'Number of posts by other people in the longpages of the course that mod_longpage has '
                    . 'marked as read by the person.',
                'range' => '0 or more.',
                'caveats' => 'mod_longpage marks a post read when it is opened in the sidebar, not when it is read closely.',
            ],
            'longpage.likes_given' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Likes the person gave to posts by others in long pages',
                'de' => 'Likes, die die Person Beiträgen anderer in Longpages gegeben hat',
                'calculation' => 'Number of posts by other people in the longpages of the course that the person liked.',
                'range' => '0 or more.',
                'caveats' => '',
            ],
            'longpage.likes_received' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'longpage', 'plugin' => 'mod_longpage',
                'en' => 'Likes others gave to the person\'s posts in long pages',
                'de' => 'Likes anderer für Beiträge der Person in Longpages',
                'calculation' => 'Number of likes by other people on posts of the person in the longpages of the course.',
                'range' => '0 or more.',
                'caveats' => 'Depends on how active the course is, not only on the person.',
            ],

            // Hypervideo (mod_hypervideo).
            'hypervideo.available' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'hypervideo', 'plugin' => 'mod_hypervideo',
                'en' => 'Visible videos (hypervideo) in the course', 'de' => 'Sichtbare Videos (Hypervideo) im Kurs',
                'calculation' => 'Number of hypervideo activities in the course that are visible and not being deleted.',
                'range' => '0 or more; the same for everyone in the course.',
                'caveats' => 'Access restrictions are not taken into account.',
            ],
            'hypervideo.watched' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'hypervideo', 'plugin' => 'mod_hypervideo',
                'en' => 'Videos the person has played', 'de' => 'Videos, die die Person abgespielt hat',
                'calculation' => 'Number of hypervideos in the course with at least one logged playback step of the person.',
                'range' => '0 or more.',
                'caveats' => 'One step (about 2 seconds of playback) is enough to count.',
            ],
            'hypervideo.watch_time' => [
                'type' => 'int', 'unit' => 'min', 'source' => 'hypervideo', 'plugin' => 'mod_hypervideo',
                'en' => 'Time spent playing videos', 'de' => 'Abspielzeit von Videos',
                'calculation' => 'The player logs a playback step whenever playback reaches a new 2-second interval of the '
                    . 'video. Number of these steps over all hypervideos of the course, times 2 seconds, in whole minutes.',
                'range' => '0 or more.',
                'caveats' => 'Watching a part again counts again; playing at a higher speed counts video time, not the '
                    . 'person\'s time. A playing video nobody watches counts too.',
            ],
            'hypervideo.coverage' => [
                'type' => 'float', 'unit' => 'percent', 'source' => 'hypervideo', 'plugin' => 'mod_hypervideo',
                'en' => 'Share of each played video that was played at least once, 0 to 100',
                'de' => 'Anteil jedes abgespielten Videos, der mindestens einmal lief, 0 bis 100',
                'calculation' => 'For each played hypervideo: the number of distinct 2-second intervals played, times 2 '
                    . 'seconds, divided by the video\'s length, times 100 (at most 100). The mean of these values, '
                    . 'every video weighing the same.',
                'range' => '0 to 100; null if the person has played no video.',
                'caveats' => 'Skipping through the video by jumping also covers intervals. Videos not played do not '
                    . 'lower the mean.',
            ],
            'hypervideo.last_watched' => [
                'type' => 'timestamp', 'unit' => 's', 'source' => 'hypervideo', 'plugin' => 'mod_hypervideo',
                'en' => 'Last time the person played a video', 'de' => 'Letztes Abspielen eines Videos',
                'calculation' => 'Time of the most recent logged playback step in any hypervideo of the course.',
                'range' => 'Unix time; null if the person has played no video.',
                'caveats' => 'The time comes from the person\'s browser clock.',
            ],

            // Questionnaire (mod_questionnaire).
            'questionnaire.available' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'questionnaire', 'plugin' => 'mod_questionnaire',
                'en' => 'Visible questionnaires (not anonymous) in the course',
                'de' => 'Sichtbare (nicht anonyme) Umfragen im Kurs',
                'calculation' => 'Number of questionnaire activities in the course that are visible, not being deleted '
                    . 'and not anonymous.',
                'range' => '0 or more; the same for everyone in the course.',
                'caveats' => 'Anonymous questionnaires are left out on purpose, here and in questionnaire.completed.',
            ],
            'questionnaire.completed' => [
                'type' => 'int', 'unit' => 'count', 'source' => 'questionnaire', 'plugin' => 'mod_questionnaire',
                'en' => 'Questionnaires (not anonymous) the person has completed',
                'de' => '(Nicht anonyme) Umfragen, die die Person abgeschlossen hat',
                'calculation' => 'Number of questionnaires of the course, not anonymous, with a completed response of the person.',
                'range' => '0 or more.',
                'caveats' => 'Only whether a response was completed; the answers themselves are never part of the model.',
            ],
        ];
    }

    /**
     * The card: what a flow can receive, key by key, with how each key is computed.
     *
     * @return array ['version' => string, title, purpose, intended_use, limitations, 'keys' => list]
     */
    public static function manifest(): array {
        $keys = [];
        foreach (self::definitions() as $key => $d) {
            if (!self::plugin_installed($d['plugin'])) {
                continue;
            }
            $keys[] = [
                'key' => $key,
                'type' => $d['type'],
                'unit' => $d['unit'],
                'group' => strstr($key, '.', true),
                'source' => $d['plugin'] ?? 'core',
                'description_en' => $d['en'],
                'description_de' => $d['de'],
                'calculation' => $d['calculation'],
                'range' => $d['range'],
                'caveats' => $d['caveats'],
            ];
        }
        return ['version' => self::MANIFEST_VERSION] + self::card() + ['keys' => $keys];
    }

    /**
     * Values of the requested keys. Unknown keys and keys of missing plugins are left out.
     *
     * @param string[] $keys
     * @return array key => value; null means there is no data for the key
     */
    public function values(array $keys): array {
        $definitions = self::definitions();
        $values = [];
        foreach (array_unique($keys) as $key) {
            if (!isset($definitions[$key]) || !self::plugin_installed($definitions[$key]['plugin'])) {
                continue;
            }
            $row = $this->source($definitions[$key]['source']);
            $values[$key] = self::cast($row[$key] ?? null, $definitions[$key]['type']);
        }
        return $values;
    }

    /**
     * Whether a plugin is installed; null means core.
     *
     * @param string|null $plugin
     * @return bool
     */
    protected static function plugin_installed(?string $plugin): bool {
        if ($plugin === null) {
            return true;
        }
        return \core_plugin_manager::instance()->get_plugin_info($plugin) !== null;
    }

    /**
     * Casts a value to the key's type; null stays null ("no data").
     *
     * @param mixed $value
     * @param string $type
     * @return int|float|string|null
     */
    protected static function cast($value, string $type) {
        if ($value === null) {
            return null;
        }
        return match ($type) {
            'int', 'timestamp' => (int) $value,
            'float' => round((float) $value, 2),
            default => (string) $value,
        };
    }

    /**
     * The values of one source, computed once per request.
     *
     * @param string $source
     * @return array key => raw value
     */
    protected function source(string $source): array {
        if (!array_key_exists($source, $this->cache)) {
            $this->cache[$source] = $this->{'source_' . $source}();
        }
        return $this->cache[$source];
    }

    /**
     * Course access from the standard log.
     *
     * @return array
     */
    protected function source_course_log(): array {
        global $DB;
        $times = $DB->get_fieldset_sql(
            "SELECT timecreated FROM {logstore_standard_log}
              WHERE courseid = :courseid AND userid = :userid AND timecreated > 1000
           ORDER BY timecreated ASC",
            ['courseid' => $this->courseid, 'userid' => $this->userid]);

        $sessions = 0;
        $spent = 0;
        $days = [];
        $last = 0;
        $weekago = time() - 7 * DAYSECS;
        $recent = 0;
        foreach ($times as $time) {
            $time = (int) $time;
            $days[date('Y-m-d', $time)] = true;
            if ($last === 0 || $time - $last > self::SESSION_GAP) {
                $sessions++;
            } else {
                $spent += $time - $last;
            }
            if ($time >= $weekago) {
                $recent++;
            }
            $last = $time;
        }
        $first = $times ? (int) reset($times) : null;
        return [
            'course.first_access' => $first,
            'course.last_access' => $last ?: null,
            'course.days_since_last_access' => $last ? intdiv(time() - $last, DAYSECS) : null,
            'course.sessions' => $sessions,
            'course.time_spent' => intdiv($spent, 60),
            'course.active_days' => count($days),
            'course.events_last_7_days' => $recent,
        ];
    }

    /**
     * Activity completion.
     *
     * @return array
     */
    protected function source_completion(): array {
        $course = get_course($this->courseid);
        $progress = \core_completion\progress::get_course_progress_percentage($course, $this->userid);
        return ['course.completion_progress' => $progress];
    }

    /**
     * Quiz attempts.
     *
     * @return array
     */
    protected function source_quiz(): array {
        global $DB;
        $params = ['courseid' => $this->courseid, 'userid' => $this->userid];
        $attempts = $DB->get_records_sql(
            "SELECT qa.id, qa.quiz, qa.attempt, qa.state, qa.timestart, qa.timefinish, qa.sumgrades,
                    q.sumgrades AS maxgrades,
                    (SELECT COUNT(1) FROM {question_attempts} qat WHERE qat.questionusageid = qa.uniqueid) AS questions
               FROM {quiz_attempts} qa
               JOIN {quiz} q ON q.id = qa.quiz
              WHERE q.course = :courseid AND qa.userid = :userid AND qa.preview = 0
           ORDER BY qa.quiz, qa.attempt",
            $params);
        $reviewed = array_flip($DB->get_fieldset_sql(
            "SELECT DISTINCT objectid FROM {logstore_standard_log}
              WHERE courseid = :courseid AND userid = :userid AND eventname = :eventname",
            $params + ['eventname' => '\\mod_quiz\\event\\attempt_reviewed']));

        $quizzes = [];
        $finished = 0;
        $lastfinish = 0;
        $durations = [];
        $short = 0;
        $delays = [];
        $unfinished = 0;
        $reviewcount = 0;
        $previous = [];
        foreach ($attempts as $a) {
            $quizzes[$a->quiz] ??= ['finished' => 0, 'scores' => []];
            if (in_array($a->state, ['inprogress', 'overdue', 'abandoned'])) {
                $unfinished++;
            }
            if (isset($previous[$a->quiz]) && (int) $a->timestart > 0) {
                $delays[] = ((int) $a->timestart - $previous[$a->quiz]) / HOURSECS;
            }
            if ($a->state !== 'finished') {
                continue;
            }
            $finished++;
            $quizzes[$a->quiz]['finished']++;
            $previous[$a->quiz] = (int) $a->timefinish;
            $lastfinish = max($lastfinish, (int) $a->timefinish);
            $duration = max(0, (int) $a->timefinish - (int) $a->timestart);
            $durations[] = $duration / MINSECS;
            if ((int) $a->questions > 0 && $duration / (int) $a->questions < 10) {
                $short++;
            }
            if (isset($reviewed[$a->id])) {
                $reviewcount++;
            }
            if ((float) $a->maxgrades > 0 && $a->sumgrades !== null) {
                $quizzes[$a->quiz]['scores'][] = 100 * (float) $a->sumgrades / (float) $a->maxgrades;
            }
        }

        $attempted = array_filter($quizzes, fn($q) => $q['finished'] > 0);
        $best = $first = $gain = [];
        foreach ($attempted as $q) {
            if ($q['scores']) {
                $best[] = max($q['scores']);
                $first[] = $q['scores'][0];
                if (count($q['scores']) > 1) {
                    $gain[] = max($q['scores']) - $q['scores'][0];
                }
            }
        }
        $mean = fn(array $values) => $values ? array_sum($values) / count($values) : null;
        return [
            'quiz.available' => $this->visible_activities('quiz'),
            'quiz.attempted' => count($attempted),
            'quiz.attempts' => $finished,
            'quiz.repeated' => count(array_filter($quizzes, fn($q) => $q['finished'] > 1)),
            'quiz.unfinished_attempts' => $unfinished,
            'quiz.viewed_not_attempted' => count(array_diff_key($this->viewed_instances('quiz'), $quizzes)),
            'quiz.mean_score' => $mean($best),
            'quiz.mean_first_score' => $mean($first),
            'quiz.mean_score_gain' => $mean($gain),
            'quiz.mean_attempt_duration' => $mean($durations),
            'quiz.short_attempts' => $short,
            'quiz.mean_reattempt_delay' => $mean($delays),
            'quiz.reviewed_share' => $finished > 0 ? 100 * $reviewcount / $finished : null,
            'quiz.last_attempt' => $lastfinish ?: null,
        ];
    }

    /**
     * Assignment submissions and grades.
     *
     * @return array
     */
    protected function source_assign(): array {
        global $DB;
        $params = ['courseid' => $this->courseid, 'userid' => $this->userid];
        // Latest submitted submission per assignment, with the person's due date and the grade of that attempt.
        $submissions = $DB->get_records_sql(
            "SELECT s.id, s.assignment, s.timemodified, a.duedate, o.duedate AS overridedue, f.extensionduedate,
                    g.grade, g.timemodified AS gradetime
               FROM {assign_submission} s
               JOIN {assign} a ON a.id = s.assignment
          LEFT JOIN {assign_overrides} o ON o.assignid = a.id AND o.userid = s.userid
          LEFT JOIN {assign_user_flags} f ON f.assignment = a.id AND f.userid = s.userid
          LEFT JOIN {assign_grades} g ON g.assignment = a.id AND g.userid = s.userid
                    AND g.attemptnumber = s.attemptnumber AND g.grade >= 0
              WHERE a.course = :courseid AND s.userid = :userid AND s.status = 'submitted' AND s.latest = 1",
            $params);
        $grades = $DB->get_records_sql(
            "SELECT g.id, g.grade, a.grade AS maxgrade
               FROM {assign_grades} g
               JOIN {assign} a ON a.id = g.assignment
              WHERE a.course = :courseid AND g.userid = :userid AND g.grade >= 0 AND a.grade > 0",
            $params);
        $firstviews = $this->viewed_instances('assign');
        $feedbackviews = $DB->get_records_sql_menu(
            "SELECT cm.instance, MAX(l.timecreated)
               FROM {logstore_standard_log} l
               JOIN {course_modules} cm ON cm.id = l.contextinstanceid
              WHERE l.courseid = :courseid AND l.userid = :userid AND l.eventname = :eventname
                    AND l.contextlevel = :contextlevel
           GROUP BY cm.instance",
            $params + ['eventname' => '\\mod_assign\\event\\feedback_viewed', 'contextlevel' => CONTEXT_MODULE]);

        $submitted = [];
        $last = 0;
        $pending = 0;
        $delays = $beforedue = $tosubmit = [];
        $late = 0;
        $graded = 0;
        $feedbackseen = 0;
        foreach ($submissions as $s) {
            $time = (int) $s->timemodified;
            $submitted[$s->assignment] = true;
            $last = max($last, $time);
            if ($s->grade === null) {
                $pending++;
            } else {
                $graded++;
                $delays[] = max(0, (int) $s->gradetime - $time) / DAYSECS;
                if (isset($feedbackviews[$s->assignment]) && (int) $feedbackviews[$s->assignment] >= (int) $s->gradetime) {
                    $feedbackseen++;
                }
            }
            $due = (int) ($s->overridedue ?? 0) ?: (int) $s->duedate;
            if ($due > 0) {
                $due = max($due, (int) ($s->extensionduedate ?? 0));
                $beforedue[] = ($due - $time) / DAYSECS;
                if ($time > $due) {
                    $late++;
                }
            }
            if (isset($firstviews[$s->assignment]) && $firstviews[$s->assignment] <= $time) {
                $tosubmit[] = ($time - $firstviews[$s->assignment]) / DAYSECS;
            }
        }
        $relative = array_map(fn($g) => 100 * (float) $g->grade / (float) $g->maxgrade, $grades);
        $mean = fn(array $values) => $values ? array_sum($values) / count($values) : null;
        return [
            'assign.available' => $this->visible_activities('assign'),
            'assign.submitted' => count($submitted),
            'assign.mean_grade' => $mean($relative),
            'assign.last_submission' => $last ?: null,
            'assign.viewed_not_submitted' => count(array_diff_key($firstviews, $submitted)),
            'assign.pending_grading' => $pending,
            'assign.mean_feedback_delay' => $mean($delays),
            'assign.feedback_viewed_share' => $graded > 0 ? 100 * $feedbackseen / $graded : null,
            'assign.mean_days_before_due' => $mean($beforedue),
            'assign.late_submissions' => $late,
            'assign.mean_days_to_submit' => $mean($tosubmit),
        ];
    }

    /**
     * Visible activities of one module the person has opened, from the standard log.
     *
     * @param string $modname
     * @return array instance id => time of the first "course module viewed" event
     */
    protected function viewed_instances(string $modname): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT cm.instance, MIN(l.timecreated)
               FROM {logstore_standard_log} l
               JOIN {course_modules} cm ON cm.id = l.contextinstanceid
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
              WHERE l.courseid = :courseid AND l.userid = :userid AND l.contextlevel = :contextlevel
                    AND l.action = 'viewed' AND l.target = 'course_module'
                    AND cm.visible = 1 AND cm.deletioninprogress = 0
           GROUP BY cm.instance",
            ['modname' => $modname, 'courseid' => $this->courseid, 'userid' => $this->userid,
                'contextlevel' => CONTEXT_MODULE]));
    }

    /**
     * Visible activities of one module in the course, not being deleted.
     *
     * @param string $modname
     * @param string $extrajoin Optional join on the instance table (alias i) to filter further.
     * @return int
     */
    protected function visible_activities(string $modname, string $extrajoin = ''): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(cm.id)
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               $extrajoin
              WHERE cm.course = :courseid AND cm.visible = 1 AND cm.deletioninprogress = 0",
            ['modname' => $modname, 'courseid' => $this->courseid]);
    }

    /**
     * Views of the visible activities of one module in the course by the person, from the standard log.
     *
     * @param string $modname
     * @param string $extrajoin Optional join on the instance table (alias i) to filter further.
     * @return int
     */
    protected function views(string $modname, string $extrajoin = ''): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(l.id)
               FROM {logstore_standard_log} l
               JOIN {course_modules} cm ON cm.id = l.contextinstanceid
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               $extrajoin
              WHERE l.courseid = :courseid AND l.userid = :userid AND l.contextlevel = :contextlevel
                    AND l.action = 'viewed' AND l.target = 'course_module'
                    AND cm.visible = 1 AND cm.deletioninprogress = 0",
            ['modname' => $modname, 'courseid' => $this->courseid, 'userid' => $this->userid,
                'contextlevel' => CONTEXT_MODULE]);
    }

    /**
     * Long pages: views, reading positions, the reading tracker's events, annotations and the
     * discussion in comment threads.
     *
     * @return array
     */
    protected function source_longpage(): array {
        global $DB;
        $params = ['courseid' => $this->courseid, 'userid' => $this->userid];
        $available = $this->visible_activities('longpage');

        $positions = $DB->get_records_sql(
            "SELECT p.longpageid, MAX(p.timemodified) AS lastreading
               FROM {longpage_reading_positions} p
               JOIN {longpage} l ON l.id = p.longpageid
              WHERE l.course = :courseid AND p.userid = :userid
           GROUP BY p.longpageid",
            $params);
        $lastreading = $positions ? max(array_map(fn($p) => (int) $p->lastreading, $positions)) : null;

        $reading = $DB->get_record_sql(
            "SELECT SUM(e.dwellseconds) AS total,
                    SUM(CASE WHEN e.datapointlabel IN ('read', 'study', 'regression') THEN e.dwellseconds ELSE 0 END) AS careful,
                    SUM(CASE WHEN e.datapointlabel = 'regression' THEN e.dwellseconds ELSE 0 END) AS rereading,
                    COUNT(DISTINCT e.sessionid) AS sessions
               FROM {longpage_reading_behavior_events} e
               JOIN {longpage} l ON l.id = e.longpageid
              WHERE l.course = :courseid AND e.userid = :userid",
            $params);
        $total = (float) ($reading->total ?? 0);

        // Sections read, by tenth of the page, as in the teacher dashboard's reading position distribution.
        $readsections = [];
        $rs = $DB->get_recordset_sql(
            "SELECT DISTINCT e.longpageid, e.scrolltop
               FROM {longpage_reading_behavior_events} e
               JOIN {course_modules} cm ON cm.instance = e.longpageid AND cm.visible = 1 AND cm.deletioninprogress = 0
               JOIN {modules} m ON m.id = cm.module AND m.name = 'longpage'
              WHERE cm.course = :courseid AND e.userid = :userid AND e.scrolltop IS NOT NULL
                    AND e.datapointlabel IN ('read', 'study', 'regression')",
            $params);
        foreach ($rs as $row) {
            $section = min(9, max(0, (int) floor(10 * (float) $row->scrolltop)));
            $readsections[$row->longpageid . '-' . $section] = true;
        }
        $rs->close();

        // Annotation types: 0 highlight, 1 thread on a text passage (public comment or private note), 2 bookmark.
        $annotations = $DB->get_record_sql(
            "SELECT SUM(CASE WHEN a.type = 0 THEN 1 ELSE 0 END) AS highlights,
                    SUM(CASE WHEN a.type = 2 THEN 1 ELSE 0 END) AS bookmarks,
                    SUM(CASE WHEN a.type = 1 AND a.ispublic = 0 THEN 1 ELSE 0 END) AS notes,
                    SUM(CASE WHEN a.type = 1 AND a.ispublic = 1 THEN 1 ELSE 0 END) AS comments
               FROM {longpage_annotations} a
               JOIN {longpage} l ON l.id = a.longpageid
              WHERE l.course = :courseid AND a.creatorid = :userid",
            $params);

        // The first post of a thread opens it; every later one is a reply.
        $roots = "SELECT threadid, MIN(id) AS rootid FROM {longpage_posts} GROUP BY threadid";
        $discussion = $DB->get_record_sql(
            "SELECT SUM(CASE WHEN p.creatorid = :u1 AND p.id <> r.rootid THEN 1 ELSE 0 END) AS replies,
                    SUM(CASE WHEN p.creatorid <> :u2 AND root.creatorid = :u3 THEN 1 ELSE 0 END) AS repliesreceived
               FROM {longpage_posts} p
               JOIN {longpage} l ON l.id = p.longpageid
               JOIN ($roots) r ON r.threadid = p.threadid
               JOIN {longpage_posts} root ON root.id = r.rootid
              WHERE l.course = :courseid",
            ['courseid' => $this->courseid, 'u1' => $this->userid, 'u2' => $this->userid, 'u3' => $this->userid]);
        $reactions = fn(string $table, string $who) => $DB->count_records_sql(
            "SELECT COUNT(x.id)
               FROM {{$table}} x
               JOIN {longpage_posts} p ON p.id = x.postid
               JOIN {longpage} l ON l.id = p.longpageid
              WHERE l.course = :courseid AND " . ($who === 'given'
                    ? 'x.userid = :u1 AND p.creatorid <> :u2'
                    : 'p.creatorid = :u1 AND x.userid <> :u2'),
            ['courseid' => $this->courseid, 'u1' => $this->userid, 'u2' => $this->userid]);

        return [
            'longpage.available' => $available,
            'longpage.views' => $this->views('longpage'),
            'longpage.opened' => count($positions),
            'longpage.text_read_share' => $available > 0 ? min(100, 100 * count($readsections) / (10 * $available)) : null,
            'longpage.reading_time' => intdiv((int) round($total), 60),
            'longpage.reading_sessions' => (int) ($reading->sessions ?? 0),
            'longpage.careful_reading_share' => $total > 0 ? 100 * (float) $reading->careful / $total : null,
            'longpage.rereading_share' => $total > 0 ? 100 * (float) $reading->rereading / $total : null,
            'longpage.last_reading' => $lastreading,
            'longpage.highlights' => (int) ($annotations->highlights ?? 0),
            'longpage.bookmarks' => (int) ($annotations->bookmarks ?? 0),
            'longpage.notes' => (int) ($annotations->notes ?? 0),
            'longpage.comments' => (int) ($annotations->comments ?? 0),
            'longpage.replies' => (int) ($discussion->replies ?? 0),
            'longpage.replies_received' => (int) ($discussion->repliesreceived ?? 0),
            'longpage.posts_read' => $reactions('longpage_post_readings', 'given'),
            'longpage.likes_given' => $reactions('longpage_post_likes', 'given'),
            'longpage.likes_received' => $reactions('longpage_post_likes', 'received'),
        ];
    }

    /**
     * Video playback in hypervideos. The player logs a "playback" row per new 2-second interval.
     *
     * @return array
     */
    protected function source_hypervideo(): array {
        global $DB;
        $interval = 2;
        $videos = $DB->get_records_sql(
            "SELECT hypervideo, COUNT(id) AS steps, COUNT(DISTINCT " . $DB->sql_compare_text('val', 32) . ") AS intervals,
                    MAX(duration) AS duration, MAX(timemodified) AS lastplayed
               FROM {hypervideo_log}
              WHERE course = :courseid AND userid = :userid AND " . $DB->sql_compare_text('actions') . " = :playback
           GROUP BY hypervideo",
            ['courseid' => $this->courseid, 'userid' => $this->userid, 'playback' => 'playback']);

        $steps = 0;
        $coverage = [];
        $last = 0;
        foreach ($videos as $v) {
            $steps += (int) $v->steps;
            if ((int) $v->duration > 0) {
                $coverage[] = min(100, 100 * $interval * (int) $v->intervals / (int) $v->duration);
            }
            // The player sends milliseconds.
            $time = (int) $v->lastplayed;
            $last = max($last, $time > 100000000000 ? intdiv($time, 1000) : $time);
        }
        return [
            'hypervideo.available' => $this->visible_activities('hypervideo'),
            'hypervideo.watched' => count($videos),
            'hypervideo.watch_time' => intdiv($steps * $interval, 60),
            'hypervideo.coverage' => $coverage ? array_sum($coverage) / count($coverage) : null,
            'hypervideo.last_watched' => $last ?: null,
        ];
    }

    /**
     * Completed questionnaires; anonymous ones are left out, and answers are never read.
     *
     * @return array
     */
    protected function source_questionnaire(): array {
        global $DB;
        $notanonymous = "JOIN {questionnaire} i ON i.id = cm.instance AND i.respondenttype <> 'anonymous'";
        $completed = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT r.questionnaireid)
               FROM {questionnaire_response} r
               JOIN {questionnaire} q ON q.id = r.questionnaireid
              WHERE q.course = :courseid AND r.userid = :userid AND r.complete = 'y'
                    AND q.respondenttype <> 'anonymous'",
            ['courseid' => $this->courseid, 'userid' => $this->userid]);
        return [
            'questionnaire.available' => $this->visible_activities('questionnaire', $notanonymous),
            'questionnaire.completed' => $completed,
        ];
    }
}
