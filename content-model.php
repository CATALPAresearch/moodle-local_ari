<?php

require('../../config.php');
require_once('lib.php');
require_login();

$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

$title = get_string('pluginname', 'local_ari') . ": Content Model";
$PAGE->set_url($CFG->wwwroot.'/local/ari/content-model.php');
$PAGE->set_context($context);
$PAGE->set_pagelayout('standard');
$PAGE->set_title("Adaptation Rule Dashboard");
$PAGE->set_heading("Adaptation Rule Interface");
echo $OUTPUT->header();


echo '
<ul class="nav nav-pills ari-nav mt-1 mb-3">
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
        <li>For every instance of an activity plugin (and text sections) keywords are computed using Python Rake. This step is performed outside Moodle (see scripts/keyword_extraction.py) and imported with <code>cli/import_content_model.php</code>.</li>
        <li>The resulting keywords are stored in the Moodle database</li>
    </ol>
    <strong>How is the content model used?</strong>
    <ul>
        <li>Finding similar instances of a course activity that could be recommended to the learner</li>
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

echo html_writer::tag('style', "
    .content-model-container {
        margin-top: 20px;
    }
    .filter-section {
        margin-bottom: 15px;
    }
    .filter-section label {
        display: block;
        font-weight: bold;
        margin-bottom: 5px;
    }
    .filter-section select {
        width: 100%;
        max-width: 400px;
        padding: 5px;
    }
    .filter-section button {
        margin-left: 4px;
        padding: 2px 4px;
    }
    #contentModelResult {
        margin-top: 20px;
    }
");

// Get courses that actually have a content model (no point listing every course).
$courses = $DB->get_records_sql("
    SELECT DISTINCT c.id, c.fullname
    FROM {course} c
    JOIN {ari_content_model} acm ON acm.course_id = c.id
    WHERE c.id > 1
    ORDER BY c.fullname ASC
");

echo html_writer::start_div('content-model-container');

// Import — queues a cron task, never runs Python or reads an arbitrary path.
$csvpath = local_ari_content_model_csv_path();
$csvexists = is_readable($csvpath);
echo html_writer::start_div('card card-body mb-3');
echo html_writer::tag('strong', 'Import content model');
echo html_writer::tag('p', 'Keyword extraction (scripts/keyword_extraction.py) runs outside Moodle — place its CSV output at '
    . html_writer::tag('code', $csvpath) . ', then queue an import. The import runs on the next cron cycle, not in this request.');
if ($csvexists) {
    echo html_writer::tag('p', 'Found: last modified ' . userdate(filemtime($csvpath)), ['class' => 'text-muted']);
} else {
    echo html_writer::tag('p', 'No file found at that path yet.', ['class' => 'text-muted']);
}
echo html_writer::start_tag('form', ['method' => 'post', 'action' => 'import_content_model.php']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::start_div('form-check');
echo html_writer::checkbox('truncate', 1, false, 'Delete existing content model rows first', ['class' => 'form-check-input', 'id' => 'cmTruncate']);
echo html_writer::end_div();
echo html_writer::tag('button', 'Queue import', [
    'type' => 'submit',
    'class' => 'btn btn-secondary mt-2',
    'disabled' => !$csvexists,
]);
echo html_writer::end_tag('form');
echo html_writer::end_div();

// Course selection.
echo html_writer::start_div('filter-section');
echo html_writer::tag('label', 'Select course:', ['for' => 'cmCourseSelect']);
echo html_writer::start_tag('select', ['id' => 'cmCourseSelect', 'class' => 'form-select']);
echo html_writer::tag('option', get_string('choosedots'), ['value' => '']);
foreach ($courses as $course) {
    echo html_writer::tag(
        'option',
        format_string($course->fullname) . ' (ID: ' . $course->id . ')',
        ['value' => $course->id]
    );
}
echo html_writer::end_tag('select');
if (empty($courses)) {
    echo html_writer::tag('p', 'No course has a content model yet — see cli/import_content_model.php.', ['class' => 'text-muted mt-1']);
}
echo html_writer::end_div();

// Instance selection (AJAX-populated once a course is picked).
echo html_writer::start_div('filter-section');
echo html_writer::tag('label', 'Select activity instance:', ['for' => 'cmInstanceSelect']);
echo html_writer::tag('select', '', ['id' => 'cmInstanceSelect', 'class' => 'form-select']);
echo html_writer::tag('button',
    'Fetch keywords',
    ['id' => 'cmFetchKeywords', 'class' => 'btn btn-primary']
);
echo html_writer::end_div();

// Result area.
echo html_writer::div('', '', ['id' => 'contentModelResult']);

echo html_writer::end_div();

$PAGE->requires->js_amd_inline("
require(['jquery'], function($) {
    $(document).ready(function() {
        $('#cmCourseSelect').on('change', function() {
            const courseId = $(this).val();
            const instanceSelect = $('#cmInstanceSelect');
            instanceSelect.empty();
            $('#contentModelResult').empty();

            if (!courseId) {
                return;
            }

            instanceSelect.prop('disabled', true);

            $.ajax({
                url: 'get_content_model_instances.php',
                method: 'GET',
                data: { cID: courseId },
                dataType: 'json',
                success: function(response) {
                    instanceSelect.append($('<option>', {value: '', text: 'Choose an instance...'}));
                    response.forEach(function(instance) {
                        instanceSelect.append($('<option>', {
                            value: instance.instance_url_id,
                            text: instance.label
                        }));
                    });
                    instanceSelect.prop('disabled', false);
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching content model instances:', error);
                    instanceSelect.prop('disabled', false);
                }
            });
        });

        $('#cmFetchKeywords').on('click', function() {
            const courseId = $('#cmCourseSelect').val();
            const instanceUrlId = $('#cmInstanceSelect').val();

            if (!courseId || !instanceUrlId) {
                alert('Please select both a course and an activity instance');
                return;
            }

            $('#cmFetchKeywords').prop('disabled', true).text('Loading...');
            $('#contentModelResult').html('<div class=\"alert alert-info\">Loading keywords...</div>');

            $.ajax({
                url: 'get_content_model_data.php',
                method: 'GET',
                data: { cID: courseId, instanceUrlID: instanceUrlId },
                success: function(response) {
                    $('#contentModelResult').html(response);
                    $('#cmFetchKeywords').prop('disabled', false).text('Fetch keywords');
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching content model data:', error);
                    $('#contentModelResult').html('<div class=\"alert alert-danger\">Failed to load keywords. Please try again.</div>');
                    $('#cmFetchKeywords').prop('disabled', false).text('Fetch keywords');
                }
            });
        });
    });
});
");

echo $OUTPUT->footer();
