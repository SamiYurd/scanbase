<?php
// defekt_melden.php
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

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'] ?? '';

if (!in_array($userRole, ['user', 'koordinator'], true)) {
    header('Location: index.php');
    exit;
}

$isKoordinator = ($userRole === 'koordinator');
$isUser = ($userRole === 'user');

$myZone = null;
if ($isKoordinator) {
    $stmt = $pdo->prepare("SELECT z.id, z.name, z.code FROM users u LEFT JOIN zones z ON u.zone_id = z.id WHERE u.id = ?");
    $stmt->execute([$userId]);
    $myZone = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$myZone || !$myZone['id']) $myZone = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    if ($_POST['api'] === 'report_defect') {
        $barcode = trim($_POST['barcode'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (!$barcode) { echo json_encode(['error' => 'Kein Barcode eingegeben']); exit; }
        if (!$category) { echo json_encode(['error' => 'Bitte Defekt-Kategorie auswählen']); exit; }

        // Koordinator ohne eigene Zone darf nicht melden
        if ($isKoordinator && !$myZone) { echo json_encode(['error' => 'Du bist keiner Zone zugeordnet']); exit; }

        // Zone wird beim Melden gewählt. Koordinator: Standard = eigene Zone,
        // kann aber beim Vertreten auf die Zone umgestellt werden, in der er gerade arbeitet.
        $zoneId = (int)($_POST['zone_id'] ?? 0);
        if (!$zoneId && $isKoordinator) { $zoneId = (int)$myZone['id']; }
        if (!$zoneId) { echo json_encode(['error' => 'Bitte Zone auswählen']); exit; }
        $zs = $pdo->prepare("SELECT id, name FROM zones WHERE id = ? AND active = 1");
        $zs->execute([$zoneId]);
        $zr = $zs->fetch(PDO::FETCH_ASSOC);
        if (!$zr) { echo json_encode(['error' => 'Zone ungültig']); exit; }
        $zoneName = $zr['name'];

        // Vertretung erkennen: Koordinator meldet aus einer anderen als seiner Heimatzone
        $isVertretung = $isKoordinator && $myZone && (int)$myZone['id'] !== $zoneId;

        $cleaned = fixScannerLayout($barcode);
        $stmt = $pdo->prepare("SELECT d.* FROM devices d WHERE d.barcode = ? OR d.barcode = ? OR d.serial_number = ? OR d.serial_number = ?");
        $stmt->execute([$barcode, $cleaned, $barcode, $cleaned]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);

        $wasCreated = false;
        if (!$device) {
            $mac = detectMacAddress($barcode);
            if ($mac) { $type = $mac['device_type']; $model = $mac['model']; $manufacturer = $mac['manufacturer']; $pn = $mac['part_number']; }
            else { $type = 'scanner'; $model = 'Skorpio X5'; $manufacturer = 'Datalogic'; $pn = '943500046'; }
            $useBarcode = $cleaned ?: $barcode;
            $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, defect_category, notes) VALUES (?, ?, ?, ?, ?, ?, 'defekt', ?, ?)")
                ->execute([$useBarcode, $useBarcode, $pn, $type, $model, $manufacturer, $category, $description]);
            $deviceId = $pdo->lastInsertId();
            $device = ['id' => $deviceId, 'barcode' => $useBarcode, 'model' => $model, 'device_type' => $type, 'status' => 'defekt'];
            $wasCreated = true;
        } else {
            $deviceId = $device['id'];
            $pdo->prepare("UPDATE devices SET status = 'defekt', defect_category = ?, notes = CONCAT(IFNULL(notes,''), ?) WHERE id = ?")
                ->execute([$category, ($device['notes'] ? "\n" : '') . date('d.m.Y H:i') . ' Defekt (' . $zoneName . '): ' . $description, $deviceId]);
        }

        $pdo->prepare("INSERT INTO defect_reports (device_id, reported_by, defect_category, description, zone, zone_id) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$deviceId, $userId, $category, $description, $zoneName, $zoneId]);

        $reporter = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $details = "Defekt gemeldet aus {$zoneName} von $reporter";
        if ($isVertretung) $details .= " (Vertretung, Heimatzone: {$myZone['name']})";
        $details .= ". Kategorie: $category";
        if ($description) $details .= ". Beschreibung: $description";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Defekt', ?)")
            ->execute([$deviceId, $details]);

        echo json_encode(['success' => true, 'created' => $wasCreated, 'device' => ['barcode' => $device['barcode'], 'model' => $device['model'] ?? '', 'device_type' => $device['device_type']], 'zone' => $zoneName, 'category' => $category]);
        exit;
    }

    if ($_POST['api'] === 'my_reports') {
        $stmt = $pdo->prepare("SELECT dr.*, d.barcode, d.model, d.device_type, d.status as device_status, z.name as zone_name_new FROM defect_reports dr JOIN devices d ON dr.device_id = d.id LEFT JOIN zones z ON dr.zone_id = z.id WHERE dr.reported_by = ? ORDER BY dr.created_at DESC LIMIT 50");
        $stmt->execute([$userId]);
        echo json_encode(['reports' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$ACTIVE_PAGE = 'defekt_melden';

$zones = [];
if ($isUser || $isKoordinator) {
    $zones = $pdo->query("SELECT id, code, name FROM zones WHERE active = 1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM defect_reports WHERE reported_by = ? AND DATE(created_at) = CURDATE()");
$stmt->execute([$userId]);
$todayReports = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM defect_reports WHERE reported_by = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
$stmt->execute([$userId]);
$weekReports = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM defect_reports WHERE reported_by = ?");
$stmt->execute([$userId]);
$totalReports = (int)$stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Defekt melden - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--r:12px;--r-lg:16px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.main{max-width:800px;margin:0 auto;padding:28px 32px 60px}

.page-head{margin:0 0 24px}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.blocked{background:var(--surface);border:2px solid var(--amber);border-radius:var(--r-lg);padding:40px 32px;text-align:center;margin:40px 0 0}
.blocked-icon{width:64px;height:64px;margin:0 auto 20px;background:var(--amber-light);border-radius:16px;display:flex;align-items:center;justify-content:center}
.blocked-icon svg{width:32px;height:32px;stroke:var(--amber-dark)}
.blocked-title{font-size:20px;font-weight:800;margin:0 0 8px}
.blocked-text{font-size:14px;color:var(--text-sec);line-height:1.6;margin:0 0 20px;max-width:450px;margin-left:auto;margin-right:auto}
.blocked-back{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:var(--amber);color:#fff;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600}

.tabs{display:flex;gap:4px;margin:0 0 24px;padding:4px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r)}
.tab{flex:1;padding:12px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;background:transparent;color:var(--text-sec);transition:all .2s;text-align:center}
.tab.active{background:var(--red);color:#fff}

.stats{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin:0 0 24px}
.stat{padding:18px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);text-align:center}
.stat-val{font-size:28px;font-weight:800;letter-spacing:-.5px}
.stat-label{font-size:12px;color:var(--text-muted);font-weight:600;margin:4px 0 0}

.card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px;margin:0 0 20px}
.card-title{font-size:18px;font-weight:800;margin:0 0 4px}
.card-sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}
.form-group{margin:0 0 20px}
.form-group label{display:block;font-size:13px;font-weight:600;margin:0 0 8px}
.form-group label .required{color:var(--red);margin-left:3px}
.form-control{width:100%;padding:14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:all .2s}
.form-control:focus{outline:none;border-color:var(--red);box-shadow:0 0 0 3px rgba(220,38,38,.08)}
textarea.form-control{min-height:80px;resize:vertical}
.scan-input{font-family:monospace;font-size:18px;font-weight:700;letter-spacing:.5px}

.zone-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
.zone-btn{padding:14px 10px;border:2px solid var(--border);border-radius:var(--r);cursor:pointer;background:var(--surface);font-family:inherit;font-weight:700;color:var(--text-sec);transition:all .15s;text-align:center;display:flex;flex-direction:column;align-items:center;gap:4px}
.zone-btn:hover{border-color:var(--primary);background:var(--primary-light);color:var(--primary-dark)}
.zone-btn.is-home{border-style:dashed;border-color:var(--primary);color:var(--primary-dark)}
.zone-btn.active{border-color:var(--primary);background:var(--primary);color:#fff;border-style:solid;transform:translateY(-1px);box-shadow:0 4px 10px rgba(37,99,235,.25)}
.zone-btn.is-home.active{color:#fff}
.zone-btn-code{font-size:11px;opacity:.6;font-weight:700;letter-spacing:.5px}
.zone-btn-name{font-size:13px;font-weight:700}
.zone-btn.active .zone-btn-code{opacity:.8}

.cat-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.cat-btn{padding:14px;border:2px solid var(--border);border-radius:var(--r);cursor:pointer;background:var(--surface);font-family:inherit;font-size:13px;font-weight:600;color:var(--text-sec);transition:all .2s;text-align:left;display:flex;align-items:center;gap:10px}
.cat-btn:hover{border-color:var(--red);background:var(--red-light)}
.cat-btn.active{border-color:var(--red);background:var(--red);color:#fff}
.cat-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:var(--border-light)}
.cat-btn.active .cat-icon{background:rgba(255,255,255,.2)}
.cat-icon svg{width:16px;height:16px}

.btn-submit{width:100%;padding:16px;font-size:16px;font-weight:700;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;background:linear-gradient(135deg,#dc2626,#991b1b);color:#fff;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:10px}
.btn-submit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 4px 14px rgba(220,38,38,.3)}
.btn-submit:disabled{opacity:.5;cursor:not-allowed}

.alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
.alert.show{display:flex}
.alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
.alert-success{background:var(--green-light);color:var(--green-dark);border:1px solid #a7f3d0}

.feed-item{display:flex;gap:14px;padding:16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);margin:0 0 10px;border-left:3px solid var(--red)}
.feed-icon{width:40px;height:40px;background:var(--red-light);border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.feed-icon svg{width:18px;height:18px;stroke:var(--red)}
.feed-title{font-size:14px;font-weight:700;margin:0 0 3px}
.feed-sub{font-size:12px;color:var(--text-sec);line-height:1.5}
.feed-meta{font-size:11px;color:var(--text-muted);margin:6px 0 0;display:flex;gap:12px;flex-wrap:wrap}
.feed-badge{font-size:11px;font-weight:700;padding:3px 10px;border-radius:5px;background:var(--red-light);color:var(--red-dark)}
.feed-zone{font-size:11px;font-weight:700;padding:3px 10px;border-radius:5px;background:var(--primary-light);color:var(--primary-dark)}
.feed-status{font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px}
.feed-status.defekt{background:var(--red-light);color:var(--red-dark)}
.feed-status.reparatur{background:var(--amber-light);color:var(--amber-dark)}
.feed-status.lager{background:var(--green-light);color:var(--green-dark)}

.empty-state{text-align:center;padding:40px 20px;color:var(--text-muted)}
.empty-state svg{width:48px;height:48px;stroke:var(--border);margin:0 0 12px}

@media(max-width:600px){.main{padding:20px 16px}.cat-grid,.zone-grid{grid-template-columns:1fr 1fr}.stats{grid-template-columns:1fr}}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

<div class="page-head">
    <h1>Defekt melden</h1>
    <p>Kaputten Scanner an die Hardwarebox melden</p>
</div>

<?php if ($isKoordinator && !$myZone): ?>
<div class="blocked">
    <div class="blocked-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    </div>
    <div class="blocked-title">Du bist keiner Zone zugeordnet</div>
    <div class="blocked-text">
        Um Defekte melden zu können, muss dir zuerst eine Zone (dein Versandbüro) zugewiesen werden. Der Admin in der Hardwarebox kann dir eine Zone zuweisen.<br><br>
        Kontakt: <a href="mailto:Syurdaku@ford.com" style="color:var(--amber-dark);font-weight:700;text-decoration:underline">Syurdaku@ford.com</a>
    </div>
    <a href="index.php" class="blocked-back">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        Zurück zum Dashboard
    </a>
</div>

<?php else: ?>

<div class="tabs">
    <button class="tab active" data-tab="melden">Defekt melden</button>
    <button class="tab" data-tab="meine">Meine Meldungen</button>
</div>

<div id="tab-melden">

<div class="stats">
    <div class="stat"><div class="stat-val" style="color:var(--red)"><?= $todayReports ?></div><div class="stat-label">Heute gemeldet</div></div>
    <div class="stat"><div class="stat-val" style="color:var(--amber)"><?= $weekReports ?></div><div class="stat-label">Diese Woche</div></div>
    <div class="stat"><div class="stat-val" style="color:var(--text)"><?= $totalReports ?></div><div class="stat-label">Gesamt</div></div>
</div>

<div class="card">
    <div class="card-title">Defekten Scanner melden</div>
    <div class="card-sub">
        <?php if ($isKoordinator): ?>
            Scanner-Barcode scannen, Zone auswählen, Defekt-Kategorie wählen und absenden. Deine eigene Zone ist markiert – wähle bewusst die Zone aus, in der du gerade arbeitest (beim Vertreten die andere Zone).
        <?php else: ?>
            Scanner-Barcode scannen, Zone auswählen, Defekt-Kategorie wählen und absenden.
        <?php endif; ?>
    </div>

    <div class="alert alert-error" id="alertError"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;flex-shrink:0"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span></span></div>
    <div class="alert alert-success" id="alertSuccess"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;flex-shrink:0"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg><span></span></div>

    <div class="form-group">
        <label>Scanner-Barcode (S/N) <span class="required">*</span></label>
        <input type="text" class="form-control scan-input" id="barcodeInput" placeholder="Barcode scannen oder eingeben..." autocomplete="off" autofocus>
    </div>

    <div class="form-group">
        <label>
            Aus welcher Zone kommt der Scanner? <span class="required">*</span>
            <?php if ($isKoordinator): ?>
                <span style="font-weight:400;color:var(--text-muted)">(bitte bewusst wählen – deine Zone ist markiert)</span>
            <?php endif; ?>
        </label>
        <div class="zone-grid" id="zoneGrid">
            <?php foreach ($zones as $z): ?>
                <?php $isHome = $isKoordinator && $myZone && (int)$myZone['id'] === (int)$z['id']; ?>
                <button type="button" class="zone-btn<?= $isHome ? ' is-home' : '' ?>" data-zone-id="<?= $z['id'] ?>" data-zone-name="<?= htmlspecialchars($z['name']) ?>"<?= $isHome ? ' title="Deine zugewiesene Zone"' : '' ?>>
                    <span class="zone-btn-code"><?= htmlspecialchars($z['code']) ?></span>
                    <span class="zone-btn-name"><?= htmlspecialchars($z['name']) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="form-group">
        <label>Defekt-Kategorie <span class="required">*</span></label>
        <div class="cat-grid" id="catGrid">
            <button type="button" class="cat-btn" data-cat="Bildschirm defekt"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div>Bildschirm defekt</button>
            <button type="button" class="cat-btn" data-cat="Taste klemmt"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M6 8h.01M10 8h.01M14 8h.01M18 8h.01M6 12h.01M10 12h.01M14 12h.01M18 12h.01M6 16h12"/></svg></div>Taste klemmt</button>
            <button type="button" class="cat-btn" data-cat="Akku defekt"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="6" width="18" height="12" rx="2"/><line x1="23" y1="13" x2="23" y2="11"/><path d="M6 10v4M10 10v4"/></svg></div>Akku defekt</button>
            <button type="button" class="cat-btn" data-cat="Scanner liest nicht"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="4" y1="4" x2="20" y2="20" style="stroke:var(--red)"/></svg></div>Scanner liest nicht</button>
            <button type="button" class="cat-btn" data-cat="Gehäuse beschädigt"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>Gehäuse beschädigt</button>
            <button type="button" class="cat-btn" data-cat="Sonstiges"><div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>Sonstiges</button>
        </div>
    </div>

    <div class="form-group">
        <label>Beschreibung <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
        <textarea class="form-control" id="descInput" placeholder="Was genau ist kaputt?"></textarea>
    </div>

    <button class="btn-submit" id="btnSubmit" disabled>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        Defekt melden
    </button>
</div>

<div id="todayFeed" style="margin:24px 0 0">
    <div style="font-size:15px;font-weight:700;margin:0 0 14px">Heute gemeldet</div>
    <div id="feedList"></div>
</div>

</div>

<div id="tab-meine" style="display:none">
    <div style="font-size:18px;font-weight:800;margin:0 0 6px">Meine Meldungen</div>
    <div style="font-size:13px;color:var(--text-sec);margin:0 0 20px">Alle von dir gemeldeten Defekte</div>
    <div id="myReportsList"><div style="text-align:center;padding:30px;color:var(--text-muted)">Lade...</div></div>
</div>

<?php endif; ?>

</main>

<?php if (!($isKoordinator && !$myZone)): ?>
<script>
var selectedCat = '';
var isKoordinator = <?= $isKoordinator ? 'true' : 'false' ?>;
var selectedZoneId = null;

document.querySelectorAll('.tab').forEach(function(tab) {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.tab').forEach(function(t) { t.classList.remove('active'); });
        this.classList.add('active');
        var t = this.dataset.tab;
        document.getElementById('tab-melden').style.display = t === 'melden' ? 'block' : 'none';
        document.getElementById('tab-meine').style.display = t === 'meine' ? 'block' : 'none';
        if (t === 'meine') loadMyReports();
        if (t === 'melden') document.getElementById('barcodeInput').focus();
    });
});

document.querySelectorAll('.zone-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.zone-btn').forEach(function(b) { b.classList.remove('active'); });
        this.classList.add('active');
        selectedZoneId = this.dataset.zoneId;
        checkReady();
    });
});

document.querySelectorAll('.cat-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.cat-btn').forEach(function(b) { b.classList.remove('active'); });
        this.classList.add('active');
        selectedCat = this.dataset.cat;
        checkReady();
    });
});

