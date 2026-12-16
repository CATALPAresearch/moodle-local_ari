<?php

    /**
     * 
     * @author Marc Burchart
     * @email marc.burchart@fernuni-hagen.de
     * @version 1.0
     * @description Load the JS files.
     * 
    */

    defined('MOODLE_INTERNAL') || exit(0);

    function local_ari_extend_navigation() {
        global $PAGE, $CFG, $USER, $COURSE;
        $PAGE->requires->js_call_amd("local_ari/app-lazy", "initAdaptations", array($CFG->wwwroot, $USER->id, $COURSE->id));
        //$PAGE->requires->js_call_amd('local_ari/app-lazy', 'initPromptPanel');
    }

    /**
     * Whether the current user may author adaptation rules and view their
     * execution stats for the given course: either a course-level teacher/manager
     * via local/ari:managerules, or a site-wide analytics manager.
     *
     * @param int $courseid
     * @return bool
     */
    function local_ari_can_manage_rules($courseid) {
        $coursecontext = \context_course::instance($courseid);
        if (has_capability('local/ari:managerules', $coursecontext)) {
            return true;
        }
        return has_capability('moodle/analytics:managemodels', \context_system::instance());
    }

    /**
     * Seed the rule-engine lookup tables (operators, actors, timings, contexts,
     * action types/categories/augmentations) with the values the AdaptationBoard
     * UI actually offers in its dropdowns. Without this, a fresh install has
     * empty lookup tables and setrule.php's name-based lookups all resolve to 0.
     *
     * Kept in sync with the enums in vue/src/tsc/rules.ts (EOperators, ERuleActor,
     * ETiming, ESourceContext, ETargetContext, EActionType, EActionCategory,
     * EActionAugmentation) — if a dropdown option is added there, add it here too.
     *
     * Safe to call repeatedly: each table is only seeded while still empty.
     */
    function local_ari_seed_lookup_tables() {
        global $DB;

        $tables = [
            'ari_rule_operator' => [
                '==', '%', '<', '<=', '>', '>=',
                'sum()<', 'sumR()<', 'sum()>', 'sumR()>',
                'contains', 'similar', 'has',
                'days distance <', 'days distance >',
            ],
            'ari_rule_actor' => [
                'alert', 'prompt', 'confirm', 'style', 'modal', 'htmlPrompt', 'storedPrompt',
                'dashboard_course', 'dashboard_course_unit', 'dashboard_activity',
            ],
            'ari_rule_timing' => [
                'unspecified', 'now', 'when_visible', 'when_idle',
            ],
            'ari_rule_source_context' => [
                'mod_page', 'mod_longpage', 'mod_safran', 'mod_assign', 'mod_usenet',
                'mod_hypervideo', 'mod_quiz', 'mod_questionnaire', 'user', 'course_enrollment',
            ],
            'ari_rule_target_context' => [
                'login_page', 'home_page', 'profile_page', 'course_participants', 'course_overview_page',
                'mod_page', 'mod_longpage', 'mod_safran', 'mod_assign', 'mod_usenet', 'mod_hypervideo', 'mod_quiz',
                'local_ari',
                'mod_quiz_attempt', 'mod_quiz_summary', 'mod_quiz_review', 'mod_safran_review',
                'action context unknown',
            ],
            'ari_rule_action_type' => [
                'scope_course', 'scope_course_unit', 'scope_activity_type', 'scope_activity', 'next_step',
            ],
            'ari_rule_action_category' => [
                'unspecified', 'time_management', 'progress', 'success', 'social', 'competency',
            ],
            // Deliberately not seeding ari_rule_action_augment here: unlike the
            // other lookup tables, its columns are (action_id, augmentation_id) —
            // it's a join table, not a name lookup, and the table it should join
            // against (something like ari_rule_augmentations, holding the
            // EActionAugmentation names) doesn't exist anywhere in install.xml.
            // The Augmentations UI field is already hidden in AdaptationBoard.vue
            // and setrule.php never reads/writes it, so this is a separate,
            // currently-dormant feature gap rather than something to paper over.
        ];

        foreach ($tables as $table => $names) {
            if ($DB->count_records($table) > 0) {
                continue;
            }
            $records = array_map(function ($name) {
                return (object)['name' => $name];
            }, $names);
            $DB->insert_records($table, $records);
        }
    }

    /**
     * Given a candidate set of {ari_content_model} rows, find other content-model
     * rows across the same course(s) that share a keyword with a candidate —
     * i.e. "content similar to this one, ranked by shared-keyword frequency".
     *
     * This is the one piece of "find related content" that content-model.php and
     * classes/external/getcontentrecommendations.php both need; each caller
     * supplies its own candidate selection (a plain course/instance filter for
     * content-model.php, an assignment-completion-aware join for
     * getcontentrecommendations.php) as a subquery, and this function does the
     * shared keyword-similarity expansion on top of it.
     *
     * @param string $candidatesql A SELECT statement returning at least
     *   course_id, keyword, id, document_frequency, instance_url_id from
     *   {ari_content_model} (aliased or joined as needed by the caller).
     * @param array $params Named parameters used by $candidatesql.
     * @param int $limit Maximum number of similar rows to return.
     * @return array Rows with id, search_term, instance_id, instance_url_id,
     *   component, freq1 (the candidate's frequency), freq2 (the match's frequency).
     */
    function local_ari_find_similar_content($candidatesql, array $params, $limit = 5) {
        global $DB;

        $sql = "
            SELECT DISTINCT
                a2.id,
                aa1.keyword AS search_term,
                a2.instance_id,
                a2.instance_url_id,
                a2.component,
                aa1.document_frequency AS freq1,
                a2.document_frequency AS freq2
            FROM ($candidatesql) aa1
            JOIN {ari_content_model} a2 ON a2.keyword = aa1.keyword
            WHERE
                aa1.id <> a2.id AND
                a2.course_id = aa1.course_id AND
                aa1.instance_url_id <> a2.instance_url_id
            ORDER BY aa1.document_frequency DESC, a2.document_frequency DESC
        ";

        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * The fixed, well-known location an admin drops the content-model CSV at
     * (produced offline by scripts/keyword_extraction.py — that step is never
     * triggered from Moodle itself, see local_ari_import_content_model_csv()).
     *
     * Deliberately under $CFG->dataroot, not the plugin's own code directory:
     * this is runtime data an admin places on the server, not tracked source.
     *
     * @return string
     */
    function local_ari_content_model_csv_path() {
        global $CFG;
        return $CFG->dataroot . '/local_ari/content-model.csv';
    }

    /**
     * Import a content-model CSV (course_id,component,instance_url_id,
     * instance_id,instance_section_num,keyword,document_frequency — matching
     * scripts/keyword_extraction.py's output) into {ari_content_model}.
     *
     * Deliberately does not invoke Python or any external process: the CSV must
     * already exist (produced offline, e.g. by a developer or a system cron
     * outside Moodle's request cycle) — this only ever reads a file already on
     * disk and writes to the database, so it's safe to call from a web request
     * or a Moodle task.
     *
     * @param string $path
     * @param bool $truncate Delete all existing rows first.
     * @return array ['imported' => int, 'skipped' => int]
     */
    function local_ari_import_content_model_csv($path, $truncate = false) {
        global $DB;

        if (!is_readable($path)) {
            throw new \moodle_exception('Cannot read content model CSV: ' . $path);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \moodle_exception('Could not open content model CSV: ' . $path);
        }

        $expectedcolumns = [
            'course_id', 'component', 'instance_url_id', 'instance_id',
            'instance_section_num', 'keyword', 'document_frequency',
        ];
        $header = array_map('trim', fgetcsv($handle));
        if ($header !== $expectedcolumns) {
            fclose($handle);
            throw new \moodle_exception('Unexpected content model CSV header in: ' . $path);
        }

        if ($truncate) {
            $DB->delete_records('ari_content_model');
        }

        $imported = 0;
        $skipped = 0;
        $batch = [];
        $batchsize = 500;

        $flush = function () use (&$batch, $DB, &$imported) {
            if (empty($batch)) {
                return;
            }
            $DB->insert_records('ari_content_model', $batch);
            $imported += count($batch);
            $batch = [];
        };

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($expectedcolumns)) {
                $skipped++;
                continue;
            }
            $row = array_map('trim', $row);
            [$courseid, $component, $instanceurlid, $instanceid, $instancesectionnum, $keyword, $documentfrequency] = $row;

            if ($keyword === '' || !is_numeric($courseid) || !is_numeric($instanceurlid) || !is_numeric($instanceid)) {
                $skipped++;
                continue;
            }

            $batch[] = (object)[
                'course_id' => (int)$courseid,
                'component' => $component,
                'instance_url_id' => (int)$instanceurlid,
                'instance_id' => (int)$instanceid,
                'instance_section_num' => (int)$instancesectionnum,
                'keyword' => $keyword,
                'document_frequency' => (int)round((float)$documentfrequency),
            ];

            if (count($batch) >= $batchsize) {
                $flush();
            }
        }
        $flush();

        fclose($handle);

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * Start/end of a semester given as code (SS22, WS23, ...).
     * SS runs 1 April to 1 October, WS 1 October to 1 April of the next year.
     *
     * @param string $code
     * @return array|null ['from' => DateTimeImmutable, 'to' => DateTimeImmutable (exclusive)] or null if invalid
     */
    function local_ari_semester_bounds($code) {
        if (!preg_match('/^(SS|WS)(\d{2})$/', $code, $m)) {
            return null;
        }
        $tz = new \DateTimeZone('Europe/Berlin');
        $year = 2000 + (int)$m[2];
        if ($m[1] === 'SS') {
            return [
                'from' => new \DateTimeImmutable("{$year}-04-01", $tz),
                'to'   => new \DateTimeImmutable("{$year}-10-01", $tz),
            ];
        }
        return [
            'from' => new \DateTimeImmutable("{$year}-10-01", $tz),
            'to'   => new \DateTimeImmutable(($year + 1) . "-04-01", $tz),
        ];
    }

    /**
     * Semester codes for selection lists, newest first: the upcoming semester,
     * then the current one, then all earlier ones back to $firstyear.
     *
     * @param int $firstyear First year to include (its summer semester is the last entry)
     * @param \DateTimeImmutable|null $now
     * @return array code => role ('upcoming', 'current' or '')
     */
    function local_ari_semester_options($firstyear = 2018, $now = null) {
        $now = $now ?? new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'));
        $year = (int)$now->format('Y');
        $month = (int)$now->format('n');
        // Current semester as [type, year].
        if ($month >= 10) {
            $current = ['WS', $year];
        } else if ($month >= 4) {
            $current = ['SS', $year];
        } else {
            $current = ['WS', $year - 1];
        }
        // Step one semester ahead to the upcoming one.
        $sem = $current[0] === 'SS' ? ['WS', $current[1]] : ['SS', $current[1] + 1];

        $options = [];
        $first = true;
        while ($sem[1] >= $firstyear) {
            $code = $sem[0] . substr((string)$sem[1], -2);
            if ($first) {
                $options[$code] = 'upcoming';
                $first = false;
            } else if ($sem === $current) {
                $options[$code] = 'current';
            } else {
                $options[$code] = '';
            }
            // Step one semester back.
            $sem = $sem[0] === 'WS' ? ['SS', $sem[1]] : ['WS', $sem[1] - 1];
        }
        return $options;
    }


?>