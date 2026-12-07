<?php
/**
 * Send a test message to the configured chat.
 */

require_once __DIR__ . '/../_store.php';

drill_require_admin();

$settings = drill_telegram_settings();
if (empty($settings['telegram_token'])) {
    drill_json(array('ok' => false, 'error' => "Telegram n'est pas configuré."), 400);
}

$result = drill_telegram_send('Message de test — les notifications Telegram fonctionnent.');

drill_json(array('ok' => $result[0], 'message' => $result[1]));
