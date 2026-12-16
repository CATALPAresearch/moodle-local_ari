<?php 
/**
 * Learner Model Assignment - Retrievs data from Moodle database about quiz activities
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
     * Testfälle:
     * - keine items in section
     * - keine items im kurs
     * - kein item im kurs bearbeitet
     * - kein item in section bearbeitet
     * - item verborgen
     * - section verborgen
     * - item mehrfach submitted
     * - mehrere items einer section bearbeitet
     * - mehrere items mehrerer sections bearbeitet
     * 
     * TODO
     * - "count_attempts_per_quiz" => $blank,
     * - "avg_attempt_time_per_task" => $blank,
     * - "reattempt_delay" => $blank,
     * - verhältnis von bearbeitetet und nur betrachtetetn quizzes
     */
class LearnerModelQuiz extends LearnerModel {

    function build_model(){
        
        if(core_plugin_manager::instance()->get_plugins_of_type('mod')['quiz']->name != 'quiz'){
            return;
        }
        $this->get_default_entries('mod_quiz');
        parent::$activity_array['mod_quiz'] = array_merge(parent::$activity_array['mod_quiz'], $this->get_progress_per_section());
        
    }

    function get_progress_per_section(){
        // One row per quiz: the person's finished attempts (previews excluded) in the period.
        $query = "SELECT
                    q.id activity_id,
                    cm.id module_id,
                    cm.section,
                    cs.name AS section_title,
                    (SELECT COUNT(1) FROM {course_modules} cmm JOIN {modules} mm ON mm.id = cmm.module
                      WHERE mm.name = 'quiz' AND cmm.course = cm.course AND cmm.section = cm.section
                            AND cmm.visible = 1 AND cmm.deletioninprogress = 0) number_of_quizes,
                    q.sumgrades max_score,
                    MAX(qa.sumgrades) achieved_score,
                    MIN(qa.timefinish) submission_time,
                    COUNT(qa.id) number_of_attempts
                FROM {quiz} q
                JOIN {quiz_attempts} qa ON qa.quiz = q.id AND qa.userid = :user_id AND qa.state = 'finished' AND qa.preview = 0
                JOIN {course_modules} cm ON cm.instance = q.id
                JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
                JOIN {course_sections} cs ON cs.id = cm.section
                WHERE
                    q.course = :course_id AND
                    cm.visible = 1 AND cm.visibleoncoursepage = 1 AND cm.deletioninprogress = 0 AND
                    m.visible = 1 AND cs.visible = 1 AND
                    qa.timefinish >= :period_start AND
                    qa.timefinish < :period_end
                GROUP BY q.id, cm.id, cm.course, cm.section, cs.name, q.sumgrades
                ORDER BY MIN(qa.timefinish)
        ";

        $res = $GLOBALS["DB"]->get_records_sql($query, array(
            "course_id" => parent::$course_id,
            "user_id" => parent::$user_id,
            "period_start" => $this->time_period_start,
            "period_end" => $this->time_period_end,
        ));
        $existing = $GLOBALS["DB"]->get_records_sql_menu(
            "SELECT cm.section, COUNT(1) FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
              WHERE cm.course = ? AND cm.visible = 1 AND cm.deletioninprogress = 0
           GROUP BY cm.section", [parent::$course_id]);

        $blank = [
            "first_attempt" => 0,
            "total_attempts" => 0,
            "rel_attempts" => 0,
            "total_performed_unique_quizes" => 0,
            "total_repeated_unique_quizes" => 0,
            "total_existing_unique_quizes" => 0,
            "rel_quizes" => 0,
            "achieved_scores" => 0,
            "max_scores" => 0,
            "mean_relative_score" => 0,
        ];
        $arr = $blank + ["sections" => []];
        // Adds one quiz (best attempt, number of attempts) to the totals of the course or of a section.
        $add = function (array &$t, $item) {
            if ($t["first_attempt"] == 0) {
                $t["first_attempt"] = (int)$item->submission_time;
            }
            $t["total_performed_unique_quizes"]++;
            if ($item->number_of_attempts > 1) {
                $t["total_repeated_unique_quizes"]++;
            }
            $t["total_attempts"] += (int)$item->number_of_attempts;
            // Scores in the quiz's raw marks: best attempt's marks against the quiz's total marks.
            if ($item->achieved_score !== null && (float)$item->max_score > 0) {
                $t["achieved_scores"] += (float)$item->achieved_score;
                $t["max_scores"] += (float)$item->max_score;
            }
        };
        foreach ($res as $item) {
            $key = "section-" . $item->section;
            $arr["sections"][$key] ??= ["title" => $item->section_title] + $blank;
            $add($arr, $item);
            $add($arr["sections"][$key], $item);
        }
        $ratio = fn($a, $b) => $b > 0 ? $a / $b : 0;
        foreach ($arr["sections"] as $key => $section) {
            $sectionid = (int)substr($key, strlen("section-"));
            $section["total_existing_unique_quizes"] = (int)($existing[$sectionid] ?? 0);
            $section["rel_quizes"] = $ratio($section["total_performed_unique_quizes"], $section["total_existing_unique_quizes"]);
            $section["rel_attempts"] = $ratio($section["total_attempts"], $section["total_existing_unique_quizes"]);
            $section["mean_relative_score"] = $ratio($section["achieved_scores"], $section["max_scores"]);
            $arr["sections"][$key] = $section;
        }
        $arr["total_existing_unique_quizes"] = (int)array_sum($existing);
        $arr["rel_quizes"] = $ratio($arr["total_performed_unique_quizes"], $arr["total_existing_unique_quizes"]);
        $arr["rel_attempts"] = $ratio($arr["total_attempts"], $arr["total_existing_unique_quizes"]);
        $arr["mean_relative_score"] = $ratio($arr["achieved_scores"], $arr["max_scores"]);
        return $arr;
    }
}
