<?php
/**
 * LearnerModelOutput - Handles output formatting for learner model data 
 *
 * @package    moodle-local_ari
 * @copyright  2025 CATALPA, Niels Seidel, niels.seidel@fernuni-hagen.de
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

class LearnerModelOutput {
    private $activity_array = [];
    private $elapsedTime = 0;

    function __construct($activity_array, $elapsedTime) {
        $this->activity_array = $activity_array;
        $this->elapsedTime = $elapsedTime;
        
        $format = $this->get_output_format();
        
        switch($format) {
            case 'html':
                $this->generate_html_output();
                break;
            case 'json':
            default:
                $this->generate_json_output();
                break;
        }
    }

    private function get_output_format() {
        $allowed = ['json', 'html'];
        $format = optional_param('format', 'json', PARAM_ALPHA);
        return in_array($format, $allowed) ? $format : 'json';
    }

    private function generate_json_output() {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->activity_array, JSON_PRETTY_PRINT);
    }

    private function generate_html_output() {
        echo '<style>
            .activity-table { width: 100%; border-collapse: collapse; margin: 10px 0; }
            .activity-table th, .activity-table td { border: 1px solid #ddd; padding: 8px; }
            .activity-table th { background-color: #f2f2f2; }
            .arrayInTableStyle { max-height: 4em; overflow: auto; }
        </style>';
        
        echo '<div>Elapsed Time: ' . number_format($this->elapsedTime, 4) . ' seconds</div>';
        
        foreach ($this->activity_array as $section => $data) {
            echo '<h3>' . htmlspecialchars($section) . '</h3>';
            echo '<table class="activity-table"><thead><tr>';
            
            // Headers
            foreach ($data as $key => $value) {
                echo '<th>' . htmlspecialchars($key) . '</th>';
            }
            echo '</tr></thead><tbody><tr>';
            
            // Data
            foreach ($data as $value) {
                echo '<td>';
                if (is_array($value)) {
                    echo '<div class="arrayInTableStyle">';
                    foreach ($value as $item) {
                        echo '<div>' . htmlspecialchars($item) . '</div>';
                    }
                    echo '</div>';
                } elseif (is_object($value)) {
                    echo htmlspecialchars(method_exists($value, '__toString') ? (string)$value : get_class($value));
                } else {
                    echo htmlspecialchars($value);
                }
                echo '</td>';
            }
            echo '</tr></tbody></table>';
        }
    }
}