<?php
// diagnose_zonen.php
// Temporäre Diagnose-Datei - nach dem Check wieder löschen
require_once 'auth_check.php';

$host = 'localhost';
$db   = 'scanbase';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB-Verbindung fehlgeschlagen: " . $e->getMessage());
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>ScanBase Diagnose</title>
<style>
body{font-family:-apple-system,sans-serif;max-width:900px;margin:30px auto;padding:20px;background:#f5f5f5}
h1{font-size:22px;margin:0 0 20px}
.check{background:#fff;padding:16px 20px;border-radius:10px;margin:0 0 12px;border-left:5px solid #ccc}
.ok{border-left-color:#059669}
.ok::before{content:'✓ ';color:#059669;font-weight:bold;font-size:18px}
.fail{border-left-color:#dc2626;background:#fef2f2}
.fail::before{content:'✗ ';color:#dc2626;font-weight:bold;font-size:18px}
.warn{border-left-color:#d97706;background:#fffbeb}
.warn::before{content:'⚠ ';color:#d97706;font-weight:bold;font-size:18px}
.title{font-weight:700;font-size:15px;margin:0 0 6px}
.detail{font-size:13px;color:#555;font-family:monospace;white-space:pre-wrap}
.fix{font-size:13px;color:#1e40af;margin:8px 0 0;font-weight:600}
.summary{background:#1e293b;color:#fff;padding:20px;border-radius:10px;margin:20px 0 0;font-size:15px}
</style>
</head>
<body>

<h1>ScanBase Zonen-System Diagnose</h1>

<?php
$allOk = true;

// ========== CHECK 1: Eingeloggter User ==========
$userId = $_SESSION['user_id'] ?? null;
$userRole = $_SESSION['user_role'] ?? null;
$userName = ($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? '');

if ($userId && $userRole) {
    $roleClass = in_array($userRole, ['admin', 'superadmin']) ? 'ok' : 'warn';
    $roleNote = in_array($userRole, ['admin', 'superadmin']) ? '' : '<div class="fix">Fix: Ändere in phpMyAdmin deine Rolle: UPDATE users SET role = \'admin\' WHERE id = ' . (int)$userId . ';</div>';
    echo '<div class="check ' . $roleClass . '">';
    echo '<div class="title">Session & Rolle</div>';
    echo '<div class="detail">User-ID: ' . (int)$userId . "\nName: " . htmlspecialchars($userName) . "\nRolle: <strong>" . htmlspecialchars($userRole) . "</strong></div>";
    echo $roleNote;
    echo '</div>';
    if (!in_array($userRole, ['admin', 'superadmin'])) $allOk = false;
} else {
    echo '<div class="check fail"><div class="title">Session fehlt</div><div class="detail">Bitte neu einloggen.</div></div>';
    $allOk = false;
}

// ========== CHECK 2: Tabelle zones ==========
try {
    $c = (int)$pdo->query("SELECT COUNT(*) FROM zones")->fetchColumn();
    echo '<div class="check ok">';
    echo '<div class="title">Tabelle `zones` existiert</div>';
    echo '<div class="detail">' . $c . ' Zonen vorhanden</div>';
    echo '</div>';

    if ($c === 0) {
        echo '<div class="check warn"><div class="title">Keine Zonen eingetragen</div>';
        echo '<div class="fix">Migration 01_migration_zones.sql ausführen</div></div>';
        $allOk = false;
    }
} catch (Exception $e) {
    echo '<div class="check fail">';
    echo '<div class="title">Tabelle `zones` fehlt</div>';
    echo '<div class="detail">' . htmlspecialchars($e->getMessage()) . '</div>';
    echo '<div class="fix">Fix: Migration 01_migration_zones.sql in phpMyAdmin ausführen</div>';
    echo '</div>';
    $allOk = false;
}

// ========== CHECK 3: Tabelle user_zones ==========
try {
    $c = (int)$pdo->query("SELECT COUNT(*) FROM user_zones")->fetchColumn();
    echo '<div class="check ok">';
    echo '<div class="title">Tabelle `user_zones` existiert</div>';
    echo '<div class="detail">' . $c . ' Zuordnungen vorhanden</div>';
    echo '</div>';
} catch (Exception $e) {
    echo '<div class="check fail">';
    echo '<div class="title">Tabelle `user_zones` FEHLT - das ist der Hauptfehler!</div>';
    echo '<div class="detail">' . htmlspecialchars($e->getMessage()) . '</div>';
    echo '<div class="fix">Fix: Migration 03_migration_user_zones.sql in phpMyAdmin ausführen</div>';
    echo '</div>';
    $allOk = false;
}

// ========== CHECK 4: Spalte defect_reports.zone_id ==========
try {
    $r = $pdo->query("SHOW COLUMNS FROM defect_reports LIKE 'zone_id'")->fetch();
    if ($r) {
        echo '<div class="check ok"><div class="title">Spalte `defect_reports.zone_id` existiert</div></div>';
    } else {
        echo '<div class="check fail"><div class="title">Spalte `defect_reports.zone_id` fehlt</div>';
        echo '<div class="fix">Fix: Migration 01_migration_zones.sql vollständig ausführen</div></div>';
        $allOk = false;
    }
} catch (Exception $e) {
    echo '<div class="check fail"><div class="title">Fehler bei defect_reports</div><div class="detail">' . htmlspecialchars($e->getMessage()) . '</div></div>';
    $allOk = false;
}

// ========== CHECK 5: Datei zonen_zuweisung.php existiert ==========
if (file_exists(__DIR__ . '/zonen_zuweisung.php')) {
    echo '<div class="check ok"><div class="title">Datei `zonen_zuweisung.php` existiert</div></div>';
} else {
    echo '<div class="check fail"><div class="title">Datei `zonen_zuweisung.php` fehlt</div>';
    echo '<div class="fix">Fix: Datei aus Claude-Output kopieren</div></div>';
    $allOk = false;
}

// ========== CHECK 6: Alle User anzeigen ==========
try {
    $users = $pdo->query("SELECT id, cdsid, vorname, nachname, role FROM users ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    echo '<div class="check ok"><div class="title">Alle User in der Datenbank</div>';
    echo '<div class="detail">';
    foreach ($users as $u) {
        $mark = ($u['id'] == $userId) ? ' <-- DU' : '';
        echo 'ID ' . $u['id'] . ' | ' . htmlspecialchars($u['cdsid']) . ' | ' . htmlspecialchars($u['vorname'] . ' ' . $u['nachname']) . ' | role=' . htmlspecialchars($u['role']) . $mark . "\n";
    }
    echo '</div></div>';
} catch (Exception $e) {
    echo '<div class="check fail"><div class="title">User-Tabelle Fehler</div><div class="detail">' . htmlspecialchars($e->getMessage()) . '</div></div>';
}

// ========== ZUSAMMENFASSUNG ==========
if ($allOk) {
    echo '<div class="summary" style="background:#059669">ALLES OK - Die Seite zonen_zuweisung.php müsste funktionieren. Teste jetzt den Link oben im Header.</div>';
} else {
    echo '<div class="summary">Es gibt Probleme. Beheb die mit ✗ markierten Punkte oben und lad die Seite neu.</div>';
}
?>

<p style="font-size:12px;color:#888;margin:20px 0 0">Wenn alles grün ist, kannst du diese Datei wieder löschen.</p>

</body>
</html>