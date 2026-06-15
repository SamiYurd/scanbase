<?php
// includes/stats.php
// Erwartet: $pdo bereits verfügbar
// HINWEIS: Standorte-Stats wurden in includes/stats_standorte.php ausgelagert.
// Diese Datei wird nur noch von admin.php benötigt.

// === Basis-Stats ===
$total = (int)$pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$neu = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'neu'")->fetchColumn();
$lager = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'lager'")->fetchColumn();
$einsatz = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz'")->fetchColumn();
$reparatur = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$defekt = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();
$ausgemustert = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'ausgemustert'")->fetchColumn();

// === Gerätetyp-Stats ===
$scannerCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$kopfhoererCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer'")->fetchColumn();
$ladegeraetCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet'")->fetchColumn();
$lagerScanner = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND status = 'lager'")->fetchColumn();
$lagerKopfhoerer = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer' AND status = 'lager'")->fetchColumn();
$lagerLadegeraet = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet' AND status = 'lager'")->fetchColumn();
$totalScanner = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$totalKopfhoerer = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer'")->fetchColumn();
$totalLadegeraet = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet'")->fetchColumn();
$einsatzScanner = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND status = 'einsatz'")->fetchColumn();
$einsatzKh = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer' AND status = 'einsatz'")->fetchColumn();
$einsatzLg = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet' AND status = 'einsatz'")->fetchColumn();
$defektScanner = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND status IN ('defekt','reparatur')")->fetchColumn();
$defektKh = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer' AND status IN ('defekt','reparatur')")->fetchColumn();
$defektLg = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet' AND status IN ('defekt','reparatur')")->fetchColumn();

// === Mindestbestand ===
$minScanner = 5; $minKopfhoerer = 5; $minLadegeraet = 2;
$warnScanner = $lagerScanner <= $minScanner;
$warnKopfhoerer = $lagerKopfhoerer <= $minKopfhoerer;
$warnLadegeraet = $lagerLadegeraet <= $minLadegeraet;
$hasWarning = $warnScanner || $warnKopfhoerer || $warnLadegeraet;

