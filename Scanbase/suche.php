<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'suche';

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

    // Barcode direkt suchen
    if ($action === 'scan') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $device = findDevice($pdo, $raw);
        if (!$device) { echo json_encode(['found' => false]); exit; }

        // Historie
        $hist = $pdo->prepare("SELECT action, details, created_at FROM activities WHERE device_id = ? ORDER BY created_at DESC LIMIT 20");
        $hist->execute([$device['id']]);
        $history = $hist->fetchAll(PDO::FETCH_ASSOC);

        // Swaps
        $sw = $pdo->prepare("SELECT s.*, d1.barcode as defect_barcode, d2.barcode as replacement_barcode, s.created_at as swap_date FROM swaps s LEFT JOIN devices d1 ON s.defect_device_id = d1.id LEFT JOIN devices d2 ON s.replacement_device_id = d2.id WHERE s.defect_device_id = ? OR s.replacement_device_id = ? ORDER BY s.created_at DESC");
        $sw->execute([$device['id'], $device['id']]);
        $swaps = $sw->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['found' => true, 'device' => $device, 'history' => $history, 'swaps' => $swaps]);
        exit;
    }

    // Textsuche - auch in serial_number und part_number
    if ($action === 'search') {
        $q = trim($_POST['q'] ?? '');
        $cleaned = cleanBarcode($q);
        if (strlen($q) < 2) { echo json_encode(['results' => []]); exit; }
        $stmt = $pdo->prepare("SELECT id, barcode, serial_number, device_type, model, manufacturer, status FROM devices WHERE barcode LIKE ? OR serial_number LIKE ? OR part_number LIKE ? OR model LIKE ? OR manufacturer LIKE ? OR barcode LIKE ? OR serial_number LIKE ? ORDER BY updated_at DESC LIMIT 15");
        $like = "%$q%";
        $likeCleaned = "%$cleaned%";
        $stmt->execute([$like, $like, $like, $like, $like, $likeCleaned, $likeCleaned]);
        echo json_encode(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    // Gerätedaten bearbeiten (gleiche Logik wie im Lagerbestand)
    if ($action === 'update') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $st = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $st->execute([$id]);
        $dev = $st->fetch(PDO::FETCH_ASSOC);
        if (!$dev) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }

        $device_type = $_POST['device_type'] ?? $dev['device_type'];
        if (!in_array($device_type, ['scanner','kopfhoerer','ladegeraet'])) $device_type = $dev['device_type'];
        $status = $_POST['status'] ?? $dev['status'];
        if (!in_array($status, ['neu','lager','einsatz','defekt','reparatur','ausgemustert'])) $status = $dev['status'];
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $serial_number = trim($_POST['serial_number'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        // Seriennummer-Eindeutigkeit prüfen (falls geändert)
        if ($serial_number !== '' && $serial_number !== (string)$dev['serial_number']) {
            $chk = $pdo->prepare("SELECT barcode FROM devices WHERE serial_number = ? AND id != ?");
            $chk->execute([$serial_number, $id]);
            $other = $chk->fetchColumn();
            if ($other) { echo json_encode(['error' => 'Diese Seriennummer ist bereits dem Gerät ' . $other . ' zugeordnet.']); exit; }
        }

        try {
            $pdo->prepare("UPDATE devices SET device_type = ?, model = ?, manufacturer = ?, serial_number = ?, part_number = ?, status = ?, notes = ? WHERE id = ?")
                ->execute([$device_type, $model ?: null, $manufacturer ?: null, $serial_number ?: null, $part_number ?: null, $status, $notes ?: null, $id]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'Speichern fehlgeschlagen: ' . $e->getMessage()]);
            exit;
        }

        try {
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Bearbeitet', ?)")
                ->execute([$id, 'Gerätedaten über die Suche bearbeitet']);
        } catch (Exception $e) { /* Logging optional */ }

        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$total = $pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$recentDevices = $pdo->query("SELECT barcode, device_type, model, status, updated_at FROM devices ORDER BY updated_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerät suchen - ScanBase</title>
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

        /* Search Box */
        .search-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px;margin:0 0 20px}
        .search-card h2{font-size:17px;font-weight:700;margin:0 0 4px;letter-spacing:-.2px}
        .search-card .sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}
        .scan-wrap{position:relative;margin:0 0 6px}
        .scan-input{width:100%;padding:16px 54px 16px 18px;border:2px solid var(--border);border-radius:var(--r);font-size:16px;font-family:inherit;font-weight:600;transition:border-color var(--tr);background:var(--surface)}
        .scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 4px rgba(37,99,235,.08)}
        .scan-input::placeholder{color:var(--text-muted);font-weight:400}
        .scan-btn{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:42px;height:42px;border:none;background:var(--primary);border-radius:10px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all var(--tr)}
        .scan-btn:hover{background:var(--primary-dark)}
        .scan-btn svg{width:20px;height:20px;stroke:#fff}
        .search-hint{font-size:12px;color:var(--text-muted);margin:0}

        /* Autocomplete */
        .ac-wrap{position:relative}
        .ac-list{position:absolute;top:calc(100% + 4px);left:0;right:0;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--sh-md);z-index:50;display:none;max-height:320px;overflow-y:auto}
        .ac-list.show{display:block}
        .ac-item{display:flex;align-items:center;gap:14px;padding:12px 16px;cursor:pointer;transition:background var(--tr);border-bottom:1px solid var(--border-light)}
        .ac-item:last-child{border-bottom:none}
        .ac-item:hover{background:var(--surface-hover)}
        .ac-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
        .ac-info{flex:1}
        .ac-code{font-size:14px;font-weight:700}
        .ac-meta{font-size:11px;color:var(--text-muted)}
        .ac-status{font-size:11px;font-weight:700;padding:3px 10px;border-radius:12px}
        .ac-none{padding:20px;text-align:center;font-size:13px;color:var(--text-muted)}

        /* Device Detail */
        .detail-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden;display:none}
        .detail-card.show{display:block;animation:fadeUp .3s ease}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .detail-top{padding:28px;border-bottom:1px solid var(--border)}
        .detail-header{display:flex;align-items:center;gap:16px;margin:0 0 20px}
        .detail-icon{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .detail-icon svg{width:26px;height:26px}
        .detail-barcode{font-size:22px;font-weight:800;letter-spacing:-.4px}
        .detail-type{font-size:13px;color:var(--text-sec);margin:2px 0 0}
        .detail-close{margin-left:auto;width:36px;height:36px;border:1px solid var(--border);border-radius:10px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all var(--tr)}
        .detail-close:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
        .detail-close svg{width:16px;height:16px}
        .detail-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
        .dg-item{padding:14px 16px;background:var(--surface-hover);border-radius:var(--r);border:1px solid var(--border-light)}
        .dg-label{font-size:11px;color:var(--text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.4px}
        .dg-value{font-size:14px;font-weight:700;margin:5px 0 0}
        .dg-full{grid-column:1/-1}
        .dg-defect{background:var(--red-light);border-color:#fecaca}
        .dg-defect .dg-label{color:var(--red)}
        .dg-defect .dg-value{color:var(--red-dark)}

        /* Tabs inside detail */
        .detail-tabs{display:flex;border-bottom:1px solid var(--border);padding:0 28px}
        .dtab{padding:14px 20px;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;transition:all var(--tr);background:none;border-top:none;border-left:none;border-right:none;font-family:inherit}
        .dtab:hover{color:var(--text)}
        .dtab.active{color:var(--primary);border-bottom-color:var(--primary)}
        .detail-panel{display:none;padding:24px 28px}
        .detail-panel.active{display:block}

        /* History Timeline */
        .timeline{position:relative;padding-left:24px}
        .timeline::before{content:'';position:absolute;left:7px;top:8px;bottom:8px;width:2px;background:var(--border);border-radius:2px}
        .tl-item{position:relative;padding:0 0 20px;display:flex;gap:14px}
        .tl-item:last-child{padding-bottom:0}
        .tl-dot{position:absolute;left:-20px;top:4px;width:12px;height:12px;border-radius:50%;border:2px solid var(--surface);z-index:1}
        .tl-content{flex:1}
        .tl-action{font-size:13px;font-weight:700}
        .tl-details{font-size:12px;color:var(--text-sec);margin:3px 0 0;line-height:1.5}
        .tl-date{font-size:11px;color:var(--text-muted);margin:4px 0 0;font-variant-numeric:tabular-nums}

        /* Swap Info */
        .swap-item{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface-hover);border:1px solid var(--border-light);border-radius:var(--r);margin:0 0 10px}
        .swap-item:last-child{margin:0}
        .swap-arrow-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .swap-arrow-icon svg{width:16px;height:16px}
        .swap-info{flex:1}
        .swap-codes{font-size:13px;font-weight:700}
        .swap-meta{font-size:11px;color:var(--text-muted);margin:2px 0 0}

        .status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block}
        .status-neu{background:#ccfbf1;color:#0f766e}
        .status-lager{background:var(--green-light);color:var(--green-dark)}
        .status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
        .status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
        .status-defekt{background:var(--red-light);color:var(--red-dark)}
        .status-ausgemustert{background:var(--slate-light);color:#475569}

        /* Sidebar */
        .sidebar-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px;margin:0 0 20px}
        .sidebar-card h4{font-size:14px;font-weight:700;margin:0 0 16px;letter-spacing:-.2px}
        .recent-item{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border-light);cursor:pointer;transition:all var(--tr)}
        .recent-item:last-child{border-bottom:none}
        .recent-item:hover{padding-left:4px}
        .recent-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
        .recent-info{flex:1}
        .recent-code{font-size:13px;font-weight:700}
        .recent-meta{font-size:11px;color:var(--text-muted)}
        .recent-status{font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px}

        .empty-detail{text-align:center;padding:48px 20px;color:var(--text-muted)}
        .empty-detail svg{width:56px;height:56px;margin:0 0 16px;stroke:var(--border)}
        .empty-detail p{font-size:14px;line-height:1.6}
        .empty-detail .hint{font-size:12px;color:var(--text-muted);margin:8px 0 0}

        /* Edit-Button im Detail-Header */
        .detail-edit{width:36px;height:36px;border:1px solid var(--border);border-radius:10px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .detail-edit:hover{background:var(--primary-light);border-color:var(--primary);color:var(--primary)}
        .detail-edit svg{width:16px;height:16px}

        /* Edit Modal */
        .modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.45);display:none;align-items:center;justify-content:center;z-index:1000;padding:20px}
        .modal-overlay.show{display:flex;animation:fadeUp .2s ease}
        .modal{background:var(--surface);border-radius:var(--r-lg);width:100%;max-width:560px;max-height:90vh;overflow:auto;box-shadow:0 20px 50px rgba(0,0,0,.3)}
        .modal-head{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border)}
        .modal-head h3{font-size:17px;font-weight:800}
        .modal-close{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted)}
        .modal-close:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
        .modal-close svg{width:16px;height:16px}
        .modal-body{padding:20px 22px}
        .modal-foot{display:flex;justify-content:flex-end;gap:10px;padding:16px 22px;border-top:1px solid var(--border)}
        .ef-barcode{font-size:13px;color:var(--text-sec);background:var(--border-light);border:1px solid var(--border);border-radius:8px;padding:10px 14px;margin:0 0 16px}
        .ef-row{display:flex;gap:14px}
        .ef-group{flex:1;margin:0 0 14px}
        .ef-group label{display:block;font-size:12px;font-weight:700;color:var(--text-sec);margin:0 0 5px}
        .ef-input{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;background:var(--surface);color:var(--text)}
        .ef-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        textarea.ef-input{resize:vertical;min-height:60px}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .ef-alert{display:none;background:var(--red-light);color:var(--red-dark);border-radius:8px;padding:10px 14px;font-size:13px;font-weight:600;margin:4px 0 0}
        .ef-alert.show{display:block}
        @media(max-width:560px){.ef-row{flex-direction:column;gap:0}}

        @media(max-width:900px){.layout{grid-template-columns:1fr}.main{padding:24px 20px 40px}.header{padding:0 20px}}
        @media(max-width:600px){.header-nav{display:none}.detail-grid{grid-template-columns:1fr 1fr}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-head">
        <h1>Gerät suchen</h1>
        <p>Per Barcode scannen oder nach Modell/Hersteller suchen</p>
    </div>

    <div class="layout">
        <div>
            <!-- Search -->
            <div class="search-card">
                <h2>Barcode scannen oder suchen</h2>
                <p class="sub">Scannen Sie einen Barcode für sofortige Ergebnisse oder tippen Sie um zu suchen.</p>
                <div class="ac-wrap">
                    <div class="scan-wrap">
                        <input type="text" class="scan-input" id="searchInput" placeholder="Barcode, Modell oder Hersteller..." autofocus>
                        <button class="scan-btn" id="scanBtn"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></button>
                    </div>
                    <div class="ac-list" id="acList"></div>
                </div>
                <p class="search-hint"><?= $total ?> Geräte in der Datenbank</p>
            </div>

            <!-- Detail (hidden by default) -->
            <div class="detail-card" id="detailCard">
                <div class="detail-top" id="detailTop"></div>
                <div class="detail-tabs" id="detailTabs">
                    <button class="dtab active" data-tab="info">Informationen</button>
                    <button class="dtab" data-tab="history">Historie</button>
                    <button class="dtab" data-tab="swaps">Tausch-Verknüpfungen</button>
                </div>
                <div class="detail-panel active" id="panel-info"></div>
                <div class="detail-panel" id="panel-history"></div>
                <div class="detail-panel" id="panel-swaps"></div>
            </div>

            <!-- Empty State -->
            <div class="empty-detail" id="emptyState">
                <svg viewBox="0 0 24 24" fill="none" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                <p>Scannen oder suchen Sie ein Gerät,<br>um Details anzuzeigen.</p>
                <p class="hint">Tipp: Der Scanner-Eingang wird automatisch erkannt</p>
            </div>
        </div>

        <!-- Sidebar -->
        <div>
            <div class="sidebar-card">
                <h4>Zuletzt aktualisiert</h4>
                <?php foreach ($recentDevices as $rd): ?>
                <div class="recent-item" data-barcode="<?= htmlspecialchars($rd['barcode']) ?>">
                    <div class="recent-dot" style="background:<?= $rd['device_type']==='scanner'?'var(--primary)':'var(--purple)' ?>"></div>
                    <div class="recent-info">
                        <div class="recent-code"><?= htmlspecialchars($rd['barcode']) ?></div>
                        <div class="recent-meta"><?= $rd['device_type']==='scanner'?'Scanner':($rd['device_type']==='kopfhoerer'?'Kopfhörer':'Ladegerät') ?> · <?= htmlspecialchars($rd['model'] ?? '–') ?></div>
                    </div>
                    <?php
                        $sMap=['neu'=>['Neu','status-neu'],'lager'=>['Lager','status-lager'],'einsatz'=>['Einsatz','status-einsatz'],'reparatur'=>['Reparatur','status-reparatur'],'defekt'=>['Defekt','status-defekt'],'ausgemustert'=>['Ausgem.','status-ausgemustert']];
                        $s=$sMap[$rd['status']]??['?',''];
                    ?>
                    <span class="recent-status <?= $s[1] ?>"><?= $s[0] ?></span>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="sidebar-card">
                <h4>Tipps</h4>
                <div style="font-size:13px;color:var(--text-sec);line-height:1.7">
                    <p style="margin:0 0 10px">Barcode scannen liefert sofort das exakte Gerät mit kompletter Historie.</p>
                    <p style="margin:0 0 10px">Textsuche findet Geräte nach Modell, Hersteller oder Barcode-Teilen.</p>
                    <p style="margin:0">Klicken Sie auf ein Gerät in der Sidebar um es direkt aufzurufen.</p>
                </div>
            </div>
        </div>
    </div>

</main>

<!-- Bearbeiten-Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <div class="modal-head">
            <h3>Gerät bearbeiten</h3>
            <button class="modal-close" id="editClose" title="Schließen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <div class="ef-barcode">Barcode: <strong id="efBarcode"></strong> · Gerätenummer: <strong id="efGeraetenummer"></strong></div>
            <input type="hidden" id="efId">
            <div class="ef-row">
                <div class="ef-group">
                    <label>Gerätetyp</label>
                    <select class="ef-input" id="efType">
                        <option value="scanner">Scanner</option>
                        <option value="kopfhoerer">Kopfhörer</option>
                        <option value="ladegeraet">Ladegerät</option>
                    </select>
                </div>
                <div class="ef-group">
                    <label>Status</label>
                    <select class="ef-input" id="efStatus">
                        <option value="neu">Neu</option>
                        <option value="lager">Lager</option>
                        <option value="einsatz">Im Einsatz</option>
                        <option value="reparatur">Reparatur</option>
                        <option value="defekt">Defekt</option>
                        <option value="ausgemustert">Ausgemustert</option>
                    </select>
                </div>
            </div>
            <div class="ef-row">
                <div class="ef-group"><label>Modell</label><input class="ef-input" id="efModel" type="text"></div>
                <div class="ef-group"><label>Hersteller</label><input class="ef-input" id="efMfr" type="text"></div>
            </div>
            <div class="ef-row">
                <div class="ef-group"><label>Seriennummer</label><input class="ef-input" id="efSerial" type="text"></div>
                <div class="ef-group"><label>Teilenummer (P/N)</label><input class="ef-input" id="efPart" type="text"></div>
            </div>
            <div class="ef-group" style="margin:0"><label>Notizen</label><textarea class="ef-input" id="efNotes"></textarea></div>
            <div class="ef-alert" id="efAlert"></div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-secondary" id="editCancel">Abbrechen</button>
            <button class="btn btn-primary" id="editSave">Speichern</button>
        </div>
    </div>
</div>

<script>
(function(){
    var statusLabels={neu:'Neu',lager:'Lager',einsatz:'Im Einsatz',reparatur:'In Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
    var statusClasses={neu:'status-neu',lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};
    var actionColors={Tausch:'var(--red)',Angelegt:'var(--green)',Repariert:'var(--green)',Ausgabe:'var(--primary)',Ausgemustert:'var(--slate)'};
    var currentDevice=null;

    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('suche.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){console.error(e)});
    }
    function fmtDate(d){if(!d)return '–';var p=d.split(/[-T ]/);if(p.length<3)return d;return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]}
    function fmtDateTime(d){if(!d)return '–';var p=d.split(/[-T :]/);if(p.length<5)return fmtDate(d);return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]+' '+p[3]+':'+p[4]}

    function loadDevice(barcode){
        post({api:'scan',barcode:barcode},function(res){
            if(!res.found){
                $('detailCard').classList.remove('show');
                $('emptyState').innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/></svg><p>Gerät <strong>'+barcode+'</strong> nicht gefunden.</p><p class="hint">Prüfen Sie den Barcode und versuchen Sie es erneut.</p>';
                $('emptyState').style.display='block';
                return;
            }
            $('emptyState').style.display='none';
            var d=res.device;
            currentDevice=d;
            var type=d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
            var typeBg=d.device_type==='scanner'?'var(--primary-light)':'var(--purple-light)';
            var typeStroke=d.device_type==='scanner'?'var(--primary)':'var(--purple)';

            // Header
            $('detailTop').innerHTML='<div class="detail-header"><div class="detail-icon" style="background:'+typeBg+'"><svg viewBox="0 0 24 24" fill="none" stroke="'+typeStroke+'" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div><div><div class="detail-barcode">'+d.barcode+'</div><div class="detail-type">'+type+'</div></div><button class="detail-edit" onclick="openEditCurrent()" title="Bearbeiten"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg></button><button class="detail-close" onclick="closeDetail()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div>';

            // Info Panel
            var info='<div class="detail-grid">';
            info+='<div class="dg-item"><div class="dg-label">Status</div><div class="dg-value"><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></div></div>';
            info+='<div class="dg-item"><div class="dg-label">Hersteller</div><div class="dg-value">'+(d.manufacturer||'–')+'</div></div>';
            info+='<div class="dg-item"><div class="dg-label">Modell</div><div class="dg-value">'+(d.model||'–')+'</div></div>';
            if(d.serial_number) info+='<div class="dg-item"><div class="dg-label">Seriennummer (S/N)</div><div class="dg-value">'+d.serial_number+'</div></div>';
            if(d.part_number) info+='<div class="dg-item"><div class="dg-label">Teilenummer (P/N)</div><div class="dg-value">'+d.part_number+'</div></div>';
            if(d.manufacture_date) info+='<div class="dg-item"><div class="dg-label">Herstellungsdatum</div><div class="dg-value">'+d.manufacture_date+'</div></div>';
            if(d.device_type_code) info+='<div class="dg-item dg-full"><div class="dg-label">Type-Code</div><div class="dg-value" style="font-family:monospace;font-size:12px">'+d.device_type_code+'</div></div>';
            info+='<div class="dg-item"><div class="dg-label">Erfasst am</div><div class="dg-value">'+fmtDate(d.created_at)+'</div></div>';
            info+='<div class="dg-item"><div class="dg-label">Letzte Änderung</div><div class="dg-value">'+fmtDate(d.updated_at)+'</div></div>';
            if(d.defect_category) info+='<div class="dg-item dg-defect"><div class="dg-label">Defekt</div><div class="dg-value">'+d.defect_category+'</div></div>';
            if(d.notes) info+='<div class="dg-item dg-full"><div class="dg-label">Notizen</div><div class="dg-value" style="font-weight:500;font-size:13px">'+d.notes+'</div></div>';
            info+='</div>';
            $('panel-info').innerHTML=info;

            // History
            if(res.history.length){
                var h='<div class="timeline">';
                res.history.forEach(function(item){
                    var col=actionColors[item.action]||'var(--slate)';
                    h+='<div class="tl-item"><div class="tl-dot" style="background:'+col+'"></div><div class="tl-content"><div class="tl-action">'+item.action+'</div>';
                    if(item.details) h+='<div class="tl-details">'+item.details+'</div>';
                    h+='<div class="tl-date">'+fmtDateTime(item.created_at)+'</div></div></div>';
                });
                h+='</div>';
                $('panel-history').innerHTML=h;
            } else {
                $('panel-history').innerHTML='<div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Keine Historie vorhanden</div>';
            }

            // Swaps
            if(res.swaps.length){
                var sw='';
                res.swaps.forEach(function(s){
                    var isDefect=s.defect_barcode===d.barcode;
                    sw+='<div class="swap-item"><div class="swap-arrow-icon" style="background:'+(isDefect?'var(--red-light)':'var(--green-light)')+'"><svg viewBox="0 0 24 24" fill="none" stroke="'+(isDefect?'var(--red)':'var(--green)')+'" stroke-width="2"><path d="M13 3L17 7L13 11M7 17L3 13L7 9"/><path d="M17 7H8M3 13H12"/></svg></div><div class="swap-info"><div class="swap-codes">'+(isDefect?'Ersetzt durch <strong>'+s.replacement_barcode+'</strong>':'Ersatz für <strong>'+s.defect_barcode+'</strong>')+'</div><div class="swap-meta">'+(s.defect_category||'–')+' · '+fmtDate(s.swap_date)+'</div></div></div>';
                });
                $('panel-swaps').innerHTML=sw;
            } else {
                $('panel-swaps').innerHTML='<div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Keine Tausch-Verknüpfungen</div>';
            }

            // Show & reset tabs
            $('detailCard').classList.add('show');
            document.querySelectorAll('.dtab').forEach(function(t,i){t.classList.toggle('active',i===0)});
            document.querySelectorAll('.detail-panel').forEach(function(p,i){p.classList.toggle('active',i===0)});
        });
    }

    window.closeDetail=function(){
        $('detailCard').classList.remove('show');
        $('emptyState').style.display='block';
        $('emptyState').innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke-width="1.5" stroke="var(--border)"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg><p>Scannen oder suchen Sie ein Gerät,<br>um Details anzuzeigen.</p><p class="hint">Tipp: Der Scanner-Eingang wird automatisch erkannt</p>';
    };

    // === Bearbeiten-Modal ===
    window.openEditCurrent=function(){
        if(!currentDevice) return;
        var d=currentDevice;
        $('efId').value=d.id;
        $('efBarcode').textContent=d.barcode||'–';
        $('efGeraetenummer').textContent=d.geraetenummer||'—';
        $('efType').value=d.device_type||'scanner';
        $('efStatus').value=d.status||'lager';
        $('efModel').value=d.model||'';
        $('efMfr').value=d.manufacturer||'';
        $('efSerial').value=d.serial_number||'';
        $('efPart').value=d.part_number||'';
        $('efNotes').value=d.notes||'';
        $('efAlert').classList.remove('show');
        $('editModal').classList.add('show');
    };
    function closeEdit(){ $('editModal').classList.remove('show'); }
    function saveEdit(){
        var alertEl=$('efAlert');
        alertEl.classList.remove('show');
        $('editSave').disabled=true;
        var barcode=currentDevice?currentDevice.barcode:'';
        post({
            api:'update',
            device_id:$('efId').value,
            device_type:$('efType').value,
            status:$('efStatus').value,
            model:$('efModel').value.trim(),
            manufacturer:$('efMfr').value.trim(),
            serial_number:$('efSerial').value.trim(),
            part_number:$('efPart').value.trim(),
            notes:$('efNotes').value.trim()
        },function(res){
            $('editSave').disabled=false;
            if(!res||res.error){ alertEl.textContent='Fehler: '+((res&&res.error)||'Unbekannter Fehler'); alertEl.classList.add('show'); return; }
            closeEdit();
            if(barcode) loadDevice(barcode); // Detailansicht mit neuen Daten neu laden
        });
    }
    $('editSave').addEventListener('click',saveEdit);
    $('editCancel').addEventListener('click',closeEdit);
    $('editClose').addEventListener('click',closeEdit);
    $('editModal').addEventListener('click',function(e){ if(e.target===this) closeEdit(); });
    document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeEdit(); });

    // Tabs
    document.querySelectorAll('.dtab').forEach(function(tab){
        tab.addEventListener('click',function(){
            document.querySelectorAll('.dtab').forEach(function(t){t.classList.remove('active')});
            document.querySelectorAll('.detail-panel').forEach(function(p){p.classList.remove('active')});
            this.classList.add('active');
            $('panel-'+this.dataset.tab).classList.add('active');
        });
    });

    // Search / Autocomplete
    var searchTimeout;
    var input=$('searchInput');

    input.addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var val=this.value.trim();
        if(val.length<2){$('acList').classList.remove('show');return}
        searchTimeout=setTimeout(function(){
            post({api:'search',q:val},function(res){
                if(!res.results.length){
                    $('acList').innerHTML='<div class="ac-none">Keine Ergebnisse für "'+val+'"</div>';
                    $('acList').classList.add('show');
                    return;
                }
                var html='';
                res.results.forEach(function(r){
                    var type=r.device_type==='scanner'?'Scanner':(r.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
                    var dotColor=r.device_type==='scanner'?'var(--primary)':'var(--purple)';
                    var sl=statusLabels[r.status]||r.status;
                    var sc=statusClasses[r.status]||'';
                    html+='<div class="ac-item" data-barcode="'+r.barcode+'"><div class="ac-dot" style="background:'+dotColor+'"></div><div class="ac-info"><div class="ac-code">'+r.barcode+'</div><div class="ac-meta">'+type+' · '+(r.model||'–')+' · '+(r.manufacturer||'–')+'</div></div><span class="ac-status '+sc+'">'+sl+'</span></div>';
                });
                $('acList').innerHTML=html;
                $('acList').classList.add('show');
                document.querySelectorAll('.ac-item').forEach(function(item){
                    item.addEventListener('click',function(){
                        var bc=this.dataset.barcode;
                        input.value=bc;
                        $('acList').classList.remove('show');
                        loadDevice(bc);
                    });
                });
            });
        },300);
    });

    // Enter = exact scan
    input.addEventListener('keydown',function(e){
        if(e.key==='Enter'){
            e.preventDefault();
            $('acList').classList.remove('show');
            var val=this.value.trim();
            if(val){ loadDevice(val); input.value=''; input.focus(); }
        }
    });

    $('scanBtn').addEventListener('click',function(){
        $('acList').classList.remove('show');
        var val=input.value.trim();
        if(val){ loadDevice(val); input.value=''; input.focus(); }
    });

    // Close autocomplete on outside click
    document.addEventListener('click',function(e){
        if(!e.target.closest('.ac-wrap')) $('acList').classList.remove('show');
    });

    // Sidebar recent items
    document.querySelectorAll('.recent-item[data-barcode]').forEach(function(item){
        item.addEventListener('click',function(){
            var bc=this.dataset.barcode;
            input.value=bc;
            loadDevice(bc);
        });
    });

})();
</script>

</body>
</html>