<?php
// zonen_verwalten.php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'zonen_verwalten';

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

$userRole = $_SESSION['user_role'] ?? 'user';
$canEdit = ($userRole === 'user');
$isReadOnly = !$canEdit;

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    if (!$canEdit) {
        echo json_encode(['error' => 'Keine Berechtigung']);
        exit;
    }

    $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));

    if ($_POST['api'] === 'create_zone') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        if ($code === '' || $name === '') { echo json_encode(['error' => 'Code und Name sind Pflicht']); exit; }
        if (mb_strlen($code) > 20) { echo json_encode(['error' => 'Code max. 20 Zeichen']); exit; }
        if (mb_strlen($name) > 100) { echo json_encode(['error' => 'Name max. 100 Zeichen']); exit; }

        $check = $pdo->prepare("SELECT id FROM zones WHERE code = ?");
        $check->execute([$code]);
        if ($check->fetch()) { echo json_encode(['error' => 'Code "' . $code . '" existiert bereits']); exit; }

        $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM zones")->fetchColumn();
        $newOrder = $maxOrder + 1;

        $stmt = $pdo->prepare("INSERT INTO zones (code, name, sort_order, active) VALUES (?, ?, ?, 1)");
        $stmt->execute([$code, $name, $newOrder]);
        $newId = (int)$pdo->lastInsertId();

        echo json_encode(['success' => true, 'id' => $newId, 'code' => $code, 'name' => $name]);
        exit;
    }

    if ($_POST['api'] === 'update_zone') {
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        if (!$id) { echo json_encode(['error' => 'Keine Zone-ID']); exit; }
        if ($code === '' || $name === '') { echo json_encode(['error' => 'Code und Name sind Pflicht']); exit; }
        if (mb_strlen($code) > 20) { echo json_encode(['error' => 'Code max. 20 Zeichen']); exit; }
        if (mb_strlen($name) > 100) { echo json_encode(['error' => 'Name max. 100 Zeichen']); exit; }

        $check = $pdo->prepare("SELECT id FROM zones WHERE id = ?");
        $check->execute([$id]);
        if (!$check->fetch()) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }

        $dup = $pdo->prepare("SELECT id FROM zones WHERE code = ? AND id != ?");
        $dup->execute([$code, $id]);
        if ($dup->fetch()) { echo json_encode(['error' => 'Code "' . $code . '" wird bereits verwendet']); exit; }

        $stmt = $pdo->prepare("UPDATE zones SET code = ?, name = ? WHERE id = ?");
        $stmt->execute([$code, $name, $id]);

        echo json_encode(['success' => true, 'code' => $code, 'name' => $name]);
        exit;
    }

    if ($_POST['api'] === 'toggle_active') {
        $id = (int)($_POST['id'] ?? 0);
        $active = (int)($_POST['active'] ?? 0) ? 1 : 0;
        if (!$id) { echo json_encode(['error' => 'Keine Zone-ID']); exit; }

        $stmt = $pdo->prepare("UPDATE zones SET active = ? WHERE id = ?");
        $stmt->execute([$active, $id]);

        echo json_encode(['success' => true, 'active' => $active]);
        exit;
    }

    if ($_POST['api'] === 'delete_zone') {
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Zone-ID']); exit; }

        $check = $pdo->prepare("SELECT name FROM zones WHERE id = ?");
        $check->execute([$id]);
        $zone = $check->fetch(PDO::FETCH_ASSOC);
        if (!$zone) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }

        // Referenzen prüfen
        $c1 = $pdo->prepare("SELECT COUNT(*) FROM devices WHERE zone_id = ?");
        $c1->execute([$id]);
        $cntCurrent = (int)$c1->fetchColumn();

        $c2 = $pdo->prepare("SELECT COUNT(*) FROM devices WHERE home_zone_id = ?");
        $c2->execute([$id]);
        $cntHome = (int)$c2->fetchColumn();

        $c3 = $pdo->prepare("SELECT COUNT(*) FROM users WHERE zone_id = ?");
        $c3->execute([$id]);
        $cntKoord = (int)$c3->fetchColumn();

        $cntMulti = 0;
        try {
            $c4 = $pdo->prepare("SELECT COUNT(*) FROM user_zones WHERE zone_id = ?");
            $c4->execute([$id]);
            $cntMulti = (int)$c4->fetchColumn();
        } catch (Exception $e) { /* Tabelle existiert evtl. nicht */ }

        $total = $cntCurrent + $cntHome + $cntKoord + $cntMulti;
        if ($total > 0) {
            $parts = [];
            if ($cntCurrent > 0) $parts[] = $cntCurrent . ' Gerät(e) mit dieser aktuellen Zone';
            if ($cntHome > 0) $parts[] = $cntHome . ' Gerät(e) mit dieser Heimat-Zone';
            if ($cntKoord > 0) $parts[] = $cntKoord . ' Koordinator(en)';
            if ($cntMulti > 0) $parts[] = $cntMulti . ' Mehrfach-Zuordnung(en)';
            echo json_encode([
                'error' => 'Zone "' . $zone['name'] . '" wird noch verwendet: ' . implode(', ', $parts) . '. Bitte erst Zuordnungen entfernen oder Zone nur deaktivieren.'
            ]);
            exit;
        }

        $pdo->prepare("DELETE FROM zones WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// === Daten laden ===
$zones = $pdo->query("
    SELECT z.id, z.code, z.name, z.sort_order, z.active, z.created_at,
           (SELECT COUNT(*) FROM devices WHERE zone_id = z.id) AS dev_current,
           (SELECT COUNT(*) FROM devices WHERE home_zone_id = z.id) AS dev_home,
           (SELECT COUNT(*) FROM users WHERE zone_id = z.id) AS koord_count
    FROM zones z
    ORDER BY z.active DESC, z.sort_order, z.name
")->fetchAll(PDO::FETCH_ASSOC);

$activeCount = 0; $inactiveCount = 0;
foreach ($zones as $z) {
    if ((int)$z['active'] === 1) $activeCount++; else $inactiveCount++;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Zonen verwalten - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.main{max-width:1100px;margin:0 auto;padding:28px 40px 60px}

.page-head{margin:0 0 24px}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.readonly-banner{background:linear-gradient(135deg,var(--slate-light),#e2e8f0);border:1px solid #cbd5e1;border-radius:var(--r);padding:14px 18px;margin:0 0 20px;display:flex;align-items:center;gap:14px}
.readonly-banner svg{width:20px;height:20px;stroke:var(--slate);flex-shrink:0}
.readonly-banner-text{font-size:13px;color:#334155;line-height:1.5;flex:1}

.stats-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:0 0 20px}
.stat-box{padding:16px 20px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);text-align:center}
.stat-val{font-size:26px;font-weight:800;letter-spacing:-.5px;line-height:1}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin:6px 0 0}

.create-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:20px;margin:0 0 20px}
.create-card h2{font-size:15px;font-weight:700;margin:0 0 12px;color:var(--text)}
.create-form{display:grid;grid-template-columns:140px 1fr auto;gap:10px;align-items:start}
.create-form .field{display:flex;flex-direction:column;gap:4px}
.create-form label{font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px}
.create-form input{padding:10px 14px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;font-weight:500}
.create-form input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.create-form .submit-wrap{padding-top:23px}
.btn-primary{padding:10px 18px;background:var(--primary);color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:700;font-family:inherit;cursor:pointer;transition:background .15s}
.btn-primary:hover{background:var(--primary-dark)}
.btn-primary:disabled{opacity:.5;cursor:not-allowed}

.table-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.zone-table{width:100%;border-collapse:collapse}
.zone-table th{text-align:left;padding:12px 18px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px;white-space:nowrap}
.zone-table td{padding:12px 18px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec);vertical-align:middle}
.zone-table tr:last-child td{border-bottom:none}
.zone-table tbody tr.inactive td{opacity:.55;background:var(--surface-hover)}
.zone-table tbody tr{transition:background .15s}
.zone-table tbody tr:hover td{background:var(--surface-hover)}

.zone-code-pill{display:inline-block;padding:4px 10px;background:var(--primary-light);color:var(--primary-dark);font-family:monospace;font-size:12px;font-weight:800;border-radius:8px;letter-spacing:.5px}
.zone-name-text{font-weight:600;color:var(--text);font-size:14px}

.usage-pill{display:inline-block;padding:3px 9px;font-size:11px;font-weight:700;border-radius:20px}
.usage-pill.zero{background:var(--border-light);color:var(--text-muted)}
.usage-pill.has{background:var(--green-light);color:var(--green-dark)}

.toggle{position:relative;display:inline-block;width:42px;height:24px;cursor:pointer}
.toggle input{opacity:0;width:0;height:0}
.toggle-slider{position:absolute;inset:0;background:#cbd5e1;border-radius:24px;transition:background .15s}
.toggle-slider::before{content:'';position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:transform .15s;box-shadow:0 1px 3px rgba(0,0,0,.2)}
.toggle input:checked + .toggle-slider{background:var(--green)}
.toggle input:checked + .toggle-slider::before{transform:translateX(18px)}

.row-actions{display:flex;gap:6px;justify-content:flex-end}
.icon-btn{width:32px;height:32px;border:1px solid var(--border);background:var(--surface);border-radius:8px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all .15s}
.icon-btn:hover{border-color:var(--primary);background:var(--primary-light);color:var(--primary-dark)}
.icon-btn svg{width:15px;height:15px;stroke:currentColor;color:var(--text-sec)}
.icon-btn:hover svg{color:var(--primary-dark)}
.icon-btn.danger:hover{border-color:var(--red);background:var(--red-light)}
.icon-btn.danger:hover svg{color:var(--red)}
.icon-btn:disabled{opacity:.35;cursor:not-allowed}
.icon-btn:disabled:hover{border-color:var(--border);background:var(--surface)}
.icon-btn:disabled:hover svg{color:var(--text-sec)}

.empty{text-align:center;padding:50px 20px;color:var(--text-muted);font-size:14px}

.modal-bg{position:fixed;inset:0;background:rgba(15,23,42,.5);display:none;align-items:center;justify-content:center;z-index:999;padding:20px}
.modal-bg.show{display:flex}
.modal{background:var(--surface);border-radius:var(--r-lg);padding:24px;max-width:420px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.2)}
.modal h3{font-size:18px;font-weight:800;margin:0 0 16px;color:var(--text)}
.modal .field{display:flex;flex-direction:column;gap:5px;margin-bottom:14px}
.modal label{font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px}
.modal input{padding:10px 14px;border:2px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;font-weight:500}
.modal input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:18px}
.btn-secondary{padding:10px 16px;background:var(--surface);color:var(--text-sec);border:1px solid var(--border);border-radius:8px;font-size:13px;font-weight:700;font-family:inherit;cursor:pointer}
.btn-secondary:hover{border-color:var(--text-sec);color:var(--text)}

