<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'ausmustern';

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

    if ($action === 'lookup') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $device = findDevice($pdo, $raw);
        if (!$device) {
            echo json_encode(['error' => 'Gerät nicht in der Datenbank gefunden']);
        } elseif ($device['status'] === 'ausgemustert') {
            echo json_encode(['error' => 'Gerät ist bereits ausgemustert']);
        } else {
            // Historie-Count
            $hc = $pdo->prepare("SELECT COUNT(*) FROM activities WHERE device_id = ?");
            $hc->execute([$device['id']]);
            $device['history_count'] = $hc->fetchColumn();
            // Swap-Count
            $sc = $pdo->prepare("SELECT COUNT(*) FROM swaps WHERE defect_device_id = ? OR replacement_device_id = ?");
            $sc->execute([$device['id'], $device['id']]);
            $device['swap_count'] = $sc->fetchColumn();
            echo json_encode(['found' => true, 'device' => $device]);
        }
        exit;
    }

    if ($action === 'retire') {
        $id = (int)($_POST['device_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $confirm = $_POST['confirm'] ?? '';
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        if ($confirm !== 'AUSMUSTERN') { echo json_encode(['error' => 'Bestätigung fehlt']); exit; }
        if (!$reason) $reason = 'Nicht reparierbar';

        $pdo->beginTransaction();
        try {
            $bar = $pdo->query("SELECT barcode FROM devices WHERE id = $id")->fetchColumn();
            $pdo->prepare("UPDATE devices SET status = 'ausgemustert', notes = ? WHERE id = ?")->execute([$reason, $id]);
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgemustert', ?)")->execute([$id, 'Grund: ' . $reason]);
            $pdo->commit();
            echo json_encode(['success' => true, 'barcode' => $bar]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$ausgemustert = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'ausgemustert'")->fetchColumn();
$total = $pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$recentRetired = $pdo->query("SELECT d.barcode, d.device_type, d.model, d.notes, a.created_at FROM devices d JOIN activities a ON a.device_id = d.id WHERE d.status = 'ausgemustert' AND a.action = 'Ausgemustert' ORDER BY a.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerät ausmustern - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;
            --border:#e3e8ef;--border-light:#f0f2f5;
            --text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;
            --primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;
            --green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;
            --amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;
            --red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;
            --purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;
            --slate:#64748b;--slate-light:#f1f5f9;
            --r:12px;--r-lg:16px;
            --sh-md:0 4px 6px -1px rgba(0,0,0,.07),0 2px 4px -2px rgba(0,0,0,.05);
            --tr:.2s cubic-bezier(.4,0,.2,1)
        }
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

        .header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100;border-bottom:1px solid rgba(255,255,255,.06)}
        .logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none;letter-spacing:-.3px}
        .logo-icon{width:36px;height:36px;background:linear-gradient(135deg,#3b82f6,#2563eb);border-radius:10px;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 8px rgba(37,99,235,.3)}
        .logo-icon svg{width:18px;height:18px;stroke:#fff}
        .header-nav{display:flex;align-items:center;gap:4px}
        .header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all var(--tr)}
        .header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
        .header-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
        .header-right{display:flex;align-items:center;gap:16px}
        .header-time{color:rgba(255,255,255,.4);font-size:13px;font-weight:500}
        .header-divider{width:1px;height:24px;background:rgba(255,255,255,.1)}
        .header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600;padding:6px 12px 6px 6px;border-radius:10px}
        .user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}

        .main{max-width:1100px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-head{margin:0 0 28px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 6px}
        .page-head p{font-size:14px;color:var(--text-sec)}

        .layout{display:grid;grid-template-columns:1fr 320px;gap:24px}

        /* Stepper */
        .stepper{display:flex;align-items:center;gap:0;margin:0 0 28px;padding:18px 24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg)}
        .step{display:flex;align-items:center;gap:10px;flex:1}
        .step-num{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;background:var(--border-light);color:var(--text-muted);transition:all .3s;flex-shrink:0}
        .step.active .step-num{background:var(--primary);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .step.done .step-num{background:var(--green);color:#fff}
        .step-label{font-size:12px;font-weight:600;color:var(--text-muted);transition:color .3s}
        .step.active .step-label{color:var(--text)}
        .step.done .step-label{color:var(--green-dark)}
        .step-line{flex:0 0 auto;width:50px;height:2px;background:var(--border-light);margin:0 4px;border-radius:2px;transition:background .3s}
        .step-line.done{background:var(--green)}

        /* Card */
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px}
        .flow-card{display:none}
        .flow-card.active{display:block;animation:fadeUp .3s ease}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .card h2{font-size:17px;font-weight:700;margin:0 0 4px;letter-spacing:-.2px}
        .card .sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}

        /* Scan */
        .scan-group{margin:0 0 20px}
        .scan-group>label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .scan-wrap{position:relative}
        .scan-input{width:100%;padding:14px 50px 14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .scan-input::placeholder{color:var(--text-muted);font-weight:400}
        .scan-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .scan-icon svg{width:20px;height:20px}

        /* Device Info */
        .device-info{border:1px solid var(--border);border-radius:var(--r);padding:20px;margin:0 0 20px;background:var(--surface-hover)}
        .di-header{display:flex;align-items:center;gap:14px;margin:0 0 16px}
        .di-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .di-icon svg{width:22px;height:22px}
        .di-title{font-size:16px;font-weight:800;letter-spacing:-.2px}
        .di-sub{font-size:12px;color:var(--text-sec);margin:2px 0 0}
        .di-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px}
        .di-item{padding:12px 14px;background:var(--surface);border-radius:8px;border:1px solid var(--border-light)}
        .di-label{font-size:11px;color:var(--text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.4px}
        .di-value{font-size:13px;font-weight:700;margin:4px 0 0}
        .di-stat{font-size:11px;color:var(--text-muted);margin:2px 0 0}
        .status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block}
        .status-lager{background:var(--green-light);color:var(--green-dark)}
        .status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
        .status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
        .status-defekt{background:var(--red-light);color:var(--red-dark)}

        /* Reason Grid */
        .reason-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin:0 0 20px}
        .reason-option{padding:16px;border:2px solid var(--border);border-radius:var(--r);cursor:pointer;transition:all var(--tr);display:flex;align-items:center;gap:12px}
        .reason-option:hover{border-color:var(--text-muted)}
        .reason-option.selected{border-color:var(--red);background:var(--red-light)}
        .reason-option input{display:none}
        .reason-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:var(--border-light);transition:all .3s}
        .reason-option.selected .reason-icon{background:var(--red);box-shadow:0 2px 8px rgba(220,38,38,.2)}
        .reason-option.selected .reason-icon svg{stroke:#fff}
        .reason-icon svg{width:18px;height:18px;stroke:var(--text-muted);transition:stroke .3s}
        .reason-text{font-size:13px;font-weight:600;color:var(--text-sec);transition:color .3s}
        .reason-option.selected .reason-text{color:var(--red-dark)}

        /* Form */
        .form-group{margin:0 0 16px}
        .form-group label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .form-control{width:100%;padding:12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .form-control:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        textarea.form-control{resize:vertical;min-height:80px}

        /* Warning Box */
        .warning-box{background:#fef2f2;border:2px solid #fecaca;border-radius:var(--r);padding:20px;margin:0 0 20px}
        .warning-header{display:flex;align-items:center;gap:10px;margin:0 0 10px}
        .warning-icon{width:36px;height:36px;background:var(--red);border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .warning-icon svg{width:20px;height:20px;stroke:#fff}
        .warning-title{font-size:15px;font-weight:700;color:var(--red-dark)}
        .warning-text{font-size:13px;color:#991b1b;line-height:1.6;margin:0 0 16px}
        .confirm-input-wrap{position:relative}
        .confirm-input{width:100%;padding:12px 16px;border:2px solid #fecaca;border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:600;background:#fff;color:var(--red-dark);transition:border-color var(--tr);letter-spacing:.5px}
        .confirm-input:focus{outline:none;border-color:var(--red)}
        .confirm-input::placeholder{color:#d4a0a0;font-weight:500;letter-spacing:0}
        .confirm-hint{font-size:11px;color:#b91c1c;margin:6px 0 0;font-weight:500}

        /* Buttons */
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .btn-primary:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
        .btn-danger{background:linear-gradient(135deg,#dc2626,#b91c1c);color:#fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
        .btn-danger:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(220,38,38,.35)}
        .btn-danger:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn svg{width:16px;height:16px}
        .btn-row{display:flex;gap:12px;margin:24px 0 0}

        /* Alert */
        .alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
        .alert.show{display:flex}
        .alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert svg{width:18px;height:18px;flex-shrink:0}

        /* Success */
        .success-screen{text-align:center;padding:20px 0}
        .success-icon-wrap{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px}
        .success-icon-wrap svg{width:36px;height:36px}
        .success-screen h2{font-size:22px;font-weight:800;margin:0 0 8px;letter-spacing:-.3px}
        .success-screen p{font-size:14px;color:var(--text-sec);margin:0 0 8px}
        .success-detail{display:inline-flex;align-items:center;gap:10px;padding:12px 20px;border-radius:var(--r);margin:16px 0;font-size:14px;font-weight:700;background:var(--slate-light);color:#475569}
        .success-detail svg{width:18px;height:18px}

        /* Sidebar */
        .sidebar-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px;margin:0 0 20px}
        .sidebar-card h4{font-size:14px;font-weight:700;margin:0 0 16px;letter-spacing:-.2px}
        .sb-stat{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface-hover);border-radius:var(--r);margin:0 0 10px}
        .sb-stat:last-child{margin:0}
        .sb-stat-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .sb-stat-icon svg{width:20px;height:20px}
        .sb-stat-label{font-size:12px;color:var(--text-muted);font-weight:500}
        .sb-stat-value{font-size:18px;font-weight:800;letter-spacing:-.3px;margin:2px 0 0}
        .retired-item{padding:10px 0;border-bottom:1px solid var(--border-light);display:flex;align-items:center;gap:10px}
        .retired-item:last-child{border-bottom:none}
        .retired-dot{width:8px;height:8px;border-radius:50%;background:var(--slate);flex-shrink:0}
        .retired-code{font-size:13px;font-weight:700}
        .retired-meta{font-size:11px;color:var(--text-muted)}
        .retired-reason{font-size:11px;color:var(--red);font-weight:600}

        .spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;display:none}
        @keyframes spin{to{transform:rotate(360deg)}}

        @media(max-width:900px){.layout{grid-template-columns:1fr}.main{padding:24px 20px 40px}.header{padding:0 20px}}
        @media(max-width:600px){.header-nav{display:none}.stepper{padding:14px 16px}.step-label{display:none}.step-line{width:24px}.di-grid{grid-template-columns:1fr 1fr}.reason-grid{grid-template-columns:1fr}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-head">
        <h1>Gerät ausmustern</h1>
        <p>Nicht reparierbar – dauerhaft aus dem Bestand entfernen</p>
    </div>

    <div class="layout">
        <div>
            <!-- Stepper -->
            <div class="stepper">
                <div class="step active" data-step="1"><div class="step-num">1</div><span class="step-label">Gerät scannen</span></div>
                <div class="step-line" id="line1"></div>
                <div class="step" data-step="2"><div class="step-num">2</div><span class="step-label">Grund wählen</span></div>
                <div class="step-line" id="line2"></div>
                <div class="step" data-step="3"><div class="step-num">3</div><span class="step-label">Bestätigen</span></div>
                <div class="step-line" id="line3"></div>
                <div class="step" data-step="4"><div class="step-num">4</div><span class="step-label">Abschluss</span></div>
            </div>

            <!-- STEP 1 -->
            <div class="card flow-card active" id="card1">
                <h2>Gerät scannen</h2>
                <p class="sub">Scannen Sie den Barcode des Geräts, das ausgemustert werden soll.</p>
                <div class="alert alert-error" id="alert1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert1Text"></span></div>
                <div class="scan-group">
                    <label>Barcode</label>
                    <div class="scan-wrap">
                        <input type="text" class="scan-input" id="scanBarcode" placeholder="Barcode scannen oder eingeben..." autofocus>
                        <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
                    </div>
                </div>
                <div id="deviceInfo" style="display:none"></div>
                <div class="btn-row" id="btnRow1" style="display:none">
                    <button class="btn btn-primary" id="btnToStep2">Weiter zum Grund<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button>
                </div>
            </div>

            <!-- STEP 2 -->
            <div class="card flow-card" id="card2">
                <h2>Ausmusterungsgrund</h2>
                <p class="sub">Warum wird das Gerät ausgemustert?</p>
                <div class="reason-grid" id="reasonGrid">
                    <label class="reason-option">
                        <input type="radio" name="reason" value="Nicht reparierbar">
                        <div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg></div>
                        <span class="reason-text">Nicht reparierbar</span>
                    </label>
                    <label class="reason-option">
                        <input type="radio" name="reason" value="Wirtschaftlicher Totalschaden">
                        <div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
                        <span class="reason-text">Wirtschaftlicher Totalschaden</span>
                    </label>
                    <label class="reason-option">
                        <input type="radio" name="reason" value="Veraltet / End of Life">
                        <div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
                        <span class="reason-text">Veraltet / End of Life</span>
                    </label>
                    <label class="reason-option">
                        <input type="radio" name="reason" value="Verloren / gestohlen">
                        <div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/><line x1="1" y1="1" x2="23" y2="23"/></svg></div>
                        <span class="reason-text">Verloren / gestohlen</span>
                    </label>
                    <label class="reason-option" style="grid-column:1/-1">
                        <input type="radio" name="reason" value="Sonstiges">
                        <div class="reason-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg></div>
                        <span class="reason-text">Sonstiges</span>
                    </label>
                </div>
                <div class="form-group" id="sonstigesGroup" style="display:none">
                    <label>Beschreibung</label>
                    <textarea class="form-control" id="sonstigesText" placeholder="Bitte Grund beschreiben..."></textarea>
                </div>
                <div class="btn-row">
                    <button class="btn btn-secondary" id="btnBack2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                    <button class="btn btn-primary" id="btnToStep3" disabled>Weiter zur Bestätigung<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button>
                </div>
            </div>

            <!-- STEP 3 -->
            <div class="card flow-card" id="card3">
                <h2>Sicherheitsabfrage</h2>
                <p class="sub">Bitte bestätigen Sie die Ausmusterung.</p>
                <div class="alert alert-error" id="alert3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span id="alert3Text"></span></div>
                <div id="confirmDeviceInfo"></div>
                <div class="warning-box">
                    <div class="warning-header">
                        <div class="warning-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
                        <span class="warning-title">Endgültige Aktion</span>
                    </div>
                    <p class="warning-text">Das Gerät wird dauerhaft aus dem aktiven Bestand entfernt. Es bleibt in der Datenbank für die Historie, kann aber nicht mehr in Umlauf gebracht werden.</p>
                    <label style="font-size:13px;font-weight:600;color:var(--red-dark);display:block;margin:0 0 8px">Tippen Sie AUSMUSTERN zur Bestätigung</label>
                    <div class="confirm-input-wrap">
                        <input type="text" class="confirm-input" id="confirmInput" placeholder="AUSMUSTERN" autocomplete="off" spellcheck="false">
                    </div>
                    <p class="confirm-hint">Groß- und Kleinschreibung wird ignoriert</p>
                </div>
                <div class="btn-row">
                    <button class="btn btn-secondary" id="btnBack3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                    <button class="btn btn-danger" id="btnConfirm" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>Endgültig ausmustern<div class="spinner" id="spinner"></div></button>
                </div>
            </div>

            <!-- STEP 4 -->
            <div class="card flow-card" id="card4">
                <div class="success-screen">
                    <div class="success-icon-wrap" style="background:var(--slate-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--slate)" stroke-width="2.5"><path d="M18 6L6 18M6 6l12 12"/></svg></div>
                    <h2>Gerät ausgemustert</h2>
                    <p>Das Gerät wurde aus dem aktiven Bestand entfernt.</p>
                    <div class="success-detail" id="successInfo"></div>
                    <div class="btn-row" style="justify-content:center">
                        <a href="ausmustern.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>Weiteres Gerät</a>
                        <a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div>
            <div class="sidebar-card">
                <h4>Statistik</h4>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--slate-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--slate)" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></div>
                    <div><p class="sb-stat-label">Ausgemustert</p><p class="sb-stat-value"><?= $ausgemustert ?></p></div>
                </div>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div>
                    <div><p class="sb-stat-label">Gesamt Geräte</p><p class="sb-stat-value"><?= $total ?></p></div>
                </div>
            </div>
            <?php if (!empty($recentRetired)): ?>
            <div class="sidebar-card">
                <h4>Zuletzt ausgemustert</h4>
                <?php foreach ($recentRetired as $rr): ?>
                <div class="retired-item">
                    <div class="retired-dot"></div>
                    <div style="flex:1">
                        <div class="retired-code"><?= htmlspecialchars($rr['barcode']) ?></div>
                        <div class="retired-meta"><?= $rr['device_type']==='scanner'?'Scanner':($rr['device_type']==='kopfhoerer'?'Kopfhörer':'Ladegerät') ?> · <?= htmlspecialchars($rr['model'] ?? '–') ?></div>
                        <?php if ($rr['notes']): ?><div class="retired-reason"><?= htmlspecialchars($rr['notes']) ?></div><?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="sidebar-card">
                <h4>Hinweis</h4>
                <div style="font-size:13px;color:var(--text-sec);line-height:1.7">
                    <p style="margin:0 0 10px">Ausgemusterte Geräte bleiben in der Datenbank für die Historie erhalten.</p>
                    <p style="margin:0">Dieser Vorgang kann nicht rückgängig gemacht werden. Prüfen Sie vorher ob eine Reparatur möglich ist.</p>
                </div>
            </div>
        </div>
    </div>

</main>

<script>
(function(){
    var device=null;
    var reason='';

    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('ausmustern.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){alert('Fehler: '+e.message)});
    }
    function showAlert(id,t){$(id).querySelector('span').textContent=t;$(id).classList.add('show')}
    function hideAlert(id){$(id).classList.remove('show')}
    function goStep(n){
        document.querySelectorAll('.flow-card').forEach(function(c){c.classList.remove('active')});
        $('card'+n).classList.add('active');
        document.querySelectorAll('.step').forEach(function(s,i){
            s.classList.remove('active','done');
            if(i+1<n)s.classList.add('done');else if(i+1===n)s.classList.add('active');
        });
        for(var i=1;i<=3;i++){var l=$('line'+i);if(l){if(i<n)l.classList.add('done');else l.classList.remove('done')}}
    }

    var statusLabels={lager:'Lager',einsatz:'Im Einsatz',reparatur:'In Reparatur',defekt:'Defekt'};
    var statusClasses={lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt'};

    function renderDevice(d){
        var type=d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        var typeBg=d.device_type==='scanner'?'var(--primary-light)':'var(--purple-light)';
        var typeStroke=d.device_type==='scanner'?'var(--primary)':'var(--purple)';
        return '<div class="device-info"><div class="di-header"><div class="di-icon" style="background:'+typeBg+'"><svg viewBox="0 0 24 24" fill="none" stroke="'+typeStroke+'" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div><div><div class="di-title">'+d.barcode+'</div><div class="di-sub">'+type+'</div></div></div><div class="di-grid"><div class="di-item"><div class="di-label">Status</div><div class="di-value"><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></div></div><div class="di-item"><div class="di-label">Hersteller</div><div class="di-value">'+(d.manufacturer||'–')+'</div></div><div class="di-item"><div class="di-label">Modell</div><div class="di-value">'+(d.model||'–')+'</div></div></div></div>';
    }

    // STEP 1
    var scanTimeout;
    function doScan(){
        var val=$('scanBarcode').value.trim();
        if(!val)return;
        hideAlert('alert1');$('deviceInfo').style.display='none';$('btnRow1').style.display='none';device=null;
        post({api:'lookup',barcode:val},function(res){
            $('scanBarcode').value='';$('scanBarcode').focus();
            if(res.error){showAlert('alert1',res.error);return}
            device=res.device;
            $('deviceInfo').innerHTML=renderDevice(res.device);
            $('deviceInfo').style.display='block';
            $('btnRow1').style.display='flex';
        });
    }
    $('scanBarcode').addEventListener('input',function(){clearTimeout(scanTimeout);if(this.value.trim().length>=2)scanTimeout=setTimeout(doScan,400)});
    $('scanBarcode').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(scanTimeout);doScan()}});
    $('btnToStep2').addEventListener('click',function(){goStep(2)});
    $('btnBack2').addEventListener('click',function(){goStep(1)});

    // STEP 2
    document.querySelectorAll('.reason-option').forEach(function(opt){
        opt.addEventListener('click',function(){
            document.querySelectorAll('.reason-option').forEach(function(o){o.classList.remove('selected')});
            this.classList.add('selected');
            var val=this.querySelector('input').value;
            $('btnToStep3').disabled=false;
            if(val==='Sonstiges'){$('sonstigesGroup').style.display='block'}
            else{$('sonstigesGroup').style.display='none'}
        });
    });

    $('btnToStep3').addEventListener('click',function(){
        var checked=document.querySelector('input[name="reason"]:checked');
        if(!checked)return;
        reason=checked.value;
        if(reason==='Sonstiges'){var t=$('sonstigesText').value.trim();reason=t||'Sonstiges'}
        $('confirmDeviceInfo').innerHTML=renderDevice(device);
        $('confirmInput').value='';
        $('btnConfirm').disabled=true;
        goStep(3);
        $('confirmInput').focus();
    });
    $('btnBack3').addEventListener('click',function(){goStep(2)});

    // STEP 3
    $('confirmInput').addEventListener('input',function(){
        $('btnConfirm').disabled=this.value.trim().toUpperCase()!=='AUSMUSTERN';
    });

    $('btnConfirm').addEventListener('click',function(){
        if(!device||this.disabled)return;
        hideAlert('alert3');
        this.disabled=true;$('spinner').style.display='inline-block';
        post({api:'retire',device_id:device.id,reason:reason,confirm:'AUSMUSTERN'},function(res){
            $('btnConfirm').disabled=false;$('spinner').style.display='none';
            if(res.error){showAlert('alert3',res.error);$('btnConfirm').disabled=false;return}
            $('successInfo').innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M18 6L6 18M6 6l12 12"/></svg>'+res.barcode+' – '+reason;
            goStep(4);
        });
    });
})();
</script>

</body>
</html>