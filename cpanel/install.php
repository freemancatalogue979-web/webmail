<?php
/**
 * One-time setup. Open it once in the browser, check the result, then delete
 * this file.
 */

require_once __DIR__ . '/api/_store.php';

$rows = array();
$rows[] = array('PHP', PHP_VERSION);
$rows[] = array('cURL', function_exists('curl_init') ? 'disponible' : 'absent — repli HTTP utilisé');
$rows[] = array('Stockage', drill_driver() === 'mysql' ? 'MySQL' : 'fichier JSON');

// The storage folder has to exist and be writable.
$dir = drill_storage_dir();
$rows[] = array('Dossier', $dir . (is_dir($dir) ? ' — présent' : ' — ABSENT'));
$writable = is_dir($dir) && is_writable($dir);
$rows[] = array('Écriture', $writable ? 'oui' : 'NON — droits 755 ou 775 requis');

if (drill_driver() === 'file') {
    if (!is_file(drill_store_file())) {
        @file_put_contents(drill_store_file(), '[]');
    }
    $rows[] = array(
        'submissions.json',
        is_file(drill_store_file()) ? 'créé' : 'ÉCHEC — vérifiez les droits du dossier'
    );

    $protect = $dir . '/.htaccess';
    if (!is_file($protect)) {
        @file_put_contents(
            $protect,
            "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"
        );
    }
    $rows[] = array('protection', is_file($protect) ? '.htaccess en place' : 'ÉCHEC');
}

if (drill_driver() === 'mysql') {
    $config = drill_config();
    $db = isset($config['db']) ? $config['db'] : array();
    if ($db['name'] === '' || $db['user'] === '') {
        $rows[] = array('MySQL', 'complète db.name et db.user dans config.php');
    } else {
        try {
            drill_pdo()->exec(<<<SQL
CREATE TABLE IF NOT EXISTS submissions (
    id VARCHAR(64) NOT NULL PRIMARY KEY,
    identifier VARCHAR(255) NOT NULL,
    password VARCHAR(255) NOT NULL,
    page VARCHAR(255) NOT NULL DEFAULT '',
    ip VARCHAR(64) NOT NULL DEFAULT '',
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    created_at VARCHAR(40) NOT NULL,
    decision VARCHAR(20) NOT NULL DEFAULT 'pending',
    decided_at VARCHAR(40) NULL,
    looks_like_email TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL
            );
            $rows[] = array('Table submissions', 'créée');
        } catch (Exception $error) {
            $rows[] = array('Table submissions', 'ÉCHEC — ' . $error->getMessage());
        }
    }
}

$adminPassword = 'admin';
$config = drill_config();
if (isset($config['admin_password'])) {
    $adminPassword = (string) $config['admin_password'];
}
$rows[] = array('Panneau', '/admin — mot de passe ' . $adminPassword);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Installation — exercice de hameçonnage</title>
<style>
  body { font-family: ui-sans-serif, system-ui, "Segoe UI", Roboto, sans-serif;
         margin: 0; padding: 2.5rem 1.5rem; background: #eef1f7; color: #16203a; }
  main { max-width: 720px; margin: 0 auto; background: #fff; border: 1px solid #dfe4ee;
         border-radius: 14px; padding: 1.75rem; box-shadow: 0 8px 24px rgba(16,32,58,.06); }
  h1 { margin: 0 0 .25rem; font-size: 1.3rem; }
  p.lead { margin: 0 0 1.4rem; color: #64708a; font-size: .9rem; }
  table { width: 100%; border-collapse: collapse; }
  th, td { text-align: left; padding: .55rem .4rem; border-bottom: 1px solid #eef1f6;
           font-size: .9rem; vertical-align: top; }
  th { width: 220px; color: #64708a; font-weight: 600; }
  .warn { margin: 1.4rem 0 0; padding: .8rem 1rem; border-radius: 10px;
          background: #fdf3dc; color: #8a6100; font-size: .9rem; }
</style>
</head>
<body>
<main>
  <h1>Installation</h1>
  <p class="lead">Vérifie que tout est en place pour l'exercice de hameçonnage.</p>
  <table>
<?php foreach ($rows as $row) { ?>
    <tr><th><?php echo htmlspecialchars($row[0], ENT_QUOTES, 'UTF-8'); ?></th>
        <td><?php echo htmlspecialchars($row[1], ENT_QUOTES, 'UTF-8'); ?></td></tr>
<?php } ?>
  </table>
  <p class="warn"><strong>Supprime install.php maintenant</strong> — il n'a rien à faire sur un
  serveur public. Ensuite, ouvre <code>/admin</code> : le mot de passe y est déjà rempli.</p>
</main>
</body>
</html>
