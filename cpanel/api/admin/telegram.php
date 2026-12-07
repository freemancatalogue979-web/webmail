<?php
/**
 * The Telegram settings: read them, or save a new token and chat id.
 */

require_once __DIR__ . '/../_store.php';

drill_require_admin();

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $settings = drill_telegram_settings();
    $token = (string) $settings['telegram_token'];
    $chatId = (string) $settings['telegram_chat_id'];
    drill_json(array(
        'ok' => true,
        'configured' => ($token !== '' && $chatId !== ''),
        'chat_id' => $chatId,
        'token_hint' => drill_token_hint($token),
        'bot_username' => isset($settings['telegram_bot_username']) ? (string) $settings['telegram_bot_username'] : '',
        'last_result' => isset($settings['telegram_last_result']) ? (string) $settings['telegram_last_result'] : '',
        'last_sent_at' => isset($settings['telegram_last_sent_at']) ? (string) $settings['telegram_last_sent_at'] : '',
    ));
}

$payload = drill_input();
$token = isset($payload['token']) ? trim((string) $payload['token']) : '';
$chatId = isset($payload['chat_id']) ? trim((string) $payload['chat_id']) : '';

$settings = drill_telegram_settings();

if ($token === '' && $chatId === '') {
    $settings['telegram_token'] = '';
    $settings['telegram_chat_id'] = '';
    $settings['telegram_bot_username'] = '';
    $settings['telegram_disabled'] = true;
    $settings['telegram_last_result'] = 'Notifications désactivées.';
    drill_settings_save($settings);
    drill_json(array('ok' => true, 'configured' => false));
}

if ($token === '' || $chatId === '') {
    drill_json(
        array('ok' => false, 'error' => 'Le token et le chat id sont tous les deux nécessaires.'),
        400
    );
}

$verified = drill_telegram_call('getMe', $token);
if (!$verified[0]) {
    drill_json(array('ok' => false, 'error' => $verified[1]), 400);
}

$username = '';
if (isset($verified[2]['username'])) {
    $username = (string) $verified[2]['username'];
}

$settings['telegram_token'] = $token;
$settings['telegram_chat_id'] = $chatId;
$settings['telegram_bot_username'] = $username;
unset($settings['telegram_disabled']);
drill_settings_save($settings);

$sent = drill_telegram_send(
    'Notifications activées — vous recevrez un message à chaque nouvelle saisie.'
);

drill_json(array(
    'ok' => true,
    'configured' => true,
    'bot_username' => $username,
    'sent' => $sent[0],
    'message' => $sent[1],
));
