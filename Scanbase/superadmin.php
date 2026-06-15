<?php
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

require_once 'barcode_helper.php';

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    if ($_POST['api'] === 'search_employees') {
        $q = trim($_POST['q'] ?? '');
        if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
        $like = "%$q%";
        $stmt = $pdo->prepare("SELECT * FROM employees WHERE (personalnummer LIKE ? OR vorname LIKE ? OR nachname LIKE ? OR CONCAT(vorname,' ',nachname) LIKE ?) AND aktiv = 1 ORDER BY nachname ASC LIMIT 20");
        $stmt->execute([$like, $like, $like, $like]);
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($employees as &$emp) {
            $devStmt = $pdo->prepare("SELECT id, barcode, device_type, model, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
            $devStmt->execute([$emp['id']]);
            $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        echo json_encode(['results' => $employees]);
        exit;
    }

    if ($_POST['api'] === 'all_employees') {
        $stmt = $pdo->query("SELECT e.*, (SELECT COUNT(*) FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_count FROM employees e WHERE e.aktiv = 1 ORDER BY e.nachname ASC");
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($employees as &$emp) {
            $devStmt = $pdo->prepare("SELECT id, barcode, device_type, model, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
            $devStmt->execute([$emp['id']]);
            $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        echo json_encode(['employees' => $employees]);
        exit;
    }

    if ($_POST['api'] === 'create_employee') {
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $personalnummer = trim($_POST['personalnummer'] ?? '');
        if (!$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }
        $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ?");
        $check->execute([$personalnummer]);
        if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }
        $stmt = $pdo->prepare("INSERT INTO employees (personalnummer, vorname, nachname) VALUES (?, ?, ?)");
        $stmt->execute([$personalnummer, $vorname, $nachname]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        exit;
    }

    if ($_POST['api'] === 'update_employee') {
        $id = (int)($_POST['employee_id'] ?? 0);
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $personalnummer = trim($_POST['personalnummer'] ?? '');
        if (!$id || !$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }
        $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ? AND id != ?");
        $check->execute([$personalnummer, $id]);
        if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }
        $pdo->prepare("UPDATE employees SET vorname = ?, nachname = ?, personalnummer = ? WHERE id = ?")->execute([$vorname, $nachname, $personalnummer, $id]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['api'] === 'delete_employee') {
        $id = (int)($_POST['employee_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine ID']); exit; }
        $pdo->beginTransaction();
        try {
            $devices = $pdo->prepare("SELECT id, barcode FROM devices WHERE employee_id = ?");
            $devices->execute([$id]);
            foreach ($devices->fetchAll(PDO::FETCH_ASSOC) as $dev) {
                $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$dev['id']]);
                $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Mitarbeiter gelöscht – Gerät zurück ins Lager')")->execute([$dev['id']]);
            }
            $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    if ($_POST['api'] === 'unassign_device') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        if (!$device_id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$device_id]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Gerät vom Mitarbeiter entfernt')")->execute([$device_id]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['api'] === 'assign_device') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        $employee_id = (int)($_POST['employee_id'] ?? 0);
        if (!$device_id || !$employee_id) { echo json_encode(['error' => 'Daten fehlen']); exit; }
        $pdo->prepare("UPDATE devices SET employee_id = ?, status = 'einsatz' WHERE id = ?")->execute([$employee_id, $device_id]);
        $emp = $pdo->prepare("SELECT vorname, nachname, personalnummer FROM employees WHERE id = ?");
        $emp->execute([$employee_id]);
        $empData = $emp->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgabe', ?)")
            ->execute([$device_id, "Zugewiesen an: " . $empData['vorname'] . " " . $empData['nachname'] . " (" . $empData['personalnummer'] . ")"]);
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Stats
$totalEmployees = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE aktiv = 1")->fetchColumn();
$empWithDevices = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE employee_id IS NOT NULL")->fetchColumn();
$empWithoutDevices = $totalEmployees - $empWithDevices;
$devicesNoEmp = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz' AND (employee_id IS NULL OR employee_id = 0)")->fetchColumn();
$empMitScanner = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE device_type = 'scanner' AND status = 'einsatz' AND employee_id IS NOT NULL")->fetchColumn();
$empMitKh = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE device_type = 'kopfhoerer' AND status = 'einsatz' AND employee_id IS NOT NULL")->fetchColumn();
$scannerQuote = $totalEmployees > 0 ? round($empMitScanner / $totalEmployees * 100, 0) : 0;
$khQuote = $totalEmployees > 0 ? round($empMitKh / $totalEmployees * 100, 0) : 0;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Superadmin - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--tr:.2s cubic-bezier(.4,0,.2,1);--sidebar-w:240px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}
.app{display:flex;min-height:100vh}
.sidebar{width:var(--sidebar-w);background:linear-gradient(180deg,#1a0a2e,#2d1b4e);position:fixed;top:0;left:0;bottom:0;z-index:200;display:flex;flex-direction:column}
.sb-logo{padding:20px;display:flex;align-items:center;gap:12px;border-bottom:1px solid rgba(255,255,255,.06)}
.sb-logo img{width:48px;height:48px;object-fit:contain}
.sb-logo-text{color:#fff;font-size:17px;font-weight:800}
.sb-logo-sub{font-size:10px;color:rgba(255,255,255,.35);font-weight:700;text-transform:uppercase;letter-spacing:.5px}
.sb-nav{padding:16px 12px;flex:1}
.sb-section{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:rgba(255,255,255,.25);padding:8px 12px;margin:16px 0 4px}.sb-section:first-child{margin-top:0}
.sb-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;color:rgba(255,255,255,.5);font-size:14px;font-weight:500;cursor:pointer;transition:all var(--tr);margin:0 0 2px;border:none;background:none;width:100%;text-align:left;font-family:inherit;text-decoration:none}
.sb-item:hover{background:rgba(255,255,255,.06);color:rgba(255,255,255,.8)}
.sb-item.active{background:rgba(124,58,237,.3);color:#fff;font-weight:600}
.sb-item svg{width:20px;height:20px;flex-shrink:0}
.sb-badge{margin-left:auto;font-size:11px;font-weight:700;padding:2px 8px;border-radius:8px;background:rgba(255,255,255,.1);color:rgba(255,255,255,.5)}
.sb-footer{padding:16px 20px;border-top:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:10px}
.sb-user-av{width:34px;height:34px;background:linear-gradient(135deg,#8b5cf6,#a78bfa);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}
.sb-user-name{font-size:13px;color:rgba(255,255,255,.7);font-weight:600}
.sb-user-role{font-size:11px;color:#a78bfa;font-weight:700}
.sb-back{margin-left:auto;width:30px;height:30px;border-radius:6px;border:none;background:none;cursor:pointer;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.3);transition:all var(--tr);text-decoration:none}
.sb-back:hover{background:rgba(255,255,255,.08);color:#fff}
.content{margin-left:var(--sidebar-w);flex:1;padding:28px 36px 60px}
.page-title{font-size:24px;font-weight:800;letter-spacing:-.4px;margin:0 0 4px}
.page-sub{font-size:14px;color:var(--text-sec);margin:0 0 24px}
.panel{display:none}.panel.active{display:block;animation:fadeUp .3s ease}
@keyframes fadeUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
.card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.card-h{padding:16px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.card-h h3{font-size:16px;font-weight:700;margin:0}.card-h span{font-size:13px;color:var(--text-muted)}
.card-b{padding:20px 22px}.card-bc{padding:12px 22px}
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:0 0 20px}
.grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin:0 0 20px}
.search-wrap{position:relative;margin:0 0 20px}
.search-input{width:100%;padding:14px 44px 14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}
.search-input:focus{outline:none;border-color:var(--purple);box-shadow:0 0 0 3px rgba(124,58,237,.08)}
.search-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}.search-icon svg{width:20px;height:20px}
.type-badge{font-size:11px;font-weight:700;padding:3px 9px;border-radius:5px;display:inline-block}
.type-scanner{background:var(--primary-light);color:var(--primary-dark)}.type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}.type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}
.status-pill{font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;display:inline-block}
.status-lager{background:var(--green-light);color:var(--green-dark)}.status-einsatz{background:var(--primary-light);color:var(--primary-dark)}.status-defekt{background:var(--red-light);color:var(--red-dark)}.status-reparatur{background:var(--amber-light);color:var(--amber-dark)}.status-ausgemustert{background:var(--slate-light);color:#475569}
.emp-card{padding:18px;background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);margin:0 0 12px;transition:all var(--tr)}
.emp-card:hover{box-shadow:0 2px 8px rgba(0,0,0,.06)}
.btn-sm{padding:6px 14px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all var(--tr)}.btn-sm:hover{background:var(--surface-hover)}
.btn-sm.edit:hover{background:var(--primary-light);border-color:var(--primary);color:var(--primary)}
.btn-sm.delete:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
.btn-sm.remove:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
.btn-purple{padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;background:linear-gradient(135deg,#7c3aed,#6d28d9);color:#fff;transition:all var(--tr)}.btn-purple:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(124,58,237,.3)}
.form-control{width:100%;padding:10px 14px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}.form-control:focus{outline:none;border-color:var(--purple);box-shadow:0 0 0 3px rgba(124,58,237,.08)}
.hbar{margin:0 0 12px}.hbar:last-child{margin:0}
.hbar-top{display:flex;justify-content:space-between;margin:0 0 4px}.hbar-name{font-size:13px;font-weight:600}.hbar-val{font-size:13px;font-weight:800}
.hbar-track{height:8px;background:var(--border-light);border-radius:4px;overflow:hidden}.hbar-fill{height:100%;border-radius:4px;transition:width .8s ease}
@media(max-width:900px){.sidebar{display:none}.content{margin-left:0}}
</style>
</head>
<body>
<div class="app">
<aside class="sidebar">
    <div class="sb-logo">
        <img src="Ford-Motor-Company-Logo.png" alt="Logo">
        <div><div class="sb-logo-text">ScanBase</div><div class="sb-logo-sub">Superadmin</div></div>
    </div>
    <nav class="sb-nav">
        <div class="sb-section">Mitarbeiter</div>
        <button class="sb-item active" data-panel="overview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Übersicht<span class="sb-badge"><?= $totalEmployees ?></span></button>
        <button class="sb-item" data-panel="search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>Suche & Verwaltung</button>
        <button class="sb-item" data-panel="alle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>Alle Mitarbeiter</button>
        <button class="sb-item" data-panel="neu"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>Neuer Mitarbeiter</button>
    </nav>
    <div class="sb-footer">
        <div class="sb-user-av"><?= strtoupper(substr($_SESSION['user_vorname'] ?? 'S', 0, 1) . substr($_SESSION['user_nachname'] ?? '', 0, 1)) ?></div>
        <div><div class="sb-user-name"><?= htmlspecialchars(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? '')) ?></div><div class="sb-user-role">Superadmin</div></div>
        <a href="admin.php" class="sb-back" title="Zurück zum Admin"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M19 12H5M12 19l-7-7 7-7"/></svg></a>
    </div>
</aside>

<main class="content">

<!-- Übersicht -->
<div class="panel active" id="panel-overview">
    <div class="page-title">Mitarbeiter-Übersicht</div>
    <div class="page-sub">Zuordnungen, Ausstattung und Statistiken</div>

    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 24px">
        <div style="text-align:center;padding:16px;background:var(--primary-light);border-radius:10px"><div style="font-size:24px;font-weight:800;color:var(--primary-dark)"><?=$totalEmployees?></div><div style="font-size:12px;color:var(--primary-dark);font-weight:600">Gesamt</div></div>
        <div style="text-align:center;padding:16px;background:var(--green-light);border-radius:10px"><div style="font-size:24px;font-weight:800;color:var(--green-dark)"><?=$empWithDevices?></div><div style="font-size:12px;color:var(--green-dark);font-weight:600">Mit Geräten</div></div>
        <div style="text-align:center;padding:16px;background:var(--amber-light);border-radius:10px"><div style="font-size:24px;font-weight:800;color:var(--amber-dark)"><?=$empWithoutDevices?></div><div style="font-size:12px;color:var(--amber-dark);font-weight:600">Ohne Geräte</div></div>
        <div style="text-align:center;padding:16px;background:var(--red-light);border-radius:10px"><div style="font-size:24px;font-weight:800;color:var(--red-dark)"><?=$devicesNoEmp?></div><div style="font-size:12px;color:var(--red-dark);font-weight:600">Geräte ohne MA</div></div>
    </div>

    <div class="grid-2">
        <div class="card"><div class="card-h"><h3>Ausstattungsquote Scanner</h3><span><?=$scannerQuote?>%</span></div><div class="card-b">
            <div style="height:28px;background:var(--border-light);border-radius:8px;overflow:hidden"><div style="height:100%;width:<?=$scannerQuote?>%;background:var(--primary);border-radius:8px;display:flex;align-items:center;justify-content:center"><span style="font-size:12px;font-weight:700;color:#fff"><?=$empMitScanner?> / <?=$totalEmployees?></span></div></div>
            <div style="font-size:12px;color:var(--text-muted);margin:8px 0 0"><?=$empMitScanner?> von <?=$totalEmployees?> Mitarbeitern haben einen Scanner</div>
        </div></div>
        <div class="card"><div class="card-h"><h3>Ausstattungsquote Kopfhörer</h3><span><?=$khQuote?>%</span></div><div class="card-b">
            <div style="height:28px;background:var(--border-light);border-radius:8px;overflow:hidden"><div style="height:100%;width:<?=$khQuote?>%;background:var(--purple);border-radius:8px;display:flex;align-items:center;justify-content:center"><span style="font-size:12px;font-weight:700;color:#fff"><?=$empMitKh?> / <?=$totalEmployees?></span></div></div>
            <div style="font-size:12px;color:var(--text-muted);margin:8px 0 0"><?=$empMitKh?> von <?=$totalEmployees?> Mitarbeitern haben einen Kopfhörer</div>
        </div></div>
    </div>
</div>

<!-- Suche -->
<div class="panel" id="panel-search">
    <div class="page-title">Mitarbeiter suchen</div>
    <div class="page-sub">Name oder Personalnummer eingeben</div>
    <div class="search-wrap"><input type="text" class="search-input" id="empSearchInput" placeholder="Name oder Personalnummer suchen..."><div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div></div>
    <div id="searchResults"></div>
</div>

<!-- Alle Mitarbeiter -->
<div class="panel" id="panel-alle">
    <div class="page-title">Alle Mitarbeiter</div>
    <div class="page-sub">Komplette Liste aller aktiven Mitarbeiter</div>
    <div id="allEmpList"><div style="text-align:center;padding:30px;color:var(--text-muted)">Lade...</div></div>
</div>

<!-- Neuer Mitarbeiter -->
<div class="panel" id="panel-neu">
    <div class="page-title">Neuer Mitarbeiter</div>
    <div class="page-sub">Mitarbeiter zum System hinzufügen</div>
    <div class="card" style="max-width:500px">
        <div class="card-b">
            <div id="newEmpAlert" style="display:none;padding:12px 16px;border-radius:8px;margin:0 0 16px;font-size:13px;font-weight:500"></div>
            <div style="margin:0 0 14px"><label style="display:block;font-size:13px;font-weight:600;margin:0 0 6px">Vorname</label><input type="text" class="form-control" id="newVorname" placeholder="Vorname"></div>
            <div style="margin:0 0 14px"><label style="display:block;font-size:13px;font-weight:600;margin:0 0 6px">Nachname</label><input type="text" class="form-control" id="newNachname" placeholder="Nachname"></div>
            <div style="margin:0 0 20px"><label style="display:block;font-size:13px;font-weight:600;margin:0 0 6px">Personalnummer</label><input type="text" class="form-control" id="newPnr" placeholder="z.B. P-1001"></div>
            <button class="btn-purple" id="btnCreateEmp" style="width:100%"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px;vertical-align:middle;margin-right:6px"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>Mitarbeiter anlegen</button>
        </div>
    </div>
</div>

</main>
</div>

<script>
function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}
function typeCls(t){return t==='scanner'?'type-scanner':(t==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet')}
function statusLabel(s){return{lager:'Lager',einsatz:'Im Einsatz',defekt:'Defekt',reparatur:'Reparatur',ausgemustert:'Ausgemustert'}[s]||s}
function statusCls(s){return{lager:'status-lager',einsatz:'status-einsatz',defekt:'status-defekt',reparatur:'status-reparatur',ausgemustert:'status-ausgemustert'}[s]||''}
function post(d,cb){var fd=new FormData();for(var k in d)fd.append(k,d[k]);fetch('superadmin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb)}

function renderEmpCard(emp){
    var ini=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
    var h='<div class="emp-card" data-id="'+emp.id+'">';
    h+='<div style="display:flex;align-items:center;gap:14px;margin:0 0 12px">';
    h+='<div style="width:44px;height:44px;background:linear-gradient(135deg,#7c3aed,#a78bfa);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;color:#fff;flex-shrink:0">'+ini+'</div>';
    h+='<div style="flex:1"><div style="font-size:16px;font-weight:700">'+emp.vorname+' '+emp.nachname+'</div><div style="font-size:13px;color:var(--text-muted)">'+emp.personalnummer+'</div></div>';
    h+='<div style="display:flex;gap:6px">';
    h+='<button class="btn-sm edit" onclick="editEmp('+emp.id+',\''+emp.vorname+'\',\''+emp.nachname+'\',\''+emp.personalnummer+'\')">Bearbeiten</button>';
    h+='<button class="btn-sm delete" onclick="deleteEmp('+emp.id+',\''+emp.vorname+' '+emp.nachname+'\')">Löschen</button>';
    h+='</div></div>';
    // Edit form (hidden)
    h+='<div id="editForm_'+emp.id+'" style="display:none;padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:8px;margin:0 0 12px">';
    h+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:0 0 8px"><input type="text" class="form-control" id="editV_'+emp.id+'" value="'+emp.vorname+'" placeholder="Vorname"><input type="text" class="form-control" id="editN_'+emp.id+'" value="'+emp.nachname+'" placeholder="Nachname"></div>';
    h+='<div style="margin:0 0 10px"><input type="text" class="form-control" id="editP_'+emp.id+'" value="'+emp.personalnummer+'" placeholder="Personalnummer"></div>';
    h+='<div style="display:flex;gap:8px"><button class="btn-purple" style="padding:8px 16px;font-size:12px" onclick="saveEmp('+emp.id+')">Speichern</button><button class="btn-sm" onclick="document.getElementById(\'editForm_'+emp.id+'\').style.display=\'none\'">Abbrechen</button></div>';
    h+='</div>';
    // Devices
    if(!emp.devices||!emp.devices.length){
        h+='<div style="text-align:center;padding:12px;color:var(--text-muted);font-size:13px;background:var(--surface);border-radius:8px">Keine Geräte zugewiesen</div>';
    } else {
        emp.devices.forEach(function(d){
            h+='<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--surface);border-radius:8px;margin:0 0 5px">';
            h+='<span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span>';
            h+='<div style="flex:1"><span style="font-weight:700;font-size:13px">'+d.barcode+'</span>';
            if(d.model) h+=' <span style="font-size:12px;color:var(--text-muted)">'+d.model+'</span>';
            h+='</div>';
            h+='<span class="status-pill '+statusCls(d.status)+'">'+statusLabel(d.status)+'</span>';
            h+='<button class="btn-sm remove" onclick="unassignDev('+d.id+',\''+d.barcode+'\')">Entfernen</button>';
            h+='</div>';
        });
    }
    h+='</div>';
    return h;
}

// Sidebar Nav
document.querySelectorAll('.sb-item[data-panel]').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.sb-item').forEach(function(b){b.classList.remove('active')});
        this.classList.add('active');
        document.querySelectorAll('.panel').forEach(function(p){p.classList.remove('active')});
        document.getElementById('panel-'+this.dataset.panel).classList.add('active');
        if(this.dataset.panel==='alle')loadAllEmp();
        if(this.dataset.panel==='search')document.getElementById('empSearchInput').focus();
    });
});

// Search
var searchTimeout;
document.getElementById('empSearchInput').addEventListener('input',function(){
    clearTimeout(searchTimeout);var val=this.value.trim(),res=document.getElementById('searchResults');
    if(val.length<1){res.innerHTML='';return}
    searchTimeout=setTimeout(function(){
        post({api:'search_employees',q:val},function(data){
            if(!data.results||!data.results.length){res.innerHTML='<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:13px">Kein Mitarbeiter gefunden</div>';return}
            res.innerHTML=data.results.map(renderEmpCard).join('');
        });
    },250);
});

// All employees
function loadAllEmp(){
    post({api:'all_employees'},function(data){
        var list=document.getElementById('allEmpList');
        if(!data.employees||!data.employees.length){list.innerHTML='<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:13px">Keine Mitarbeiter</div>';return}
        list.innerHTML=data.employees.map(renderEmpCard).join('');
    });
}

// Edit
window.editEmp=function(id,v,n,p){var f=document.getElementById('editForm_'+id);f.style.display=f.style.display==='none'?'block':'none'};
window.saveEmp=function(id){
    post({api:'update_employee',employee_id:id,vorname:document.getElementById('editV_'+id).value,nachname:document.getElementById('editN_'+id).value,personalnummer:document.getElementById('editP_'+id).value},function(r){
        if(r.error){alert(r.error);return}
        // Reload current view
        var searchVal=document.getElementById('empSearchInput').value.trim();
        if(searchVal)document.getElementById('empSearchInput').dispatchEvent(new Event('input'));
        else loadAllEmp();
    });
};

// Delete
window.deleteEmp=function(id,name){
    if(!confirm('Mitarbeiter "'+name+'" wirklich löschen?\n\nAlle zugewiesenen Geräte werden zurück ins Lager gelegt.'))return;
    post({api:'delete_employee',employee_id:id},function(r){
        if(r.error){alert(r.error);return}
        var searchVal=document.getElementById('empSearchInput').value.trim();
        if(searchVal)document.getElementById('empSearchInput').dispatchEvent(new Event('input'));
        else loadAllEmp();
    });
};

// Unassign device
window.unassignDev=function(devId,barcode){
    if(!confirm('Gerät "'+barcode+'" vom Mitarbeiter entfernen?'))return;
    post({api:'unassign_device',device_id:devId},function(r){
        if(r.error){alert(r.error);return}
        var searchVal=document.getElementById('empSearchInput').value.trim();
        if(searchVal)document.getElementById('empSearchInput').dispatchEvent(new Event('input'));
        else loadAllEmp();
    });
};

// Create employee
document.getElementById('btnCreateEmp').addEventListener('click',function(){
    var v=document.getElementById('newVorname').value.trim();
    var n=document.getElementById('newNachname').value.trim();
    var p=document.getElementById('newPnr').value.trim();
    var alert=document.getElementById('newEmpAlert');
    if(!v||!n||!p){alert.style.display='block';alert.style.background='var(--red-light)';alert.style.color='var(--red-dark)';alert.textContent='Bitte alle Felder ausfüllen';return}
    post({api:'create_employee',vorname:v,nachname:n,personalnummer:p},function(r){
        if(r.error){alert.style.display='block';alert.style.background='var(--red-light)';alert.style.color='var(--red-dark)';alert.textContent=r.error;return}
        alert.style.display='block';alert.style.background='var(--green-light)';alert.style.color='var(--green-dark)';alert.textContent='Mitarbeiter '+v+' '+n+' erfolgreich angelegt!';
        document.getElementById('newVorname').value='';document.getElementById('newNachname').value='';document.getElementById('newPnr').value='';
    });
});
</script>
</body>
</html>