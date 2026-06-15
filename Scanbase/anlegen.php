<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'anlegen';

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
    $action = $_POST['api'];

    // Scan identifizieren
    if ($action === 'identify') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $cleaned = cleanBarcode($raw);
        $scanType = detectScanType($raw);

        $pnMatch = findPartNumber($pdo, $raw);
        if (!$pnMatch) $pnMatch = findPartNumber($pdo, $cleaned);
        if ($pnMatch) {
            echo json_encode([
                'type' => 'part_number',
                'part_number' => $pnMatch['part_number'],
                'model' => $pnMatch['model'],
                'manufacturer' => $pnMatch['manufacturer'],
                'device_type' => $pnMatch['device_type'],
                'description' => $pnMatch['description']
            ]);
            exit;
        }

        $device = findDevice($pdo, $raw);
        if ($device) {
            echo json_encode(['type' => 'existing_device', 'device' => $device]);
            exit;
        }

        echo json_encode([
            'type' => $scanType !== 'unknown' ? $scanType : 'unknown',
            'cleaned' => $cleaned,
            'raw' => $raw
        ]);
        exit;
    }

    // Geräte-Barcode prüfen (Schritt 3)
    if ($action === 'check_device_barcode') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $cleaned = fixScannerLayout($raw);
        $stmt = $pdo->prepare("SELECT * FROM devices WHERE barcode = ? OR barcode = ?");
        $stmt->execute([$raw, $cleaned]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($device) {
            echo json_encode(['exists' => true, 'device' => $device]);
        } else {
            $mac = detectMacAddress($raw);
            echo json_encode(['exists' => false, 'cleaned' => $cleaned, 'mac_data' => $mac]);
        }
        exit;
    }

    // Gerät anlegen (3-Scan)
    if ($action === 'create') {
        $device_barcode = trim($_POST['device_barcode'] ?? '');
        $serial = trim($_POST['serial_number'] ?? '');
        $type = $_POST['device_type'] ?? 'scanner';
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $zone_id = (int)($_POST['zone_id'] ?? 0) ?: null;

        $device_barcode = fixScannerLayout($device_barcode);
        if (!$device_barcode) { echo json_encode(['error' => 'Kein Geräte-Barcode']); exit; }
        if (!$serial) { echo json_encode(['error' => 'Keine Seriennummer']); exit; }

        $stmt = $pdo->prepare("SELECT * FROM devices WHERE barcode = ?");
        $stmt->execute([$device_barcode]);
        if ($stmt->fetch()) { echo json_encode(['error' => 'Geräte-Barcode existiert bereits']); exit; }

        $existing = findDevice($pdo, $serial);
        if ($existing) { echo json_encode(['error' => 'Seriennummer existiert bereits (' . $existing['barcode'] . ')']); exit; }

        $zoneName = '';
        if ($zone_id) {
            $zStmt = $pdo->prepare("SELECT name FROM zones WHERE id = ? AND active = 1");
            $zStmt->execute([$zone_id]);
            $zoneName = $zStmt->fetchColumn();
            if ($zoneName === false) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }
        }

        $stmt = $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, notes, zone_id) VALUES (?, ?, ?, ?, ?, ?, 'lager', ?, ?)");
        $stmt->execute([$device_barcode, $serial, $part_number ?: null, $type, $model, $manufacturer, $notes, $zone_id]);
        $id = $pdo->lastInsertId();

        $angelegtDetails = "Neues Gerät eingebucht. Modell: $model, P/N: $part_number, S/N: $serial";
        if ($zoneName) $angelegtDetails .= ", Zone: $zoneName";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', ?)")
            ->execute([$id, $angelegtDetails]);
        if ($zoneName) {
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")
                ->execute([$id, "Zone: $zoneName"]);
        }

        $stmt2 = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $stmt2->execute([$id]);
        echo json_encode(['success' => true, 'device' => $stmt2->fetch(PDO::FETCH_ASSOC)]);
        exit;
    }

    // Schnell-Erfassung
    if ($action === 'quick_create') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $barcode = fixScannerLayout($raw);
        $status = $_POST['status'] ?? 'lager';
        if (!in_array($status, ['neu','lager','defekt'])) $status = 'lager';
        $zone_id = (int)($_POST['zone_id'] ?? 0) ?: null;

        // Nur die Part Number gescannt (bei allen Geräten gleich) -> Hinweis geben
        $dlParts = datalogicParts();
        if (isset($dlParts[$barcode])) {
            echo json_encode(['error' => 'Das ist nur die Part Number (' . $barcode . ' = ' . $dlParts[$barcode]['model'] . '), die bei allen Geräten gleich ist. Bitte den unteren Barcode „Part Number - Serial Number" scannen.']);
            exit;
        }

        // Datalogic Kombi-Barcode (PartNumber-Serial) erkennen
        $dl = detectDatalogic($raw);

        // Eindeutigkeit über die echte Geräte-ID prüfen (bei Datalogic = Seriennummer)
        $lookupValue = $dl ? $dl['serial'] : $raw;
        $existing = findDevice($pdo, $lookupValue);
        if ($existing) { echo json_encode(['error' => 'Gerät existiert bereits: ' . $existing['barcode'] . ' (' . ($existing['model'] ?: '–') . ')']); exit; }

        $zoneName = '';
        if ($zone_id) {
            $zStmt = $pdo->prepare("SELECT name FROM zones WHERE id = ? AND active = 1");
            $zStmt->execute([$zone_id]);
            $zoneName = $zStmt->fetchColumn();
            if ($zoneName === false) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }
        }

        $mac = detectMacAddress($barcode);
        if ($dl) {
            $barcode = $dl['barcode'];          // Seriennummer = eindeutige Geräte-ID
            $serialNumber = $dl['serial'];
            $type = $dl['device_type'];
            $model = $dl['model'];
            $manufacturer = $dl['manufacturer'];
            $part_number = $dl['part_number'];
        } elseif ($mac) {
            $serialNumber = $barcode;
            $type = $mac['device_type'];
            $model = $mac['model'];
            $manufacturer = $mac['manufacturer'];
            $part_number = $mac['part_number'];
        } else {
            $serialNumber = $barcode;
            $type = $_POST['device_type'] ?? 'scanner';
            $model = trim($_POST['model'] ?? '');
            $manufacturer = trim($_POST['manufacturer'] ?? '');
            $part_number = trim($_POST['part_number'] ?? '');
        }

        $stmt = $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, zone_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$barcode, $serialNumber, $part_number ?: null, $type, $model, $manufacturer, $status, $zone_id]);
        $id = $pdo->lastInsertId();

        $statusText = $status === 'defekt' ? 'Als defekt erfasst' : 'Ins Lager eingebucht';
        $angelegtDetails = "$statusText. Modell: $model";
        if ($zoneName) $angelegtDetails .= ", Zone: $zoneName";
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', ?)")
            ->execute([$id, $angelegtDetails]);
        if ($zoneName) {
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")
                ->execute([$id, "Zone: $zoneName"]);
        }

        $stmt2 = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $stmt2->execute([$id]);
        echo json_encode(['success' => true, 'device' => $stmt2->fetch(PDO::FETCH_ASSOC), 'auto_detected' => ($dl || $mac) ? true : false]);
        exit;
    }

    // Manuell anlegen (ohne Scan)
    if ($action === 'manual_create') {
        $serial = trim($_POST['serial_number'] ?? '');
        if ($serial === '') { echo json_encode(['error' => 'Bitte Seriennummer eingeben']); exit; }
        $barcodeIn = trim($_POST['barcode'] ?? '');
        $barcode = fixScannerLayout($barcodeIn !== '' ? $barcodeIn : $serial);
        $serial = fixScannerLayout($serial);
        $device_type = $_POST['device_type'] ?? 'scanner';
        if (!in_array($device_type, ['scanner','kopfhoerer','ladegeraet'])) $device_type = 'scanner';
        $status = $_POST['status'] ?? 'lager';
        if (!in_array($status, ['neu','lager','defekt'])) $status = 'lager';
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        $zone_id = (int)($_POST['zone_id'] ?? 0) ?: null;

        // Eindeutigkeit prüfen (Barcode + Seriennummer)
        $existing = findDevice($pdo, $barcode);
        if (!$existing && $serial !== $barcode) $existing = findDevice($pdo, $serial);
        if ($existing) { echo json_encode(['error' => 'Gerät existiert bereits: ' . $existing['barcode'] . ' (' . ($existing['model'] ?: '–') . ')']); exit; }

        $zoneName = '';
        if ($zone_id) {
            $zStmt = $pdo->prepare("SELECT name FROM zones WHERE id = ? AND active = 1");
            $zStmt->execute([$zone_id]);
            $zoneName = $zStmt->fetchColumn();
            if ($zoneName === false) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }
        }

        $stmt = $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, zone_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$barcode, $serial, $part_number ?: null, $device_type, $model ?: null, $manufacturer ?: null, $status, $zone_id]);
        $id = $pdo->lastInsertId();

        $statusText = $status === 'defekt' ? 'Als defekt erfasst' : ($status === 'neu' ? 'Als neu (ungenutzt) erfasst' : 'Ins Lager eingebucht');
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', ?)")
            ->execute([$id, $statusText . ' (manuell). Modell: ' . ($model ?: '–')]);
        if ($zoneName) {
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")
                ->execute([$id, "Zone: $zoneName"]);
        }

        $stmt2 = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $stmt2->execute([$id]);
        echo json_encode(['success' => true, 'device' => $stmt2->fetch(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$totalLager = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'lager'")->fetchColumn();
$todayCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$zones = $pdo->query("SELECT id, name FROM zones WHERE active = 1 ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Neues Gerät anlegen - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--tr:.2s cubic-bezier(.4,0,.2,1)}
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}
        .header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
        .logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none;letter-spacing:-.3px}
        .logo-icon{width:36px;height:36px;background:linear-gradient(135deg,#3b82f6,#2563eb);border-radius:10px;display:flex;align-items:center;justify-content:center}
        .logo-icon svg{width:18px;height:18px;stroke:#fff}
        .header-nav{display:flex;gap:4px}
        .header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all var(--tr)}
        .header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
        .header-right{display:flex;align-items:center;gap:16px}
        .header-time{color:rgba(255,255,255,.4);font-size:13px}
        .header-divider{width:1px;height:24px;background:rgba(255,255,255,.1)}
        .header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600}
        .user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}
        .main{max-width:900px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-head{margin:0 0 28px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 6px}
        .page-head p{font-size:14px;color:var(--text-sec)}
        .stepper{display:flex;align-items:center;gap:0;margin:0 0 28px;padding:18px 24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg)}
        .step{display:flex;align-items:center;gap:10px;flex:1}
        .step-num{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;background:var(--border-light);color:var(--text-muted);transition:all .3s;flex-shrink:0}
        .step.active .step-num{background:var(--primary);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .step.done .step-num{background:var(--green);color:#fff}
        .step-label{font-size:12px;font-weight:600;color:var(--text-muted);transition:color .3s}
        .step.active .step-label{color:var(--text)}
        .step.done .step-label{color:var(--green-dark)}
        .step-line{flex:0 0 auto;width:40px;height:2px;background:var(--border-light);margin:0 4px;border-radius:2px;transition:background .3s}
        .step-line.done{background:var(--green)}
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px}
        .flow-card{display:none}
        .flow-card.active{display:block;animation:fadeUp .3s ease}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .card h2{font-size:17px;font-weight:700;margin:0 0 4px}
        .card .sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}
        .scan-group{margin:0 0 20px}
        .scan-group>label{display:block;font-size:13px;font-weight:600;margin:0 0 8px}
        .scan-wrap{position:relative}
        .scan-input{width:100%;padding:14px 50px 14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}
        .scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .scan-input::placeholder{color:var(--text-muted);font-weight:400}
        .scan-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .scan-icon svg{width:20px;height:20px}
        .scan-hint{font-size:12px;color:var(--text-muted);margin:8px 0 0;line-height:1.5}
        .scan-hint strong{color:var(--text-sec)}
        .det-box{padding:18px;border-radius:var(--r);margin:0 0 20px;display:none}
        .det-box.show{display:block}
        .det-box.ok{background:var(--green-light);border:1px solid #a7f3d0}
        .det-box.warn{background:var(--amber-light);border:1px solid #fde68a}
        .det-box.info{background:var(--primary-light);border:1px solid #bfdbfe}
        .det-header{display:flex;align-items:center;gap:10px;margin:0 0 10px}
        .det-icon{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .det-icon svg{width:16px;height:16px}
        .det-title{font-size:14px;font-weight:700}
        .det-sub{font-size:12px;color:var(--text-sec)}
        .det-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px}
        .det-item{font-size:12px}
        .det-item-label{color:var(--text-muted);font-weight:500}
        .det-item-value{font-weight:700;margin:2px 0 0}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:0 0 16px}
        .form-group{margin:0 0 16px}
        .form-group label{display:block;font-size:13px;font-weight:600;margin:0 0 8px}
        .form-group label span{font-weight:400;color:var(--text-muted)}
        .form-control{width:100%;padding:12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}
        .form-control:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .form-control:disabled{background:var(--border-light);color:var(--text-sec)}
        select.form-control{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .btn-primary:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
        .btn-success{background:linear-gradient(135deg,#059669,#047857);color:#fff;box-shadow:0 2px 8px rgba(5,150,105,.25)}
        .btn-success:hover{transform:translateY(-1px)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover)}
        .btn svg{width:16px;height:16px}
        .btn-row{display:flex;gap:12px;margin:24px 0 0}
        .alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
        .alert.show{display:flex}
        .alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert-success{background:var(--green-light);color:var(--green-dark);border:1px solid #a7f3d0}
        .alert svg{width:18px;height:18px;flex-shrink:0}
        .success-screen{text-align:center;padding:20px 0}
        .success-icon{width:64px;height:64px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px}
        .success-icon svg{width:32px;height:32px;stroke:var(--green)}
        .success-screen h2{font-size:20px;font-weight:800;margin:0 0 6px}
        .success-screen p{font-size:13px;color:var(--text-sec)}
        .success-detail{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);margin:16px 0;font-size:13px;font-weight:700}
        .layout{display:grid;grid-template-columns:1fr 280px;gap:24px}
        .sidebar-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px;margin:0 0 20px}
        .sidebar-card h4{font-size:14px;font-weight:700;margin:0 0 16px}
        .sb-stat{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface-hover);border-radius:var(--r);margin:0 0 10px}
        .sb-stat:last-child{margin:0}
        .sb-stat-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .sb-stat-icon svg{width:20px;height:20px}
        .sb-stat-label{font-size:12px;color:var(--text-muted)}
        .sb-stat-value{font-size:18px;font-weight:800;margin:2px 0 0}
        .spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;display:none}
        @keyframes spin{to{transform:rotate(360deg)}}
        .tab-bar{display:flex;gap:4px;margin:0 0 20px;padding:4px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r)}
        .tab-btn{flex:1;padding:10px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;transition:all .2s;background:transparent;color:var(--text-sec)}
        .tab-btn.active{background:var(--primary);color:#fff}
        @media(max-width:900px){.layout{grid-template-columns:1fr}.main{padding:24px 20px 40px}.header{padding:0 20px}}
        @media(max-width:600px){.form-row{grid-template-columns:1fr}.header-nav{display:none}.stepper{padding:14px 16px}.step-label{display:none}.step-line{width:20px}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">
<?php include 'includes/sidebar.php'; ?>
<main class="main">
    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>
    <div class="page-head"><h1>Neues Gerät anlegen</h1><p>Vollständig mit Verpackung oder Schnell-Erfassung am Gerät</p></div>
    <div class="layout"><div>

        <!-- Tab Bar -->
        <div class="tab-bar">
            <button class="tab-btn active" data-tab="full">Vollständig (3 Scans)</button>
            <button class="tab-btn" data-tab="quick">Schnell-Erfassung</button>
            <button class="tab-btn" data-tab="manual">Manuell (ohne Scan)</button>
        </div>

        <!-- ===== SCHNELL-ERFASSUNG ===== -->
        <div id="tab-quick" style="display:none">
            <div class="card">
                <h2>Schnell-Erfassung</h2>
                <p class="sub">Barcode am Gerät scannen, wird automatisch erkannt und angelegt.</p>
                <div class="alert alert-error" id="alertQuick"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alertQuickText"></span></div>
                <div class="form-row" style="margin:0 0 20px">
                    <div class="form-group" style="margin:0">
                        <label>Status</label>
                        <select class="form-control" id="quickStatus">
                            <option value="defekt">Defekt</option>
                            <option value="lager">Lager</option>
                            <option value="neu">Neu (ungenutzt)</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label>Gerätetyp (falls nicht erkannt)</label>
                        <select class="form-control" id="quickType">
                            <option value="kopfhoerer">Kopfhörer</option>
                            <option value="scanner">Scanner</option>
                            <option value="ladegeraet">Ladegerät</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin:0 0 20px">
                    <label>Zone <span>(optional)</span></label>
                    <select class="form-control" id="quickZone">
                        <option value="">– Keine Zone –</option>
                        <?php foreach ($zones as $z): ?>
                        <option value="<?= $z['id'] ?>"><?= htmlspecialchars($z['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="scan-group">
                    <label>Geräte-Barcode scannen</label>
                    <div class="scan-wrap">
                        <input type="text" class="scan-input" id="quickBarcode" placeholder="Barcode am Gerät scannen...">
                        <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
                    </div>
                    <p class="scan-hint">MAC-Adresse (12 Hex-Zeichen) wird automatisch als <strong>HS3100 / Zebra / Kopfhörer</strong> erkannt.</p>
                </div>
                <div id="quickLog"></div>
            </div>
        </div>

        <!-- ===== MANUELL (ohne Scan) ===== -->
        <div id="tab-manual" style="display:none">
            <div class="card">
                <h2>Manuell anlegen</h2>
                <p class="sub">Gerät ohne Scanner anlegen – Seriennummer und Daten einfach eintippen.</p>
                <div class="alert alert-error" id="alertManual"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alertManualText"></span></div>
                <div class="alert alert-success" id="successManual"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg><span id="successManualText"></span></div>
                <div class="form-row">
                    <div class="form-group"><label>Gerätetyp</label>
                        <select class="form-control" id="mType">
                            <option value="scanner">Scanner</option>
                            <option value="kopfhoerer">Kopfhörer</option>
                            <option value="ladegeraet">Ladegerät</option>
                        </select>
                    </div>
                    <div class="form-group"><label>Status</label>
                        <select class="form-control" id="mStatus">
                            <option value="lager">Lager</option>
                            <option value="neu">Neu (ungenutzt)</option>
                            <option value="defekt">Defekt</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Seriennummer <span>(Pflicht)</span></label>
                    <input type="text" class="form-control" id="mSerial" placeholder="z.B. G23M46417" autocomplete="off">
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Modell <span>(optional)</span></label>
                        <input type="text" class="form-control" id="mModel" placeholder="z.B. Skorpio X5">
                    </div>
                    <div class="form-group"><label>Hersteller <span>(optional)</span></label>
                        <input type="text" class="form-control" id="mMfr" placeholder="z.B. Datalogic">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Teilenummer / P/N <span>(optional)</span></label>
                        <input type="text" class="form-control" id="mPart" placeholder="z.B. 943500046">
                    </div>
                    <div class="form-group"><label>Zone <span>(optional)</span></label>
                        <select class="form-control" id="mZone">
                            <option value="">– Keine Zone –</option>
                            <?php foreach ($zones as $z): ?>
                            <option value="<?= $z['id'] ?>"><?= htmlspecialchars($z['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Geräte-Barcode <span>(optional – leer = Seriennummer wird verwendet)</span></label>
                    <input type="text" class="form-control" id="mBarcode" placeholder="Nur falls abweichend von der Seriennummer">
                </div>
                <div class="btn-row">
                    <button class="btn btn-success" id="mCreateBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Gerät anlegen<div class="spinner" id="mSpinner"></div></button>
                </div>
                <div id="manualLog" style="margin:16px 0 0"></div>
            </div>
        </div>

        <!-- ===== VOLLSTÄNDIG (3 Scans) ===== -->
        <div id="tab-full">
        <!-- Stepper -->
        <div class="stepper">
            <div class="step active" data-step="1"><div class="step-num">1</div><span class="step-label">P/N scannen</span></div>
            <div class="step-line" id="line1"></div>
            <div class="step" data-step="2"><div class="step-num">2</div><span class="step-label">S/N scannen</span></div>
            <div class="step-line" id="line2"></div>
            <div class="step" data-step="3"><div class="step-num">3</div><span class="step-label">Geräte-Barcode</span></div>
            <div class="step-line" id="line3"></div>
            <div class="step" data-step="4"><div class="step-num">4</div><span class="step-label">Fertig</span></div>
        </div>

        <!-- STEP 1: P/N -->
        <div class="card flow-card active" id="card1">
            <h2>Schritt 1: Part Number scannen</h2>
            <p class="sub">Scannen Sie den P/N Barcode auf der Verpackung.</p>
            <div class="alert alert-error" id="alert1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert1Text"></span></div>
            <div class="scan-group"><label>Barcode (P/N)</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanPN" placeholder="Part Number Barcode scannen..." autofocus><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div></div>
            <div class="det-box ok" id="detPN"><div class="det-header"><div class="det-icon" style="background:var(--green)"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div><div><div class="det-title" id="d1Model">–</div><div class="det-sub" id="d1Desc">–</div></div></div><div class="det-grid"><div class="det-item"><div class="det-item-label">Hersteller</div><div class="det-item-value" id="d1Mfr">–</div></div><div class="det-item"><div class="det-item-label">P/N</div><div class="det-item-value" id="d1PN">–</div></div><div class="det-item"><div class="det-item-label">Typ</div><div class="det-item-value" id="d1Type">–</div></div></div></div>
            <div id="manualForm" style="display:none"><div style="padding:14px 18px;background:var(--amber-light);border:1px solid #fde68a;border-radius:var(--r);margin:0 0 16px;font-size:13px;color:var(--amber-dark);font-weight:500">P/N nicht erkannt – bitte manuell eingeben.</div><div class="form-row"><div class="form-group" style="margin:0"><label>Gerätetyp</label><select class="form-control" id="manType"><option value="scanner">Scanner</option><option value="kopfhoerer">Kopfhörer</option><option value="ladegeraet">Ladegerät</option></select></div><div class="form-group" style="margin:0"><label>Hersteller</label><input type="text" class="form-control" id="manMfr" placeholder="z.B. Datalogic, Zebra..."></div></div><div class="form-group"><label>Modell</label><input type="text" class="form-control" id="manModel" placeholder="z.B. Skorpio X5, HS3100..."></div></div>
            <div class="btn-row" id="btnRow1" style="display:none"><button class="btn btn-primary" id="btnTo2">Weiter zu S/N<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button></div>
        </div>

        <!-- STEP 2: S/N -->
        <div class="card flow-card" id="card2">
            <h2>Schritt 2: Serial Number scannen</h2>
            <p class="sub">Scannen Sie den S/N Barcode auf der Verpackung.</p>
            <div class="alert alert-error" id="alert2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert2Text"></span></div>
            <div style="padding:14px 18px;background:var(--green-light);border:1px solid #a7f3d0;border-radius:var(--r);margin:0 0 20px;font-size:13px" id="s2Info"></div>
            <div class="scan-group"><label>Barcode (S/N)</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanSN" placeholder="Serial Number Barcode scannen..."><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div></div>
            <div class="det-box info" id="detSN"></div>
            <div class="btn-row"><button class="btn btn-secondary" id="btnBack2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button><button class="btn btn-primary" id="btnTo3" disabled>Weiter zu Geräte-Barcode<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button></div>
        </div>

        <!-- STEP 3: Geräte-Barcode -->
        <div class="card flow-card" id="card3">
            <h2>Schritt 3: Geräte-Barcode scannen</h2>
            <p class="sub">Scannen Sie den Barcode direkt am Gerät, oder überspringen wenn das Gerät noch verpackt ist.</p>
            <div class="alert alert-error" id="alert3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert3Text"></span></div>
            <div style="padding:14px 18px;background:var(--green-light);border:1px solid #a7f3d0;border-radius:var(--r);margin:0 0 20px;font-size:13px" id="s3Info"></div>
            <div class="scan-group"><label>Geräte-Barcode</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanDevice" placeholder="Barcode am Gerät scannen..."><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div><p class="scan-hint">Das ist der Barcode auf dem <strong>Gerät selbst</strong>, nicht auf der Verpackung.</p></div>
            <div style="padding:12px 18px;background:var(--amber-light);border:1px solid #fde68a;border-radius:var(--r);margin:0 0 20px;font-size:13px;color:var(--amber-dark);display:flex;align-items:center;gap:10px;cursor:pointer" id="btnSkipBarcode">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;flex-shrink:0"><path d="M13 17l5-5-5-5M6 17l5-5-5-5"/></svg>
                <div><span style="font-weight:700">Überspringen</span> – Gerät ist noch verpackt? Die S/N wird als Barcode verwendet. Geräte-Barcode kann später nachgetragen werden.</div>
            </div>
            <div class="det-box info" id="detDevice"></div>
            <div class="form-row">
                <div class="form-group" style="margin:0">
                    <label>Zone <span>(optional)</span></label>
                    <select class="form-control" id="deviceZone">
                        <option value="">– Keine Zone –</option>
                        <?php foreach ($zones as $z): ?>
                        <option value="<?= $z['id'] ?>"><?= htmlspecialchars($z['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0"><label>Notizen <span>(optional)</span></label><input type="text" class="form-control" id="deviceNotes" placeholder="Optionale Notiz..."></div>
            </div>
            <div class="btn-row"><button class="btn btn-secondary" id="btnBack3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button><button class="btn btn-success" id="btnCreate" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Gerät anlegen<div class="spinner" id="spinner"></div></button></div>
        </div>

        <!-- STEP 4: Erfolg -->
        <div class="card flow-card" id="card4">
            <div class="success-screen">
                <div class="success-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg></div>
                <h2>Gerät angelegt!</h2>
                <p>Das Gerät wurde erfolgreich ins Lager eingebucht.</p>
                <div class="success-detail" id="successInfo"></div>
                <div class="btn-row" style="justify-content:center"><a href="anlegen.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Nächstes Gerät</a><a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a></div>
            </div>
        </div>
        </div><!-- end tab-full -->

    </div>
    <!-- Sidebar -->
    <div>
        <div class="sidebar-card"><h4>Anleitung</h4><div style="font-size:13px;color:var(--text-sec);line-height:1.7"><p style="margin:0 0 12px"><strong style="color:var(--green-dark)">1. P/N</strong> Barcode auf der Verpackung scannen → Modell wird erkannt.</p><p style="margin:0 0 12px"><strong style="color:var(--primary-dark)">2. S/N</strong> Barcode auf der Verpackung scannen → Seriennummer erfasst.</p><p style="margin:0 0 12px"><strong style="color:var(--amber-dark)">3. Geräte-Barcode</strong> am Gerät selbst scannen → wird für Tausch verwendet.</p><p style="margin:0"><strong>Fertig!</strong> Nächstes Gerät scannen.</p></div></div>
        <div class="sidebar-card"><h4>Lager-Status</h4><div class="sb-stat"><div class="sb-stat-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg></div><div><p class="sb-stat-label">Im Lager</p><p class="sb-stat-value"><?= $totalLager ?></p></div></div><div class="sb-stat"><div class="sb-stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></div><div><p class="sb-stat-label">Heute angelegt</p><p class="sb-stat-value"><?= $todayCount ?></p></div></div></div>
    </div></div>
</main>
<script>
(function(){
    var dev={model:'',manufacturer:'',device_type:'scanner',part_number:'',description:''};
    var serialNum='',deviceBarcode='';

    function $(id){return document.getElementById(id)}
    function post(d,cb){var fd=new FormData();for(var k in d)fd.append(k,d[k]);fetch('anlegen.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){alert('Fehler: '+e.message)})}
    function showAlert(id,t){$(id).querySelector('span').textContent=t;$(id).classList.add('show')}
    function hideAlert(id){$(id).classList.remove('show')}
    function goStep(n){
        document.querySelectorAll('.flow-card').forEach(function(c){c.classList.remove('active')});
        $('card'+n).classList.add('active');
        document.querySelectorAll('.step').forEach(function(s,i){s.classList.remove('active','done');if(i+1<n)s.classList.add('done');else if(i+1===n)s.classList.add('active')});
        for(var i=1;i<=3;i++){var l=$('line'+i);if(l){if(i<n)l.classList.add('done');else l.classList.remove('done')}}
    }
    function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}

    // STEP 1: P/N
    $('scanPN').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;e.preventDefault();
        var val=this.value.trim();if(!val)return;
        hideAlert('alert1');$('detPN').classList.remove('show');$('manualForm').style.display='none';$('btnRow1').style.display='none';
        post({api:'identify',barcode:val},function(res){
            $('scanPN').value='';$('scanPN').focus();
            if(res.type==='part_number'){
                dev.model=res.model;dev.manufacturer=res.manufacturer;dev.device_type=res.device_type;dev.part_number=res.part_number;dev.description=res.description||'';
                $('d1Model').textContent=res.model;$('d1Desc').textContent=res.description||'';$('d1Mfr').textContent=res.manufacturer;$('d1PN').textContent=res.part_number;$('d1Type').textContent=typeLabel(res.device_type);
                $('detPN').classList.add('show');$('btnRow1').style.display='flex';
            } else if(res.type==='existing_device'){
                showAlert('alert1','Dieses Gerät existiert bereits: '+res.device.barcode);
            } else {
                dev.part_number=res.cleaned||val;$('manualForm').style.display='block';$('btnRow1').style.display='flex';
            }
        });
    });

    $('btnTo2').addEventListener('click',function(){
        if($('manualForm').style.display==='block'){
            dev.model=$('manModel').value.trim();dev.manufacturer=$('manMfr').value.trim();dev.device_type=$('manType').value;
            if(!dev.model){showAlert('alert1','Bitte Modell eingeben');return}
        }
        $('s2Info').innerHTML='<strong>'+dev.model+'</strong> · '+dev.manufacturer+' · P/N: '+dev.part_number;
        goStep(2);$('scanSN').focus();
    });

    // STEP 2: S/N
    $('scanSN').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;e.preventDefault();
        var val=this.value.trim();if(!val)return;
        hideAlert('alert2');$('detSN').classList.remove('show');$('btnTo3').disabled=true;
        post({api:'identify',barcode:val},function(res){
            $('scanSN').value='';$('scanSN').focus();
            if(res.type==='existing_device'){
                showAlert('alert2','Diese S/N existiert bereits: '+res.device.barcode);
            } else if(res.type==='part_number'){
                showAlert('alert2','Das ist eine P/N, keine S/N. Bitte den S/N Barcode scannen.');
            } else {
                serialNum=res.cleaned||val;
                $('detSN').innerHTML='<div class="det-header"><div class="det-icon" style="background:var(--primary)"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div><div><div class="det-title">S/N: '+serialNum+'</div><div class="det-sub">Seriennummer erkannt</div></div></div>';
                $('detSN').classList.add('show');$('btnTo3').disabled=false;
            }
        });
    });

    $('btnBack2').addEventListener('click',function(){goStep(1);$('scanPN').focus()});
    $('btnTo3').addEventListener('click',function(){
        $('s3Info').innerHTML='<strong>'+dev.model+'</strong> · '+dev.manufacturer+' · S/N: '+serialNum;
        goStep(3);$('scanDevice').focus();
    });

    // STEP 3: Geräte-Barcode
    $('scanDevice').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;e.preventDefault();
        var val=this.value.trim();if(!val)return;
        hideAlert('alert3');$('detDevice').classList.remove('show');$('btnCreate').disabled=true;
        post({api:'check_device_barcode',barcode:val},function(res){
            $('scanDevice').value='';$('scanDevice').focus();
            if(res.exists){
                showAlert('alert3','Dieser Geräte-Barcode ist bereits vergeben: '+res.device.barcode+' ('+res.device.model+')');
            } else {
                deviceBarcode=res.cleaned||val;
                if(res.mac_data&&res.mac_data.is_mac){
                    dev.model=res.mac_data.model;
                    dev.manufacturer=res.mac_data.manufacturer;
                    dev.device_type=res.mac_data.device_type;
                    dev.part_number=res.mac_data.part_number;
                    $('detDevice').innerHTML='<div class="det-header"><div class="det-icon" style="background:var(--green)"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div><div><div class="det-title">'+deviceBarcode+'</div><div class="det-sub">MAC-Adresse erkannt: '+res.mac_data.model+' ('+res.mac_data.manufacturer+') · Kopfhörer</div></div></div>';
                } else {
                    $('detDevice').innerHTML='<div class="det-header"><div class="det-icon" style="background:var(--primary)"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div><div><div class="det-title">Geräte-Barcode: '+deviceBarcode+'</div><div class="det-sub">Frei – kann verwendet werden</div></div></div>';
                }
                $('detDevice').classList.add('show');$('btnCreate').disabled=false;
            }
        });
    });

    $('btnBack3').addEventListener('click',function(){goStep(2);$('scanSN').focus()});

    // Überspringen - S/N als Barcode verwenden
    $('btnSkipBarcode').addEventListener('click',function(){
        deviceBarcode = serialNum;
        $('detDevice').innerHTML='<div class="det-header"><div class="det-icon" style="background:var(--amber)"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:16px;height:16px"><path d="M13 17l5-5-5-5M6 17l5-5-5-5"/></svg></div><div><div class="det-title">Übersprungen – S/N wird verwendet</div><div class="det-sub">Barcode: '+serialNum+' (kann später aktualisiert werden)</div></div></div>';
        $('detDevice').classList.add('show');
        $('btnCreate').disabled=false;
        $('scanDevice').value=serialNum;
    });

    // Anlegen
    $('btnCreate').addEventListener('click',function(){
        if(!deviceBarcode||this.disabled)return;
        hideAlert('alert3');this.disabled=true;$('spinner').style.display='inline-block';
        post({api:'create',device_barcode:deviceBarcode,serial_number:serialNum,device_type:dev.device_type,model:dev.model,manufacturer:dev.manufacturer,part_number:dev.part_number,notes:$('deviceNotes').value,zone_id:$('deviceZone').value},function(res){
            $('btnCreate').disabled=false;$('spinner').style.display='none';
            if(res.error){showAlert('alert3',res.error);return}
            var zoneSel=$('deviceZone');var zoneTxt=zoneSel.value?' · Zone: '+zoneSel.options[zoneSel.selectedIndex].text:'';
            $('successInfo').textContent=deviceBarcode+' – '+dev.model+' (S/N: '+serialNum+')'+zoneTxt;
            goStep(4);
        });
    });
})();

// === Tab Switching ===
document.querySelectorAll('.tab-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.tab-btn').forEach(function(b){b.classList.remove('active')});
        this.classList.add('active');
        var tab=this.dataset.tab;
        document.getElementById('tab-full').style.display=tab==='full'?'block':'none';
        document.getElementById('tab-quick').style.display=tab==='quick'?'block':'none';
        document.getElementById('tab-manual').style.display=tab==='manual'?'block':'none';
        if(tab==='quick')document.getElementById('quickBarcode').focus();
        if(tab==='manual')document.getElementById('mSerial').focus();
    });
});

// === Schnell-Erfassung ===
(function(){
    var count=0;
    var log=document.getElementById('quickLog');

    function showQAlert(t){var a=document.getElementById('alertQuick');a.querySelector('span').textContent=t;a.classList.add('show')}
    function hideQAlert(){document.getElementById('alertQuick').classList.remove('show')}

    function addLogEntry(device,auto){
        count++;
        var typeLabel=device.device_type==='scanner'?'Scanner':(device.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        var statusLabel=device.status==='defekt'?'<span style="color:var(--red);font-weight:700">Defekt</span>':(device.status==='neu'?'<span style="color:#0f766e;font-weight:700">Neu</span>':'<span style="color:var(--green);font-weight:700">Lager</span>');
        var autoTag=auto?'<span style="background:var(--green-light);color:var(--green-dark);font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;margin-left:6px">Auto</span>':'';
        var entry=document.createElement('div');
        entry.style.cssText='display:flex;align-items:center;justify-content:space-between;padding:12px 16px;background:var(--surface-hover);border:1px solid var(--border-light);border-radius:8px;margin:0 0 8px;animation:fadeUp .3s ease';
        entry.innerHTML='<div><span style="font-weight:700;font-size:13px">'+device.barcode+'</span>'+autoTag+'<div style="font-size:12px;color:var(--text-muted);margin:2px 0 0">'+typeLabel+' · '+(device.model||'–')+' · '+(device.manufacturer||'–')+'</div></div><div style="text-align:right">'+statusLabel+'<div style="font-size:11px;color:var(--text-muted);margin:2px 0 0">#'+count+'</div></div>';
        log.insertBefore(entry,log.firstChild);
    }

    document.getElementById('quickBarcode').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;e.preventDefault();
        var val=this.value.trim();if(!val)return;
        hideQAlert();
        var input=this;
        input.value='';input.focus();
        var fd=new FormData();
        fd.append('api','quick_create');
        fd.append('barcode',val);
        fd.append('status',document.getElementById('quickStatus').value);
        fd.append('device_type',document.getElementById('quickType').value);
        fd.append('zone_id',document.getElementById('quickZone').value);
        fetch('anlegen.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            if(res.error){showQAlert(res.error);input.value='';input.focus();return}
            addLogEntry(res.device,res.auto_detected);
            input.value='';input.focus();
        }).catch(function(e){showQAlert('Fehler: '+e.message)});
    });
})();

