<?php
// index.php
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

$ACTIVE_PAGE = 'dashboard';

$userRole = $_SESSION['user_role'] ?? 'user';
$isUser = ($userRole === 'user');
$isKoordinator = ($userRole === 'koordinator');
$isSuperadmin = ($userRole === 'superadmin');
$canReportDefect = ($isUser || $isKoordinator);

// === Stats ===
$totalDevices = $pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$inStock = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'lager'")->fetchColumn();
$inUse = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz'")->fetchColumn();
$inRepair = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$defectCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();
$scannerCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$kopfhoererCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer'")->fetchColumn();

$defectsByZone = $pdo->query("
    SELECT z.id, z.code, z.name,
           COUNT(DISTINCT CASE WHEN d.status IN ('defekt','reparatur') THEN dr.device_id END) as offen_count
    FROM zones z
    LEFT JOIN defect_reports dr ON dr.zone_id = z.id
    LEFT JOIN devices d ON dr.device_id = d.id
    WHERE z.active = 1
    GROUP BY z.id
    ORDER BY z.sort_order
")->fetchAll(PDO::FETCH_ASSOC);

$totalOffeneDefekte = 0;
foreach ($defectsByZone as $dz) $totalOffeneDefekte += (int)$dz['offen_count'];

// Badges
$scannersWithoutZone = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL")->fetchColumn();
$koordWithoutZone = 0;
if ($isUser) {
    $koordWithoutZone = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'koordinator' AND zone_id IS NULL")->fetchColumn();
}

$activities = $pdo->query("
    SELECT a.id, d.barcode, d.device_type, a.action, a.created_at, d.status
    FROM activities a
    JOIN devices d ON a.device_id = d.id
    ORDER BY a.created_at DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ScanBase - Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--sh-md:0 4px 6px -1px rgba(0,0,0,.07),0 2px 4px -2px rgba(0,0,0,.05);--tr:.2s cubic-bezier(.4,0,.2,1)}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

.main{max-width:1240px;margin:0 auto;padding:32px 40px 60px}
.page-head{display:flex;align-items:center;justify-content:space-between;margin:0 0 28px;flex-wrap:wrap;gap:16px}
.page-head h1{font-size:26px;font-weight:800;letter-spacing:-.5px}
.page-head p{font-size:14px;color:var(--text-sec);margin:4px 0 0}
.scan-btn{display:inline-flex;align-items:center;gap:8px;padding:12px 24px;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;font-size:14px;font-weight:600;border:none;border-radius:var(--r);cursor:pointer;text-decoration:none;box-shadow:0 2px 8px rgba(37,99,235,.25);transition:all .2s}
.scan-btn:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
.scan-btn svg{width:16px;height:16px}

.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin:0 0 36px}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:22px 24px;transition:all .2s;position:relative;overflow:hidden}
.stat-card::before{content:'';position:absolute;top:0;left:0;width:100%;height:3px}
.stat-card:nth-child(1)::before{background:linear-gradient(90deg,#3b82f6,#60a5fa)}.stat-card:nth-child(2)::before{background:linear-gradient(90deg,#059669,#34d399)}.stat-card:nth-child(3)::before{background:linear-gradient(90deg,#2563eb,#818cf8)}.stat-card:nth-child(4)::before{background:linear-gradient(90deg,#d97706,#fbbf24)}
.stat-card:hover{box-shadow:var(--sh-md);transform:translateY(-2px)}
.stat-top{display:flex;align-items:center;justify-content:space-between;margin:0 0 14px}
.stat-label{font-size:13px;color:var(--text-sec);font-weight:500}
.stat-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center}
.stat-icon svg{width:18px;height:18px}
.stat-value{font-size:32px;font-weight:800;letter-spacing:-1px;line-height:1}
.stat-sub{font-size:12px;color:var(--text-muted);margin:6px 0 0;font-weight:500}

.section-header{display:flex;align-items:center;justify-content:space-between;margin:0 0 16px}
.section-title{font-size:16px;font-weight:700;letter-spacing:-.2px}
.section-link{font-size:13px;color:var(--primary);font-weight:600;text-decoration:none}.section-link:hover{text-decoration:underline}

.actions-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin:0 0 40px}
.action-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px;text-decoration:none;color:inherit;transition:all .2s;display:flex;flex-direction:column;position:relative;overflow:hidden}
.action-card:hover{border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.06),var(--sh-md);transform:translateY(-2px)}
.action-top{display:flex;align-items:center;justify-content:space-between;margin:0 0 16px}
.action-icon{width:46px;height:46px;border-radius:var(--r);display:flex;align-items:center;justify-content:center}
.action-icon svg{width:22px;height:22px}
.action-arrow{width:28px;height:28px;border-radius:8px;background:var(--border-light);display:flex;align-items:center;justify-content:center;transition:all .2s}
.action-arrow svg{width:14px;height:14px;stroke:var(--text-muted)}
.action-card:hover .action-arrow{background:var(--primary-light)}.action-card:hover .action-arrow svg{stroke:var(--primary)}
.action-card h3{font-size:15px;font-weight:700;margin:0 0 5px;letter-spacing:-.2px}
.action-card p{font-size:13px;color:var(--text-sec);margin:0;line-height:1.5}
.action-badge{position:absolute;top:12px;right:12px;font-size:11px;font-weight:700;padding:3px 10px;border-radius:10px}

