<?php
/***
 * ARI Adaptation Rule Dashboard
 */

require_once(dirname(__FILE__) . '/../../config.php');

$context = context_system::instance();
global $USER, $PAGE, $DB, $CFG;
$PAGE->set_context($context);
$PAGE->set_url($CFG->wwwroot . '/local/ari/index.php');
require_login();
$PAGE->set_pagelayout('standard');
$PAGE->set_title("Adaptation Rule Dashboard");
$PAGE->set_heading("Adaptation Rule Interface");
echo $OUTPUT->header();

global $DB, $USER;
$message = '';

$PAGE->requires->js_call_amd('local_ari/app-lazy', 'initAdaptationDashboard');


echo '
<ul class="nav nav-pills mt-1 mb-3">
  <li class="nav-item">
    <a class="nav-link active" aria-current="page" href="index.php">Adaptation Rule Dashboard</a>
  </li>
  <li class="nav-item">
    <a class="nav-link" href="learner-model.php">Learner Model</a>
  </li>
  <li class="nav-item">
    <a class="nav-link" href="content-model.php">Content Model</a>
  </li>
  <li hidden class="nav-item">
    <a class="nav-link disabled" href="" tabindex="-1" aria-disabled="true">Disabled</a>
  </li>
</ul>
';

echo "<br>";
echo <<<'EOT'
<div id="adaptationDashboardApp"></div>
EOT;

function install(){
    /*
     INSERT INTO `mthreeeleven_ari_rule_moodle_context` (`id`, `title`) VALUES
(1,	'login_page'),
(2,	'home_page'),
(3,	'profile_page'),
(4,	'course_participants'),
(5,	'course_overview'),
(6,	'mod_page'),
(7,	'mod_longpage'),
(8,	'mod_safran'),
(9,	'mod_assignment'),
(10,	'mod_usenet'),
(11,	'mod_quiz'),
(12,	'mod_quiz_attempt'),
(13,	'mod_quiz_summary'),
(14,	'mod_quiz_review'),
(15,	'mod_safran_review'),
(16,	'unknown'),
(17,	'mod_hypervideo');
     */
}

echo $OUTPUT->footer();
