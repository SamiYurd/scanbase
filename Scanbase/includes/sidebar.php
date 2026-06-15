<?php
// includes/sidebar.php
// Zentrale Sidebar-Komponente fuer alle Seiten.
// Voraussetzungen vor dem Include:
//   - $pdo muss existieren (PDO-Verbindung)
//   - auth_check.php muss bereits eingebunden sein
//   - $ACTIVE_PAGE kann gesetzt werden (siehe Werte unten)
// Moegliche $ACTIVE_PAGE Werte:
//   dashboard, defekt_melden, defekt_uebersicht, scanner_zonen,
//   koordinatoren_zonen, lagerbestand, historie, suche,
//   tausch, ausgabe, anlegen, rueckbuchung, ausmustern, standorte

$_SIDEBAR_ROLE = $_SESSION['user_role'] ?? 'user';
$_SIDEBAR_IS_USER = ($_SIDEBAR_ROLE === 'user');
$_SIDEBAR_IS_KOORD = ($_SIDEBAR_ROLE === 'koordinator');
$_SIDEBAR_IS_ADMIN = ($_SIDEBAR_ROLE === 'admin');
$_SIDEBAR_IS_SUPER = ($_SIDEBAR_ROLE === 'superadmin');
$_SIDEBAR_CAN_REPORT = ($_SIDEBAR_IS_USER || $_SIDEBAR_IS_KOORD);

$_SIDEBAR_VORNAME = $_SESSION['user_vorname'] ?? '';
$_SIDEBAR_NACHNAME = $_SESSION['user_nachname'] ?? '';
$_SIDEBAR_INI = strtoupper(substr($_SIDEBAR_VORNAME, 0, 1) . substr($_SIDEBAR_NACHNAME, 0, 1));
if ($_SIDEBAR_INI === '') $_SIDEBAR_INI = 'U';
$_SIDEBAR_NAME = trim($_SIDEBAR_VORNAME . ' ' . $_SIDEBAR_NACHNAME);
if ($_SIDEBAR_NAME === '') $_SIDEBAR_NAME = $_SESSION['user_cdsid'] ?? 'User';

$_SIDEBAR_ROLE_LABEL = [
    'user' => 'Hardwarebox',
    'koordinator' => 'Koordinator',
    'admin' => 'Admin',
    'superadmin' => 'Superadmin'
][$_SIDEBAR_ROLE] ?? ucfirst($_SIDEBAR_ROLE);

$_ACTIVE = $ACTIVE_PAGE ?? '';

// Badges vorladen - benutzt user-spezifische seen_at Timestamps
$_SIDEBAR_BADGE_DEFEKTE = 0;
$_SIDEBAR_BADGE_SCANNER_OHNE_ZONE = 0;
$_SIDEBAR_BADGE_KOORD_OHNE_ZONE = 0;

if (isset($pdo) && isset($_SESSION['user_id'])) {
    $_SIDEBAR_USER_ID = (int)$_SESSION['user_id'];

    try {
        // seen_at Timestamps vom aktuellen User laden
        $_seenStmt = $pdo->prepare("SELECT defects_seen_at, scanner_zones_seen_at FROM users WHERE id = ?");
        $_seenStmt->execute([$_SIDEBAR_USER_ID]);
        $_seenRow = $_seenStmt->fetch(PDO::FETCH_ASSOC);
        $_defectsSeenAt = $_seenRow['defects_seen_at'] ?? null;
        $_scannerSeenAt = $_seenRow['scanner_zones_seen_at'] ?? null;

        // Defekt-Badge: Defekte die seit dem letzten Besuch neu dazugekommen sind
        if ($_defectsSeenAt === null) {
            // Noch nie besucht: Alle Defekte zählen
            $_SIDEBAR_BADGE_DEFEKTE = (int)$pdo->query("SELECT COUNT(*) FROM defect_reports")->fetchColumn();
        } else {
            $_b1 = $pdo->prepare("SELECT COUNT(*) FROM defect_reports WHERE created_at > ?");
            $_b1->execute([$_defectsSeenAt]);
            $_SIDEBAR_BADGE_DEFEKTE = (int)$_b1->fetchColumn();
        }

        if ($_SIDEBAR_IS_USER) {
            // Scanner-Badge: Scanner ohne Zone, aktualisiert seit letztem Besuch
            if ($_scannerSeenAt === null) {
                $_SIDEBAR_BADGE_SCANNER_OHNE_ZONE = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL")->fetchColumn();
            } else {
                $_b2 = $pdo->prepare("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL AND updated_at > ?");
                $_b2->execute([$_scannerSeenAt]);
                $_SIDEBAR_BADGE_SCANNER_OHNE_ZONE = (int)$_b2->fetchColumn();
            }

            // Koordinatoren ohne Zone: bleibt wie bisher (nur wenn welche vorhanden)
            $_SIDEBAR_BADGE_KOORD_OHNE_ZONE = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'koordinator' AND zone_id IS NULL")->fetchColumn();
        }
    } catch (Exception $e) { /* ignore */ }
}