.toast{position:fixed;bottom:24px;right:24px;padding:14px 20px;background:var(--green);color:#fff;border-radius:var(--r);font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.15);z-index:1001;display:none}
.toast.show{display:block}
.toast.error{background:var(--red)}

@media(max-width:900px){.main{padding:20px 16px}.stats-grid{grid-template-columns:repeat(3,1fr)}.create-form{grid-template-columns:1fr;gap:14px}.create-form .submit-wrap{padding-top:0}}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

<div class="page-head">
    <h1>Zonen verwalten</h1>
    <p>Zonen anlegen, umbenennen, aktivieren/deaktivieren oder löschen</p>
</div>

<?php if ($isReadOnly): ?>
<div class="readonly-banner">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
    <div class="readonly-banner-text"><strong>Nur-Lese-Ansicht</strong> — Als <?= htmlspecialchars(ucfirst($userRole)) ?> kannst du Zonen einsehen, aber nicht verwalten.</div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-box"><div class="stat-val"><?= count($zones) ?></div><div class="stat-label">Zonen gesamt</div></div>
    <div class="stat-box"><div class="stat-val" style="color:var(--green)"><?= $activeCount ?></div><div class="stat-label">Aktiv</div></div>
    <div class="stat-box"><div class="stat-val" style="color:var(--text-muted)"><?= $inactiveCount ?></div><div class="stat-label">Inaktiv</div></div>
</div>

<?php if ($canEdit): ?>
<div class="create-card">
    <h2>Neue Zone anlegen</h2>
    <div class="create-form">
        <div class="field">
            <label>Code</label>
            <input type="text" id="newCode" maxlength="20" placeholder="z.B. H" autocomplete="off">
        </div>
        <div class="field">
            <label>Name</label>
            <input type="text" id="newName" maxlength="100" placeholder="z.B. Zone H" autocomplete="off">
        </div>
        <div class="submit-wrap">
            <button class="btn-primary" id="createBtn">Zone anlegen</button>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="table-wrap">
    <?php if (empty($zones)): ?>
        <div class="empty">Noch keine Zonen vorhanden. Lege oben deine erste Zone an.</div>
    <?php else: ?>
        <table class="zone-table">
            <thead>
                <tr>
                    <th style="width:120px">Code</th>
                    <th>Name</th>
                    <th style="width:130px">Geräte (aktuell)</th>
                    <th style="width:130px">Geräte (Heimat)</th>
                    <th style="width:110px">Koordinator</th>
                    <?php if ($canEdit): ?>
                        <th style="width:90px">Aktiv</th>
                        <th style="width:120px;text-align:right">Aktionen</th>
                    <?php else: ?>
                        <th style="width:90px">Status</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($zones as $z):
                    $devCurrent = (int)$z['dev_current'];
                    $devHome = (int)$z['dev_home'];
                    $koord = (int)$z['koord_count'];
                    $totalRef = $devCurrent + $devHome + $koord;
                    $isActive = (int)$z['active'] === 1;
                ?>
                <tr data-zone-id="<?= $z['id'] ?>" class="<?= $isActive ? '' : 'inactive' ?>">
                    <td><span class="zone-code-pill"><?= htmlspecialchars($z['code']) ?></span></td>
                    <td><span class="zone-name-text"><?= htmlspecialchars($z['name']) ?></span></td>
                    <td><span class="usage-pill <?= $devCurrent ? 'has' : 'zero' ?>"><?= $devCurrent ?></span></td>
                    <td><span class="usage-pill <?= $devHome ? 'has' : 'zero' ?>"><?= $devHome ?></span></td>
                    <td><span class="usage-pill <?= $koord ? 'has' : 'zero' ?>"><?= $koord ?></span></td>
                    <?php if ($canEdit): ?>
                        <td>
                            <label class="toggle">
                                <input type="checkbox" class="active-toggle" <?= $isActive ? 'checked' : '' ?> data-zone-id="<?= $z['id'] ?>">
                                <span class="toggle-slider"></span>
                            </label>
                        </td>
                        <td>
                            <div class="row-actions">
                                <button class="icon-btn edit-btn" title="Umbenennen"
                                    data-zone-id="<?= $z['id'] ?>"
                                    data-zone-code="<?= htmlspecialchars($z['code']) ?>"
                                    data-zone-name="<?= htmlspecialchars($z['name']) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 113 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                </button>
                                <button class="icon-btn danger delete-btn" title="<?= $totalRef ? 'Erst Zuordnungen entfernen' : 'Löschen' ?>"
                                    data-zone-id="<?= $z['id'] ?>"
                                    data-zone-name="<?= htmlspecialchars($z['name']) ?>"
                                    <?= $totalRef ? 'disabled' : '' ?>>
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                                </button>
                            </div>
                        </td>
                    <?php else: ?>
                        <td>
                            <span class="usage-pill <?= $isActive ? 'has' : 'zero' ?>"><?= $isActive ? 'Aktiv' : 'Inaktiv' ?></span>
                        </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

</main>

<?php if ($canEdit): ?>
<div class="modal-bg" id="editModal">
    <div class="modal">
        <h3>Zone umbenennen</h3>
        <div class="field">
            <label>Code</label>
            <input type="text" id="editCode" maxlength="20">
        </div>
        <div class="field">
            <label>Name</label>
            <input type="text" id="editName" maxlength="100">
        </div>
        <div class="modal-actions">
            <button class="btn-secondary" id="editCancel">Abbrechen</button>
            <button class="btn-primary" id="editSave">Speichern</button>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="toast" id="toast"></div>

<?php if ($canEdit): ?>
<script>
function api(payload) {
    var fd = new FormData();
    Object.keys(payload).forEach(function(k) { fd.append(k, payload[k]); });
    return fetch('zonen_verwalten.php', { method: 'POST', body: fd }).then(function(r) { return r.json(); });
}

var toastTimer;
function showToast(text, isError) {
    var t = document.getElementById('toast');
    t.textContent = text;
    t.classList.toggle('error', !!isError);
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function() { t.classList.remove('show'); }, 2500);
}