// === Scan ohne Enter: nach schnellem Scan automatisch auslösen (Feld leert sich danach) ===
function autoScanEnter(input){
    if(!input) return;
    var t=null, lastKey=0, rapid=0;
    input.addEventListener('input',function(){
        clearTimeout(t);
        var now=Date.now();
        if(now-lastKey<40) rapid++; else rapid=0;
        lastKey=now;
        if(rapid>=3){ t=setTimeout(function(){
            input.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true,cancelable:true}));
        },120); }
    });
}
['quickBarcode','scanPN','scanSN','scanDevice'].forEach(function(id){ autoScanEnter(document.getElementById(id)); });

// === Manuell anlegen (ohne Scan) ===
(function(){
    function $(id){return document.getElementById(id)}
    var log = $('manualLog');
    var count = 0;
    function showErr(t){ $('alertManualText').textContent=t; $('alertManual').classList.add('show'); }
    function hideErr(){ $('alertManual').classList.remove('show'); }
    function showOk(t){ var a=$('successManual'); $('successManualText').textContent=t; a.classList.add('show'); setTimeout(function(){a.classList.remove('show')},4000); }
    function addLog(d){
        count++;
        var tl = d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        var e=document.createElement('div');
        e.style.cssText='display:flex;align-items:center;justify-content:space-between;padding:12px 16px;background:var(--surface-hover);border:1px solid var(--border-light);border-radius:8px;margin:0 0 8px;animation:fadeUp .3s ease';
        e.innerHTML='<div><span style="font-weight:700;font-size:13px">'+(d.serial_number||d.barcode)+'</span><div style="font-size:12px;color:var(--text-muted);margin:2px 0 0">'+tl+' · '+(d.model||'–')+' · '+(d.manufacturer||'–')+'</div></div><div style="font-size:11px;color:var(--text-muted)">#'+count+'</div>';
        log.insertBefore(e, log.firstChild);
    }
    function doCreate(){
        hideErr();
        var serial = $('mSerial').value.trim();
        if(!serial){ showErr('Bitte eine Seriennummer eingeben'); $('mSerial').focus(); return; }
        var btn=$('mCreateBtn'); btn.disabled=true; $('mSpinner').style.display='inline-block';
        var fd=new FormData();
        fd.append('api','manual_create');
        fd.append('device_type', $('mType').value);
        fd.append('status', $('mStatus').value);
        fd.append('serial_number', serial);
        fd.append('model', $('mModel').value.trim());
        fd.append('manufacturer', $('mMfr').value.trim());
        fd.append('part_number', $('mPart').value.trim());
        fd.append('zone_id', $('mZone').value);
        fd.append('barcode', $('mBarcode').value.trim());
        fetch('anlegen.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            btn.disabled=false; $('mSpinner').style.display='none';
            if(res.error){ showErr(res.error); return; }
            addLog(res.device);
            showOk('Gerät angelegt: '+(res.device.serial_number||res.device.barcode));
            $('mSerial').value=''; $('mModel').value=''; $('mMfr').value=''; $('mPart').value=''; $('mBarcode').value='';
            $('mSerial').focus();
        }).catch(function(e){ btn.disabled=false; $('mSpinner').style.display='none'; showErr('Fehler: '+e.message); });
    }
    $('mCreateBtn').addEventListener('click', doCreate);
    $('mSerial').addEventListener('keydown', function(e){ if(e.key==='Enter'){ e.preventDefault(); doCreate(); } });
})();
</script>
</body>
</html>