// Koordinator: eigene Zone
$_SIDEBAR_KOORD_ZONE = null;
if ($_SIDEBAR_IS_KOORD && isset($pdo)) {
    try {
        $s = $pdo->prepare("SELECT z.name, z.code FROM users u LEFT JOIN zones z ON u.zone_id = z.id WHERE u.id = ?");
        $s->execute([$_SESSION['user_id']]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if ($r && $r['name']) $_SIDEBAR_KOORD_ZONE = $r;
    } catch (Exception $e) { /* ignore */ }
}
?>
<aside class="sb-aside">
    <a href="<?= $_SIDEBAR_IS_ADMIN || $_SIDEBAR_IS_SUPER ? 'admin.php' : 'index.php' ?>" class="sb-logo-link">
        <div class="sb-logo-icon"><img src="Ford-Motor-Company-Logo.png" alt="Ford"></div>
        <div class="sb-logo-meta">
            <div class="sb-logo-title">ScanBase</div>
            <div class="sb-logo-sub">Geräteverwaltung</div>
        </div>
    </a>

    <?php if ($_SIDEBAR_IS_KOORD && $_SIDEBAR_KOORD_ZONE): ?>
    <div class="sb-zone-badge">
        <div class="sb-zone-code"><?= htmlspecialchars($_SIDEBAR_KOORD_ZONE['code']) ?></div>
        <div class="sb-zone-meta">
            <div class="sb-zone-label">Dein Versandbüro</div>
            <div class="sb-zone-name"><?= htmlspecialchars($_SIDEBAR_KOORD_ZONE['name']) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <nav class="sb-nav">

        <?php if ($_SIDEBAR_IS_USER): ?>
        <div class="sb-section">Übersicht</div>
        <a href="index.php" class="sb-item <?= $_ACTIVE === 'dashboard' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            Dashboard
        </a>
        <a href="zonen_verwalten.php" class="sb-item <?= $_ACTIVE === 'zonen_verwalten' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
            Zonen verwalten
        </a>
        <a href="defekt_uebersicht.php" class="sb-item <?= $_ACTIVE === 'defekt_uebersicht' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            Defekt-Übersicht
            <?php if ($_SIDEBAR_BADGE_DEFEKTE > 0): ?><span class="sb-badge red"><?= $_SIDEBAR_BADGE_DEFEKTE ?></span><?php endif; ?>
        </a>
        <a href="lagerbestand.php" class="sb-item <?= $_ACTIVE === 'lagerbestand' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
            Lagerbestand
        </a>
        <a href="suche.php" class="sb-item <?= $_ACTIVE === 'suche' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            Suche
        </a>
        <a href="historie.php" class="sb-item <?= $_ACTIVE === 'historie' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 106 5.3L3 8"/><path d="M12 7v5l4 2"/></svg>
            Historie
        </a>

        <div class="sb-section">Operativ</div>
        <a href="defekt_melden.php" class="sb-item <?= $_ACTIVE === 'defekt_melden' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            Defekt melden
        </a>
        <a href="tausch.php" class="sb-item <?= $_ACTIVE === 'tausch' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
            Gerät tauschen
        </a>
        <a href="ausgabe.php" class="sb-item <?= $_ACTIVE === 'ausgabe' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Ausgabe
        </a>
        <a href="anlegen.php" class="sb-item <?= $_ACTIVE === 'anlegen' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Neu anlegen
        </a>
        <a href="rueckbuchung.php" class="sb-item <?= $_ACTIVE === 'rueckbuchung' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 00-4-4H4"/></svg>
            Rückbuchung
        </a>
        <a href="ausmustern.php" class="sb-item <?= $_ACTIVE === 'ausmustern' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
            Ausmustern
        </a>

        <div class="sb-section">Zuweisung</div>
        <a href="scanner_zonen.php" class="sb-item <?= $_ACTIVE === 'scanner_zonen' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="14" height="12" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/></svg>
            Scanner-Zonen
            <?php if ($_SIDEBAR_BADGE_SCANNER_OHNE_ZONE > 0): ?><span class="sb-badge amber"><?= $_SIDEBAR_BADGE_SCANNER_OHNE_ZONE ?></span><?php endif; ?>
        </a>
        <a href="koordinatoren_zonen.php" class="sb-item <?= $_ACTIVE === 'koordinatoren_zonen' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
            Koordinatoren-Zonen
            <?php if ($_SIDEBAR_BADGE_KOORD_OHNE_ZONE > 0): ?><span class="sb-badge amber"><?= $_SIDEBAR_BADGE_KOORD_OHNE_ZONE ?></span><?php endif; ?>
        </a>
        <?php endif; ?>

        <?php if ($_SIDEBAR_IS_KOORD): ?>
        <div class="sb-section">Meldung</div>
        <a href="defekt_melden.php" class="sb-item <?= $_ACTIVE === 'defekt_melden' ? 'active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            Defekt melden
        </a>
        <?php endif; ?>

        <?php if ($_SIDEBAR_IS_ADMIN || $_SIDEBAR_IS_SUPER): ?>
        <div class="sb-section">Admin</div>
        <a href="admin.php" class="sb-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            Admin-Panel
        </a>
        <?php endif; ?>
    </nav>

    <div class="sb-footer">
        <div class="sb-user-av"><?= htmlspecialchars($_SIDEBAR_INI) ?></div>
        <div class="sb-user-info">
            <div class="sb-user-name"><?= htmlspecialchars($_SIDEBAR_NAME) ?></div>
            <div class="sb-user-role"><?= htmlspecialchars($_SIDEBAR_ROLE_LABEL) ?></div>
        </div>
        <a href="logout.php" class="sb-logout" title="Abmelden">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </a>
    </div>
</aside>