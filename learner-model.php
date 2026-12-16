<?php
/**
 * Learner Model Inspector - UI for inspecting data from the learner model
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->dirroot . '/local/ari/lib.php');

// Security: Require login
require_login();

// Check capability
$context = context_system::instance();
require_capability('moodle/analytics:managemodels', $context);

// Set up page
$PAGE->set_url(new moodle_url('/local/ari/learner-model.php'));
$PAGE->set_context($context);

// Publishes the learner model card to AgentFlow, where flow authors choose keys (mod_openchat).
$canpublish = class_exists(\mod_openchat\local\agentflow::class);
if ($canpublish && optional_param('publishcard', 0, PARAM_BOOL) && confirm_sesskey()) {
    $ok = \mod_openchat\local\agentflow::publish_learner_model_manifest();
    redirect($PAGE->url, get_string($ok ? 'lmcard_published' : 'lmcard_notpublished', 'local_ari'), null,
        $ok ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR);
}
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('pluginname', 'local_ari') . ': ' . get_string('learnermodelinspector', 'local_ari'));
$PAGE->set_heading('Adaptation Rule Interface');

echo $OUTPUT->header();

// Navigation tabs
echo html_writer::start_tag('ul', ['class' => 'nav nav-pills ari-nav mt-1 mb-3']);

$tabs = [
    ['url' => 'index.php', 'label' => 'Adaptation Rule Dashboard', 'active' => false],
    ['url' => 'learner-model.php', 'label' => 'Learner Model', 'active' => true],
    ['url' => 'content-model.php', 'label' => 'Content Model', 'active' => false],
];

foreach ($tabs as $tab) {
    $class = $tab['active'] ? 'nav-link active' : 'nav-link';
    echo html_writer::start_tag('li', ['class' => 'nav-item']);
    echo html_writer::link(
        new moodle_url('/local/ari/' . $tab['url']),
        $tab['label'],
        ['class' => $class, 'aria-current' => $tab['active'] ? 'page' : null]
    );
    echo html_writer::end_tag('li');
}

echo html_writer::end_tag('ul');

// Add CSS
echo html_writer::tag('style', "
    .learner-model-container {
        margin-top: 20px;
    }
    .learner-model-table th,
    .learner-model-table td {
        border: 1px solid #dddddd;
        padding: 8px;
    }
    .learner-model-table {
        width: 100%;
        border-collapse: collapse;
    }
    .array-in-table {
        max-height: 4em;
        overflow: auto;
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
    #mainContent {
        margin-top: 20px;
    }
    .lm-card {
        margin-bottom: 20px;
    }
    .lm-card summary {
        font-weight: bold;
        cursor: pointer;
        margin-bottom: 10px;
    }
    .lm-card-table td {
        vertical-align: top;
        font-size: 0.9em;
    }
");

// The learner model card: what chats and agents can receive, key by key.
$manifest = \local_ari\learner_model\registry::manifest();
echo html_writer::start_tag('details', ['class' => 'lm-card']);
echo html_writer::tag('summary', get_string('lmcard_summary', 'local_ari', s($manifest['version'])));
foreach (['purpose' => 'lmcard_purpose', 'intended_use' => 'lmcard_intendeduse',
        'limitations' => 'lmcard_limitations'] as $field => $label) {
    echo html_writer::tag('p', html_writer::tag('strong', get_string($label, 'local_ari') . ': ') . s($manifest[$field]));
}
$table = new html_table();
$table->attributes['class'] = 'generaltable learner-model-table lm-card-table';
$table->head = array_map(fn($k) => get_string($k, 'local_ari'), ['lmcard_key', 'lmcard_type', 'lmcard_description',
    'lmcard_calculation', 'lmcard_range', 'lmcard_caveats', 'lmcard_source']);
foreach ($manifest['keys'] as $k) {
    $table->data[] = [
        html_writer::tag('code', s($k['key'])),
        s($k['type'] . ' · ' . $k['unit']),
        s($k['description_en']) . html_writer::empty_tag('br') . html_writer::tag('em', s($k['description_de'])),
        s($k['calculation']),
        s($k['range']),
        s($k['caveats']),
        s($k['source']),
    ];
}
echo html_writer::table($table);
if ($canpublish) {
    echo $OUTPUT->single_button(new moodle_url($PAGE->url, ['publishcard' => 1]),
        get_string('lmcard_publish', 'local_ari'), 'post');
}
echo html_writer::end_tag('details');

// Get courses from database
$courses = $DB->get_records_sql("
    SELECT DISTINCT id, fullname
    FROM {course}
    WHERE id > 1
    ORDER BY fullname ASC
");

// Time periods: upcoming semester first, then current, then older ones.
$periods = local_ari_semester_options();

// Build the interface
echo html_writer::start_div('learner-model-container');

// Course selection
echo html_writer::start_div('filter-section');
echo html_writer::tag('label', get_string('selectcourse', 'local_ari'), ['for' => 'courseSelect']);
echo html_writer::start_tag('select', ['id' => 'courseSelect', 'class' => 'form-select']);
echo html_writer::tag('option', get_string('choosedots'), ['value' => '']);
foreach ($courses as $course) {
    echo html_writer::tag('option', 
        format_string($course->fullname) . ' (ID: ' . $course->id . ')', 
        ['value' => $course->id]
    );
}
echo html_writer::end_tag('select');
echo html_writer::tag('button', 
    get_string('fetchusers', 'local_ari'), 
    ['id' => 'fetchUsers', 'class' => 'btn btn-primary']
);
echo html_writer::end_div();

// Period filter
echo html_writer::start_div('filter-section');
echo html_writer::tag('label', get_string('filterbyperiod', 'local_ari'), ['for' => 'periodSelect']);
echo html_writer::start_tag('select', ['id' => 'periodSelect', 'class' => 'form-select']);
echo html_writer::tag('option', get_string('nofilter', 'local_ari'), ['value' => 'none']);
foreach ($periods as $code => $role) {
    $label = $role ? $code . ' (' . get_string('semester' . $role, 'local_ari') . ')' : $code;
    echo html_writer::tag('option', $label, ['value' => $code]);
}
echo html_writer::end_tag('select');
echo html_writer::end_div();

// User selection
echo html_writer::start_div('filter-section');
echo html_writer::tag('label', get_string('selectuser', 'local_ari'), ['for' => 'userSelect']);
echo html_writer::tag('select', '', ['id' => 'userSelect', 'class' => 'form-select']);
echo html_writer::tag('button', 
    get_string('fetchuserdata', 'local_ari'), 
    ['id' => 'fetchUserData', 'class' => 'btn btn-success']
);
echo html_writer::end_div();

// Main content area
echo html_writer::div('', '', ['id' => 'mainContent']);

echo html_writer::end_div();

// Load jQuery and initialize handlers
$PAGE->requires->js_amd_inline("
require(['jquery'], function($) {
    $(document).ready(function() {
        $('#fetchUsers').on('click', function() {
            const courseId = $('#courseSelect').val();
            
            if (!courseId) {
                alert('Please select a course first');
                return;
            }
            
            $('#fetchUsers').prop('disabled', true).text('Loading...');
            
            $.ajax({
                url: 'get_users.php',
                method: 'GET',
                data: { cID: courseId },
                dataType: 'json',
                success: function(response) {
                    const userSelect = $('#userSelect');
                    userSelect.empty();
                    
                    userSelect.append($('<option>', {
                        value: '',
                        text: 'Choose a user...'
                    }));
                    
                    const users = Object.values(response);
                    users.forEach(function(user) {
                        const username = user.username || 'Unknown';
                        userSelect.append($('<option>', {
                            value: user.userid,
                            text: user.userid + ': ' + username
                        }));
                    });
                    
                    $('#fetchUsers').prop('disabled', false).text('Fetch Users');
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching users:', error);
                    alert('Failed to fetch users. Please try again.');
                    $('#fetchUsers').prop('disabled', false).text('Fetch Users');
                }
            });
        });
        
        $('#fetchUserData').on('click', function() {
            const courseId = $('#courseSelect').val();
            const userId = $('#userSelect').val();
            const timePeriod = $('#periodSelect').val();
            
            if (!courseId || !userId) {
                alert('Please select both a course and a user');
                return;
            }
            
            $('#fetchUserData').prop('disabled', true).text('Loading...');
            $('#mainContent').html('<div class=\"alert alert-info\">Loading user data...</div>');
            
            $.ajax({
                url: 'get_user_data.php',
                method: 'GET',
                data: {
                    uID: userId,
                    cID: courseId,
                    tperiod: timePeriod
                },
                success: function(response) {
                    $('#mainContent').html(response);
                    $('#fetchUserData').prop('disabled', false).text('Fetch User Data');
                },
                error: function(xhr, status, error) {
                    console.error('Error fetching user data:', error);
                    $('#mainContent').html('<div class=\"alert alert-danger\">Failed to load user data. Please try again.</div>');
                    $('#fetchUserData').prop('disabled', false).text('Fetch User Data');
                }
            });
        });
    });
});
");


echo $OUTPUT->footer();