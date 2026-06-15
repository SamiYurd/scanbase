<?php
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

    // Gerät suchen
    if ($action === 'lookup') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $device = findDevice($pdo, $raw);
        if (!$device) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }

        // Aktueller Mitarbeiter laden
        $emp = null;
        if ($device['employee_id']) {
            $stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
            $stmt->execute([$device['employee_id']]);
            $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        echo json_encode(['found' => true, 'device' => $device, 'employee' => $emp]);
        exit;
    }

    // Mitarbeiter suchen
    if ($action === 'search_employee') {
        $q = trim($_POST['q'] ?? '');
        if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
        $like = "%$q%";
        $stmt = $pdo->prepare("SELECT e.*, 
            (SELECT COUNT(*) FROM devices WHERE employee_id = e.id AND status = 'einsatz') as geraete_count
            FROM employees e 
            WHERE (e.personalnummer LIKE ? OR e.vorname LIKE ? OR e.nachname LIKE ?) AND e.aktiv = 1 
            ORDER BY e.nachname ASC LIMIT 10");
        $stmt->execute([$like, $like, $like]);
        echo json_encode(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    // Neuen Mitarbeiter anlegen
    if ($action === 'create_employee') {
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $personalnummer = trim($_POST['personalnummer'] ?? '');
        if (!$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }

        $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ?");
        $check->execute([$personalnummer]);
        if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }

        $stmt = $pdo->prepare("INSERT INTO employees (personalnummer, vorname, nachname) VALUES (?, ?, ?)");
        $stmt->execute([$personalnummer, $vorname, $nachname]);
        $id = $pdo->lastInsertId();

        echo json_encode(['success' => true, 'employee' => ['id' => $id, 'vorname' => $vorname, 'nachname' => $nachname, 'personalnummer' => $personalnummer]]);
        exit;
    }

    // Gerät zuweisen
    if ($action === 'assign') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        $employee_id = (int)($_POST['employee_id'] ?? 0);
        if (!$device_id || !$employee_id) { echo json_encode(['error' => 'Daten fehlen']); exit; }

        $pdo->prepare("UPDATE devices SET employee_id = ?, status = 'einsatz' WHERE id = ?")->execute([$employee_id, $device_id]);

        $emp = $pdo->prepare("SELECT vorname, nachname, personalnummer FROM employees WHERE id = ?");
        $emp->execute([$employee_id]);
        $empData = $emp->fetch(PDO::FETCH_ASSOC);
        $dev = $pdo->prepare("SELECT barcode FROM devices WHERE id = ?");
        $dev->execute([$device_id]);
        $barcode = $dev->fetchColumn();

        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgabe', ?)")
            ->execute([$device_id, "Zugewiesen an: " . $empData['vorname'] . " " . $empData['nachname'] . " (" . $empData['personalnummer'] . ")"]);

        echo json_encode(['success' => true, 'barcode' => $barcode, 'employee' => $empData]);
        exit;
    }

    // Gerät zurücknehmen (Zuweisung entfernen)
    if ($action === 'unassign') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        if (!$device_id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$device_id]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Gerät zurück ins Lager')")->execute([$device_id]);
        echo json_encode(['success' => true]);
        exit;
    }

    // Mitarbeiter mit zugewiesenen Geräten suchen
    if ($action === 'lookup_employee') {
        $q = trim($_POST['q'] ?? '');
        if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
        $like = "%$q%";
        $stmt = $pdo->prepare("SELECT * FROM employees WHERE (personalnummer LIKE ? OR vorname LIKE ? OR nachname LIKE ? OR CONCAT(vorname,' ',nachname) LIKE ?) AND aktiv = 1 ORDER BY nachname ASC LIMIT 10");
        $stmt->execute([$like, $like, $like, $like]);
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($employees as &$emp) {
            $devStmt = $pdo->prepare("SELECT id, barcode, serial_number, device_type, model, manufacturer, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
            $devStmt->execute([$emp['id']]);
            $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        echo json_encode(['results' => $employees]);
        exit;
    }

    // Mitarbeiter bearbeiten
    if ($action === 'update_employee') {
        $id = (int)($_POST['employee_id'] ?? 0);
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $personalnummer = trim($_POST['personalnummer'] ?? '');
        if (!$id || !$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }

        $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ? AND id != ?");
        $check->execute([$personalnummer, $id]);
        if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits bei einem anderen Mitarbeiter']); exit; }

        $pdo->prepare("UPDATE employees SET vorname = ?, nachname = ?, personalnummer = ? WHERE id = ?")
            ->execute([$vorname, $nachname, $personalnummer, $id]);
        echo json_encode(['success' => true]);
        exit;
    }

    // Mitarbeiter löschen (deaktivieren + Geräte freigeben)
    if ($action === 'delete_employee') {
        $id = (int)($_POST['employee_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine ID']); exit; }

        $pdo->beginTransaction();
        try {
            // Alle Geräte des Mitarbeiters zurück ins Lager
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

    // Gerät vom Mitarbeiter entfernen (zurück ins Lager)
    if ($action === 'unassign_device') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        if (!$device_id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$device_id]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Gerät vom Mitarbeiter entfernt – zurück ins Lager')")->execute([$device_id]);
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerät ausgeben - ScanBase</title>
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
        .main{max-width:800px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-head{margin:0 0 28px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 6px}
        .page-head p{font-size:14px;color:var(--text-sec)}
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px;margin:0 0 20px}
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
        .info-box{padding:18px;border-radius:var(--r);margin:0 0 20px;display:none}
        .info-box.show{display:block;animation:fadeUp .3s ease}
        .info-box.ok{background:var(--green-light);border:1px solid #a7f3d0}
        .info-box.assigned{background:var(--primary-light);border:1px solid #bfdbfe}
        .info-box.warn{background:var(--amber-light);border:1px solid #fde68a}
        .info-title{font-size:14px;font-weight:700;margin:0 0 8px;display:flex;align-items:center;gap:8px}
        .info-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;font-size:12px}
        .info-label{color:var(--text-muted);font-weight:500}
        .info-val{font-weight:700;margin:2px 0 0}
        .emp-search{position:relative}
        .emp-results{position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:50;display:none;max-height:300px;overflow-y:auto}
        .emp-results.show{display:block}
        .emp-item{display:flex;align-items:center;gap:12px;padding:12px 16px;cursor:pointer;transition:background var(--tr);border-bottom:1px solid var(--border-light)}
        .emp-item:last-child{border-bottom:none}
        .emp-item:hover{background:var(--primary-light)}
        .emp-avatar{width:36px;height:36px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;flex-shrink:0}
        .emp-name{font-size:13px;font-weight:700}
        .emp-pnr{font-size:11px;color:var(--text-muted)}
        .emp-devices{font-size:11px;color:var(--primary);font-weight:600}
        .selected-emp{display:flex;align-items:center;gap:14px;padding:16px;background:var(--primary-light);border:2px solid var(--primary);border-radius:var(--r);margin:0 0 20px;display:none}
        .selected-emp.show{display:flex}
        .selected-emp-info{flex:1}
        .selected-emp-name{font-size:15px;font-weight:700}
        .selected-emp-pnr{font-size:12px;color:var(--primary-dark)}
        .selected-emp-remove{width:32px;height:32px;border:none;background:var(--surface);border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .selected-emp-remove:hover{background:var(--red-light);color:var(--red)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px)}
        .btn-primary:disabled{opacity:.5;cursor:not-allowed;transform:none}
        .btn-success{background:linear-gradient(135deg,#059669,#047857);color:#fff}
        .btn-success:hover{transform:translateY(-1px)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover)}
        .btn-amber{background:linear-gradient(135deg,#d97706,#b45309);color:#fff}
        .btn svg{width:16px;height:16px}
        .btn-row{display:flex;gap:12px;margin:20px 0 0}
        .alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
        .alert.show{display:flex}
        .alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert-success{background:var(--green-light);color:var(--green-dark);border:1px solid #a7f3d0}
        .alert svg{width:18px;height:18px;flex-shrink:0}
        .success-screen{text-align:center;padding:20px 0;display:none}
        .success-screen.show{display:block;animation:fadeUp .3s ease}
        .success-icon{width:64px;height:64px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px}
        .success-icon svg{width:32px;height:32px;stroke:var(--green)}
        .success-detail{padding:16px;background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);margin:16px auto;max-width:350px;font-size:13px;text-align:left}
        .sd-row{display:flex;justify-content:space-between;padding:4px 0}
        .sd-label{color:var(--text-muted)}
        .sd-val{font-weight:700}
        .spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;display:none}
        @keyframes spin{to{transform:rotate(360deg)}}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .type-badge{font-size:11px;font-weight:700;padding:3px 8px;border-radius:5px;display:inline-block}
        .type-scanner{background:var(--primary-light);color:var(--primary-dark)}
        .type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}
        .type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}
        @media(max-width:600px){.main{padding:24px 20px 40px}.header{padding:0 20px}.header-nav{display:none}.info-grid{grid-template-columns:1fr 1fr}}
    </style>
</head>
<body>
<header class="header">
    <a href="index.php" class="logo"><div class="logo-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>ScanBase</a>
    <nav class="header-nav"><a href="index.php">Dashboard</a><a href="lagerbestand.php">Lagerbestand</a><a href="historie.php">Historie</a></nav>
    <div class="header-right"><span class="header-time"><?= date('d.m.Y H:i') ?></span><div class="header-divider"></div><div class="header-user"><div class="user-avatar">SB</div>ScanBase</div></div>
</header>
<main class="main">
    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>
    <div class="page-head"><h1>Gerät ausgeben</h1><p>Gerät zuweisen oder Mitarbeiter-Geräte anzeigen</p></div>

    <!-- Tab Bar -->
    <div style="display:flex;gap:4px;margin:0 0 20px;padding:4px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r)">
        <button class="tab-btn active" data-tab="assign" style="flex:1;padding:10px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;transition:all .2s;background:var(--primary);color:#fff">Gerät zuweisen</button>
        <button class="tab-btn" data-tab="search" style="flex:1;padding:10px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;transition:all .2s;background:transparent;color:var(--text-sec)">Mitarbeiter suchen</button>
    </div>

    <!-- ===== TAB: Mitarbeiter suchen ===== -->
    <div id="tab-search" style="display:none">
        <div class="card">
            <h2>Mitarbeiter suchen</h2>
            <p class="sub">Name oder Personalnummer eingeben um zugewiesene Geräte anzuzeigen.</p>
            <div class="scan-group">
                <label>Name oder Personalnummer</label>
                <div class="scan-wrap">
                    <input type="text" class="scan-input" id="empLookup" placeholder="z.B. Max Mustermann oder P-1001...">
                    <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
                </div>
            </div>
            <div id="empLookupResults"></div>
        </div>
    </div>

    <!-- ===== TAB: Gerät zuweisen ===== -->
    <div id="tab-assign">
    <div id="mainFlow">
        <div class="card">
            <h2>Gerät scannen</h2>
            <p class="sub">Scannen Sie den Barcode des Geräts das ausgegeben werden soll.</p>
            <div class="alert alert-error" id="alertScan"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alertScanText"></span></div>
            <div class="scan-group"><label>Geräte-Barcode</label><div class="scan-wrap"><input type="text" class="scan-input" id="scanBarcode" placeholder="Barcode scannen oder eingeben..." autofocus><div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div></div></div>

            <!-- Gerät gefunden -->
            <div class="info-box ok" id="deviceFound"></div>

            <!-- Bereits zugewiesen -->
            <div class="info-box assigned" id="deviceAssigned"></div>
        </div>

        <!-- Mitarbeiter auswählen -->
        <div class="card" id="empCard" style="display:none">
            <h2>Mitarbeiter zuweisen</h2>
            <p class="sub">Suchen Sie den Mitarbeiter nach Name oder Personalnummer.</p>
            <div class="scan-group">
                <label>Mitarbeiter suchen</label>
                <div class="emp-search">
                    <div class="scan-wrap">
                        <input type="text" class="scan-input" id="empSearch" placeholder="Name oder Personalnummer...">
                        <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
                    </div>
                    <div class="emp-results" id="empResults"></div>
                </div>
            </div>
            <div class="selected-emp" id="selectedEmp">
                <div class="emp-avatar" id="selEmpAvatar">–</div>
                <div class="selected-emp-info"><div class="selected-emp-name" id="selEmpName">–</div><div class="selected-emp-pnr" id="selEmpPnr">–</div></div>
                <button class="selected-emp-remove" id="selEmpRemove"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
            </div>

            <!-- Neuen Mitarbeiter anlegen -->
            <div style="padding:14px 18px;background:var(--amber-light);border:1px solid #fde68a;border-radius:var(--r);margin:0 0 20px;cursor:pointer;display:flex;align-items:center;gap:10px" id="btnShowNewEmp">
                <svg viewBox="0 0 24 24" fill="none" stroke="var(--amber-dark)" stroke-width="2" style="width:18px;height:18px;flex-shrink:0"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>
                <div style="font-size:13px;color:var(--amber-dark)"><span style="font-weight:700">Mitarbeiter nicht gefunden?</span> Hier klicken um einen neuen Mitarbeiter anzulegen.</div>
            </div>
            <div id="newEmpForm" style="display:none;padding:18px;background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);margin:0 0 20px">
                <div style="font-size:14px;font-weight:700;margin:0 0 14px">Neuen Mitarbeiter anlegen</div>
                <div class="alert alert-error" id="alertNewEmp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alertNewEmpText"></span></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:0 0 12px">
                    <div><label style="display:block;font-size:12px;font-weight:600;margin:0 0 6px">Vorname</label><input type="text" class="form-control" id="newEmpVorname" placeholder="Vorname" style="padding:10px 14px;font-size:14px"></div>
                    <div><label style="display:block;font-size:12px;font-weight:600;margin:0 0 6px">Nachname</label><input type="text" class="form-control" id="newEmpNachname" placeholder="Nachname" style="padding:10px 14px;font-size:14px"></div>
                </div>
                <div style="margin:0 0 12px"><label style="display:block;font-size:12px;font-weight:600;margin:0 0 6px">Personalnummer</label><input type="text" class="form-control" id="newEmpPnr" placeholder="z.B. P-1001" style="padding:10px 14px;font-size:14px"></div>
                <button class="btn btn-amber" id="btnCreateEmp" style="width:100%"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>Mitarbeiter anlegen &amp; auswählen</button>
            </div>

            <div class="btn-row">
                <button class="btn btn-success" id="btnAssign" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>Zuweisen<div class="spinner" id="spinner"></div></button>
            </div>
        </div>
    </div>

    <!-- Erfolg -->
    <div class="success-screen" id="successScreen">
        <div class="success-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg></div>
        <h2 style="font-size:20px;font-weight:800;margin:0 0 6px">Gerät zugewiesen!</h2>
        <p style="font-size:13px;color:var(--text-sec)">Das Gerät wurde erfolgreich dem Mitarbeiter zugewiesen.</p>
        <div class="success-detail" id="successDetail"></div>
        <div class="btn-row" style="justify-content:center">
            <a href="ausgabe.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>Weiteres Gerät</a>
            <a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a>
        </div>
    </div>
    </div><!-- end tab-assign -->
</main>

<script>
(function(){
    var device=null,selectedEmployee=null;

    function $(id){return document.getElementById(id)}
    function post(d,cb){var fd=new FormData();for(var k in d)fd.append(k,d[k]);fetch('ausgabe.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){alert('Fehler: '+e.message)})}
    function showAlert(id,t){$(id).querySelector('span').textContent=t;$(id).classList.add('show')}
    function hideAlert(id){$(id).classList.remove('show')}
    function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}
    function typeCls(t){return t==='scanner'?'type-scanner':(t==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet')}

    // Gerät scannen
    $('scanBarcode').addEventListener('keydown',function(e){
        if(e.key!=='Enter')return;e.preventDefault();
        var val=this.value.trim();if(!val)return;
        hideAlert('alertScan');$('deviceFound').classList.remove('show');$('deviceAssigned').classList.remove('show');
        $('empCard').style.display='none';device=null;

        post({api:'lookup',barcode:val},function(res){
            if(res.error){showAlert('alertScan',res.error);return}
            device=res.device;

            var html='<div class="info-title"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:18px;height:18px"><path d="M20 6L9 17l-5-5"/></svg>'+res.device.barcode+'</div>';
            html+='<div class="info-grid"><div><div class="info-label">Typ</div><div class="info-val"><span class="type-badge '+typeCls(res.device.device_type)+'">'+typeLabel(res.device.device_type)+'</span></div></div><div><div class="info-label">Modell</div><div class="info-val">'+(res.device.model||'–')+'</div></div><div><div class="info-label">Status</div><div class="info-val">'+res.device.status+'</div></div></div>';
            $('deviceFound').innerHTML=html;
            $('deviceFound').classList.add('show');

            if(res.employee){
                $('deviceAssigned').innerHTML='<div class="info-title"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:18px;height:18px"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/></svg>Aktuell zugewiesen an: '+res.employee.vorname+' '+res.employee.nachname+' ('+res.employee.personalnummer+')</div>';
                $('deviceAssigned').classList.add('show');
            }

            $('empCard').style.display='block';
            $('empSearch').focus();
        });
    });

    // Mitarbeiter suchen
    var searchTimeout;
    $('empSearch').addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var val=this.value.trim();
        if(val.length<1){$('empResults').classList.remove('show');return}
        searchTimeout=setTimeout(function(){
            post({api:'search_employee',q:val},function(res){
                if(!res.results.length){$('empResults').innerHTML='<div style="padding:16px;text-align:center;color:var(--text-muted);font-size:13px">Kein Mitarbeiter gefunden</div>';$('empResults').classList.add('show');return}
                var html='';
                res.results.forEach(function(emp){
                    var initials=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
                    html+='<div class="emp-item" data-id="'+emp.id+'" data-name="'+emp.vorname+' '+emp.nachname+'" data-pnr="'+emp.personalnummer+'" data-initials="'+initials+'">';
                    html+='<div class="emp-avatar">'+initials+'</div>';
                    html+='<div style="flex:1"><div class="emp-name">'+emp.vorname+' '+emp.nachname+'</div><div class="emp-pnr">'+emp.personalnummer+'</div></div>';
                    html+='<div class="emp-devices">'+emp.geraete_count+' Geräte</div>';
                    html+='</div>';
                });
                $('empResults').innerHTML=html;
                $('empResults').classList.add('show');

                document.querySelectorAll('.emp-item').forEach(function(item){
                    item.addEventListener('click',function(){
                        selectedEmployee={id:this.dataset.id,name:this.dataset.name,pnr:this.dataset.pnr};
                        $('selEmpAvatar').textContent=this.dataset.initials;
                        $('selEmpName').textContent=this.dataset.name;
                        $('selEmpPnr').textContent=this.dataset.pnr;
                        $('selectedEmp').classList.add('show');
                        $('empResults').classList.remove('show');
                        $('empSearch').value='';
                        $('btnAssign').disabled=false;
                    });
                });
            });
        },200);
    });

    $('empSearch').addEventListener('blur',function(){setTimeout(function(){$('empResults').classList.remove('show')},200)});

    $('selEmpRemove').addEventListener('click',function(){
        selectedEmployee=null;
        $('selectedEmp').classList.remove('show');
        $('btnAssign').disabled=true;
    });

    // Neuen Mitarbeiter anlegen toggle
    $('btnShowNewEmp').addEventListener('click',function(){
        var form=$('newEmpForm');
        form.style.display=form.style.display==='none'?'block':'none';
        if(form.style.display==='block')$('newEmpVorname').focus();
    });

    // Mitarbeiter anlegen
    $('btnCreateEmp').addEventListener('click',function(){
        var vorname=$('newEmpVorname').value.trim();
        var nachname=$('newEmpNachname').value.trim();
        var pnr=$('newEmpPnr').value.trim();
        hideAlert('alertNewEmp');
        if(!vorname||!nachname||!pnr){showAlert('alertNewEmp','Bitte alle Felder ausfüllen');return}

        post({api:'create_employee',vorname:vorname,nachname:nachname,personalnummer:pnr},function(res){
            if(res.error){showAlert('alertNewEmp',res.error);return}
            // Mitarbeiter erstellt → direkt auswählen
            selectedEmployee={id:res.employee.id,name:res.employee.vorname+' '+res.employee.nachname,pnr:res.employee.personalnummer};
            var initials=(res.employee.vorname.charAt(0)+res.employee.nachname.charAt(0)).toUpperCase();
            $('selEmpAvatar').textContent=initials;
            $('selEmpName').textContent=res.employee.vorname+' '+res.employee.nachname;
            $('selEmpPnr').textContent=res.employee.personalnummer;
            $('selectedEmp').classList.add('show');
            $('newEmpForm').style.display='none';
            $('newEmpVorname').value='';$('newEmpNachname').value='';$('newEmpPnr').value='';
            $('btnAssign').disabled=false;
        });
    });

    // Zuweisen
    $('btnAssign').addEventListener('click',function(){
        if(!device||!selectedEmployee||this.disabled)return;
        this.disabled=true;$('spinner').style.display='inline-block';
        post({api:'assign',device_id:device.id,employee_id:selectedEmployee.id},function(res){
            $('btnAssign').disabled=false;$('spinner').style.display='none';
            if(res.error){alert(res.error);return}
            $('mainFlow').style.display='none';
            $('successDetail').innerHTML='<div class="sd-row"><span class="sd-label">Gerät:</span><span class="sd-val">'+res.barcode+'</span></div><div class="sd-row"><span class="sd-label">Mitarbeiter:</span><span class="sd-val">'+res.employee.vorname+' '+res.employee.nachname+'</span></div><div class="sd-row"><span class="sd-label">Personalnr.:</span><span class="sd-val">'+res.employee.personalnummer+'</span></div>';
            $('successScreen').classList.add('show');
        });
    });
})();

// Tab Switching
document.querySelectorAll('.tab-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.tab-btn').forEach(function(b){b.style.background='transparent';b.style.color='var(--text-sec)'});
        this.style.background='var(--primary)';this.style.color='#fff';
        var tab=this.dataset.tab;
        document.getElementById('tab-assign').style.display=tab==='assign'?'block':'none';
        document.getElementById('tab-search').style.display=tab==='search'?'block':'none';
        if(tab==='search')document.getElementById('empLookup').focus();
    });
});

// Mitarbeiter-Suche mit Geräten
(function(){
    var searchTimeout;
    function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}
    function typeCls(t){return t==='scanner'?'type-scanner':(t==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet')}
    function statusLabel(s){var m={lager:'Lager',einsatz:'Im Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};return m[s]||s}
    function statusCls(s){var m={lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};return m[s]||''}

    document.getElementById('empLookup').addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var val=this.value.trim();
        var results=document.getElementById('empLookupResults');
        if(val.length<1){results.innerHTML='';return}
        searchTimeout=setTimeout(function(){
            var fd=new FormData();
            fd.append('api','lookup_employee');
            fd.append('q',val);
            fetch('ausgabe.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
                if(!res.results||!res.results.length){
                    results.innerHTML='<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:13px">Kein Mitarbeiter gefunden</div>';
                    return;
                }
                var html='';
                res.results.forEach(function(emp){
                    var initials=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
                    html+='<div class="emp-card-result" style="padding:18px;background:var(--surface-hover);border:1px solid var(--border);border-radius:12px;margin:12px 0 0">';

                    // Header mit Bearbeiten/Löschen
                    html+='<div style="display:flex;align-items:center;gap:12px;margin:0 0 14px">';
                    html+='<div style="width:42px;height:42px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;flex-shrink:0">'+initials+'</div>';
                    html+='<div style="flex:1"><div style="font-size:15px;font-weight:700" id="empName_'+emp.id+'">'+emp.vorname+' '+emp.nachname+'</div><div style="font-size:12px;color:var(--text-muted)" id="empPnr_'+emp.id+'">'+emp.personalnummer+'</div></div>';
                    html+='<div style="display:flex;gap:6px">';
                    html+='<button class="emp-edit-btn" data-id="'+emp.id+'" data-vorname="'+emp.vorname+'" data-nachname="'+emp.nachname+'" data-pnr="'+emp.personalnummer+'" style="width:30px;height:30px;border:1px solid var(--border);border-radius:6px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all .2s" title="Bearbeiten"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg></button>';
                    html+='<button class="emp-delete-btn" data-id="'+emp.id+'" data-name="'+emp.vorname+' '+emp.nachname+'" style="width:30px;height:30px;border:1px solid var(--border);border-radius:6px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all .2s" title="Löschen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg></button>';
                    html+='</div></div>';

                    // Bearbeitungs-Formular (hidden)
                    html+='<div id="editForm_'+emp.id+'" style="display:none;padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:8px;margin:0 0 12px">';
                    html+='<div style="font-size:13px;font-weight:700;margin:0 0 10px">Mitarbeiter bearbeiten</div>';
                    html+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:0 0 8px"><input type="text" class="form-control" id="editVorname_'+emp.id+'" value="'+emp.vorname+'" style="padding:8px 12px;font-size:13px" placeholder="Vorname"><input type="text" class="form-control" id="editNachname_'+emp.id+'" value="'+emp.nachname+'" style="padding:8px 12px;font-size:13px" placeholder="Nachname"></div>';
                    html+='<div style="margin:0 0 10px"><input type="text" class="form-control" id="editPnr_'+emp.id+'" value="'+emp.personalnummer+'" style="padding:8px 12px;font-size:13px" placeholder="Personalnummer"></div>';
                    html+='<div style="display:flex;gap:8px"><button class="emp-save-btn" data-id="'+emp.id+'" style="padding:8px 16px;font-size:12px;font-weight:600;font-family:inherit;border:none;border-radius:6px;cursor:pointer;background:var(--green);color:#fff">Speichern</button><button class="emp-cancel-btn" data-id="'+emp.id+'" style="padding:8px 16px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-sec)">Abbrechen</button></div>';
                    html+='</div>';

                    // Geräte
                    if(emp.devices.length===0){
                        html+='<div style="text-align:center;padding:12px;color:var(--text-muted);font-size:12px;background:var(--surface);border-radius:8px">Keine Geräte zugewiesen</div>';
                    } else {
                        emp.devices.forEach(function(d){
                            html+='<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--surface);border-radius:8px;margin:0 0 6px">';
                            html+='<span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span>';
                            html+='<div style="flex:1"><span style="font-weight:700;font-size:12px">'+d.barcode+'</span>';
                            if(d.model) html+=' <span style="font-size:11px;color:var(--text-muted)">'+d.model+'</span>';
                            html+='</div>';
                            html+='<span class="status-pill '+statusCls(d.status)+'">'+statusLabel(d.status)+'</span>';
                            html+='<button class="dev-unassign-btn" data-id="'+d.id+'" data-barcode="'+d.barcode+'" style="width:26px;height:26px;border:1px solid var(--border);border-radius:6px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all .2s;flex-shrink:0" title="Gerät entfernen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px"><path d="M18 6L6 18M6 6l12 12"/></svg></button>';
                            html+='</div>';
                        });
                    }
                    html+='</div>';
                });
                results.innerHTML=html;

                // Event-Handler für Bearbeiten
                document.querySelectorAll('.emp-edit-btn').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        var id=this.dataset.id;
                        var form=document.getElementById('editForm_'+id);
                        form.style.display=form.style.display==='none'?'block':'none';
                    });
                });

                // Event-Handler für Speichern
                document.querySelectorAll('.emp-save-btn').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        var id=this.dataset.id;
                        var fd2=new FormData();
                        fd2.append('api','update_employee');
                        fd2.append('employee_id',id);
                        fd2.append('vorname',document.getElementById('editVorname_'+id).value);
                        fd2.append('nachname',document.getElementById('editNachname_'+id).value);
                        fd2.append('personalnummer',document.getElementById('editPnr_'+id).value);
                        fetch('ausgabe.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
                            if(r.error){alert(r.error);return}
                            // Neu laden
                            document.getElementById('empLookup').dispatchEvent(new Event('input'));
                        });
                    });
                });

                // Event-Handler für Abbrechen
                document.querySelectorAll('.emp-cancel-btn').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        document.getElementById('editForm_'+this.dataset.id).style.display='none';
                    });
                });

                // Event-Handler für Löschen
                document.querySelectorAll('.emp-delete-btn').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        var name=this.dataset.name;
                        if(!confirm('Mitarbeiter "'+name+'" wirklich löschen?\n\nAlle zugewiesenen Geräte werden zurück ins Lager gelegt.'))return;
                        var fd2=new FormData();
                        fd2.append('api','delete_employee');
                        fd2.append('employee_id',this.dataset.id);
                        fetch('ausgabe.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
                            if(r.error){alert(r.error);return}
                            document.getElementById('empLookup').dispatchEvent(new Event('input'));
                        });
                    });
                });

                // Event-Handler für Gerät entfernen
                document.querySelectorAll('.dev-unassign-btn').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        var barcode=this.dataset.barcode;
                        if(!confirm('Gerät "'+barcode+'" vom Mitarbeiter entfernen?\n\nDas Gerät wird zurück ins Lager gelegt.'))return;
                        var fd2=new FormData();
                        fd2.append('api','unassign_device');
                        fd2.append('device_id',this.dataset.id);
                        fetch('ausgabe.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
                            if(r.error){alert(r.error);return}
                            document.getElementById('empLookup').dispatchEvent(new Event('input'));
                        });
                    });
                });
            });
        },250);
    });
})();
</script>
</body>
</html>