.two-col{display:grid;grid-template-columns:1fr 340px;gap:20px}
.activity-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.activity-table{width:100%;border-collapse:collapse}
.activity-table th{text-align:left;padding:10px 24px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px}
.activity-table td{padding:14px 24px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec)}
.activity-table tr:last-child td{border-bottom:none}
.activity-table tbody tr:hover td{background:var(--surface-hover)}
.device-code{font-weight:700;color:var(--text);font-size:13px}
.type-badge{font-size:11px;font-weight:700;padding:4px 10px;border-radius:6px;display:inline-block}
.type-scanner{background:var(--primary-light);color:var(--primary-dark)}.type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}.type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}
.status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block}
.status-lager{background:var(--green-light);color:var(--green-dark)}.status-einsatz{background:var(--primary-light);color:var(--primary-dark)}.status-reparatur{background:var(--amber-light);color:var(--amber-dark)}.status-defekt{background:var(--red-light);color:var(--red-dark)}.status-ausgemustert{background:var(--slate-light);color:#475569}

.sidebar-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px}.sidebar-card+.sidebar-card{margin-top:20px}
.sidebar-card h4{font-size:14px;font-weight:700;margin:0 0 18px}
.device-split{display:flex;flex-direction:column;gap:14px}
.split-item{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface-hover);border-radius:var(--r)}
.split-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}.split-icon svg{width:20px;height:20px}
.split-info{flex:1}.split-label{font-size:12px;color:var(--text-muted);font-weight:500}.split-value{font-size:20px;font-weight:800;letter-spacing:-.5px;margin:2px 0 0}

.empty-state{text-align:center;padding:56px 20px;color:var(--text-muted)}.empty-state svg{width:48px;height:48px;margin:0 0 14px;stroke:var(--border)}.empty-state p{font-size:14px;line-height:1.6}

