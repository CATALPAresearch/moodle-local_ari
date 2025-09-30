<?php

require('../../config.php');
require_once('lib.php');
require_login();

$title = get_string('pluginname', 'local_ari') . ": Content Model";
$PAGE->set_url($CFG->wwwroot.'/local/ari/content-model.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title("Adaptation Rule Dashboard");
$PAGE->set_heading("Adaptation Rule Interface");
echo $OUTPUT->header();


echo '
<ul class="nav nav-pills mt-1 mb-3">
  <li class="nav-item">
    <a class="nav-link" aria-current="page" href="index.php">Adaptation Rule Dashboard</a>
  </li>
  <li class="nav-item">
    <a class="nav-link" href="learner-model.php">Learner Model</a>
  </li>
  <li class="nav-item">
    <a class="nav-link active" href="content-model.php">Content Model</a>
  </li>
  <li hidden class="nav-item">
    <a class="nav-link disabled" href="" tabindex="-1" aria-disabled="true">Disabled</a>
  </li>
</ul>
';


echo '
<h3 class="d-inline-flex gap-1">
Visualise Keywords
  <a class="btn btn-link" data-bs-toggle="collapse" href="#collapseExample" role="button" aria-expanded="false" aria-controls="collapseExample">
    <i class="fa fa-question"></i>
  </a>
</h3>
<div class="collapse" id="collapseExample">
  <div class="card card-body">
    <strong>How is the content model for a course created?</strong>
    <ol>
        <li>All text content from the activity plugins mod_page, mod_longpage, mod_assign, and mod_quiz are extracted. The text sections from mod_page and mod_longpage are split up at the H3 headings.</li>
        <li>For every instance of an activity plugin (and text sections) keywords are computed using Python Rake. This step is performed in the university-api backend.</li>
        <li>The resulting keywords are stored in the Moodle database</li>
    </ol>
    <strong>How is the content model used?</strong>
    <ul>
        <li>Finding similare instances of a course activity that could be recommended to the learner</li>
        <li>...</li>
    </ul>
    <strong>What are the limitations of this approach?</strong>
    <ul>
        <li>Semantical meaning: ...</li>
        <li>Mixed language: The applied keyword extraction method does not consider any semantics of the keywords.</li>
    </ul>
  </div>
</div>
<br>';

global $USER, $PAGE, $DB, $CFG;

/*
TODO: Enable teachers to edit the keywords of their course
*/
//echo "<h3>[TBA keyword editing]</h3>";
//echo "...";


$query = "
SELECT DISTINCT
    a2.id,
    aa1.keyword AS search_term,
    a2.instance_id,
    a2.instance_url_id,
    a2.component,
    aa1.document_frequency AS score1,
    a2.document_frequency AS score2
FROM (
    SELECT a1.course_id, a1.keyword, a1.id, a1.document_frequency, a1.instance_url_id
    FROM {ari_content_model} a1
    WHERE 
        a1.course_id=2 AND
        a1.instance_url_id = 185
    ORDER BY a1.document_frequency DESC
    LIMIT 20
    ) as aa1
JOIN {ari_content_model} a2 ON a2.keyword = aa1.keyword
WHERE 
    aa1.id <> a2.id AND
    a2.course_id=aa1.course_id AND
    aa1.instance_url_id <> a2.instance_url_id
ORDER BY aa1.document_frequency, a2.document_frequency DESC
LIMIT 5
;";

$records = $DB->get_records_sql($query, array("course_id"=>2, "url_id"=>224,));   
echo 'Result:' . count($records) .' keywords found <br>';
foreach($records as $record){    
    echo $record->search_term . ' - freq1=' . $record->freq1 . ' - freq2=' . $record->freq2 .'<br>';
}


/*echo <<<'EOT'
<div id="app"></div>
EOT;*/

echo $OUTPUT->footer();