// === Aktivitäten ===
$totalAct = (int)$pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();
$todayAct = (int)$pdo->query("SELECT COUNT(*) FROM activities WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$weekAct = (int)$pdo->query("SELECT COUNT(*) FROM activities WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$totalSwaps = (int)$pdo->query("SELECT COUNT(*) FROM swaps")->fetchColumn();

// === Quoten ===
$retireRate = $total > 0 ? round(($ausgemustert / $total) * 100, 1) : 0;
$defectRate = $total > 0 ? round((($defekt + $reparatur) / $total) * 100, 1) : 0;
$activeRate = $total > 0 ? round((($lager + $einsatz) / $total) * 100, 1) : 0;

// === Dashboard-Daten ===
$defectStats = $pdo->query("SELECT defect_category, COUNT(*) as cnt FROM devices WHERE defect_category IS NOT NULL AND defect_category != '' GROUP BY defect_category ORDER BY cnt DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);

// === Scanner ohne Zone (Handlungsbedarf) ===
try {
    $scannerOhneZone = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL AND status != 'ausgemustert'")->fetchColumn();
} catch (Exception $e) { $scannerOhneZone = 0; }

// === Defekte pro Hersteller ===
$defectsByManufacturer = $pdo->query("SELECT COALESCE(NULLIF(manufacturer, ''), 'Unbekannt') AS manufacturer, COUNT(*) as cnt FROM devices WHERE status IN ('defekt','reparatur') GROUP BY COALESCE(NULLIF(manufacturer, ''), 'Unbekannt') ORDER BY cnt DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$maxDefMfr = 1;
foreach ($defectsByManufacturer as $m) { if ((int)$m['cnt'] > $maxDefMfr) $maxDefMfr = (int)$m['cnt']; }
$actionStats = $pdo->query("SELECT action, COUNT(*) as cnt FROM activities GROUP BY action ORDER BY cnt DESC")->fetchAll(PDO::FETCH_ASSOC);
$statusByType = $pdo->query("SELECT device_type, status, COUNT(*) as cnt FROM devices GROUP BY device_type, status ORDER BY device_type, status")->fetchAll(PDO::FETCH_ASSOC);
$recentSwaps = $pdo->query("SELECT s.id, s.defect_category, s.created_at, d1.barcode as defect_barcode, d2.barcode as replacement_barcode FROM swaps s JOIN devices d1 ON s.defect_device_id = d1.id JOIN devices d2 ON s.replacement_device_id = d2.id ORDER BY s.created_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$defectModels = $pdo->query("SELECT model, manufacturer, COUNT(*) as cnt FROM devices WHERE status IN ('defekt','reparatur','ausgemustert') AND model IS NOT NULL AND model != '' GROUP BY model, manufacturer ORDER BY cnt DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$recentAct = $pdo->query("SELECT a.action, a.details, a.created_at, d.barcode, d.model, d.device_type FROM activities a JOIN devices d ON a.device_id = d.id ORDER BY a.created_at DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);

// === Defekte pro Zone ===
// Vereint gemeldete Defekte (defect_reports) und beim Anlegen als defekt
// markierte Geräte ohne Report (gleiche Logik wie defekt_uebersicht.php).
$defectsByZone = [];
$maxDefZone = 1;
try {
    $defectsByZone = $pdo->query("
        SELECT z.id, z.code, z.name, COUNT(*) as cnt
        FROM (
            SELECT dr.zone_id AS zone_id FROM defect_reports dr
            UNION ALL
            SELECT d2.zone_id AS zone_id FROM devices d2
              WHERE d2.status = 'defekt'
                AND NOT EXISTS (SELECT 1 FROM defect_reports dr2 WHERE dr2.device_id = d2.id)
        ) base
        JOIN zones z ON base.zone_id = z.id
        WHERE z.active = 1
        GROUP BY z.id, z.code, z.name
        ORDER BY cnt DESC
        LIMIT 15
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($defectsByZone as $dz) {
        if ((int)$dz['cnt'] > $maxDefZone) $maxDefZone = (int)$dz['cnt'];
    }
} catch (Exception $e) {
    $defectsByZone = [];
    $maxDefZone = 1;
}

// === Reparatur-Pipeline (Geräte aktuell beim Hersteller) ===
$repPipelineCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$repPipelineOverdue = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur' AND DATEDIFF(CURDATE(), updated_at) > 14")->fetchColumn();
$repPipeline = $pdo->query("SELECT barcode, model, device_type, DATEDIFF(CURDATE(), updated_at) as tage FROM devices WHERE status = 'reparatur' ORDER BY tage DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);

// === Defekt-Trend: aktueller Monat vs. Vormonat (Defektmeldungen) ===
$defThisMonth = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())")->fetchColumn();
$defLastMonth = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports WHERE created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01') AND created_at < DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
$defTrendDiff = $defThisMonth - $defLastMonth;
$defTrendPct = $defLastMonth > 0 ? round(($defTrendDiff / $defLastMonth) * 100) : ($defThisMonth > 0 ? 100 : 0);

// === Aktivste Zonen (nach Aktivitäten) ===
$activeZones = [];
$maxActZone = 1;
try {
    $activeZones = $pdo->query("
        SELECT z.id, z.code, z.name, COUNT(*) as cnt
        FROM activities a
        JOIN devices d ON a.device_id = d.id
        JOIN zones z ON d.zone_id = z.id
        WHERE z.active = 1
        GROUP BY z.id, z.code, z.name
        ORDER BY cnt DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($activeZones as $az) {
        if ((int)$az['cnt'] > $maxActZone) $maxActZone = (int)$az['cnt'];
    }
} catch (Exception $e) {
    $activeZones = [];
    $maxActZone = 1;
}

// === Tages-Zusammenfassung ===
$todaySummary = $pdo->query("SELECT action, COUNT(*) as cnt FROM activities WHERE DATE(created_at) = CURDATE() GROUP BY action ORDER BY cnt DESC")->fetchAll(PDO::FETCH_ASSOC);
$todayTotal = array_sum(array_column($todaySummary, 'cnt'));

// === 14-Tage-Chart ===
$dailyAct = $pdo->query("SELECT DATE(created_at) as day, COUNT(*) as cnt FROM activities WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY day ASC")->fetchAll(PDO::FETCH_ASSOC);
$dailyMap = [];
foreach ($dailyAct as $d) $dailyMap[$d['day']] = (int)$d['cnt'];
$maxDaily = 1; $dayBars = [];
for ($i = 13; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $cnt = $dailyMap[$date] ?? 0;
    if ($cnt > $maxDaily) $maxDaily = $cnt;
    $dayBars[] = ['label' => date('d.m', strtotime($date)), 'cnt' => $cnt];
}

// === Defekte pro Woche ===
$weeklyDefects = $pdo->query("SELECT YEARWEEK(created_at, 1) as yw, COUNT(*) as cnt FROM activities WHERE action = 'Tausch' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK) GROUP BY YEARWEEK(created_at, 1) ORDER BY yw ASC")->fetchAll(PDO::FETCH_ASSOC);
$defWeekMap = [];
foreach ($weeklyDefects as $w) $defWeekMap[$w['yw']] = (int)$w['cnt'];
$defWeekBars = []; $maxDefWeek = 1;
for ($i = 7; $i >= 0; $i--) {
    $d = strtotime("-$i weeks");
    $yw = date('oW', $d);
    $cnt = $defWeekMap[$yw] ?? 0;
    if ($cnt > $maxDefWeek) $maxDefWeek = $cnt;
    $defWeekBars[] = ['label' => 'KW' . date('W', $d), 'cnt' => $cnt];
}

// === Benutzer ===
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

// === Bereiche/Standorte ===
try {
    $totalLocations = (int)$pdo->query("SELECT COUNT(*) FROM locations")->fetchColumn();
} catch (Exception $e) {
    $totalLocations = 0;
}

// === Mitarbeiter (nur Superadmin) ===
$isSuperadminStats = (($_SESSION['user_role'] ?? '') === 'superadmin');
$totalEmployees = 0;
$empWithDevices = 0;
$empWithoutDevices = 0;
$topDeviceHolders = [];
$empNoDevices = [];
$devicesNoEmp = 0;
$topDefectEmployees = [];

if ($isSuperadminStats) {
    $totalEmployees = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE aktiv = 1")->fetchColumn();
    $empWithDevices = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE employee_id IS NOT NULL")->fetchColumn();
    $empWithoutDevices = $totalEmployees - $empWithDevices;

    $topDeviceHolders = $pdo->query("SELECT e.vorname, e.nachname, e.personalnummer, COUNT(d.id) as device_count, SUM(CASE WHEN d.device_type = 'scanner' THEN 1 ELSE 0 END) as scanner_cnt, SUM(CASE WHEN d.device_type = 'kopfhoerer' THEN 1 ELSE 0 END) as kh_cnt FROM employees e JOIN devices d ON d.employee_id = e.id AND d.status = 'einsatz' WHERE e.aktiv = 1 GROUP BY e.id ORDER BY device_count DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    $empNoDevices = $pdo->query("SELECT e.vorname, e.nachname, e.personalnummer FROM employees e WHERE e.aktiv = 1 AND e.id NOT IN (SELECT DISTINCT employee_id FROM devices WHERE employee_id IS NOT NULL) ORDER BY e.nachname ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    $devicesNoEmp = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz' AND (employee_id IS NULL OR employee_id = 0)")->fetchColumn();

    $topDefectEmployees = $pdo->query("
        SELECT u.vorname, u.nachname, u.cdsid as personalnummer,
            COUNT(*) as defect_count,
            SUM(CASE WHEN d.device_type = 'scanner' THEN 1 ELSE 0 END) as scanner_defects,
            SUM(CASE WHEN d.device_type = 'kopfhoerer' THEN 1 ELSE 0 END) as kh_defects
        FROM defect_reports dr
        JOIN devices d ON dr.device_id = d.id
        JOIN users u ON dr.reported_by = u.id
        GROUP BY u.id
        ORDER BY defect_count DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);
}

// === Verfügbarkeit ===
$verfuegbar = $lager + $einsatz;
$nichtVerfuegbar = $defekt + $reparatur + $ausgemustert;
$verfuegbarPct = $total > 0 ? round($verfuegbar / $total * 100, 1) : 0;

// === Lager-Reichweite ===
$defectsLast8w = (int)$pdo->query("SELECT COUNT(*) FROM activities WHERE action = 'Tausch' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)")->fetchColumn();
$defPerWeek = $defectsLast8w > 0 ? round($defectsLast8w / 8, 1) : 0;
$defScannerWeek = (int)$pdo->query("SELECT COUNT(*) FROM activities a JOIN devices d ON a.device_id = d.id WHERE a.action = 'Tausch' AND d.device_type = 'scanner' AND a.created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)")->fetchColumn();
$defKhWeek = (int)$pdo->query("SELECT COUNT(*) FROM activities a JOIN devices d ON a.device_id = d.id WHERE a.action = 'Tausch' AND d.device_type = 'kopfhoerer' AND a.created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)")->fetchColumn();
$defScannerPerWeek = $defScannerWeek > 0 ? round($defScannerWeek / 8, 1) : 0;
$defKhPerWeek = $defKhWeek > 0 ? round($defKhWeek / 8, 1) : 0;
$reichweiteScanner = $defScannerPerWeek > 0 ? round($lagerScanner / $defScannerPerWeek, 0) : 999;
$reichweiteKh = $defKhPerWeek > 0 ? round($lagerKopfhoerer / $defKhPerWeek, 0) : 999;

// === Reparatur-Dauer ===
$repDauer = $pdo->query("SELECT ROUND(AVG(DATEDIFF(a2.created_at, a1.created_at)),1) as avg_days FROM activities a1 JOIN activities a2 ON a1.device_id = a2.device_id WHERE a1.action = 'Tausch' AND a2.action IN ('Repariert','Ausgemustert') AND a2.created_at > a1.created_at AND a1.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)")->fetchColumn();
$repDauer = $repDauer ?: 0;
$wartend = $pdo->query("SELECT d.barcode, d.model, d.device_type, DATEDIFF(CURDATE(), d.updated_at) as tage FROM devices d WHERE d.status = 'defekt' ORDER BY tage DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

// === Ausstattungsquote (nur Superadmin) ===
$empMitScanner = 0;
$empMitKh = 0;
$scannerQuote = 0;
$khQuote = 0;

if ($isSuperadminStats) {
    $empMitScanner = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE device_type = 'scanner' AND status = 'einsatz' AND employee_id IS NOT NULL")->fetchColumn();
    $empMitKh = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM devices WHERE device_type = 'kopfhoerer' AND status = 'einsatz' AND employee_id IS NOT NULL")->fetchColumn();
    $scannerQuote = $totalEmployees > 0 ? round($empMitScanner / $totalEmployees * 100, 0) : 0;
    $khQuote = $totalEmployees > 0 ? round($empMitKh / $totalEmployees * 100, 0) : 0;
}