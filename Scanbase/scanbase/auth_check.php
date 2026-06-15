<?php
// auth_check.php
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$_authDb = new PDO("mysql:host=localhost;dbname=scanbase;charset=utf8mb4", 'root', '');
$_authDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$_authQ = $_authDb->prepare("SELECT role, vorname, nachname FROM users WHERE id = ?");
$_authQ->execute([$_SESSION['user_id']]);
$_authRow = $_authQ->fetch(PDO::FETCH_ASSOC);

if (!$_authRow) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$_SESSION['user_role'] = $_authRow['role'];
$_SESSION['user_vorname'] = $_authRow['vorname'];
$_SESSION['user_nachname'] = $_authRow['nachname'];

unset($_authDb, $_authQ, $_authRow);

// Rollen-Weiterleitung
$_currentPage = basename($_SERVER['PHP_SELF']);

// Seiten-Gruppen
$_userOnlyPages = [
    'index.php', 'tausch.php', 'anlegen.php', 'rueckbuchung.php', 'lagerbestand.php',
    'suche.php', 'ausmustern.php', 'historie.php', 'ausgabe.php',
    'scanner_zonen.php', 'koordinatoren_zonen.php', 'zonen_zuweisung.php',
    'zonen_verwalten.php',
    'defekt_statistik.php', 'standorte.php'
];
$_adminOnlyPages = ['admin.php'];
// defekt_melden.php darf von User UND Koordinator aufgerufen werden
// defekt_uebersicht.php dürfen alle einsehen

// === Koordinator: nur defekt_melden.php + logout.php ===
if ($_SESSION['user_role'] === 'koordinator') {
    $_allowedForKoord = ['defekt_melden.php', 'logout.php'];
    if (!in_array($_currentPage, $_allowedForKoord, true)) {
        header('Location: defekt_melden.php');
        exit;
    }
}

// === User: alles außer admin.php ===
if ($_SESSION['user_role'] === 'user') {
    if (in_array($_currentPage, $_adminOnlyPages, true)) {
        header('Location: index.php');
        exit;
    }
}

// === Admin: nur admin.php + defekt_uebersicht.php ===
if ($_SESSION['user_role'] === 'admin') {
    if (in_array($_currentPage, $_userOnlyPages, true)) {
        header('Location: admin.php');
        exit;
    }
    // Admin darf keine Defekte melden
    if ($_currentPage === 'defekt_melden.php') {
        header('Location: admin.php');
        exit;
    }
}

// === Superadmin: wie Admin ===
if ($_SESSION['user_role'] === 'superadmin') {
    if (in_array($_currentPage, $_userOnlyPages, true)) {
        header('Location: admin.php');
        exit;
    }
    if ($_currentPage === 'defekt_melden.php') {
        header('Location: admin.php');
        exit;
    }
}