/* Defekte pro Zone */
.zone-defect-section{margin:0 0 40px}
.zone-defect-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
.zone-defect-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;text-decoration:none;color:inherit;transition:all .2s;display:block;position:relative;overflow:hidden}
.zone-defect-card:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.08);border-color:var(--primary)}
.zone-defect-card.hot{border-color:var(--red);background:var(--red-light)}
.zone-defect-card.warn{border-color:#fecaca}
.zdc-top{display:flex;align-items:center;justify-content:space-between;margin:0 0 10px}
.zdc-code{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;background:var(--primary-light);color:var(--primary-dark)}
.zone-defect-card.hot .zdc-code{background:var(--red);color:#fff}
.zdc-name{font-size:13px;font-weight:700;color:var(--text);margin:0 0 4px}
.zone-defect-card.hot .zdc-name{color:var(--red-dark)}
.zdc-count{font-size:28px;font-weight:800;letter-spacing:-1px;line-height:1;color:var(--text-muted)}
.zone-defect-card.warn .zdc-count{color:var(--amber)}
.zone-defect-card.hot .zdc-count{color:var(--red)}
.zdc-label{font-size:11px;color:var(--text-muted);font-weight:600;margin:4px 0 0}
.zone-defect-card.hot .zdc-label{color:var(--red-dark)}

@media(max-width:1100px){.two-col{grid-template-columns:1fr}}
@media(max-width:900px){.stats-grid{grid-template-columns:repeat(2,1fr)}.actions-grid{grid-template-columns:repeat(2,1fr)}.main{padding:24px 20px 40px}}
@media(max-width:600px){.stats-grid{grid-template-columns:1fr 1fr;gap:10px}.actions-grid{grid-template-columns:1fr}.page-head{flex-direction:column;align-items:flex-start;gap:16px}}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">
    <div class="page-head">
        <div><h1>Dashboard</h1><p>Übersicht aller Geräte und Aktivitäten</p></div>
        <?php if ($canReportDefect): ?>
        <a href="defekt_melden.php" class="scan-btn" style="background:linear-gradient(135deg,#dc2626,#991b1b)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>Defekt melden</a>
        <?php endif; ?>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-top"><span class="stat-label">Gesamt</span><div class="stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg></div></div><div class="stat-value"><?= $totalDevices ?></div><p class="stat-sub"><?= $scannerCount ?> Scanner · <?= $kopfhoererCount ?> Kopfhörer</p></div>
        <div class="stat-card"><div class="stat-top"><span class="stat-label">Im Lager</span><div class="stat-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg></div></div><div class="stat-value"><?= $inStock ?></div><p class="stat-sub">Verfügbar für Ausgabe</p></div>
        <div class="stat-card"><div class="stat-top"><span class="stat-label">Im Einsatz</span><div class="stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div></div><div class="stat-value"><?= $inUse ?></div><p class="stat-sub">Aktiv bei Mitarbeitern</p></div>
        <div class="stat-card"><div class="stat-top"><span class="stat-label">In Reparatur</span><div class="stat-icon" style="background:var(--amber-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--amber)" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg></div></div><div class="stat-value"><?= $inRepair ?></div><p class="stat-sub"><?= $defectCount ?> Defekt gemeldet</p></div>
    </div>

    <?php if ($isUser): ?>
    <!-- Aktionen -->
    <div class="section-header" style="margin-top:40px">
        <div>
            <h2 class="section-title">Aktionen</h2>
            <div style="font-size:13px;color:var(--text-sec);margin:2px 0 0">Schnellzugriff auf alle operativen Funktionen</div>
        </div>
    </div>
    <div class="actions-grid">
        <a href="defekt_melden.php" class="action-card" style="border-left:3px solid var(--red)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--red-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Defekt melden</h3>
            <p>Defekten Scanner aus einer Zone melden</p>
        </a>

        <a href="tausch.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:var(--red-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Defektes Gerät tauschen</h3>
            <p>Kaputtes annehmen, Ersatz ausgeben</p>
        </a>

        <a href="anlegen.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Neues Gerät anlegen</h3>
            <p>Vom Lieferanten ins Lager einbuchen</p>
        </a>

        <a href="rueckbuchung.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 00-4-4H4"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Reparatur zurückbuchen</h3>
            <p>Repariertes Gerät ins Lager</p>
        </a>

        <a href="lagerbestand.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Lagerbestand</h3>
            <p>Alle Geräte anzeigen</p>
        </a>

        <a href="suche.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:var(--purple-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--purple)" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Gerät suchen</h3>
            <p>Per Barcode oder Seriennummer</p>
        </a>

        <a href="ausmustern.php" class="action-card">
            <div class="action-top">
                <div class="action-icon" style="background:#f1f5f9"><svg viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Gerät ausmustern</h3>
            <p>Nicht reparierbar, aus Bestand nehmen</p>
        </a>

        <a href="defekt_uebersicht.php" class="action-card" style="border-left:3px solid var(--red)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--red-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Defekt-Übersicht</h3>
            <p>Gemeldete Defekte ansehen</p>
        </a>

        <a href="defekt_statistik.php" target="_blank" rel="noopener" class="action-card" style="border-left:3px solid var(--purple)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--purple-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--purple)" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l4-4 4 4 5-5"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Defekt-Statistik</h3>
            <p>Analyse &amp; Auswertungen mit Charts</p>
        </a>

        <a href="standorte.php" class="action-card" style="border-left:3px solid var(--green)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Standorte</h3>
            <p>Geräte-Verteilung nach Bereichen</p>
        </a>

        <a href="scanner_zonen.php" class="action-card" style="border-left:3px solid var(--primary)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><rect x="3" y="4" width="14" height="12" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Scanner-Zonen</h3>
            <p>Scanner den Zonen zuordnen</p>
            <?php if ($scannersWithoutZone > 0): ?>
            <span class="action-badge" style="background:var(--amber);color:#fff"><?= $scannersWithoutZone ?> ohne Zone</span>
            <?php endif; ?>
        </a>

        <a href="koordinatoren_zonen.php" class="action-card" style="border-left:3px solid var(--purple)">
            <div class="action-top">
                <div class="action-icon" style="background:var(--purple-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--purple)" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg></div>
                <div class="action-arrow"><svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg></div>
            </div>
            <h3>Koordinatoren-Zonen</h3>
            <p>Koordinatoren den Versandbüros zuweisen</p>
            <?php if ($koordWithoutZone > 0): ?>
            <span class="action-badge" style="background:var(--amber);color:#fff"><?= $koordWithoutZone ?> ohne Zone</span>
            <?php endif; ?>
        </a>
    </div>
    <?php endif; ?>

    <!-- Defekte pro Zone -->
    <div class="zone-defect-section">
        <div class="section-header">
            <div>
                <h2 class="section-title">Defekte pro Zone</h2>
                <div style="font-size:13px;color:var(--text-sec);margin:2px 0 0">Offene Defekte pro Scanner-Zone · Klick führt zur Übersicht</div>
            </div>
            <div style="font-size:13px;color:var(--text-sec);font-weight:600"><?= $totalOffeneDefekte ?> offen</div>
        </div>

        <div class="zone-defect-grid">
            <?php foreach ($defectsByZone as $dz):
                $cnt = (int)$dz['offen_count'];
                $cls = '';
                if ($cnt >= 3) $cls = 'hot';
                elseif ($cnt >= 1) $cls = 'warn';
            ?>
            <a href="defekt_uebersicht.php?zone=<?= $dz['id'] ?>" class="zone-defect-card <?= $cls ?>">
                <div class="zdc-top">
                    <div class="zdc-code"><?= htmlspecialchars($dz['code']) ?></div>
                    <?php if ($cnt > 0): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="<?= $cnt >= 3 ? 'var(--red-dark)' : 'var(--text-muted)' ?>" stroke-width="2" style="width:14px;height:14px"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg>
                    <?php endif; ?>
                </div>
                <div class="zdc-name"><?= htmlspecialchars($dz['name']) ?></div>
                <div class="zdc-count"><?= $cnt ?></div>
                <div class="zdc-label"><?= $cnt === 1 ? 'offener Defekt' : 'offene Defekte' ?></div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="two-col">
        <div>
            <div class="section-header"><h2 class="section-title">Letzte Aktivitäten</h2><a href="historie.php" class="section-link">Alle anzeigen</a></div>
            <div class="activity-wrap">
                <?php if (empty($activities)): ?>
                    <div class="empty-state"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg><p>Noch keine Aktivitäten</p></div>
                <?php else: ?>
                    <table class="activity-table">
                        <thead><tr><th>Gerät</th><th>Typ</th><th>Datum</th><th>Aktion</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($activities as $a): ?>
                            <tr>
                                <td><span class="device-code"><?= htmlspecialchars($a['barcode']) ?></span></td>
                                <td><?php if ($a['device_type'] === 'scanner'): ?><span class="type-badge type-scanner">Scanner</span><?php elseif ($a['device_type'] === 'kopfhoerer'): ?><span class="type-badge type-kopfhoerer">Kopfhörer</span><?php else: ?><span class="type-badge type-ladegeraet">Ladegerät</span><?php endif; ?></td>
                                <td><?= date('d.m.Y', strtotime($a['created_at'])) ?></td>
                                <td><?= htmlspecialchars($a['action']) ?></td>
                                <td><?php $sm=['lager'=>['Lager','status-lager'],'einsatz'=>['Im Einsatz','status-einsatz'],'reparatur'=>['Reparatur','status-reparatur'],'defekt'=>['Defekt','status-defekt'],'ausgemustert'=>['Ausgemustert','status-ausgemustert']];$s=$sm[$a['status']]??['?','']; ?><span class="status-pill <?= $s[1] ?>"><?= $s[0] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <div class="section-header"><h2 class="section-title">Gerätetypen</h2></div>
            <div class="sidebar-card">
                <div class="device-split">
                    <div class="split-item"><div class="split-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div><div class="split-info"><p class="split-label">Scanner</p><p class="split-value"><?= $scannerCount ?></p></div></div>
                    <div class="split-item"><div class="split-icon" style="background:var(--purple-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--purple)" stroke-width="2"><path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/></svg></div><div class="split-info"><p class="split-label">Kopfhörer</p><p class="split-value"><?= $kopfhoererCount ?></p></div></div>
                </div>
            </div>
        </div>
    </div>
</main>

</body>
</html>