<?php
/**
 * The administrator's panel. It is the same admin.html the FastAPI backend
 * serves; the script addresses stay relative so the panel works in a
 * sub-folder as well.
 */

$path = __DIR__ . '/admin.html';
if (!is_file($path)) {
    $path = dirname(__DIR__) . '/html/admin.html';
}
if (!is_file($path)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'admin.html introuvable';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo file_get_contents($path);
