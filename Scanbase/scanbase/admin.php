<?php
// admin.php
require_once 'auth_check.php';
require_once 'config/db.php';

// === API-ROUTER ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json; charset=utf-8');

    $api = $_POST['api'];
    $deviceApis = ['devices_by_status', 'export_all', 'activities_today'];
    $empApis = ['search_employees', 'all_employees', 'emp_by_category', 'ma_all', 'ma_search', 'ma_create', 'ma_update', 'ma_delete', 'ma_unassign'];

    if (in_array($api, $deviceApis, true)) {
        require 'api/api_devices.php';
    } elseif (in_array($api, $empApis, true)) {
        if ($_SESSION['user_role'] !== 'superadmin') {
            echo json_encode(['error' => 'Keine Berechtigung']);
            exit;
        }
        require 'api/api_employees.php';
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
            <button class="sb-item" data-panel="geraete">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                Geräte
            </button>
            <button class="sb-item" data-panel="scanner_zonen">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>
                Scanner-Zonen
            </button>
            <?php if ($isSuperadmin): ?>
            <button class="sb-item" data-panel="mitarbeiter">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                Mitarbeiter
                <span class="sb-badge"><?= $totalEmployees ?></span>
            </button>
            <?php endif; ?>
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
            <?php if ($isSuperadmin): ?>
            <button class="sb-item" data-panel="maverwaltung">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                MA-Verwaltung
            </button>
            <?php endif; ?>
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
        <?php include 'panels/panel_dashboard.php'; ?>
        <?php include 'panels/panel_geraete.php'; ?>
        <?php include 'panels/panel_scanner_zonen.php'; ?>
        <?php if ($isSuperadmin) include 'panels/panel_mitarbeiter.php'; ?>
        <?php include 'panels/panel_aktivitaeten.php'; ?>
        <?php include 'panels/panel_system.php'; ?>
        <?php if ($isSuperadmin) include 'panels/panel_maverwaltung.php'; ?>
    </main>
</div>

<script>window.isSuperadmin = <?= $isSuperadmin ? 'true' : 'false' ?>;</script>
<script src="assets/admin.js"></script>
</body>
</html>