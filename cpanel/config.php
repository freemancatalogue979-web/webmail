<?php
/**
 * Settings of the drill. Edit this file, then open install.php once.
 */

return array(
    // Password of the admin panel (/admin).
    'admin_password' => 'admin',

    // 'file'  -> the submissions live in storage/submissions.json (no database)
    // 'mysql' -> the submissions live in MySQL (create the database in cPanel)
    'driver' => 'file',

    // MySQL settings, only used when driver = 'mysql'.
    'db' => array(
        'host' => 'localhost',
        'name' => '',
        'user' => '',
        'password' => '',
    ),

    // Where the file driver writes. Must be writable by PHP.
    'storage_dir' => __DIR__ . '/storage',

    // Telegram notifications -- leave empty to switch them off.
    // The panel can also set them; they are then kept in storage/settings.json.
    'telegram_token' => '',
    'telegram_chat_id' => '',
);
