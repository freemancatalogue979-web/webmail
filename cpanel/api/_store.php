<?php
/**
 * Storage of the captured submissions: a JSON file (no database needed) or
 * MySQL.
 */

require_once __DIR__ . '/_bootstrap.php';

function drill_driver() {
    $config = drill_config();
    $driver = isset($config['driver']) ? $config['driver'] : 'file';
    return $driver === 'mysql' ? 'mysql' : 'file';
}

function drill_storage_dir() {
    $config = drill_config();
    $dir = isset($config['storage_dir']) ? $config['storage_dir'] : dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return rtrim($dir, '/');
}

function drill_store_file() {
    return drill_storage_dir() . '/submissions.json';
}

function drill_settings_file() {
    return drill_storage_dir() . '/settings.json';
}

function drill_all() {
    if (drill_driver() === 'mysql') {
        return drill_mysql_all();
    }

    $file = drill_store_file();
    if (!is_file($file)) {
        return array();
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return array();
    }
    $items = json_decode($raw, true);
    return is_array($items) ? $items : array();
}

function drill_write_all($items) {
    $file = drill_store_file();
    $tmp = $file . '.tmp';
    $written = @file_put_contents(
        $tmp,
        json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
    if ($written === false) {
        drill_json(array('ok' => false, 'error' => 'storage_not_writable'), 500);
    }
    @rename($tmp, $file);
}

function drill_add($item) {
    if (drill_driver() === 'mysql') {
        drill_mysql_add($item);
        return $item;
    }

    $items = drill_all();
    array_unshift($items, $item);
    drill_write_all($items);
    return $item;
}

function drill_find($id) {
    if (drill_driver() === 'mysql') {
        return drill_mysql_find($id);
    }

    foreach (drill_all() as $item) {
        if (isset($item['id']) && $item['id'] === $id) {
            return $item;
        }
    }
    return null;
}

function drill_decide($id, $decision) {
    if (drill_driver() === 'mysql') {
        return drill_mysql_decide($id, $decision);
    }

    $items = drill_all();
    foreach ($items as $index => $item) {
        if (isset($item['id']) && $item['id'] === $id) {
            $items[$index]['decision'] = $decision;
            $items[$index]['decided_at'] = gmdate('c');
            drill_write_all($items);
            return $items[$index];
        }
    }
    return null;
}

/* --- MySQL ------------------------------------------------------------- */

function drill_pdo() {
    static $pdo = null;
    if ($pdo === null) {
        $config = drill_config();
        $db = isset($config['db']) ? $config['db'] : array();
        $dsn = 'mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $db['user'], $db['password'], array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
    }
    return $pdo;
}

function drill_mysql_all() {
    try {
        $rows = drill_pdo()
            ->query('SELECT * FROM submissions ORDER BY created_at DESC, id DESC')
            ->fetchAll();
        return is_array($rows) ? $rows : array();
    } catch (Exception $e) {
        return array();
    }
}

function drill_mysql_add($item) {
    $statement = drill_pdo()->prepare(
        'INSERT INTO submissions
         (id, identifier, password, page, ip, user_agent, created_at, decision, decided_at, looks_like_email)
         VALUES
         (:id, :identifier, :password, :page, :ip, :user_agent, :created_at, :decision, :decided_at, :looks_like_email)'
    );
    $statement->execute(array(
        ':id' => $item['id'],
        ':identifier' => $item['identifier'],
        ':password' => $item['password'],
        ':page' => $item['page'],
        ':ip' => $item['ip'],
        ':user_agent' => $item['user_agent'],
        ':created_at' => $item['created_at'],
        ':decision' => $item['decision'],
        ':decided_at' => $item['decided_at'],
        ':looks_like_email' => $item['looks_like_email'] ? 1 : 0,
    ));
}

function drill_mysql_find($id) {
    $statement = drill_pdo()->prepare('SELECT * FROM submissions WHERE id = :id LIMIT 1');
    $statement->execute(array(':id' => $id));
    $row = $statement->fetch();
    return $row ? $row : null;
}

function drill_mysql_decide($id, $decision) {
    $statement = drill_pdo()->prepare(
        'UPDATE submissions SET decision = :decision, decided_at = :decided_at WHERE id = :id'
    );
    $statement->execute(array(
        ':decision' => $decision,
        ':decided_at' => gmdate('c'),
        ':id' => $id,
    ));
    return drill_mysql_find($id);
}
