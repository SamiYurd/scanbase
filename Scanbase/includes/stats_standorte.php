<?php
// includes/stats_standorte.php
// Erwartet: $pdo bereits verfügbar
// Liefert die Standorte-Stats, die früher in stats.php für das Admin-Panel standen.
// Wird jetzt auf index.php für die Standorte-Sektion eingebunden.

$totalLocations = (int)$pdo->query("SELECT COUNT(*) FROM locations")->fetchColumn();

$locationsData = $pdo->query("
    SELECT l.*,
        COALESCE(SUM(CASE WHEN d.device_type = 'scanner' THEN 1 ELSE 0 END), 0) as real_scanner,
        COALESCE(SUM(CASE WHEN d.device_type = 'kopfhoerer' THEN 1 ELSE 0 END), 0) as real_kh,
        COALESCE(SUM(CASE WHEN d.device_type = 'ladegeraet' THEN 1 ELSE 0 END), 0) as real_lg,
        COALESCE(COUNT(d.id), 0) as real_total
    FROM locations l
    LEFT JOIN devices d ON d.location_id = l.id
    GROUP BY l.id
    ORDER BY real_total DESC, l.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$totalLocScanner = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id IS NOT NULL AND device_type = 'scanner'")->fetchColumn();
$totalLocKh      = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id IS NOT NULL AND device_type = 'kopfhoerer'")->fetchColumn();
$totalLocLg      = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id IS NOT NULL AND device_type = 'ladegeraet'")->fetchColumn();
$totalLocAll     = $totalLocScanner + $totalLocKh + $totalLocLg;
$unassignedDevices = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id IS NULL")->fetchColumn();

$maxLocCount = 1;
foreach ($locationsData as $ld) {
    $t = (int)$ld['real_total'];
    if ($t > $maxLocCount) $maxLocCount = $t;
}