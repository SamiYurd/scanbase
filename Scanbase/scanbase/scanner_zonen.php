<?php
// scanner_zonen.php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'scanner_zonen';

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

// === Badge-Reset: Scanner-Zonen wurde besucht ===
// Wird NUR beim initialen GET-Aufruf gesetzt, nicht bei AJAX-POSTs
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_SESSION['user_id'])) {
    try {
        $pdo->prepare("UPDATE users SET scanner_zones_seen_at = NOW() WHERE id = ?")
            ->execute([(int)$_SESSION['user_id']]);
    } catch (Exception $e) { /* ignore - alte DB ohne Spalte */ }
}

// === Rollen-Check ===
$userRole = $_SESSION['user_role'] ?? 'user';
$canEdit = ($userRole === 'user');
$isReadOnly = !$canEdit;

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    $writeApis = ['assign_zone', 'bulk_assign', 'assign_home_zone', 'return_to_home'];
    if (in_array($_POST['api'], $writeApis, true) && !$canEdit) {
        echo json_encode(['error' => 'Keine Berechtigung']);
        exit;
    }

    if ($_POST['api'] === 'assign_zone') {
        $deviceId = (int)($_POST['device_id'] ?? 0);
        $zoneId = isset($_POST['zone_id']) && $_POST['zone_id'] !== '' ? (int)$_POST['zone_id'] : null;
        if (!$deviceId) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $stmt = $pdo->prepare("SELECT id, barcode, device_type, zone_id, home_zone_id FROM devices WHERE id = ?");
        $stmt->execute([$deviceId]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }
        if ($device['device_type'] !== 'scanner') { echo json_encode(['error' => 'Nur Scanner']); exit; }

        $zoneName = null;
        if ($zoneId) {
            $zs = $pdo->prepare("SELECT id, name FROM zones WHERE id = ? AND active = 1");
            $zs->execute([$zoneId]);
            $zoneRow = $zs->fetch(PDO::FETCH_ASSOC);
            if (!$zoneRow) { echo json_encode(['error' => 'Zone ungültig']); exit; }
            $zoneName = $zoneRow['name'];
        }

        $pdo->prepare("UPDATE devices SET zone_id = ? WHERE id = ?")->execute([$zoneId, $deviceId]);

        $isOutOfHome = ($device['home_zone_id'] && $zoneId && (int)$device['home_zone_id'] !== (int)$zoneId);
        $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $details = $zoneName ? "Zone zugeordnet: $zoneName (durch $userFull)" : "Zone-Zuordnung entfernt (durch $userFull)";
        if ($isOutOfHome) $details .= " [Leihgabe]";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone-Zuordnung', ?)")->execute([$deviceId, $details]);

        echo json_encode(['success' => true, 'zone_name' => $zoneName, 'out_of_home' => $isOutOfHome]);
        exit;
    }

    if ($_POST['api'] === 'assign_home_zone') {
        $deviceId = (int)($_POST['device_id'] ?? 0);
        $homeZoneId = isset($_POST['home_zone_id']) && $_POST['home_zone_id'] !== '' ? (int)$_POST['home_zone_id'] : null;
        if (!$deviceId) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $stmt = $pdo->prepare("SELECT id, device_type FROM devices WHERE id = ?");
        $stmt->execute([$deviceId]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }
        if ($device['device_type'] !== 'scanner') { echo json_encode(['error' => 'Nur Scanner']); exit; }

        $zoneName = null;
        if ($homeZoneId) {
            $zs = $pdo->prepare("SELECT id, name FROM zones WHERE id = ? AND active = 1");
            $zs->execute([$homeZoneId]);
            $zoneRow = $zs->fetch(PDO::FETCH_ASSOC);
            if (!$zoneRow) { echo json_encode(['error' => 'Zone ungültig']); exit; }
            $zoneName = $zoneRow['name'];
        }

        $pdo->prepare("UPDATE devices SET home_zone_id = ? WHERE id = ?")->execute([$homeZoneId, $deviceId]);

        $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $details = $zoneName ? "Heimat-Zone gesetzt: $zoneName (durch $userFull)" : "Heimat-Zone entfernt (durch $userFull)";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Heimat-Zone', ?)")->execute([$deviceId, $details]);

        echo json_encode(['success' => true, 'home_zone_name' => $zoneName]);
        exit;
    }

    if ($_POST['api'] === 'return_to_home') {
        $deviceId = (int)($_POST['device_id'] ?? 0);
        if (!$deviceId) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $stmt = $pdo->prepare("SELECT d.id, d.home_zone_id, z.name AS home_zone_name FROM devices d LEFT JOIN zones z ON d.home_zone_id = z.id WHERE d.id = ?");
        $stmt->execute([$deviceId]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }
        if (!$device['home_zone_id']) { echo json_encode(['error' => 'Scanner hat keine Heimat-Zone']); exit; }

        $pdo->prepare("UPDATE devices SET zone_id = home_zone_id WHERE id = ?")->execute([$deviceId]);

        $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $details = "Zurück in Heimat-Zone: " . $device['home_zone_name'] . " (durch $userFull)";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone-Zuordnung', ?)")->execute([$deviceId, $details]);

        echo json_encode(['success' => true, 'home_zone_name' => $device['home_zone_name']]);
        exit;
    }

    if ($_POST['api'] === 'bulk_assign') {
        $ids = $_POST['device_ids'] ?? [];
        $zoneId = isset($_POST['zone_id']) && $_POST['zone_id'] !== '' ? (int)$_POST['zone_id'] : null;
        if (!is_array($ids) || empty($ids)) { echo json_encode(['error' => 'Keine Geräte ausgewählt']); exit; }
        $ids = array_map('intval', $ids);

        $zoneName = null;
        if ($zoneId) {
            $zs = $pdo->prepare("SELECT id, name FROM zones WHERE id = ? AND active = 1");
            $zs->execute([$zoneId]);
            $zoneRow = $zs->fetch(PDO::FETCH_ASSOC);
            if (!$zoneRow) { echo json_encode(['error' => 'Zone ungültig']); exit; }
            $zoneName = $zoneRow['name'];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE devices SET zone_id = ? WHERE id IN ($placeholders) AND device_type = 'scanner'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$zoneId], $ids));

        $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $details = $zoneName ? "Bulk: Zone $zoneName (durch $userFull)" : "Bulk: Zone entfernt (durch $userFull)";
        $actStmt = $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone-Zuordnung', ?)");
        foreach ($ids as $id) $actStmt->execute([$id, $details]);

        echo json_encode(['success' => true, 'count' => $stmt->rowCount(), 'zone_name' => $zoneName]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// === Daten laden ===
$zones = $pdo->query("SELECT id, code, name, sort_order FROM zones WHERE active = 1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

$filterZone = $_GET['zone'] ?? 'alle';
$search = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? 'alle';
$showOutOfHome = isset($_GET['out']) && $_GET['out'] === '1';

$where = "d.device_type = 'scanner'";
$params = [];

if ($filterZone === 'keine') {
    $where .= " AND d.zone_id IS NULL";
} elseif (is_numeric($filterZone)) {
    $where .= " AND d.zone_id = ?";
    $params[] = (int)$filterZone;
}

if ($showOutOfHome) {
    $where .= " AND d.home_zone_id IS NOT NULL AND d.zone_id IS NOT NULL AND d.home_zone_id != d.zone_id";
}

if ($statusFilter !== 'alle') {
    $where .= " AND d.status = ?";
    $params[] = $statusFilter;
}

if ($search) {
    $where .= " AND (d.barcode LIKE ? OR d.serial_number LIKE ? OR d.model LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
}

$sql = "SELECT d.id, d.barcode, d.serial_number, d.model, d.status,
               d.zone_id, d.home_zone_id,
               z.name AS zone_name, z.code AS zone_code,
               hz.name AS home_zone_name, hz.code AS home_zone_code
        FROM devices d
        LEFT JOIN zones z ON d.zone_id = z.id
        LEFT JOIN zones hz ON d.home_zone_id = hz.id
        WHERE $where
        ORDER BY z.sort_order IS NULL, z.sort_order, d.barcode
        LIMIT 500";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$scanners = $stmt->fetchAll(PDO::FETCH_ASSOC);

$zoneCounts = $pdo->query("SELECT z.id, COUNT(d.id) AS cnt FROM zones z LEFT JOIN devices d ON d.zone_id = z.id AND d.device_type = 'scanner' GROUP BY z.id")->fetchAll(PDO::FETCH_KEY_PAIR);

$unassignedCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL")->fetchColumn();
$totalScanners = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$inHomeCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND home_zone_id IS NOT NULL AND zone_id = home_zone_id")->fetchColumn();
$outOfHomeCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND home_zone_id IS NOT NULL AND zone_id IS NOT NULL AND home_zone_id != zone_id")->fetchColumn();
$noHomeCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND home_zone_id IS NULL")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Scanner-Zonen - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.main{max-width:1240px;margin:0 auto;padding:28px 40px 60px}

.page-head{margin:0 0 24px}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.readonly-banner{background:linear-gradient(135deg,var(--slate-light),#e2e8f0);border:1px solid #cbd5e1;border-radius:var(--r);padding:14px 18px;margin:0 0 20px;display:flex;align-items:center;gap:14px}
.readonly-banner svg{width:20px;height:20px;stroke:var(--slate);flex-shrink:0}
.readonly-banner-text{font-size:13px;color:#334155;line-height:1.5;flex:1}
.readonly-banner-text strong{color:#1e293b}

.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 20px}
.stat-box{padding:16px 20px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);text-align:center}
.stat-val{font-size:26px;font-weight:800;letter-spacing:-.5px;line-height:1}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin:6px 0 0}
.stat-box.warn{background:var(--amber-light);border-color:#fde68a}
.stat-box.warn .stat-val{color:var(--amber-dark)}
.stat-box.warn .stat-label{color:var(--amber-dark)}

.zone-chips{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 20px;padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg)}
.zone-chip{padding:7px 14px;border:1px solid var(--border);border-radius:20px;font-size:12px;font-weight:600;color:var(--text-sec);text-decoration:none;transition:all .15s;display:inline-flex;align-items:center;gap:6px;background:var(--surface);cursor:pointer}
.zone-chip:hover{border-color:var(--primary);color:var(--primary-dark);background:var(--primary-light)}
.zone-chip.active{background:var(--primary);color:#fff;border-color:var(--primary)}
.zone-chip.none{border-color:var(--amber);color:var(--amber-dark)}
.zone-chip.none.active{background:var(--amber);color:#fff;border-color:var(--amber)}
.zone-chip.out{border-color:var(--amber);color:var(--amber-dark);background:var(--amber-light)}
.zone-chip.out.active{background:var(--amber);color:#fff;border-color:var(--amber)}
.zone-chip-count{font-size:10px;font-weight:800;padding:2px 7px;border-radius:10px;background:var(--border-light);color:var(--text-sec)}
.zone-chip.active .zone-chip-count{background:rgba(255,255,255,.22);color:#fff}

.toolbar{display:flex;gap:12px;margin:0 0 20px;flex-wrap:wrap;align-items:center}
.search-wrap{position:relative;flex:1;min-width:220px}
.search-input{width:100%;padding:11px 40px 11px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500}
.search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.search-icon{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
.search-icon svg{width:18px;height:18px}
.status-select{padding:11px 38px 11px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:13px;font-weight:600;font-family:inherit;background:var(--surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 14px center;appearance:none;cursor:pointer;color:var(--text)}
.result-count{padding:11px 16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);font-size:12px;color:var(--text-sec);font-weight:600;white-space:nowrap}

.bulk-bar{display:none;padding:12px 16px;background:var(--primary);color:#fff;border-radius:var(--r);margin:0 0 16px;align-items:center;gap:12px;flex-wrap:wrap}
.bulk-bar.show{display:flex}
.bulk-text{font-size:13px;font-weight:600;flex:1}
.bulk-select{padding:8px 12px;border:none;border-radius:8px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer}
.bulk-btn{padding:8px 14px;background:#fff;color:var(--primary-dark);border:none;border-radius:8px;font-size:13px;font-weight:700;font-family:inherit;cursor:pointer}
.bulk-btn:hover{background:var(--border-light)}
.bulk-btn.cancel{background:rgba(255,255,255,.15);color:#fff}

.table-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.scanner-table{width:100%;border-collapse:collapse}
.scanner-table th{text-align:left;padding:12px 18px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px;white-space:nowrap}
.scanner-table td{padding:12px 18px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec);vertical-align:middle}
.scanner-table tr:last-child td{border-bottom:none}
.scanner-table tbody tr{transition:background .15s}
.scanner-table tbody tr:hover td{background:var(--surface-hover)}
.scanner-table tbody tr.selected td{background:var(--primary-light)}
.scanner-table tbody tr.out-of-home td{background:var(--amber-light)}
.scanner-table tbody tr.out-of-home:hover td{background:#fef3c7}

.col-check{width:40px}
.checkbox{width:18px;height:18px;cursor:pointer;accent-color:var(--primary)}
.home-indicator{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;vertical-align:middle}
.home-indicator.ok{background:var(--green)}
.home-indicator.out{background:var(--amber)}
.home-indicator.none{background:var(--text-muted)}

.device-code{font-weight:700;color:var(--text);font-family:monospace;font-size:13px}
.device-sn{font-size:11px;color:var(--text-muted);font-family:monospace;margin-top:2px}

.status-pill{font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px;display:inline-block}
.status-lager{background:var(--green-light);color:var(--green-dark)}
.status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
.status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
.status-defekt{background:var(--red-light);color:var(--red-dark)}
.status-ausgemustert{background:var(--slate-light);color:#475569}

.zone-pill{font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px;background:var(--primary-light);color:var(--primary-dark);display:inline-block}
.zone-pill.none{background:var(--amber-light);color:var(--amber-dark)}
.zone-pill.out-of-home{background:var(--amber-light);color:var(--amber-dark);border:1px solid #fde68a}

.zone-select{padding:8px 30px 8px 12px;border:2px solid var(--border);border-radius:8px;font-size:12px;font-weight:600;font-family:inherit;background:var(--surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 10px center;appearance:none;cursor:pointer;min-width:150px;color:var(--text);transition:border-color .15s}
.zone-select:hover{border-color:var(--primary)}
.zone-select:focus{outline:none;border-color:var(--primary)}
.zone-select.saving{border-color:var(--amber)}
.zone-select.saved{border-color:var(--green);box-shadow:0 0 0 2px rgba(5,150,105,.15)}

.return-btn{padding:7px 12px;font-size:12px;font-weight:700;font-family:inherit;border:none;border-radius:7px;cursor:pointer;background:var(--amber);color:#fff;display:inline-flex;align-items:center;gap:5px;white-space:nowrap;transition:all .15s}
.return-btn:hover{background:var(--amber-dark)}
.return-btn svg{width:13px;height:13px}
.return-btn:disabled{opacity:.5;cursor:not-allowed}

.empty{text-align:center;padding:50px 20px;color:var(--text-muted);font-size:14px}

.toast{position:fixed;bottom:24px;right:24px;padding:14px 20px;background:var(--green);color:#fff;border-radius:var(--r);font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.15);z-index:1000;display:none}
.toast.show{display:block}
.toast.error{background:var(--red)}

@media(max-width:1100px){.scanner-table th:nth-child(3),.scanner-table td:nth-child(3){display:none}}
@media(max-width:900px){.main{padding:20px 16px}.stats-grid{grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

<div class="page-head">
    <h1>Scanner-Zonen-Zuordnung</h1>
    <p><?= $totalScanners ?> Scanner · Aktuelle + Heimat-Zone verwalten</p>
</div>

<?php if ($isReadOnly): ?>
<div class="readonly-banner">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
    <div class="readonly-banner-text"><strong>Nur-Lese-Ansicht</strong> — Als <?= htmlspecialchars(ucfirst($userRole)) ?> kannst du einsehen, aber nicht ändern.</div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-box"><div class="stat-val"><?= $totalScanners ?></div><div class="stat-label">Scanner gesamt</div></div>
    <div class="stat-box"><div class="stat-val" style="color:var(--green)"><?= $inHomeCount ?></div><div class="stat-label">In Heimat-Zone</div></div>
    <div class="stat-box <?= $outOfHomeCount > 0 ? 'warn' : '' ?>"><div class="stat-val" style="<?= $outOfHomeCount > 0 ? '' : 'color:var(--text-muted)' ?>"><?= $outOfHomeCount ?></div><div class="stat-label">Außer Heimat</div></div>
    <div class="stat-box"><div class="stat-val" style="color:var(--text-muted)"><?= $noHomeCount ?></div><div class="stat-label">Ohne Heimat-Zone</div></div>
</div>

<div class="zone-chips">
    <a href="?zone=alle<?= $search ? '&q='.urlencode($search) : '' ?>" class="zone-chip <?= $filterZone === 'alle' && !$showOutOfHome ? 'active' : '' ?>">Alle <span class="zone-chip-count"><?= $totalScanners ?></span></a>
    <a href="?out=1<?= $search ? '&q='.urlencode($search) : '' ?>" class="zone-chip out <?= $showOutOfHome ? 'active' : '' ?>">Nur außer Heimat <span class="zone-chip-count"><?= $outOfHomeCount ?></span></a>
    <a href="?zone=keine<?= $search ? '&q='.urlencode($search) : '' ?>" class="zone-chip none <?= $filterZone === 'keine' ? 'active' : '' ?>">Ohne Zone <span class="zone-chip-count"><?= $unassignedCount ?></span></a>
    <?php foreach ($zones as $z): ?>
        <a href="?zone=<?= $z['id'] ?><?= $search ? '&q='.urlencode($search) : '' ?>" class="zone-chip <?= (string)$filterZone === (string)$z['id'] ? 'active' : '' ?>"><?= htmlspecialchars($z['name']) ?> <span class="zone-chip-count"><?= (int)($zoneCounts[$z['id']] ?? 0) ?></span></a>
    <?php endforeach; ?>
</div>

<form method="get" class="toolbar">
    <input type="hidden" name="zone" value="<?= htmlspecialchars($filterZone) ?>">
    <?php if ($showOutOfHome): ?><input type="hidden" name="out" value="1"><?php endif; ?>
    <div class="search-wrap">
        <input type="text" name="q" class="search-input" placeholder="Barcode, S/N oder Modell suchen..." value="<?= htmlspecialchars($search) ?>">
        <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
    </div>
    <select name="status" class="status-select" onchange="this.form.submit()">
        <option value="alle" <?= $statusFilter === 'alle' ? 'selected' : '' ?>>Alle Status</option>
        <option value="lager" <?= $statusFilter === 'lager' ? 'selected' : '' ?>>Lager</option>
        <option value="einsatz" <?= $statusFilter === 'einsatz' ? 'selected' : '' ?>>Im Einsatz</option>
        <option value="reparatur" <?= $statusFilter === 'reparatur' ? 'selected' : '' ?>>In Reparatur</option>
        <option value="defekt" <?= $statusFilter === 'defekt' ? 'selected' : '' ?>>Defekt</option>
        <option value="ausgemustert" <?= $statusFilter === 'ausgemustert' ? 'selected' : '' ?>>Ausgemustert</option>
    </select>
    <div class="result-count"><?= count($scanners) ?> Scanner</div>
</form>

<?php if ($canEdit): ?>
<div class="bulk-bar" id="bulkBar">
    <div class="bulk-text"><span id="bulkCount">0</span> Scanner ausgewählt</div>
    <select class="bulk-select" id="bulkZone">
        <option value="">— Zone wählen —</option>
        <option value="0">Zone entfernen</option>
        <?php foreach ($zones as $z): ?>
            <option value="<?= $z['id'] ?>"><?= htmlspecialchars($z['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="bulk-btn" id="bulkApply">Zuordnen</button>
    <button class="bulk-btn cancel" id="bulkCancel">Abbrechen</button>
</div>
<?php endif; ?>

<div class="table-wrap">
    <?php if (empty($scanners)): ?>
        <div class="empty">Keine Scanner gefunden.</div>
    <?php else: ?>
        <table class="scanner-table">
            <thead>
                <tr>
                    <?php if ($canEdit): ?><th class="col-check"><input type="checkbox" class="checkbox" id="checkAll"></th><?php endif; ?>
                    <th>Scanner</th>
                    <th>Modell</th>
                    <th>Status</th>
                    <th>Heimat-Zone</th>
                    <th>Aktuelle Zone</th>
                    <?php if ($canEdit): ?><th>Aktion</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($scanners as $s):
                    $sMap = ['lager'=>['Lager','status-lager'],'einsatz'=>['Im Einsatz','status-einsatz'],'reparatur'=>['Reparatur','status-reparatur'],'defekt'=>['Defekt','status-defekt'],'ausgemustert'=>['Ausgemustert','status-ausgemustert']];
                    $st = $sMap[$s['status']] ?? ['?',''];
                    $hasHome = !empty($s['home_zone_id']);
                    $hasZone = !empty($s['zone_id']);
                    $isOutOfHome = $hasHome && $hasZone && ((int)$s['home_zone_id'] !== (int)$s['zone_id']);
                    $isInHome = $hasHome && $hasZone && ((int)$s['home_zone_id'] === (int)$s['zone_id']);
                    $indicatorCls = 'none';
                    if ($isInHome) $indicatorCls = 'ok';
                    elseif ($isOutOfHome) $indicatorCls = 'out';
                ?>
                    <tr data-device-id="<?= $s['id'] ?>" class="<?= $isOutOfHome ? 'out-of-home' : '' ?>">
                        <?php if ($canEdit): ?><td><input type="checkbox" class="checkbox row-check" value="<?= $s['id'] ?>"></td><?php endif; ?>
                        <td>
                            <span class="home-indicator <?= $indicatorCls ?>" title="<?= $isInHome ? 'In Heimat-Zone' : ($isOutOfHome ? 'Außer Heimat' : 'Keine Heimat') ?>"></span>
                            <span class="device-code"><?= htmlspecialchars($s['barcode']) ?></span>
                            <?php if ($s['serial_number'] && $s['serial_number'] !== $s['barcode']): ?>
                                <div class="device-sn" style="margin-left:14px">S/N: <?= htmlspecialchars($s['serial_number']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($s['model'] ?? '–') ?></td>
                        <td><span class="status-pill <?= $st[1] ?>"><?= $st[0] ?></span></td>
                        <td>
                            <?php if ($canEdit): ?>
                            <select class="zone-select home-zone-select" data-device-id="<?= $s['id'] ?>">
                                <option value="">— Keine Heimat —</option>
                                <?php foreach ($zones as $z): ?>
                                    <option value="<?= $z['id'] ?>" <?= (int)$s['home_zone_id'] === (int)$z['id'] ? 'selected' : '' ?>><?= htmlspecialchars($z['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?>
                                <?php if ($s['home_zone_name']): ?>
                                    <span class="zone-pill"><?= htmlspecialchars($s['home_zone_name']) ?></span>
                                <?php else: ?>
                                    <span class="zone-pill none">Keine Heimat</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canEdit): ?>
                            <select class="zone-select current-zone-select" data-device-id="<?= $s['id'] ?>">
                                <option value="">— Keine Zone —</option>
                                <?php foreach ($zones as $z): ?>
                                    <option value="<?= $z['id'] ?>" <?= (int)$s['zone_id'] === (int)$z['id'] ? 'selected' : '' ?>><?= htmlspecialchars($z['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?>
                                <?php if ($s['zone_name']): ?>
                                    <span class="zone-pill <?= $isOutOfHome ? 'out-of-home' : '' ?>"><?= htmlspecialchars($s['zone_name']) ?></span>
                                <?php else: ?>
                                    <span class="zone-pill none">Nicht zugeordnet</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <?php if ($canEdit): ?>
                        <td>
                            <?php if ($isOutOfHome): ?>
                                <button class="return-btn" data-device-id="<?= $s['id'] ?>" data-home-name="<?= htmlspecialchars($s['home_zone_name']) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 00-4-4H4"/></svg>
                                    Zurück in <?= htmlspecialchars($s['home_zone_name']) ?>
                                </button>
                            <?php elseif (!$hasHome): ?>
                                <span style="font-size:11px;color:var(--text-muted);font-style:italic">Keine Heimat</span>
                            <?php elseif ($isInHome): ?>
                                <span style="font-size:11px;color:var(--green);font-weight:600">In Heimat</span>
                            <?php else: ?>
                                <span style="font-size:11px;color:var(--text-muted)">–</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

</main>

<div class="toast" id="toast"></div>

<?php if ($canEdit): ?>
<script>
document.querySelectorAll('.current-zone-select').forEach(function(sel) {
    sel.addEventListener('change', function() {
        var deviceId = this.dataset.deviceId;
        var zoneId = this.value;
        var el = this;
        el.classList.add('saving');
        el.classList.remove('saved');
        var fd = new FormData();
        fd.append('api', 'assign_zone');
        fd.append('device_id', deviceId);
        fd.append('zone_id', zoneId);
        fetch('scanner_zonen.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                el.classList.remove('saving');
                if (res.error) { showToast(res.error, true); return; }
                el.classList.add('saved');
                setTimeout(function() { el.classList.remove('saved'); }, 1500);
                showToast(res.zone_name ? 'Zone "' + res.zone_name + '" zugeordnet' : 'Zone entfernt');
                setTimeout(function() { location.reload(); }, 800);
            })
            .catch(function() { el.classList.remove('saving'); showToast('Verbindungsfehler', true); });
    });
});

document.querySelectorAll('.home-zone-select').forEach(function(sel) {
    sel.addEventListener('change', function() {
        var deviceId = this.dataset.deviceId;
        var homeZoneId = this.value;
        var el = this;
        el.classList.add('saving');
        el.classList.remove('saved');
        var fd = new FormData();
        fd.append('api', 'assign_home_zone');
        fd.append('device_id', deviceId);
        fd.append('home_zone_id', homeZoneId);
        fetch('scanner_zonen.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                el.classList.remove('saving');
                if (res.error) { showToast(res.error, true); return; }
                el.classList.add('saved');
                setTimeout(function() { el.classList.remove('saved'); }, 1500);
                showToast(res.home_zone_name ? 'Heimat-Zone "' + res.home_zone_name + '" gesetzt' : 'Heimat-Zone entfernt');
                setTimeout(function() { location.reload(); }, 800);
            })
            .catch(function() { el.classList.remove('saving'); showToast('Verbindungsfehler', true); });
    });
});

document.querySelectorAll('.return-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var deviceId = this.dataset.deviceId;
        var homeName = this.dataset.homeName;
        if (!confirm('Scanner zurück in Heimat-Zone "' + homeName + '" buchen?')) return;
        var el = this;
        el.disabled = true;
        el.textContent = 'Wird gebucht...';
        var fd = new FormData();
        fd.append('api', 'return_to_home');
        fd.append('device_id', deviceId);
        fetch('scanner_zonen.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res.error) { showToast(res.error, true); el.disabled = false; return; }
                showToast('Zurück in Heimat "' + res.home_zone_name + '"');
                setTimeout(function() { location.reload(); }, 800);
            })
            .catch(function() { showToast('Verbindungsfehler', true); el.disabled = false; });
    });
});

var checkAll = document.getElementById('checkAll');
var rowChecks = document.querySelectorAll('.row-check');
var bulkBar = document.getElementById('bulkBar');
var bulkCount = document.getElementById('bulkCount');

if (checkAll) {
    checkAll.addEventListener('change', function() {
        rowChecks.forEach(function(cb) { cb.checked = checkAll.checked; cb.closest('tr').classList.toggle('selected', cb.checked); });
        updateBulkBar();
    });
}

rowChecks.forEach(function(cb) {
    cb.addEventListener('change', function() {
        cb.closest('tr').classList.toggle('selected', cb.checked);
        updateBulkBar();
    });
});

function updateBulkBar() {
    var selected = document.querySelectorAll('.row-check:checked');
    bulkCount.textContent = selected.length;
    bulkBar.classList.toggle('show', selected.length > 0);
}

var bulkCancelBtn = document.getElementById('bulkCancel');
if (bulkCancelBtn) bulkCancelBtn.addEventListener('click', function() {
    rowChecks.forEach(function(cb) { cb.checked = false; cb.closest('tr').classList.remove('selected'); });
    if (checkAll) checkAll.checked = false;
    updateBulkBar();
});

var bulkApplyBtn = document.getElementById('bulkApply');
if (bulkApplyBtn) bulkApplyBtn.addEventListener('click', function() {
    var selected = Array.prototype.slice.call(document.querySelectorAll('.row-check:checked'));
    var zoneSelect = document.getElementById('bulkZone');
    var zoneId = zoneSelect.value;
    if (zoneId === '') { showToast('Bitte Zone auswählen', true); return; }
    if (!selected.length) return;
    var ids = selected.map(function(cb) { return cb.value; });
    var zoneName = zoneSelect.options[zoneSelect.selectedIndex].text;
    var sendZone = zoneId === '0' ? '' : zoneId;
    if (!confirm(ids.length + ' Scanner ' + (sendZone ? 'der Zone "' + zoneName + '" zuordnen?' : 'Zone entfernen?'))) return;
    var fd = new FormData();
    fd.append('api', 'bulk_assign');
    fd.append('zone_id', sendZone);
    ids.forEach(function(id) { fd.append('device_ids[]', id); });
    fetch('scanner_zonen.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res.error) { showToast(res.error, true); return; }
            showToast(res.count + ' Scanner aktualisiert');
            setTimeout(function() { location.reload(); }, 800);
        });
});

var toastTimer;
function showToast(text, isError) {
    var t = document.getElementById('toast');
    t.textContent = text;
    t.classList.toggle('error', !!isError);
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function() { t.classList.remove('show'); }, 2500);
}
</script>
<?php endif; ?>
</body>
</html>