<?php
/**
 * Every submission the administrator has to look at.
 */

require_once __DIR__ . '/../_store.php';

drill_require_admin();
drill_json(array('ok' => true, 'submissions' => drill_all()));
