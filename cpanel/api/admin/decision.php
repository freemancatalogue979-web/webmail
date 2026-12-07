<?php
/**
 * Accept (yes) or reject (no) one submission.
 */

require_once __DIR__ . '/../_store.php';

drill_require_admin();

$payload = drill_input();
$decision = isset($payload['decision']) ? strtolower(trim((string) $payload['decision'])) : '';

if (in_array($decision, array('yes', 'approved', 'valide', 'oui'), true)) {
    $verdict = 'approved';
} elseif (in_array($decision, array('no', 'rejected', 'refuse', 'non'), true)) {
    $verdict = 'rejected';
} else {
    drill_json(array('ok' => false, 'error' => 'invalid_decision'), 400);
}

$id = isset($_GET['id']) ? (string) $_GET['id'] : '';
if ($id === '' && isset($payload['id'])) {
    $id = (string) $payload['id'];
}

$item = drill_decide($id, $verdict);
if ($item === null) {
    drill_json(array('ok' => false, 'error' => 'not_found'), 404);
}

drill_json(array('ok' => true, 'status' => $item['decision']));
