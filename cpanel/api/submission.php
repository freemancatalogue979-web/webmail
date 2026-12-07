<?php
/**
 * Status of one submission -- this is what the waiting visitor polls.
 * It returns the decision only, never the captured text.
 */

require_once __DIR__ . '/_store.php';

$id = isset($_GET['id']) ? (string) $_GET['id'] : '';
$item = drill_find($id);

if ($item === null) {
    drill_json(array('ok' => false, 'status' => 'unknown'), 404);
}

drill_json(array(
    'ok' => true,
    'status' => isset($item['decision']) ? $item['decision'] : 'pending',
));