// === Anlegen ===
var createBtn = document.getElementById('createBtn');
var newCode = document.getElementById('newCode');
var newName = document.getElementById('newName');

function doCreate() {
    var code = newCode.value.trim().toUpperCase();
    var name = newName.value.trim();
    if (!code || !name) { showToast('Code und Name sind Pflicht', true); return; }
    createBtn.disabled = true;
    api({ api: 'create_zone', code: code, name: name }).then(function(res) {
        createBtn.disabled = false;
        if (res.error) { showToast(res.error, true); return; }
        showToast('Zone "' + res.name + '" angelegt');
        setTimeout(function() { location.reload(); }, 600);
    }).catch(function() { createBtn.disabled = false; showToast('Verbindungsfehler', true); });
}

createBtn.addEventListener('click', doCreate);
newCode.addEventListener('keypress', function(e) { if (e.key === 'Enter') doCreate(); });
newName.addEventListener('keypress', function(e) { if (e.key === 'Enter') doCreate(); });

// === Aktiv-Toggle ===
document.querySelectorAll('.active-toggle').forEach(function(cb) {
    cb.addEventListener('change', function() {
        var id = this.dataset.zoneId;
        var active = this.checked ? 1 : 0;
        var el = this;
        api({ api: 'toggle_active', id: id, active: active }).then(function(res) {
            if (res.error) { showToast(res.error, true); el.checked = !el.checked; return; }
            showToast(active ? 'Zone aktiviert' : 'Zone deaktiviert');
            var row = el.closest('tr');
            row.classList.toggle('inactive', !active);
        }).catch(function() { showToast('Verbindungsfehler', true); el.checked = !el.checked; });
    });
});

