<?php
// defekt_statistik.php - EIGENSTÄNDIGE Seite

// === Session + Auth direkt hier ===
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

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

// Rolle prüfen (nur User darf Statistik sehen)
$roleStmt = $pdo->prepare("SELECT role, vorname, nachname FROM users WHERE id = ?");
$roleStmt->execute([$_SESSION['user_id']]);
$userRow = $roleStmt->fetch(PDO::FETCH_ASSOC);
if (!$userRow) {
    session_destroy();
    header('Location: login.php');
    exit;
}
$userRole = $userRow['role'];
if ($userRole !== 'user') {
    header('Location: index.php');
    exit;
}

// === Zeitraum-Filter ===
$range = $_GET['range'] ?? 'all';
$allowed = ['all', '30d', '3m', 'year'];
if (!in_array($range, $allowed, true)) $range = 'all';

$whereDate = '';
switch ($range) {
    case '30d':  $whereDate = "AND dr.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"; break;
    case '3m':   $whereDate = "AND dr.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)"; break;
    case 'year': $whereDate = "AND YEAR(dr.created_at) = YEAR(CURDATE())"; break;
    case 'all':  $whereDate = ""; break;
}

// === Stats ===
$totalDefects = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports dr WHERE 1=1 $whereDate")->fetchColumn();
$monthDefects = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();

