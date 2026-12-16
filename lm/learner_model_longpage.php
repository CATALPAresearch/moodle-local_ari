<?php
/**
 * Learner Model Assignment - Retrievs data from Moodle database about mod_longpage activities
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class LearnerModelLongpage extends LearnerModel{
    
    
    function build_model(){
        // return if mod_longpage is not installed
        if(core_plugin_manager::instance()->get_plugins_of_type('mod')['longpage']->name != 'longpage'){
            return;
        }
        $this->get_default_entries('mod_longpage');
         
        [
            $longpage_instances_data, 
            $countMarks, 
            $countBookmarks, 
            $countPublicComments, 
            $countPrivateComments, 
            $ratioReadText,
            $countSections,
            ] = $this->get_longpage_data();
            
            parent::$activity_array["mod_longpage"]["count_marks"] = $countMarks;
            parent::$activity_array["mod_longpage"]["count_bookmarks"] = $countBookmarks;
            parent::$activity_array["mod_longpage"]["count_public_comments"] = $countPublicComments;
            parent::$activity_array["mod_longpage"]["count_private_comments"] = $countPrivateComments;
            parent::$activity_array["mod_longpage"]["count_opened_quizzes"] = null; // not tracked by mod_longpage
            parent::$activity_array["mod_longpage"]["number_of_sections"] = $countSections;
            parent::$activity_array["mod_longpage"]["ratio_read_text"] = $ratioReadText;
            parent::$activity_array["mod_longpage"]["instances"] = $longpage_instances_data;
            
    }

    /**
     * Annotations per longpage, and how much of each text the person has read.
     *
     * Read share as in the registry key longpage.text_read_share: every visible longpage is cut into
     * ten sections by position; a section counts as read when the reading tracker labelled an element
     * in it read, study or regression for the person. (mod_longpage does not store a section count
     * with the reading positions, so the older count of distinct positions cannot give a share.)
     */
    function get_longpage_data(){
        global $DB;
        $params = ['course_id' => parent::$course_id, 'user_id' => parent::$user_id];
        $instances = $DB->get_records_sql(
            "SELECT l.id, l.name
               FROM {longpage} l
               JOIN {course_modules} cm ON cm.instance = l.id AND cm.visible = 1 AND cm.deletioninprogress = 0
               JOIN {modules} m ON m.id = cm.module AND m.name = 'longpage'
              WHERE l.course = :course_id
           ORDER BY cm.id", $params);

        // Annotation types: 0 highlight, 1 thread on a text passage (public comment or private note), 2 bookmark.
        $annotations = $DB->get_records_sql(
            "SELECT la.id, la.type, la.ispublic, la.longpageid
               FROM {longpage_annotations} la
               JOIN {longpage} l ON la.longpageid = l.id
              WHERE l.course = :course_id AND la.creatorid = :user_id" . $this->period_condition('la.'), $params);

        $read = $DB->get_recordset_sql(
            "SELECT DISTINCT e.longpageid, e.scrolltop
               FROM {longpage_reading_behavior_events} e
               JOIN {longpage} l ON l.id = e.longpageid
              WHERE l.course = :course_id AND e.userid = :user_id AND e.scrolltop IS NOT NULL
                    AND e.datapointlabel IN ('read', 'study', 'regression')" . $this->period_condition('e.'), $params);

        $tmparr = [];
        foreach ($instances as $i) {
            $tmparr[$i->id] = ["marks" => 0, "bookmarks" => 0, "publicComments" => 0, "privateComments" => 0,
                "title" => $i->name, "count_sections" => 0, "number_of_sections" => 10];
        }
        foreach ($annotations as $a) {
            if (!isset($tmparr[$a->longpageid])) {
                continue;
            }
            $field = match ((int)$a->type) {
                0 => "marks",
                1 => $a->ispublic ? "publicComments" : "privateComments",
                2 => "bookmarks",
                default => null,
            };
            if ($field) {
                $tmparr[$a->longpageid][$field]++;
            }
        }
        $sections = [];
        foreach ($read as $r) {
            if (isset($tmparr[$r->longpageid])) {
                $sections[$r->longpageid][min(9, max(0, (int)floor(10 * (float)$r->scrolltop)))] = true;
            }
        }
        $read->close();
        foreach ($sections as $id => $s) {
            $tmparr[$id]["count_sections"] = count($s);
        }

        $sum = fn($field) => array_sum(array_column($tmparr, $field));
        $countSections = $sum("number_of_sections");
        $ratioReadText = $countSections > 0 ? round($sum("count_sections") / $countSections, 4) : 0;
        return [$tmparr, $sum("marks"), $sum("bookmarks"), $sum("publicComments"), $sum("privateComments"),
            $ratioReadText, $countSections];
    }
}