// === Umbenennen-Modal ===
var modal = document.getElementById('editModal');
var editCode = document.getElementById('editCode');
var editName = document.getElementById('editName');
var editSave = document.getElementById('editSave');
var editCancel = document.getElementById('editCancel');
var editingId = null;

document.querySelectorAll('.edit-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        editingId = this.dataset.zoneId;
        editCode.value = this.dataset.zoneCode;
        editName.value = this.dataset.zoneName;
        modal.classList.add('show');
        setTimeout(function() { editCode.focus(); editCode.select(); }, 50);
    });
});

editCancel.addEventListener('click', function() { modal.classList.remove('show'); editingId = null; });
modal.addEventListener('click', function(e) { if (e.target === modal) { modal.classList.remove('show'); editingId = null; } });

function doSaveEdit() {
    if (!editingId) return;
    var code = editCode.value.trim().toUpperCase();
    var name = editName.value.trim();
    if (!code || !name) { showToast('Code und Name sind Pflicht', true); return; }
    editSave.disabled = true;
    api({ api: 'update_zone', id: editingId, code: code, name: name }).then(function(res) {
        editSave.disabled = false;
        if (res.error) { showToast(res.error, true); return; }
        showToast('Zone aktualisiert');
        modal.classList.remove('show');
        setTimeout(function() { location.reload(); }, 400);
    }).catch(function() { editSave.disabled = false; showToast('Verbindungsfehler', true); });
}

editSave.addEventListener('click', doSaveEdit);
editCode.addEventListener('keypress', function(e) { if (e.key === 'Enter') doSaveEdit(); });
editName.addEventListener('keypress', function(e) { if (e.key === 'Enter') doSaveEdit(); });

// === Löschen ===
document.querySelectorAll('.delete-btn').forEach(function(btn) {
    if (btn.disabled) return;
    btn.addEventListener('click', function() {
        var id = this.dataset.zoneId;
        var name = this.dataset.zoneName;
        if (!confirm('Zone "' + name + '" wirklich löschen? Diese Aktion kann nicht rückgängig gemacht werden.')) return;
        var el = this;
        el.disabled = true;
        api({ api: 'delete_zone', id: id }).then(function(res) {
            if (res.error) { showToast(res.error, true); el.disabled = false; return; }
            showToast('Zone "' + name + '" gelöscht');
            setTimeout(function() { location.reload(); }, 500);
        }).catch(function() { showToast('Verbindungsfehler', true); el.disabled = false; });
    });
});
</script>
<?php endif; ?>
</body>
</html>
