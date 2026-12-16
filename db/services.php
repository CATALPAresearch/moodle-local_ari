<?php

    /**
     * 
     * @author Marc Burchart
     * @email marc.burchart@fernuni-hagen.de
     * @version 1.0
     * @description All used AJAX services listed up here.
     * 
    */

    $functions = array(
        // Learner model: the menu of keys, and the values of selected keys (ws/learner_model.php).
        'local_ari_get_learner_model_manifest' => array(
            'classname'   => 'local_ari_ws_learner_model',
            'methodname'  => 'get_manifest',
            'classpath'   => 'local/ari/ws/learner_model.php',
            'description' => 'Keys of the learner model with type, unit and description.',
            'type'        => 'read',
            'ajax'        => true,
            'loginrequired' => true
        ),
        'local_ari_get_learner_model_values' => array(
            'classname'   => 'local_ari_ws_learner_model',
            'methodname'  => 'get_values',
            'classpath'   => 'local/ari/ws/learner_model.php',
            'description' => 'Values of selected learner model keys for a user in a course.',
            'type'        => 'read',
            'ajax'        => true,
            'loginrequired' => true,
            'capabilities' => 'local/ari:readlearnermodel'
        ),

        'local_ari_sendSystemMessage' => array(
            'classname'   => 'local_ari_external',
            'methodname'  => 'sendSystemMessage',
            'classpath'   => 'local/ari/db/external.php',
            'description' => 'Send a system message.',
            'type'        => 'write',
            'ajax'        => true,
            'loginrequired' => true
        ),
        'local_ari_sendChatMessage' => array(
            'classname'   => 'local_ari_external',
            'methodname'  => 'sendChatMessage',
            'classpath'   => 'local/ari/db/external.php',
            'description' => 'Send a chat message.',
            'type'        => 'write',
            'ajax'        => true,
            'loginrequired' => true
        ),

        'local_ari_get_courses' => array(
            'classname'    => 'local_ari\external\getcourses',
            'classpath'   => 'local/ari/classes/external/getcourses.php',
            'methodname'   => 'get_courses',
            'description' => 'Get all courses',
            'type'        => 'read',
            'ajax'        => true,
            'loginrequired' => true
        ),

        'local_ari_get_rules' => array(
            'classname'    => 'local_ari\external\getrules',
            'classpath'   => 'local/ari/classes/external/getrules.php',
            'methodname'   => 'get_rules',
            'description' => 'Get all rules',
            'type'        => 'read',
            'ajax'        => true,
            'loginrequired' => true
        ),

        'local_ari_set_rules' => array(
            'classname'    => 'local_ari\external\setrule',
            'classpath'   => 'local/ari/classes/external/setrule.php',
            'methodname'   => 'set_rule',
            'description' => 'Set rule',
            'type'        => 'write',
            'ajax'        => true,
            'loginrequired' => true
        ),


        'local_ari_get_rule_execution' => array(
            'classname'    => 'local_ari\external\rule',
            'methodname'   => 'get_rule_execution',
            'description' => 'Get rule execution',
            'type'        => 'write',
            'ajax'        => true,
            'loginrequired' => true
        ),

        'local_ari_set_rule_execution' => array(
            'classname'    => 'local_ari\external\rule',
            'classpath'   => 'local/ari/classes/external/rule.php',
            'methodname'   => 'set_rule_execution',
            'description' => 'Store the execution of a rule',
            'type'        => 'write',
            'ajax'        => true,
            'loginrequired' => true
        ),

        'local_ari_get_content_recommendations' => array(
            'classname'    => 'local_ari\external\getcontentrecommendations',
            'classpath'   => 'local/ari/classes/external/getcontentrecommendations.php',
            'methodname'   => 'get_content_recommendations',
            'description' => 'Get recommendations for related contents',
            'type'        => 'read',
            'ajax'        => true,
            'loginrequired' => true
        ),
    );

?>