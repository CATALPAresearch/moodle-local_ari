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
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('pluginname', 'local_ari') . ': ' . get_string('learnermodelinspector', 'local_ari'));
$PAGE->set_heading('Adaptation Rule Interface');

echo $OUTPUT->header();

// Navigation tabs
echo html_writer::start_tag('ul', ['class' => 'nav nav-pills mt-1 mb-3']);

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
");

// Get courses from database
$courses = $DB->get_records_sql("
    SELECT DISTINCT id, fullname
    FROM {course}
    WHERE id > 1
    ORDER BY fullname ASC
");

// Time periods
$periods = [
    'SS18', 'WS18', 'SS19', 'WS19', 'SS20', 'WS20',
    'SS21', 'WS21', 'SS22', 'WS22', 'SS23', 'WS23'
];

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
foreach ($periods as $key => $period) {
    echo html_writer::tag('option', $period, ['value' => $key]);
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