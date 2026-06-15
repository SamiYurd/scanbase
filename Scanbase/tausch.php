<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'tausch';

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

    // 1) Defektes Gerät suchen (Geräte-Barcode)
    if ($action === 'lookup_defect') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $cleaned = fixScannerLayout($raw);
        $device = findDevice($pdo, $raw);
        if ($device) {
            $emp = null;
            if (!empty($device['employee_id'])) {
                $empStmt = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
                $empStmt->execute([$device['employee_id']]);
                $emp = $empStmt->fetch(PDO::FETCH_ASSOC);
            }
            echo json_encode(['found' => true, 'device' => $device, 'employee' => $emp, 'is_new' => false]);
        } else {
            // Nicht gefunden → MAC-Adresse? → Kopfhörer
            $mac = detectMacAddress($raw);
            if ($mac) {
                echo json_encode(['found' => false, 'type' => 'mac_address', 'mac_data' => $mac, 'cleaned' => $cleaned]);
            } else {
                // P/N bekannt?
                $pnMatch = findPartNumber($pdo, $raw);
                if ($pnMatch) {
                    echo json_encode(['found' => false, 'type' => 'part_number', 'part_data' => $pnMatch, 'cleaned' => $cleaned]);
                } else {
                    echo json_encode(['found' => false, 'type' => 'unknown', 'cleaned' => $cleaned]);
                }
            }
        }
        exit;
    }

    // 2) Defektes Gerät NEU anlegen (wenn nicht in DB)
    if ($action === 'create_defect') {
        $barcode = fixScannerLayout(trim($_POST['barcode'] ?? ''));
        $type = $_POST['device_type'] ?? 'scanner';
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        if (!$barcode) { echo json_encode(['error' => 'Kein Barcode']); exit; }

        $stmt = $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status) VALUES (?, ?, ?, ?, ?, ?, 'defekt')");
        $stmt->execute([$barcode, $barcode, $part_number ?: null, $type, $model, $manufacturer]);
        $id = $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', 'Neues Gerät beim Tausch erfasst')")->execute([$id]);

        $stmt2 = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $stmt2->execute([$id]);
        echo json_encode(['success' => true, 'device' => $stmt2->fetch(PDO::FETCH_ASSOC)]);
        exit;
    }

    // 3) Ersatzgerät suchen (Verpackungs-Barcode S/N)
    if ($action === 'lookup_replacement') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $device = findDevice($pdo, $raw);
        if (!$device) {
            // Nicht gefunden → prüfen ob P/N bekannt für Auto-Anlegen
            $cleaned = cleanBarcode($raw);
            $pnMatch = findPartNumber($pdo, $raw);
            echo json_encode(['found' => false, 'cleaned' => $cleaned, 'part_data' => $pnMatch]);
        } elseif ($device['status'] !== 'lager') {
            echo json_encode(['error' => 'Gerät ist nicht im Lager (Status: ' . $device['status'] . ')']);
        } else {
            echo json_encode(['found' => true, 'device' => $device]);
        }
        exit;
    }

    // 4) Ersatzgerät NEU anlegen (Verpackung gescannt, nicht in DB)
    if ($action === 'create_replacement') {
        $serial = cleanBarcode(trim($_POST['serial_number'] ?? ''));
        $type = $_POST['device_type'] ?? 'scanner';
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        if (!$serial) { echo json_encode(['error' => 'Keine Seriennummer']); exit; }

        $existing = findDevice($pdo, $serial);
        if ($existing) { echo json_encode(['error' => 'S/N existiert bereits: ' . $existing['barcode']]); exit; }

        // Anlegen mit S/N als Barcode (Geräte-Barcode wird später beim nächsten Anlegen ergänzt)
        $stmt = $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status) VALUES (?, ?, ?, ?, ?, ?, 'lager')");
        $stmt->execute([$serial, $serial, $part_number ?: null, $type, $model, $manufacturer]);
        $id = $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', 'Neues Gerät beim Tausch aus Verpackung erfasst')")->execute([$id]);

        $stmt2 = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $stmt2->execute([$id]);
        echo json_encode(['success' => true, 'device' => $stmt2->fetch(PDO::FETCH_ASSOC)]);
        exit;
    }

    // 5) Tausch abschließen
    if ($action === 'complete_swap') {
        $defect_id = (int)($_POST['defect_id'] ?? 0);
        $replacement_id = (int)($_POST['replacement_id'] ?? 0);
        $defect_category = trim($_POST['defect_category'] ?? '');
        if (!$defect_id || !$replacement_id) { echo json_encode(['error' => 'IDs fehlen']); exit; }

        $pdo->beginTransaction();
        try {
            // Mitarbeiter vom defekten Gerät holen
            $empId = $pdo->query("SELECT employee_id FROM devices WHERE id = $defect_id")->fetchColumn();

            // Defektes Gerät: Status defekt, Mitarbeiter entfernen
            $pdo->prepare("UPDATE devices SET status = 'defekt', defect_category = ?, employee_id = NULL WHERE id = ?")->execute([$defect_category, $defect_id]);

            // Ersatzgerät: Status einsatz, Mitarbeiter übertragen
            $pdo->prepare("UPDATE devices SET status = 'einsatz', employee_id = ? WHERE id = ?")->execute([$empId ?: null, $replacement_id]);

            $pdo->prepare("INSERT INTO swaps (defect_device_id, replacement_device_id, defect_category) VALUES (?, ?, ?)")->execute([$defect_id, $replacement_id, $defect_category]);
            $defBar = $pdo->query("SELECT barcode FROM devices WHERE id = $defect_id")->fetchColumn();
            $repBar = $pdo->query("SELECT barcode FROM devices WHERE id = $replacement_id")->fetchColumn();

            // Mitarbeitername für Aktivität
            $empName = '';
            if ($empId) {
                $empData = $pdo->query("SELECT vorname, nachname FROM employees WHERE id = $empId")->fetch(PDO::FETCH_ASSOC);
                if ($empData) $empName = ' → ' . $empData['vorname'] . ' ' . $empData['nachname'];
            }

            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Tausch', ?)")->execute([$defect_id, "Defekt: $defect_category. Ersatz: $repBar$empName"]);
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgabe', ?)")->execute([$replacement_id, "Ersatz für defektes Gerät $defBar$empName"]);
            $pdo->commit();
            echo json_encode(['success' => true, 'defect_barcode' => $defBar, 'replacement_barcode' => $repBar, 'employee_name' => trim($empName, ' →')]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$todaySwaps = $pdo->query("SELECT COUNT(*) FROM swaps WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$totalSwaps = $pdo->query("SELECT COUNT(*) FROM swaps")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defektes Gerät tauschen - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--tr:.2s cubic-bezier(.4,0,.2,1)}
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}
        .header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
        .logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none}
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
        .flow-card{display:none}.flow-card.active{display:block;animation:fadeUp .3s ease}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .card h2{font-size:17px;font-weight:700;margin:0 0 4px}.card .sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}
        .scan-group{margin:0 0 20px}.scan-group>label{display:block;font-size:13px;font-weight:600;margin:0 0 8px}
        .scan-wrap{position:relative}
        .scan-input{width:100%;padding:14px 50px 14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}
        .scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .scan-input::placeholder{color:var(--text-muted);font-weight:400}
        .scan-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .scan-icon svg{width:20px;height:20px}
        .info-box{padding:18px;border-radius:var(--r);margin:0 0 20px;display:none}
        .info-box.show{display:block}
        .info-box.ok{background:var(--green-light);border:1px solid #a7f3d0}
        .info-box.warn{background:var(--amber-light);border:1px solid #fde68a}
        .info-box.new{background:var(--primary-light);border:1px solid #bfdbfe}
        .info-title{font-size:14px;font-weight:700;margin:0 0 8px;display:flex;align-items:center;gap:8px}
        .info-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;font-size:12px}
        .info-label{color:var(--text-muted)}.info-val{font-weight:700;margin:2px 0 0}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:0 0 16px}
        .form-group{margin:0 0 16px}.form-group label{display:block;font-size:13px;font-weight:600;margin:0 0 8px}
        .form-control{width:100%;padding:12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500;transition:border-color var(--tr)}
        .form-control:focus{outline:none;border-color:var(--primary)}
        select.form-control{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
        .reason-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin:0 0 20px}
        .reason-option{padding:14px;border:2px solid var(--border);border-radius:var(--r);cursor:pointer;transition:all var(--tr);display:flex;align-items:center;gap:10px}
        .reason-option:hover{border-color:var(--text-muted)}
        .reason-option.selected{border-color:var(--red);background:var(--red-light)}
        .reason-option input{display:none}
        .reason-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:var(--border-light);transition:all .3s}
        .reason-option.selected .reason-icon{background:var(--red)}
        .reason-option.selected .reason-icon svg{stroke:#fff}
        .reason-icon svg{width:16px;height:16px;stroke:var(--text-muted);transition:stroke .3s}
        .reason-text{font-size:13px;font-weight:600;color:var(--text-sec)}
        .reason-option.selected .reason-text{color:var(--red-dark)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}.btn-primary:hover{transform:translateY(-1px)}
        .btn:disabled,.btn[disabled]{opacity:.4;cursor:not-allowed;transform:none;filter:grayscale(.4);pointer-events:none}
        .btn-success{background:linear-gradient(135deg,#059669,#047857);color:#fff}.btn-success:hover{transform:translateY(-1px)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}.btn-secondary:hover{background:var(--surface-hover)}
        .btn svg{width:16px;height:16px}
        .btn-row{display:flex;gap:12px;margin:24px 0 0}
        .alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
        .alert.show{display:flex}.alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert svg{width:18px;height:18px;flex-shrink:0}
        .success-screen{text-align:center;padding:20px 0}
        .success-icon{width:64px;height:64px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px}
        .success-icon svg{width:32px;height:32px;stroke:var(--green)}
        .success-screen h2{font-size:20px;font-weight:800;margin:0 0 6px}
        .success-screen p{font-size:13px;color:var(--text-sec)}
        .success-detail{padding:16px;background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);margin:16px auto;max-width:400px;font-size:13px;text-align:left}
        .sd-row{display:flex;justify-content:space-between;padding:4px 0}.sd-label{color:var(--text-muted)}.sd-val{font-weight:700}
        .spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;display:none}
        @keyframes spin{to{transform:rotate(360deg)}}
        @media(max-width:900px){.main{padding:24px 20px 40px}.header{padding:0 20px}}
        @media(max-width:600px){.form-row{grid-template-columns:1fr}.reason-grid{grid-template-columns:1fr}.header-nav{display:none}.stepper{padding:14px 16px}.step-label{display:none}.step-line{width:20px}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">
<?php include 'includes/sidebar.php'; ?>
<main class="main">
    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>
    <div class="page-head"><h1>Defektes Gerät tauschen</h1><p>Defektes Gerät scannen → Defekt wählen → Ersatz-Verpackung scannen</p></div>

    <!-- Stepper -->
    <div class="stepper">
        <div class="step active" data-step="1"><div class="step-num">1</div><span class="step-label">Defektes Gerät</span></div>
        <div class="step-line" id="line1"></div>
        <div class="step" data-step="2"><div class="step-num">2</div><span class="step-label">Defekt-Kategorie</span></div>
        <div class="step-line" id="line2"></div>
        <div class="step" data-step="3"><div class="step-num">3</div><span class="step-label">Ersatz scannen</span></div>
        <div class="step-line" id="line3"></div>
        <div class="step" data-step="4"><div class="step-num">4</div><span class="step-label">Fertig</span></div>
    </div>

    <!-- STEP 1: Defektes Gerät -->
    <div class="card flow-card active" id="card1">
        <h2>Schritt 1: Defektes Gerät scannen</h2>
        <p class="sub">Scannen Sie den Barcode am defekten Gerät.</p>
        <div class="alert alert-error" id="alert1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert1Text"></span></div>
        <div class="scan-group"><label>Geräte-Barcode (defekt)</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanDefect" placeholder="Barcode am defekten Gerät scannen..." autofocus><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div></div>
        <!-- Gerät gefunden -->
        <div class="info-box ok" id="foundBox"><div class="info-title" id="foundTitle"></div><div class="info-grid" id="foundGrid"></div></div>
        <!-- Gerät NICHT gefunden → Anlegen -->
        <div class="info-box new" id="newBox"><div class="info-title"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:18px;height:18px"><path d="M12 5v14M5 12h14"/></svg>Gerät nicht gefunden – wird neu angelegt</div>
            <div class="form-row" style="margin:12px 0 0"><div class="form-group" style="margin:0"><label>Gerätetyp</label><select class="form-control" id="newType"><option value="scanner">Scanner</option><option value="kopfhoerer">Kopfhörer</option><option value="ladegeraet">Ladegerät</option></select></div><div class="form-group" style="margin:0"><label>Hersteller</label><input type="text" class="form-control" id="newMfr" placeholder="z.B. Zebra..."></div></div>
            <div class="form-group" style="margin:12px 0 0"><label>Modell</label><input type="text" class="form-control" id="newModel" placeholder="z.B. HS3100..."></div>
        </div>
        <div class="btn-row" id="btnRow1" style="display:none"><button class="btn btn-primary" id="btnTo2">Weiter zur Defekt-Kategorie<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button></div>
    </div>

    <!-- STEP 2: Defekt-Kategorie -->
    <div class="card flow-card" id="card2">
        <h2>Schritt 2: Defekt-Kategorie</h2>
        <p class="sub">Was ist mit dem Gerät passiert?</p>
        <div class="reason-grid">
            <label class="reason-option"><input type="radio" name="reason" value="Display defekt"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div><span class="reason-text">Display defekt</span></label>
            <label class="reason-option"><input type="radio" name="reason" value="Akku defekt"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><rect x="1" y="6" width="18" height="12" rx="2"/><line x1="23" y1="13" x2="23" y2="11"/></svg></div><span class="reason-text">Akku defekt</span></label>
            <label class="reason-option"><input type="radio" name="reason" value="Scanner defekt"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/></svg></div><span class="reason-text">Scanner defekt</span></label>
            <label class="reason-option"><input type="radio" name="reason" value="Gehäuse beschädigt"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg></div><span class="reason-text">Gehäuse beschädigt</span></label>
            <label class="reason-option"><input type="radio" name="reason" value="Audio/Mikrofon defekt"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/></svg></div><span class="reason-text">Audio/Mikrofon defekt</span></label>
            <label class="reason-option"><input type="radio" name="reason" value="Sonstiges"><div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div><span class="reason-text">Sonstiges</span></label>
        </div>
        <div class="btn-row"><button class="btn btn-secondary" id="btnBack2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button><button class="btn btn-primary" id="btnTo3" disabled>Weiter zu Ersatz<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button></div>
    </div>

    <!-- STEP 3: Ersatz scannen -->
    <div class="card flow-card" id="card3">
        <h2>Schritt 3: Ersatz-Verpackung scannen</h2>
        <p class="sub">Scannen Sie den S/N Barcode auf der Verpackung des neuen Geräts.</p>
        <div class="alert alert-error" id="alert3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert3Text"></span></div>
        <div class="scan-group"><label>Verpackungs-Barcode (S/N)</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanReplacement" placeholder="S/N Barcode auf der Verpackung scannen..."><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div></div>
        <div class="info-box ok" id="repFoundBox"></div>
        <div class="info-box new" id="repNewBox"><div class="info-title"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:18px;height:18px"><path d="M12 5v14M5 12h14"/></svg>Neues Gerät – wird automatisch angelegt</div><div id="repNewInfo"></div></div>
        <div class="btn-row"><button class="btn btn-secondary" id="btnBack3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button><button class="btn btn-success" id="btnSwap" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 3L17 7L13 11M7 17L3 13L7 9"/><path d="M17 7H8M3 13H12"/></svg>Tausch abschließen<div class="spinner" id="spinner"></div></button></div>
    </div>

    <!-- STEP 4: Erfolg -->
    <div class="card flow-card" id="card4">
        <div class="success-screen">
            <div class="success-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg></div>
            <h2>Tausch abgeschlossen!</h2>
            <p>Das defekte Gerät wurde getauscht.</p>
            <div class="success-detail" id="successDetail"></div>
            <div class="btn-row" style="justify-content:center"><a href="tausch.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 3L17 7L13 11M7 17L3 13L7 9"/></svg>Weiterer Tausch</a><a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a></div>
        </div>
    </div>
</main>
<script>
(function(){
    var defectDevice=null,replacementDevice=null,defectCategory='',isNewDefect=false,isNewReplacement=false;
    var repSerial='',repPartData=null;
    var lastDefectScan='';

    function $(id){return document.getElementById(id)}
    function post(d,cb){var fd=new FormData();for(var k in d)fd.append(k,d[k]);fetch('tausch.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){alert('Fehler: '+e.message)})}
    function showAlert(id,t){$(id).querySelector('span').textContent=t;$(id).classList.add('show')}
    function hideAlert(id){$(id).classList.remove('show')}
    function goStep(n){
        document.querySelectorAll('.flow-card').forEach(function(c){c.classList.remove('active')});
        $('card'+n).classList.add('active');
        document.querySelectorAll('.step').forEach(function(s,i){s.classList.remove('active','done');if(i+1<n)s.classList.add('done');else if(i+1===n)s.classList.add('active')});
        for(var i=1;i<=3;i++){var l=$('line'+i);if(l){if(i<n)l.classList.add('done');else l.classList.remove('done')}}
    }
    function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}

    // STEP 1: Defektes Gerät scannen (Enter ODER Auto nach 800ms Tippen)
    var defectTimeout;
    function lookupDefect(val){
        val=(val||'').trim();if(!val)return;
        lastDefectScan=val;
        hideAlert('alert1');$('foundBox').classList.remove('show');$('newBox').classList.remove('show');$('btnRow1').style.display='none';
        defectDevice=null;isNewDefect=false;

        post({api:'lookup_defect',barcode:val},function(res){
            $('scanDefect').value='';$('scanDefect').focus();
            if(res.found){
                defectDevice=res.device;isNewDefect=false;
                var empInfo='';
                if(res.employee){
                    empInfo='<div style="margin:10px 0 0;padding:10px 14px;background:var(--primary-light);border:1px solid #bfdbfe;border-radius:8px;font-size:12px"><strong style="color:var(--primary-dark)">Zugewiesen an:</strong> '+res.employee.vorname+' '+res.employee.nachname+' <span style="color:var(--text-muted)">('+res.employee.personalnummer+')</span><br><span style="color:var(--primary-dark);font-weight:600">→ Ersatzgerät wird automatisch diesem Mitarbeiter zugewiesen</span></div>';
                }
                $('foundTitle').innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:18px;height:18px"><path d="M20 6L9 17l-5-5"/></svg>Gerät gefunden: '+res.device.barcode;
                $('foundGrid').innerHTML='<div><div class="info-label">Typ</div><div class="info-val">'+typeLabel(res.device.device_type)+'</div></div><div><div class="info-label">Modell</div><div class="info-val">'+(res.device.model||'–')+'</div></div><div><div class="info-label">Status</div><div class="info-val">'+res.device.status+'</div></div>'+empInfo;
                $('foundBox').classList.add('show');$('btnRow1').style.display='flex';
            } else {
                isNewDefect=true;
                if(res.type==='mac_address'&&res.mac_data){
                    $('newType').value=res.mac_data.device_type;$('newMfr').value=res.mac_data.manufacturer;$('newModel').value=res.mac_data.model;
                } else if(res.type==='part_number'&&res.part_data){
                    $('newType').value=res.part_data.device_type;$('newMfr').value=res.part_data.manufacturer;$('newModel').value=res.part_data.model;
                }
                $('newBox').classList.add('show');$('btnRow1').style.display='flex';
            }
        });
    }
    $('scanDefect').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;
        e.preventDefault();
        clearTimeout(defectTimeout);
        lookupDefect(this.value);
    });
    $('scanDefect').addEventListener('input',function(){
        clearTimeout(defectTimeout);
        var val=this.value.trim();
        if(!val){
            $('foundBox').classList.remove('show');
            $('newBox').classList.remove('show');
            $('btnRow1').style.display='none';
            defectDevice=null;isNewDefect=false;
            hideAlert('alert1');
            return;
        }
        if(val.length<3)return;
        defectTimeout=setTimeout(function(){lookupDefect(val)},800);
    });

    $('btnTo2').addEventListener('click',function(){
        if(isNewDefect){
            var barcode=lastDefectScan;
            post({api:'create_defect',barcode:barcode,device_type:$('newType').value,model:$('newModel').value,manufacturer:$('newMfr').value},function(res){
                if(res.error){showAlert('alert1',res.error);return}
                defectDevice=res.device;goStep(2);
            });
        } else {
            goStep(2);
        }
    });

    // STEP 2: Defekt-Kategorie
    document.querySelectorAll('.reason-option').forEach(function(opt){
        opt.addEventListener('click',function(){
            document.querySelectorAll('.reason-option').forEach(function(o){o.classList.remove('selected')});
            this.classList.add('selected');defectCategory=this.querySelector('input').value;$('btnTo3').disabled=false;
        });
    });
    $('btnBack2').addEventListener('click',function(){goStep(1)});
    $('btnTo3').addEventListener('click',function(){goStep(3);$('scanReplacement').focus()});

    // STEP 3: Ersatz scannen (Enter ODER Auto nach 800ms Tippen)
    var replacementTimeout;
    function lookupReplacement(val){
        val=(val||'').trim();if(!val)return;
        hideAlert('alert3');$('repFoundBox').classList.remove('show');$('repNewBox').classList.remove('show');
        replacementDevice=null;isNewReplacement=false;$('btnSwap').disabled=true;

        post({api:'lookup_replacement',barcode:val},function(res){
            $('scanReplacement').value='';$('scanReplacement').focus();
            if(res.error){showAlert('alert3',res.error);return}
            if(res.found){
                replacementDevice=res.device;isNewReplacement=false;
                $('repFoundBox').innerHTML='<div class="info-title"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:18px;height:18px"><path d="M20 6L9 17l-5-5"/></svg>Ersatzgerät gefunden: '+res.device.barcode+'</div><div class="info-grid"><div><div class="info-label">Modell</div><div class="info-val">'+(res.device.model||'–')+'</div></div><div><div class="info-label">Typ</div><div class="info-val">'+typeLabel(res.device.device_type)+'</div></div><div><div class="info-label">Status</div><div class="info-val">Lager</div></div></div>';
                $('repFoundBox').classList.add('show');$('btnSwap').disabled=false;
            } else {
                isNewReplacement=true;repSerial=res.cleaned;repPartData=res.part_data;
                var info='<div style="font-size:13px;margin:12px 0 0"><strong>S/N:</strong> '+repSerial;
                if(repPartData){info+=' · <strong>'+repPartData.model+'</strong> ('+repPartData.manufacturer+')'}
                info+='</div>';
                $('repNewInfo').innerHTML=info;
                $('repNewBox').classList.add('show');$('btnSwap').disabled=false;
            }
        });
    }
    $('scanReplacement').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;
        e.preventDefault();
        clearTimeout(replacementTimeout);
        lookupReplacement(this.value);
    });
    $('scanReplacement').addEventListener('input',function(){
        clearTimeout(replacementTimeout);
        var val=this.value.trim();
        // Reset wenn Feld geleert
        if(!val){
            $('repFoundBox').classList.remove('show');
            $('repNewBox').classList.remove('show');
            $('btnSwap').disabled=true;
            replacementDevice=null;isNewReplacement=false;
            hideAlert('alert3');
            return;
        }
        // Mindestens 3 Zeichen, dann 800ms warten
        if(val.length<3)return;
        replacementTimeout=setTimeout(function(){lookupReplacement(val)},800);
    });

    $('btnBack3').addEventListener('click',function(){goStep(2)});

    // Tausch abschließen
    $('btnSwap').addEventListener('click',function(){
        if(this.disabled)return;
        this.disabled=true;$('spinner').style.display='inline-block';hideAlert('alert3');

        function doSwap(){
            post({api:'complete_swap',defect_id:defectDevice.id,replacement_id:replacementDevice.id,defect_category:defectCategory},function(res){
                $('btnSwap').disabled=false;$('spinner').style.display='none';
                if(res.error){showAlert('alert3',res.error);return}
                $('successDetail').innerHTML='<div class="sd-row"><span class="sd-label">Defekt:</span><span class="sd-val">'+res.defect_barcode+'</span></div><div class="sd-row"><span class="sd-label">Ersatz:</span><span class="sd-val">'+res.replacement_barcode+'</span></div><div class="sd-row"><span class="sd-label">Kategorie:</span><span class="sd-val">'+defectCategory+'</span></div>'+(res.employee_name?'<div class="sd-row"><span class="sd-label">Mitarbeiter:</span><span class="sd-val">'+res.employee_name+'</span></div>':'');
                goStep(4);
            });
        }

        if(isNewReplacement){
            var pn=repPartData||{};
            post({api:'create_replacement',serial_number:repSerial,device_type:pn.device_type||defectDevice.device_type||'scanner',model:pn.model||defectDevice.model||'',manufacturer:pn.manufacturer||defectDevice.manufacturer||'',part_number:pn.part_number||''},function(res){
                if(res.error){showAlert('alert3',res.error);$('btnSwap').disabled=false;$('spinner').style.display='none';return}
                replacementDevice=res.device;
                doSwap();
            });
        } else {
            doSwap();
        }
    });
})();
</script>
</body>
</html>