var barcodeInput = document.getElementById('barcodeInput');
barcodeInput.addEventListener('input', checkReady);
barcodeInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); doSubmit(); } });

function checkReady() {
    var bc = barcodeInput.value.trim();
    var ready = bc && selectedCat && selectedZoneId;
    document.getElementById('btnSubmit').disabled = !ready;
}

document.getElementById('btnSubmit').addEventListener('click', doSubmit);

function doSubmit() {
    var bc = barcodeInput.value.trim();
    if (!bc || !selectedCat || !selectedZoneId) return;

    hideAlerts();
    document.getElementById('btnSubmit').disabled = true;

    var fd = new FormData();
    fd.append('api', 'report_defect');
    fd.append('barcode', bc);
    fd.append('category', selectedCat);
    fd.append('zone_id', selectedZoneId);
    fd.append('description', document.getElementById('descInput').value.trim());

    fetch('defekt_melden.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            document.getElementById('btnSubmit').disabled = false;
            if (res.error) { showError(res.error); return; }
            var d = res.device;
            var createdText = res.created ? ' (neu angelegt)' : '';
            showSuccess(d.barcode + ' – ' + res.category + ' aus ' + res.zone + createdText);
            addFeedEntry(d, res.category, res.zone, res.created);
            barcodeInput.value = '';
            document.getElementById('descInput').value = '';
            document.querySelectorAll('.cat-btn').forEach(function(b) { b.classList.remove('active'); });
            selectedCat = '';
            document.querySelectorAll('.zone-btn').forEach(function(b) { b.classList.remove('active'); });
            selectedZoneId = null;
            checkReady();
            barcodeInput.focus();
        })
        .catch(function() { document.getElementById('btnSubmit').disabled = false; showError('Verbindungsfehler'); });
}

