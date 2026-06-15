<?php
// admin.php
require_once 'auth_check.php';
require_once 'config/db.php';

// === API-ROUTER ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json; charset=utf-8');

    $api = $_POST['api'];
    $deviceApis = ['devices_by_status', 'export_all', 'activities_today'];

    if ($api === 'global_search') {
        $q = trim($_POST['q'] ?? '');
        $result = ['devices' => [], 'zones' => []];
        if (mb_strlen($q) >= 2) {
            $like = '%' . $q . '%';
            // Geräte: Barcode, Modell, Seriennummer, Part-Nr, Hersteller
            $ds = $pdo->prepare("SELECT id, barcode, model, serial_number, part_number, manufacturer, device_type, status
                FROM devices
                WHERE barcode LIKE ? OR model LIKE ? OR serial_number LIKE ? OR part_number LIKE ? OR manufacturer LIKE ?
                ORDER BY updated_at DESC LIMIT 10");
            $ds->execute([$like, $like, $like, $like, $like]);
            $result['devices'] = $ds->fetchAll(PDO::FETCH_ASSOC);

            // Zonen: Code, Name
            try {
                $zs = $pdo->prepare("SELECT id, code, name FROM zones WHERE (code LIKE ? OR name LIKE ?) AND active = 1 ORDER BY sort_order LIMIT 10");
                $zs->execute([$like, $like]);
                $result['zones'] = $zs->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $result['zones'] = [];
            }

        }
        echo json_encode($result);
        exit;
    }

    if ($api === 'assign_geraetenummer') {
        require 'api/assign_geraetenummer.php';
        exit;
    }

    if (in_array($api, $deviceApis, true)) {
        require 'api/api_devices.php';
    } else {
        echo json_encode(['error' => 'Unbekannte Aktion: ' . htmlspecialchars($api)]);
    }
    exit;
}

// === Stats laden (nur bei normalem Seitenaufruf) ===
require_once 'includes/stats.php';

$isSuperadmin = ($_SESSION['user_role'] === 'superadmin');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ScanBase · Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <div class="sb-logo">
            <img src="Ford-Motor-Company-Logo.png" alt="Ford">
            <div>
                <div class="sb-logo-text">ScanBase</div>
                <div class="sb-logo-sub">Admin Panel</div>
            </div>
        </div>
        <nav class="sb-nav">
            <div class="sb-section">Übersicht</div>
            <button class="sb-item active" data-panel="dashboard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                Dashboard
                <span class="sb-badge"><?= $total ?></span>
            </button>
            <div class="sb-section">Bestand &amp; Auswertung</div>
            <button class="sb-item" data-panel="geraete">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                Geräte
            </button>
            <button class="sb-item" data-panel="scanner_zonen">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>
                Scanner-Zonen
            </button>
            <button class="sb-item" data-panel="aktivitaeten">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                Aktivitäten
                <span class="sb-badge"><?= $todayAct ?></span>
            </button>
            <div class="sb-section">System</div>
            <button class="sb-item" data-panel="system">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                System
            </button>
        </nav>
        <div class="sb-footer">
            <?php
            $_userVn = $_SESSION['user_vorname'] ?? '';
            $_userNn = $_SESSION['user_nachname'] ?? '';
            $_userIni = strtoupper(substr($_userVn, 0, 1) . substr($_userNn, 0, 1));
            if ($_userIni === '') $_userIni = 'A';
            $_userFull = trim($_userVn . ' ' . $_userNn);
            if ($_userFull === '') $_userFull = $_SESSION['user_cdsid'] ?? 'Admin';
            ?>
            <div class="sb-user-av"><?= htmlspecialchars($_userIni) ?></div>
            <div>
                <div class="sb-user-name"><?= htmlspecialchars($_userFull) ?></div>
                <div class="sb-user-role"><?= $isSuperadmin ? 'Superadmin' : ucfirst($_SESSION['user_role'] ?? 'User') ?></div>
            </div>
            <a href="logout.php" class="sb-logout" title="Abmelden">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            </a>
        </div>
    </aside>

    <main class="content">
        <div class="global-search" id="globalSearch">
            <div class="search-wrap">
                <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" class="search-input" id="globalSearchInput" placeholder="Suche nach Geräten oder Zonen …" autocomplete="off">
            </div>
            <div class="gs-results" id="gsResults"></div>
        </div>
        <?php include 'panels/panel_dashboard.php'; ?>
        <?php include 'panels/panel_geraete.php'; ?>
        <?php include 'panels/panel_scanner_zonen.php'; ?>
        <?php include 'panels/panel_aktivitaeten.php'; ?>
        <?php include 'panels/panel_system.php'; ?>
    </main>
</div>

<script>window.isSuperadmin = <?= $isSuperadmin ? 'true' : 'false' ?>;</script>
<script src="assets/admin.js"></script>
</body>
</html>