$topCat = $pdo->query("SELECT defect_category, COUNT(*) as cnt FROM defect_reports dr WHERE defect_category IS NOT NULL AND defect_category != '' $whereDate GROUP BY defect_category ORDER BY cnt DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$topCatName = $topCat['defect_category'] ?? '–';
$topCatCount = $topCat['cnt'] ?? 0;

$topZone = $pdo->query("SELECT z.name, COUNT(*) as cnt FROM defect_reports dr LEFT JOIN zones z ON dr.zone_id = z.id WHERE z.name IS NOT NULL $whereDate GROUP BY z.id ORDER BY cnt DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$topZoneName = $topZone['name'] ?? '–';
$topZoneCount = $topZone['cnt'] ?? 0;

// Timeline
$timeline = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as monat, COUNT(*) as cnt
    FROM defect_reports dr
    WHERE 1=1 $whereDate
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY monat ASC
    LIMIT 24
")->fetchAll(PDO::FETCH_ASSOC);
$timelineMax = 1;
foreach ($timeline as $t) if ($t['cnt'] > $timelineMax) $timelineMax = $t['cnt'];

// Kategorien
$categories = $pdo->query("
    SELECT defect_category, COUNT(*) as cnt
    FROM defect_reports dr
    WHERE defect_category IS NOT NULL AND defect_category != '' $whereDate
    GROUP BY defect_category
    ORDER BY cnt DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
$catMax = 1;
foreach ($categories as $c) if ($c['cnt'] > $catMax) $catMax = $c['cnt'];

// Zonen
$zones = $pdo->query("
    SELECT z.name, z.code, COUNT(dr.id) as cnt
    FROM zones z
    LEFT JOIN defect_reports dr ON dr.zone_id = z.id $whereDate
    WHERE z.active = 1
    GROUP BY z.id
    ORDER BY cnt DESC
")->fetchAll(PDO::FETCH_ASSOC);
$zoneMax = 1;
foreach ($zones as $z) if ($z['cnt'] > $zoneMax) $zoneMax = $z['cnt'];

// Modelle
$models = $pdo->query("
    SELECT d.model, d.manufacturer, COUNT(*) as cnt
    FROM defect_reports dr
    JOIN devices d ON dr.device_id = d.id
    WHERE d.model IS NOT NULL AND d.model != '' $whereDate
    GROUP BY d.model, d.manufacturer
    ORDER BY cnt DESC
    LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);
$modelTotal = 0;
foreach ($models as $m) $modelTotal += (int)$m['cnt'];

// Top-Melder
$topReporters = $pdo->query("
    SELECT u.vorname, u.nachname, u.cdsid, COUNT(*) as cnt,
           MAX(dr.created_at) as last_report
    FROM defect_reports dr
    JOIN users u ON dr.reported_by = u.id
    WHERE 1=1 $whereDate
    GROUP BY u.id
    ORDER BY cnt DESC
    LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

// Heatmap
$zoneCatMatrix = $pdo->query("
    SELECT z.name AS zone, dr.defect_category AS kategorie, COUNT(*) as cnt
    FROM defect_reports dr
    JOIN zones z ON dr.zone_id = z.id
    WHERE dr.defect_category IS NOT NULL AND dr.defect_category != '' $whereDate
    GROUP BY z.id, dr.defect_category
")->fetchAll(PDO::FETCH_ASSOC);

$matrix = [];
$allCats = [];
$allZonesForMatrix = [];
foreach ($zoneCatMatrix as $m) {
    $matrix[$m['zone']][$m['kategorie']] = (int)$m['cnt'];
    $allCats[$m['kategorie']] = true;
    $allZonesForMatrix[$m['zone']] = true;
}
$allCats = array_keys($allCats);
$allZonesForMatrix = array_keys($allZonesForMatrix);
sort($allCats);
sort($allZonesForMatrix);

$heatMax = 1;
foreach ($matrix as $z => $row) {
    foreach ($row as $c => $v) if ($v > $heatMax) $heatMax = $v;
}

$chartColors = ['#2563eb', '#059669', '#d97706', '#dc2626', '#7c3aed', '#0891b2'];

$donutSegments = [];
$currentAngle = -90;
foreach ($models as $i => $m) {
    $pct = $modelTotal > 0 ? ((int)$m['cnt'] / $modelTotal) : 0;
    $angle = $pct * 360;
    $donutSegments[] = [
        'label' => $m['model'],
        'count' => (int)$m['cnt'],
        'pct' => round($pct * 100, 1),
        'color' => $chartColors[$i % count($chartColors)],
        'startAngle' => $currentAngle,
        'endAngle' => $currentAngle + $angle
    ];
    $currentAngle += $angle;
}

function polarToCartesian($cx, $cy, $r, $angleDeg) {
    $rad = deg2rad($angleDeg);
    return ['x' => $cx + $r * cos($rad), 'y' => $cy + $r * sin($rad)];
}

function describeArc($cx, $cy, $rOuter, $rInner, $startAngle, $endAngle) {
    $startOuter = polarToCartesian($cx, $cy, $rOuter, $endAngle);
    $endOuter = polarToCartesian($cx, $cy, $rOuter, $startAngle);
    $startInner = polarToCartesian($cx, $cy, $rInner, $startAngle);
    $endInner = polarToCartesian($cx, $cy, $rInner, $endAngle);
    $largeArc = ($endAngle - $startAngle) > 180 ? 1 : 0;
    return "M {$startOuter['x']} {$startOuter['y']} " .
           "A $rOuter $rOuter 0 $largeArc 0 {$endOuter['x']} {$endOuter['y']} " .
           "L {$startInner['x']} {$startInner['y']} " .
           "A $rInner $rInner 0 $largeArc 1 {$endInner['x']} {$endInner['y']} Z";
}

function heatColor($val, $max) {
    if ($val === 0) return '#f3f4f6';
    $ratio = $val / $max;
    if ($ratio < 0.25) return '#fef3c7';
    if ($ratio < 0.5) return '#fde68a';
    if ($ratio < 0.75) return '#fbbf24';
    return '#dc2626';
}
function heatText($val, $max) {
    if ($val === 0) return '#9ca3af';
    return ($val / $max) >= 0.75 ? '#fff' : '#78350f';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Defekt-Statistik - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--slate:#64748b;--r:12px;--r-lg:16px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.topbar{background:#0f172a;padding:16px 32px;display:flex;align-items:center;justify-content:space-between}
.topbar-left{display:flex;align-items:center;gap:12px;color:#fff;text-decoration:none}
.topbar-left .logo{width:40px;height:40px;background:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.topbar-left .logo img{width:100%;height:100%;object-fit:contain}
.topbar-left h1{font-size:18px;font-weight:800;color:#fff;letter-spacing:-.3px}
.topbar-left .sub{font-size:12px;color:rgba(255,255,255,.6);margin-top:2px}
.back-btn{padding:9px 16px;background:rgba(255,255,255,.1);color:#fff;text-decoration:none;border-radius:8px;font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:6px;transition:all .15s}
.back-btn:hover{background:rgba(255,255,255,.2)}
.back-btn svg{width:14px;height:14px}

.main{max-width:1280px;margin:0 auto;padding:28px 40px 60px}

.page-head{display:flex;align-items:center;justify-content:space-between;margin:0 0 20px;flex-wrap:wrap;gap:16px}
.page-head h1{font-size:26px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.range-filter{display:flex;gap:6px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:4px}
.range-btn{padding:8px 14px;font-size:12px;font-weight:700;color:var(--text-sec);text-decoration:none;border-radius:8px;transition:all .15s}
.range-btn:hover{background:var(--border-light);color:var(--text)}
.range-btn.active{background:var(--primary);color:#fff}

.stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:0 0 24px}
.stat-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:18px 20px}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin:0 0 8px}
.stat-val{font-size:28px;font-weight:800;letter-spacing:-.5px;line-height:1}
.stat-sub{font-size:12px;color:var(--text-sec);margin:6px 0 0;font-weight:500}
.stat-card.red .stat-val{color:var(--red)}
.stat-card.amber .stat-val{color:var(--amber)}
.stat-card.blue .stat-val{color:var(--primary)}
.stat-card.green .stat-val{color:var(--green)}

.charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:0 0 16px}
.chart-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:20px}
.chart-card.full{grid-column:1 / -1}
.chart-title{font-size:14px;font-weight:800;margin:0 0 4px;color:var(--text)}
.chart-sub{font-size:12px;color:var(--text-sec);margin:0 0 18px}

.timeline-chart{width:100%;height:200px}
.timeline-bar{fill:var(--primary);transition:fill .15s}
.timeline-bar:hover{fill:var(--primary-dark)}
.timeline-axis{font-size:10px;fill:var(--text-muted);font-family:'Plus Jakarta Sans',sans-serif;font-weight:600}
.timeline-grid{stroke:var(--border-light);stroke-width:1}
.timeline-label{font-size:10px;fill:var(--text-sec);font-family:inherit;font-weight:700}

.hbar-list{display:flex;flex-direction:column;gap:10px}
.hbar-item{display:flex;align-items:center;gap:12px}
.hbar-label{flex:0 0 140px;font-size:12px;font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hbar-track{flex:1;height:24px;background:var(--border-light);border-radius:6px;overflow:hidden;position:relative}
.hbar-fill{height:100%;border-radius:6px;transition:width .3s}
.hbar-fill.cat{background:linear-gradient(90deg,var(--primary),var(--primary-dark))}
.hbar-fill.zone{background:linear-gradient(90deg,var(--amber),var(--amber-dark))}
.hbar-value{flex:0 0 50px;text-align:right;font-size:13px;font-weight:800;color:var(--text)}

.no-data{text-align:center;padding:30px 20px;color:var(--text-muted);font-size:13px;font-style:italic}

.donut-wrap{display:flex;align-items:center;gap:24px;flex-wrap:wrap}
.donut-svg{flex-shrink:0}
.donut-legend{flex:1;min-width:180px;display:flex;flex-direction:column;gap:8px}
.donut-item{display:flex;align-items:center;gap:10px;font-size:12px}
.donut-dot{width:12px;height:12px;border-radius:3px;flex-shrink:0}
.donut-name{flex:1;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.donut-pct{font-weight:700;color:var(--text-sec);white-space:nowrap}
.donut-center{font-size:22px;font-weight:800;fill:var(--text)}
.donut-center-sub{font-size:10px;font-weight:600;fill:var(--text-muted)}

.reporter-list{display:flex;flex-direction:column;gap:8px}
.reporter-row{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:8px;background:var(--surface-hover)}
.reporter-rank{width:26px;height:26px;border-radius:50%;background:var(--primary);color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.reporter-rank.gold{background:#f59e0b}
.reporter-rank.silver{background:#94a3b8}
.reporter-rank.bronze{background:#b45309}
.reporter-name{flex:1;font-size:13px;font-weight:700;color:var(--text)}
.reporter-meta{font-size:11px;color:var(--text-muted);font-weight:500}
.reporter-count{font-size:14px;font-weight:800;color:var(--red)}

.heatmap-wrap{overflow-x:auto}
.heatmap{border-collapse:collapse;width:100%;min-width:600px}
.heatmap th,.heatmap td{padding:10px 12px;text-align:center;border:1px solid var(--surface);font-size:12px;font-weight:700}
.heatmap th{background:var(--surface-hover);color:var(--text-muted);font-weight:700;text-transform:uppercase;font-size:10px;letter-spacing:.5px}
.heatmap th:first-child,.heatmap td:first-child{text-align:left;padding-left:14px}
.heatmap tbody th{background:var(--surface-hover);color:var(--text);text-transform:none;letter-spacing:0;font-size:12px}

@media(max-width:1100px){
    .charts-grid{grid-template-columns:1fr}
    .stats-row{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:700px){
    .main{padding:20px 16px}
    .topbar{padding:12px 16px}
    .range-filter{width:100%}
    .range-btn{flex:1;text-align:center}
}
</style>
</head>
<body>

<div class="topbar">
    <a href="index.php" class="topbar-left">
        <div class="logo"><img src="Ford-Motor-Company-Logo.png" alt="Ford"></div>
        <div>
            <h1>ScanBase – Defekt-Statistik</h1>
            <div class="sub">Analyse &amp; Auswertungen</div>
        </div>
    </a>
    <a href="index.php" class="back-btn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
        Zurück zum Dashboard
    </a>
</div>

<main class="main">

<div class="page-head">
    <div>
        <h1>Defekt-Statistik</h1>
        <p>Analyse &amp; Auswertungen der gemeldeten Defekte</p>
    </div>
    <div class="range-filter">
        <a href="?range=all" class="range-btn <?= $range === 'all' ? 'active' : '' ?>">Alle</a>
        <a href="?range=year" class="range-btn <?= $range === 'year' ? 'active' : '' ?>">Dieses Jahr</a>
        <a href="?range=3m" class="range-btn <?= $range === '3m' ? 'active' : '' ?>">3 Monate</a>
        <a href="?range=30d" class="range-btn <?= $range === '30d' ? 'active' : '' ?>">30 Tage</a>
    </div>
</div>

<div class="stats-row">
    <div class="stat-card red">
        <div class="stat-label">Defekte im Zeitraum</div>
        <div class="stat-val"><?= $totalDefects ?></div>
        <div class="stat-sub">
            <?= $range === 'all' ? 'Gesamt seit Start' : ($range === 'year' ? 'in ' . date('Y') : ($range === '3m' ? 'letzte 3 Monate' : 'letzte 30 Tage')) ?>
        </div>
    </div>
    <div class="stat-card blue">
        <div class="stat-label">Letzte 30 Tage</div>
        <div class="stat-val"><?= $monthDefects ?></div>
        <div class="stat-sub">~<?= round($monthDefects / 30, 1) ?> pro Tag</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-label">Top-Kategorie</div>
        <div class="stat-val" style="font-size:18px;line-height:1.2;margin-top:6px"><?= htmlspecialchars($topCatName) ?></div>
        <div class="stat-sub"><?= $topCatCount ?> Meldungen</div>
    </div>
    <div class="stat-card green">
        <div class="stat-label">Top-Zone</div>
        <div class="stat-val" style="font-size:18px;line-height:1.2;margin-top:6px"><?= htmlspecialchars($topZoneName) ?></div>
        <div class="stat-sub"><?= $topZoneCount ?> Meldungen</div>
    </div>
</div>

<div class="charts-grid">

<div class="chart-card full">
    <div class="chart-title">Zeitverlauf der Defekte</div>
    <div class="chart-sub">Gemeldete Defekte pro Monat</div>
    <?php if (empty($timeline)): ?>
        <div class="no-data">Keine Daten im gewählten Zeitraum</div>
    <?php else: ?>
    <svg class="timeline-chart" viewBox="0 0 800 220" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <?php
        $n = count($timeline);
        $chartW = 760; $chartH = 170; $startX = 30; $startY = 15;
        $gap = 8;
        $barW = max(6, ($chartW - $gap * ($n - 1)) / max($n, 1));
        $numLines = 4;
        for ($g = 0; $g <= $numLines; $g++) {
            $y = $startY + ($chartH / $numLines) * $g;
            $val = round($timelineMax - ($timelineMax / $numLines) * $g);
            echo "<line class='timeline-grid' x1='$startX' y1='$y' x2='" . ($startX + $chartW) . "' y2='$y'/>";
            echo "<text class='timeline-axis' x='" . ($startX - 4) . "' y='" . ($y + 3) . "' text-anchor='end'>$val</text>";
        }
        foreach ($timeline as $i => $t) {
            $h = ($t['cnt'] / $timelineMax) * $chartH;
            $x = $startX + $i * ($barW + $gap);
            $y = $startY + ($chartH - $h);
            $label = date('M \'y', strtotime($t['monat'] . '-01'));
            echo "<rect class='timeline-bar' x='$x' y='$y' width='$barW' height='$h' rx='3'>";
            echo "<title>$label: " . $t['cnt'] . " Defekte</title></rect>";
            if ($t['cnt'] > 0) {
                echo "<text class='timeline-label' x='" . ($x + $barW/2) . "' y='" . ($y - 4) . "' text-anchor='middle'>" . $t['cnt'] . "</text>";
            }
            if ($i % max(1, floor($n / 8)) === 0) {
                echo "<text class='timeline-axis' x='" . ($x + $barW/2) . "' y='" . ($startY + $chartH + 14) . "' text-anchor='middle'>$label</text>";
            }
        }
        ?>
    </svg>
    <?php endif; ?>
</div>

<div class="chart-card">
    <div class="chart-title">Top Defekt-Kategorien</div>
    <div class="chart-sub">Welche Defekt-Arten treten am häufigsten auf</div>
    <?php if (empty($categories)): ?>
        <div class="no-data">Keine Daten</div>
    <?php else: ?>
    <div class="hbar-list">
        <?php foreach ($categories as $c): $pct = ($c['cnt'] / $catMax) * 100; ?>
            <div class="hbar-item">
                <div class="hbar-label"><?= htmlspecialchars($c['defect_category']) ?></div>
                <div class="hbar-track"><div class="hbar-fill cat" style="width:<?= $pct ?>%"></div></div>
                <div class="hbar-value"><?= $c['cnt'] ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="chart-card">
    <div class="chart-title">Defekte pro Zone</div>
    <div class="chart-sub">Welche Versandbüros melden am meisten</div>
    <?php if (empty($zones)): ?>
        <div class="no-data">Keine Daten</div>
    <?php else: ?>
    <div class="hbar-list">
        <?php foreach ($zones as $z): $pct = ($z['cnt'] / $zoneMax) * 100; ?>
            <div class="hbar-item">
                <div class="hbar-label"><?= htmlspecialchars($z['name']) ?></div>
                <div class="hbar-track"><div class="hbar-fill zone" style="width:<?= $pct ?>%"></div></div>
                <div class="hbar-value"><?= $z['cnt'] ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="chart-card">
    <div class="chart-title">Defekte pro Modell</div>
    <div class="chart-sub">Welche Geräte-Modelle gehen häufig kaputt</div>
    <?php if (empty($donutSegments) || $modelTotal === 0): ?>
        <div class="no-data">Keine Daten</div>
    <?php else: ?>
    <div class="donut-wrap">
        <svg class="donut-svg" width="180" height="180" viewBox="0 0 180 180" xmlns="http://www.w3.org/2000/svg">
            <?php foreach ($donutSegments as $seg):
                $path = describeArc(90, 90, 80, 48, $seg['startAngle'], $seg['endAngle']);
            ?>
                <path d="<?= $path ?>" fill="<?= $seg['color'] ?>">
                    <title><?= htmlspecialchars($seg['label']) ?>: <?= $seg['count'] ?> (<?= $seg['pct'] ?>%)</title>
                </path>
            <?php endforeach; ?>
            <text class="donut-center" x="90" y="92" text-anchor="middle"><?= $modelTotal ?></text>
            <text class="donut-center-sub" x="90" y="106" text-anchor="middle">Defekte</text>
        </svg>
        <div class="donut-legend">
            <?php foreach ($donutSegments as $seg): ?>
                <div class="donut-item">
                    <div class="donut-dot" style="background:<?= $seg['color'] ?>"></div>
                    <div class="donut-name" title="<?= htmlspecialchars($seg['label']) ?>"><?= htmlspecialchars($seg['label']) ?></div>
                    <div class="donut-pct"><?= $seg['count'] ?> · <?= $seg['pct'] ?>%</div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="chart-card">
    <div class="chart-title">Top-Melder</div>
    <div class="chart-sub">Wer meldet die meisten Defekte</div>
    <?php if (empty($topReporters)): ?>
        <div class="no-data">Keine Daten</div>
    <?php else: ?>
    <div class="reporter-list">
        <?php foreach ($topReporters as $i => $r):
            $rankCls = $i === 0 ? 'gold' : ($i === 1 ? 'silver' : ($i === 2 ? 'bronze' : ''));
        ?>
            <div class="reporter-row">
                <div class="reporter-rank <?= $rankCls ?>"><?= $i + 1 ?></div>
                <div style="flex:1">
                    <div class="reporter-name"><?= htmlspecialchars($r['vorname'] . ' ' . $r['nachname']) ?></div>
                    <div class="reporter-meta">Letzte Meldung: <?= date('d.m.Y', strtotime($r['last_report'])) ?></div>
                </div>
                <div class="reporter-count"><?= $r['cnt'] ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="chart-card full">
    <div class="chart-title">Zone × Kategorie</div>
    <div class="chart-sub">Welche Defekt-Art tritt in welcher Zone am häufigsten auf (Farbintensität zeigt Häufigkeit)</div>
    <?php if (empty($allZonesForMatrix) || empty($allCats)): ?>
        <div class="no-data">Keine Daten</div>
    <?php else: ?>
    <div class="heatmap-wrap">
        <table class="heatmap">
            <thead>
                <tr>
                    <th>Zone</th>
                    <?php foreach ($allCats as $cat): ?><th><?= htmlspecialchars($cat) ?></th><?php endforeach; ?>
                    <th>Summe</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allZonesForMatrix as $zn): $rowSum = 0; ?>
                    <tr>
                        <th><?= htmlspecialchars($zn) ?></th>
                        <?php foreach ($allCats as $cat):
                            $val = $matrix[$zn][$cat] ?? 0;
                            $rowSum += $val;
                        ?>
                            <td style="background:<?= heatColor($val, $heatMax) ?>;color:<?= heatText($val, $heatMax) ?>">
                                <?= $val > 0 ? $val : '–' ?>
                            </td>
                        <?php endforeach; ?>
                        <td style="background:var(--surface-hover);font-weight:800"><?= $rowSum ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

</div>
</main>
</body>
</html>