function addFeedEntry(device, category, zone, created) {
    var feedList = document.getElementById('feedList');
    var now = new Date();
    var time = now.getHours().toString().padStart(2, '0') + ':' + now.getMinutes().toString().padStart(2, '0');
    var tLbl = device.device_type === 'scanner' ? 'Scanner' : (device.device_type === 'kopfhoerer' ? 'Kopfhörer' : 'Ladegerät');
    var createdTag = created ? ' <span style="background:var(--primary-light);color:var(--primary-dark);font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px">Neu angelegt</span>' : '';
    var html = '<div class="feed-item"><div class="feed-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div><div style="flex:1"><div class="feed-title">' + device.barcode + createdTag + '</div><div class="feed-sub"><span class="feed-badge">' + category + '</span> <span class="feed-zone">' + zone + '</span> ' + tLbl + (device.model ? ' · ' + device.model : '') + '</div><div class="feed-meta"><span>' + time + '</span></div></div></div>';
    feedList.insertAdjacentHTML('afterbegin', html);
}

function loadMyReports() {
    var fd = new FormData(); fd.append('api', 'my_reports');
    fetch('defekt_melden.php', { method: 'POST', body: fd }).then(function(r) { return r.json(); }).then(function(res) {
        var list = document.getElementById('myReportsList');
        if (!res.reports || !res.reports.length) {
            list.innerHTML = '<div class="empty-state"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg><p>Noch keine Meldungen</p></div>';
            return;
        }
        var h = '';
        res.reports.forEach(function(r) {
            var date = r.created_at ? r.created_at.substring(0, 10).split('-').reverse().join('.') : '';
            var time = r.created_at ? r.created_at.substring(11, 16) : '';
            var tLbl = r.device_type === 'scanner' ? 'Scanner' : (r.device_type === 'kopfhoerer' ? 'Kopfhörer' : 'Ladegerät');
            var sCls = r.device_status === 'defekt' ? 'defekt' : (r.device_status === 'reparatur' ? 'reparatur' : 'lager');
            var sLbl = { defekt: 'Defekt', reparatur: 'In Reparatur', lager: 'Lager', einsatz: 'Einsatz', ausgemustert: 'Ausgemustert' }[r.device_status] || r.device_status;
            var zoneDisplay = r.zone_name_new || r.zone || '';
            h += '<div class="feed-item"><div class="feed-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div><div style="flex:1"><div class="feed-title">' + r.barcode + ' <span class="feed-status ' + sCls + '">' + sLbl + '</span></div><div class="feed-sub"><span class="feed-badge">' + r.defect_category + '</span>' + (zoneDisplay ? ' <span class="feed-zone">' + zoneDisplay + '</span>' : '') + ' ' + tLbl + (r.model ? ' · ' + r.model : '') + '</div>';
            if (r.description) h += '<div style="font-size:12px;color:var(--text-sec);margin:4px 0 0;font-style:italic">' + r.description + '</div>';
            h += '<div class="feed-meta"><span>' + date + ' ' + time + '</span></div></div></div>';
        });
        list.innerHTML = h;
    });
}

function showError(t) { var e = document.getElementById('alertError'); e.querySelector('span').textContent = t; e.classList.add('show'); }
function showSuccess(t) { var e = document.getElementById('alertSuccess'); e.querySelector('span').textContent = t; e.classList.add('show'); setTimeout(function() { e.classList.remove('show'); }, 4000); }
function hideAlerts() { document.getElementById('alertError').classList.remove('show'); document.getElementById('alertSuccess').classList.remove('show'); }

checkReady();
</script>
<?php endif; ?>
</body>
</html>