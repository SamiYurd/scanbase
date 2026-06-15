<?php
// defekt_uebersicht.php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'defekt_uebersicht';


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

// === Badge-Reset: Defekt-Übersicht wurde besucht ===
// Wird NUR beim initialen GET-Aufruf gesetzt, nicht bei AJAX-POSTs
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_SESSION['user_id'])) {
    try {
        $pdo->prepare("UPDATE users SET defects_seen_at = NOW() WHERE id = ?")
            ->execute([(int)$_SESSION['user_id']]);
    } catch (Exception $e) { /* ignore - alte DB ohne Spalte */ }
}

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    if ($_POST['api'] === 'get_reports') {
        $filter = $_POST['filter'] ?? 'alle';
        $search = trim($_POST['search'] ?? '');
        $zoneFilter = (int)($_POST['zone_id'] ?? 0);
        $typeFilter = $_POST['device_type'] ?? '';

        $where = "1=1";
        $params = [];

        if (in_array($typeFilter, ['scanner','kopfhoerer','ladegeraet'], true)) {
            $where .= " AND d.device_type = ?";
            $params[] = $typeFilter;
        }

        if ($filter === 'heute') {
            $where .= " AND DATE(base.created_at) = CURDATE()";
        } elseif ($filter === 'woche') {
            $where .= " AND base.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        } elseif ($filter === 'monat') {
            $where .= " AND base.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        } elseif ($filter === 'offen') {
            $where .= " AND d.status IN ('defekt','reparatur')";
        }

        if ($zoneFilter > 0) {
            $where .= " AND base.zone_id = ?";
            $params[] = $zoneFilter;
        }

        if ($search) {
            $where .= " AND (d.barcode LIKE ? OR d.model LIKE ? OR base.defect_category LIKE ? OR base.description LIKE ? OR u.vorname LIKE ? OR u.nachname LIKE ?)";
            $like = "%$search%";
            $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
        }

        // Vereint: gemeldete Defekte (defect_reports) UND beim Anlegen als defekt
        // erfasste Geräte ohne Meldung (status='defekt', kein defect_report).
        $stmt = $pdo->prepare("
            SELECT base.report_id, base.device_id, base.created_at, base.defect_category,
                   base.description, base.zone AS zone, base.zone_id, base.source,
                   d.barcode, d.model, d.device_type, d.status as device_status, d.serial_number,
                   u.vorname as reporter_vorname, u.nachname as reporter_nachname,
                   l.name as location_name,
                   z.name as zone_name_new, z.code as zone_code
            FROM (
                SELECT dr.id AS report_id, dr.device_id, dr.created_at,
                       dr.defect_category, dr.description, dr.zone, dr.zone_id,
                       dr.reported_by, 'report' AS source
                FROM defect_reports dr
                UNION ALL
                SELECT NULL AS report_id, d2.id AS device_id, d2.created_at,
                       COALESCE(NULLIF(d2.defect_category,''), 'Beim Anlegen erfasst') AS defect_category,
                       NULL AS description, NULL AS zone, d2.zone_id,
                       NULL AS reported_by, 'angelegt' AS source
                FROM devices d2
                WHERE d2.status = 'defekt'
                  AND NOT EXISTS (SELECT 1 FROM defect_reports dr2 WHERE dr2.device_id = d2.id)
            ) base
            JOIN devices d ON base.device_id = d.id
            LEFT JOIN users u ON base.reported_by = u.id
            LEFT JOIN locations l ON d.location_id = l.id
            LEFT JOIN zones z ON base.zone_id = z.id
            WHERE $where
            ORDER BY base.created_at DESC
            LIMIT 100
        ");
        $stmt->execute($params);
        echo json_encode(['reports' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Zone-Filter aus URL
$urlZoneId = (int)($_GET['zone'] ?? 0);
$urlZone = null;
if ($urlZoneId > 0) {
    $stmt = $pdo->prepare("SELECT id, code, name FROM zones WHERE id = ? AND active = 1");
    $stmt->execute([$urlZoneId]);
    $urlZone = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$urlZone) $urlZoneId = 0;
}

// Alle Zonen für Filter
$allZones = $pdo->query("SELECT id, code, name FROM zones WHERE active = 1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

// Defekte pro Gerätetyp (für Typ-Tabs) – vereint gemeldete + beim Anlegen erfasste
$typeCountsRaw = $pdo->query("
    SELECT d.device_type, COUNT(*) AS cnt FROM (
        SELECT dr.device_id FROM defect_reports dr
        UNION ALL
        SELECT d2.id FROM devices d2 WHERE d2.status='defekt' AND NOT EXISTS (SELECT 1 FROM defect_reports dr2 WHERE dr2.device_id=d2.id)
    ) base JOIN devices d ON base.device_id = d.id
    GROUP BY d.device_type
")->fetchAll(PDO::FETCH_KEY_PAIR);
$cntScanner = (int)($typeCountsRaw['scanner'] ?? 0);
$cntKopf    = (int)($typeCountsRaw['kopfhoerer'] ?? 0);
$cntLade    = (int)($typeCountsRaw['ladegeraet'] ?? 0);
$cntAlle    = $cntScanner + $cntKopf + $cntLade;

// Stats – inkl. beim Anlegen als defekt erfasster Geräte ohne Meldung
$noReport = "FROM devices d WHERE d.status = 'defekt' AND NOT EXISTS (SELECT 1 FROM defect_reports dr WHERE dr.device_id = d.id)";
$totalReports = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports")->fetchColumn()
              + (int)$pdo->query("SELECT COUNT(*) $noReport")->fetchColumn();
$todayReports = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports WHERE DATE(created_at) = CURDATE()")->fetchColumn()
              + (int)$pdo->query("SELECT COUNT(*) $noReport AND DATE(d.created_at) = CURDATE()")->fetchColumn();
$weekReports = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn()
             + (int)$pdo->query("SELECT COUNT(*) $noReport AND d.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$openDefects = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();

// Top Kategorien
$topCats = $pdo->query("SELECT defect_category, COUNT(*) as cnt FROM defect_reports GROUP BY defect_category ORDER BY cnt DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$maxCat = !empty($topCats) ? max(array_column($topCats, 'cnt')) : 1;

// Top Melder
$topReporters = $pdo->query("
    SELECT u.vorname, u.nachname, COUNT(*) as cnt
    FROM defect_reports dr
    JOIN users u ON dr.reported_by = u.id
    GROUP BY dr.reported_by
    ORDER BY cnt DESC LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Defekt-Übersicht - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--tr:.2s}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
.logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none;letter-spacing:-.3px}
.logo-icon{width:64px;height:64px;border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.logo-icon img{width:100%;height:100%;object-fit:contain}
.header-nav{display:flex;gap:4px}
.header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all .2s}
.header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
.header-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
.header-right{display:flex;align-items:center;gap:16px}
.header-time{color:rgba(255,255,255,.4);font-size:13px}
.header-divider{width:1px;height:24px;background:rgba(255,255,255,.1)}
.header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600}
.user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}
.logout-btn{display:flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;color:rgba(255,255,255,.4);transition:all .2s;text-decoration:none}
.logout-btn:hover{background:rgba(220,38,38,.15);color:#f87171}

.main{max-width:1200px;margin:0 auto;padding:28px 40px 60px}
.back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all .2s}
.back-link:hover{background:var(--surface);color:var(--text)}
.back-link svg{width:16px;height:16px}
.page-head{margin:0 0 24px;display:flex;align-items:flex-start;justify-content:space-between;gap:20px;flex-wrap:wrap}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

/* Zone-Filter-Chips */
.zone-chip-row{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:14px;margin:0 0 20px;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.zone-chip-label{font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;margin-right:8px}
.zone-chip{padding:7px 14px;font-size:12px;font-weight:700;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);text-decoration:none;transition:all .15s;display:inline-flex;align-items:center;gap:6px}
.zone-chip:hover{border-color:var(--red);background:var(--red-light);color:var(--red-dark)}
.zone-chip.active{background:var(--red);color:#fff;border-color:var(--red)}
.zone-chip-code{font-size:10px;opacity:.7}
.zone-chip.active .zone-chip-code{opacity:.9}

/* Zone-Filter Active Banner */
.active-zone-banner{background:linear-gradient(135deg,var(--red-light),#fee2e2);border:1px solid #fecaca;border-radius:var(--r-lg);padding:14px 18px;margin:0 0 20px;display:flex;align-items:center;gap:14px}
.active-zone-icon{width:44px;height:44px;background:var(--red);color:#fff;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;flex-shrink:0}
.active-zone-text{flex:1}
.active-zone-label{font-size:11px;color:var(--red-dark);font-weight:700;text-transform:uppercase;letter-spacing:.5px}
.active-zone-name{font-size:18px;font-weight:800;color:var(--text);letter-spacing:-.3px}
.active-zone-clear{font-size:12px;color:var(--red-dark);background:#fff;border:1px solid #fecaca;padding:7px 14px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-flex;align-items:center;gap:6px}
.active-zone-clear:hover{background:var(--red);color:#fff;border-color:var(--red)}
.active-zone-clear svg{width:12px;height:12px}

/* Typ-Tabs */
.type-tabs{display:flex;gap:6px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:6px;margin:0 0 20px}
.type-tab{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 16px;font-size:13px;font-weight:700;font-family:inherit;border:none;border-radius:10px;cursor:pointer;background:transparent;color:var(--text-sec);transition:all .2s}
.type-tab:hover{background:var(--surface-hover);color:var(--text)}
.type-tab.active{background:var(--red);color:#fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
.type-tab-count{font-size:11px;font-weight:800;padding:2px 8px;border-radius:20px;background:var(--border-light);color:var(--text-sec)}
.type-tab.active .type-tab-count{background:rgba(255,255,255,.25);color:#fff}
@media(max-width:600px){.type-tab-label{font-size:12px}.type-tab{padding:10px 8px}}

/* Stats */
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 24px}
.stat{padding:20px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);text-align:center;position:relative;overflow:hidden;cursor:pointer;transition:all .2s;border-top:3px solid transparent}
.stat:hover{box-shadow:0 4px 12px rgba(0,0,0,.06);transform:translateY(-1px)}
.stat:nth-child(1){border-top-color:var(--red)}.stat:nth-child(2){border-top-color:var(--amber)}.stat:nth-child(3){border-top-color:var(--primary)}.stat:nth-child(4){border-top-color:var(--red)}
.stat-val{font-size:30px;font-weight:800;letter-spacing:-.5px}
.stat-label{font-size:12px;color:var(--text-muted);font-weight:600;margin:4px 0 0}

/* Layout */
.layout{display:grid;grid-template-columns:1fr 300px;gap:20px}

/* Sidebar Cards */
.side-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:22px;margin:0 0 16px}
.side-card h4{font-size:14px;font-weight:700;margin:0 0 16px}
.cat-bar{margin:0 0 10px}
.cat-bar:last-child{margin:0}
.cat-top{display:flex;justify-content:space-between;margin:0 0 4px}
.cat-name{font-size:12px;font-weight:600;color:var(--text-sec)}
.cat-val{font-size:12px;font-weight:800;color:var(--red)}
.cat-track{height:6px;background:var(--border-light);border-radius:3px;overflow:hidden}
.cat-fill{height:100%;background:var(--red);border-radius:3px;transition:width .8s}
.reporter-item{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border-light)}
.reporter-item:last-child{border:none}
.reporter-av{width:28px;height:28px;background:linear-gradient(135deg,#dc2626,#f87171);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0}
.reporter-name{font-size:12px;font-weight:700;flex:1}
.reporter-cnt{font-size:13px;font-weight:800;color:var(--red)}

/* Search + Filter */
.toolbar{display:flex;gap:12px;align-items:center;margin:0 0 16px;flex-wrap:wrap}
.search-wrap{position:relative;flex:1;min-width:200px}
.search-input{width:100%;padding:12px 44px 12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500;transition:border-color .2s}
.search-input:focus{outline:none;border-color:var(--red);box-shadow:0 0 0 3px rgba(220,38,38,.08)}
.search-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
.search-icon svg{width:18px;height:18px}
.filter-pills{display:flex;gap:6px;flex-wrap:wrap}
.filter-pill{padding:8px 16px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s}
.filter-pill.active{background:var(--red);color:#fff;border-color:var(--red)}
.result-count{padding:8px 14px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);font-size:12px;color:var(--text-sec);font-weight:600;white-space:nowrap}

/* Report Cards */
.report-list{margin:0}
.report-card{display:flex;gap:16px;padding:18px 22px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);margin:0 0 10px;border-left:3px solid var(--red);transition:all .15s}
.report-card:hover{box-shadow:0 4px 12px rgba(0,0,0,.05);transform:translateY(-1px)}
.report-icon{width:44px;height:44px;background:var(--red-light);border-radius:11px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.report-icon svg{width:20px;height:20px;stroke:var(--red)}
.report-body{flex:1;min-width:0}
.report-top{display:flex;align-items:center;gap:8px;margin:0 0 4px;flex-wrap:wrap}
.report-barcode{font-size:15px;font-weight:700}
.report-badge{font-size:11px;font-weight:700;padding:3px 10px;border-radius:5px}
.badge-cat{background:var(--red-light);color:var(--red-dark)}
.badge-zone{background:var(--primary-light);color:var(--primary-dark)}
.badge-type{background:var(--primary-light);color:var(--primary-dark)}
.badge-kh{background:var(--purple-light);color:var(--purple-dark)}
.badge-lg{background:var(--amber-light);color:var(--amber-dark)}
.report-model{font-size:12px;color:var(--text-sec);margin:0 0 6px}
.report-desc{font-size:12px;color:var(--text-sec);font-style:italic;margin:0 0 6px;line-height:1.5}
.report-meta{display:flex;gap:16px;font-size:11px;color:var(--text-muted);flex-wrap:wrap}
.report-meta svg{width:12px;height:12px;vertical-align:-1px;margin-right:3px}
.report-right{display:flex;flex-direction:column;align-items:flex-end;gap:6px;flex-shrink:0}
.report-status{font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px}
.status-defekt{background:var(--red-light);color:var(--red-dark)}
.status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
.status-lager{background:var(--green-light);color:var(--green-dark)}
.status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
.status-ausgemustert{background:var(--slate-light);color:#475569}
.report-date{font-size:11px;color:var(--text-muted);font-variant-numeric:tabular-nums}

.empty{text-align:center;padding:50px 20px;color:var(--text-muted);font-size:14px}

@media(max-width:900px){.layout{grid-template-columns:1fr}.stats{grid-template-columns:repeat(2,1fr)}.main{padding:20px 16px}.header{padding:0 20px}.header-nav{display:none}}
</style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">
    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-head">
        <div>
            <h1>Defekt-Übersicht</h1>
            <p>Alle von Koordinatoren gemeldeten Defekte</p>
        </div>
    </div>

    <?php if ($urlZone): ?>
    <div class="active-zone-banner">
        <div class="active-zone-icon"><?= htmlspecialchars($urlZone['code']) ?></div>
        <div class="active-zone-text">
            <div class="active-zone-label">Filter aktiv</div>
            <div class="active-zone-name">Nur Defekte aus <?= htmlspecialchars($urlZone['name']) ?></div>
        </div>
        <a href="defekt_uebersicht.php" class="active-zone-clear">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
            Filter entfernen
        </a>
    </div>
    <?php endif; ?>

    <!-- Zone-Chips -->
    <div class="zone-chip-row">
        <span class="zone-chip-label">Zone:</span>
        <a href="defekt_uebersicht.php" class="zone-chip <?= !$urlZoneId ? 'active' : '' ?>">Alle Zonen</a>
        <?php foreach ($allZones as $z): ?>
            <a href="defekt_uebersicht.php?zone=<?= $z['id'] ?>" class="zone-chip <?= $urlZoneId === (int)$z['id'] ? 'active' : '' ?>">
                <span class="zone-chip-code"><?= htmlspecialchars($z['code']) ?></span>
                <?= htmlspecialchars($z['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Typ-Tabs -->
    <div class="type-tabs">
        <button class="type-tab active" data-type=""><span class="type-tab-label">Alle</span><span class="type-tab-count"><?= $cntAlle ?></span></button>
        <button class="type-tab" data-type="scanner"><span class="type-tab-label">Scanner</span><span class="type-tab-count"><?= $cntScanner ?></span></button>
        <button class="type-tab" data-type="kopfhoerer"><span class="type-tab-label">Kopfhörer</span><span class="type-tab-count"><?= $cntKopf ?></span></button>
        <button class="type-tab" data-type="ladegeraet"><span class="type-tab-label">Ladegerät</span><span class="type-tab-count"><?= $cntLade ?></span></button>
    </div>

    <!-- Stats -->
    <div class="stats">
        <div class="stat" data-filter="heute"><div class="stat-val" style="color:var(--red)"><?= $todayReports ?></div><div class="stat-label">Heute</div></div>
        <div class="stat" data-filter="woche"><div class="stat-val" style="color:var(--amber)"><?= $weekReports ?></div><div class="stat-label">Diese Woche</div></div>
        <div class="stat" data-filter="alle"><div class="stat-val" style="color:var(--primary)"><?= $totalReports ?></div><div class="stat-label">Gesamt</div></div>
        <div class="stat" data-filter="offen"><div class="stat-val" style="color:var(--red-dark)"><?= $openDefects ?></div><div class="stat-label">Offen (Defekt)</div></div>
    </div>

    <div class="layout">
        <div>
            <div class="toolbar">
                <div class="search-wrap">
                    <input type="text" class="search-input" id="searchInput" placeholder="Barcode, Modell, Kategorie oder Melder suchen...">
                    <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
                </div>
                <div class="filter-pills">
                    <button class="filter-pill active" data-filter="alle">Alle</button>
                    <button class="filter-pill" data-filter="offen">Nur offen</button>
                    <button class="filter-pill" data-filter="heute">Heute</button>
                    <button class="filter-pill" data-filter="woche">Woche</button>
                    <button class="filter-pill" data-filter="monat">Monat</button>
                </div>
                <div class="result-count" id="resultCount"></div>
            </div>

            <div id="reportList"><div class="empty">Lade Meldungen...</div></div>
        </div>

        <div>
            <div class="side-card">
                <h4>Top Defekt-Kategorien</h4>
                <?php if (empty($topCats)): ?>
                    <div style="text-align:center;padding:12px;color:var(--text-muted);font-size:13px">Keine Daten</div>
                <?php else: foreach ($topCats as $tc): ?>
                    <div class="cat-bar">
                        <div class="cat-top"><span class="cat-name"><?= htmlspecialchars($tc['defect_category']) ?></span><span class="cat-val"><?= $tc['cnt'] ?>x</span></div>
                        <div class="cat-track"><div class="cat-fill" style="width:<?= round($tc['cnt'] / $maxCat * 100) ?>%"></div></div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="side-card">
                <h4>Top Melder</h4>
                <?php if (empty($topReporters)): ?>
                    <div style="text-align:center;padding:12px;color:var(--text-muted);font-size:13px">Keine Daten</div>
                <?php else: foreach ($topReporters as $tr): ?>
                    <div class="reporter-item">
                        <div class="reporter-av"><?= strtoupper(substr($tr['vorname'], 0, 1) . substr($tr['nachname'], 0, 1)) ?></div>
                        <span class="reporter-name"><?= htmlspecialchars($tr['vorname'] . ' ' . $tr['nachname']) ?></span>
                        <span class="reporter-cnt"><?= $tr['cnt'] ?>x</span>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</main>

<script>
var currentFilter = 'alle';
var currentZoneId = <?= $urlZoneId ?>;
var currentType = '';
var searchTimeout;

function loadReports() {
    var fd = new FormData();
    fd.append('api', 'get_reports');
    fd.append('filter', currentFilter);
    fd.append('zone_id', currentZoneId);
    fd.append('device_type', currentType);
    fd.append('search', document.getElementById('searchInput').value.trim());

    fetch('defekt_uebersicht.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            var list = document.getElementById('reportList');
            var reports = res.reports || [];
            document.getElementById('resultCount').textContent = reports.length + ' Meldung' + (reports.length !== 1 ? 'en' : '');

            if (!reports.length) {
                list.innerHTML = '<div class="empty">Keine Meldungen gefunden.</div>';
                return;
            }

            var h = '';
            reports.forEach(function(r) {
                var date = r.created_at ? r.created_at.substring(0, 10).split('-').reverse().join('.') : '';
                var time = r.created_at ? r.created_at.substring(11, 16) : '';
                var tBadge = r.device_type === 'scanner' ? 'badge-type' : (r.device_type === 'kopfhoerer' ? 'badge-kh' : 'badge-lg');
                var tLabel = r.device_type === 'scanner' ? 'Scanner' : (r.device_type === 'kopfhoerer' ? 'Kopfhörer' : 'Ladegerät');
                var sMap = { defekt: 'status-defekt', reparatur: 'status-reparatur', lager: 'status-lager', einsatz: 'status-einsatz', ausgemustert: 'status-ausgemustert' };
                var sLabel = { defekt: 'Defekt', reparatur: 'Reparatur', lager: 'Lager', einsatz: 'Einsatz', ausgemustert: 'Ausgemustert' };
                var sCls = sMap[r.device_status] || '';
                var sLbl = sLabel[r.device_status] || r.device_status;
                var zoneDisplay = r.zone_name_new || r.zone || '';

                h += '<div class="report-card">';
                h += '<div class="report-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>';
                h += '<div class="report-body">';
                h += '<div class="report-top"><span class="report-barcode">' + r.barcode + '</span><span class="report-badge badge-cat">' + r.defect_category + '</span>';
                if (zoneDisplay) h += '<span class="report-badge badge-zone">' + zoneDisplay + '</span>';
                h += '<span class="report-badge ' + tBadge + '">' + tLabel + '</span>';
                if (r.source === 'angelegt') h += '<span class="report-badge badge-lg">Beim Anlegen</span>';
                h += '</div>';
                h += '<div class="report-model">' + (r.model || '–') + (r.serial_number && r.serial_number !== r.barcode ? ' · S/N: ' + r.serial_number : '') + '</div>';
                if (r.description) h += '<div class="report-desc">"' + r.description + '"</div>';
                h += '<div class="report-meta">';
                var reporterName = (r.reporter_vorname || r.reporter_nachname) ? ((r.reporter_vorname || '') + ' ' + (r.reporter_nachname || '')).trim() : 'Beim Anlegen erfasst';
                h += '<span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>' + reporterName + '</span>';
                h += '</div>';
                h += '</div>';
                h += '<div class="report-right"><span class="report-status ' + sCls + '">' + sLbl + '</span><span class="report-date">' + date + ' ' + time + '</span></div>';
                h += '</div>';
            });
            list.innerHTML = h;
        });
}

// Geräte-Typ Tabs
document.querySelectorAll('.type-tab').forEach(function(tab) {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.type-tab').forEach(function(t) { t.classList.remove('active'); });
        this.classList.add('active');
        currentType = this.dataset.type;
        loadReports();
    });
});

// Filter Pills
document.querySelectorAll('.filter-pill').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.filter-pill').forEach(function(b) { b.classList.remove('active'); });
        this.classList.add('active');
        currentFilter = this.dataset.filter;
        loadReports();
    });
});

// Stat Cards klickbar
document.querySelectorAll('.stat[data-filter]').forEach(function(card) {
    card.addEventListener('click', function() {
        var f = this.dataset.filter;
        document.querySelectorAll('.filter-pill').forEach(function(b) { b.classList.remove('active'); });
        var target = document.querySelector('.filter-pill[data-filter="' + f + '"]');
        if (target) target.classList.add('active');
        currentFilter = f;
        loadReports();
    });
});

// Search
document.getElementById('searchInput').addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(loadReports, 300);
});

// Initial load
loadReports();
</script>
</body>
</html>