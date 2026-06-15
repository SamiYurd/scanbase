<?php
// koordinatoren_zonen.php
require_once 'auth_check.php';

$host = 'localhost'; $db = 'scanbase'; $user = 'root'; $pass = '';
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) { die("DB-Verbindung fehlgeschlagen: " . $e->getMessage()); }

$userRole = $_SESSION['user_role'] ?? '';
if ($userRole !== 'user') { header('Location: index.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');
    if ($_POST['api'] === 'assign_zone') {
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $zoneId = isset($_POST['zone_id']) && $_POST['zone_id'] !== '' ? (int)$_POST['zone_id'] : null;
        if (!$targetUserId) { echo json_encode(['error' => 'User-ID fehlt']); exit; }
        $chk = $pdo->prepare("SELECT id, role FROM users WHERE id = ?");
        $chk->execute([$targetUserId]);
        $target = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$target) { echo json_encode(['error' => 'User nicht gefunden']); exit; }
        if ($target['role'] !== 'koordinator') { echo json_encode(['error' => 'Nur Koordinatoren können Zonen erhalten']); exit; }
        $zoneName = null;
        if ($zoneId) {
            $zs = $pdo->prepare("SELECT id, name FROM zones WHERE id = ? AND active = 1");
            $zs->execute([$zoneId]);
            $zr = $zs->fetch(PDO::FETCH_ASSOC);
            if (!$zr) { echo json_encode(['error' => 'Zone ungültig']); exit; }
            $zoneName = $zr['name'];
        }
        $pdo->prepare("UPDATE users SET zone_id = ? WHERE id = ?")->execute([$zoneId, $targetUserId]);
        echo json_encode(['success' => true, 'zone_name' => $zoneName]);
        exit;
    }
    if ($_POST['api'] === 'get_koordinatoren') {
        $search = trim($_POST['search'] ?? '');
        $zoneFilter = $_POST['zone_filter'] ?? 'alle';
        $where = "u.role = 'koordinator'"; $params = [];
        if ($zoneFilter === 'keine') { $where .= " AND u.zone_id IS NULL"; }
        elseif (is_numeric($zoneFilter)) { $where .= " AND u.zone_id = ?"; $params[] = (int)$zoneFilter; }
        if ($search) { $where .= " AND (u.vorname LIKE ? OR u.nachname LIKE ? OR u.cdsid LIKE ?)"; $like = "%$search%"; $params = array_merge($params, [$like, $like, $like]); }
        $sql = "SELECT u.id, u.vorname, u.nachname, u.cdsid, u.zone_id, z.name as zone_name, z.code as zone_code FROM users u LEFT JOIN zones z ON u.zone_id = z.id WHERE $where ORDER BY z.sort_order IS NULL, z.sort_order, u.nachname";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode(['users' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }
    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

$ACTIVE_PAGE = 'koordinatoren_zonen';
$zones = $pdo->query("SELECT id, code, name FROM zones WHERE active = 1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
$filterZone = $_GET['zone'] ?? 'alle';
$totalKoordinatoren = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'koordinator'")->fetchColumn();
$withZone = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'koordinator' AND zone_id IS NOT NULL")->fetchColumn();
$withoutZone = $totalKoordinatoren - $withZone;
$koordPerZone = $pdo->query("SELECT z.id, z.code, z.name, COUNT(u.id) as count FROM zones z LEFT JOIN users u ON u.zone_id = z.id AND u.role = 'koordinator' WHERE z.active = 1 GROUP BY z.id ORDER BY z.sort_order")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Koordinatoren-Zonen - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--r:12px;--r-lg:16px}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.main{max-width:1240px;margin:0 auto;padding:28px 40px 60px}
.page-head{margin:0 0 24px}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 24px}
.stat{padding:18px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);text-align:center}
.stat-val{font-size:28px;font-weight:800;letter-spacing:-.5px}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:600;margin:4px 0 0}

.zone-overview{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;margin:0 0 24px}
.zone-overview-title{font-size:14px;font-weight:700;margin:0 0 14px}
.zone-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px}
.zone-stat-pill{padding:10px 12px;background:var(--primary-light);border-radius:8px;text-align:center}
.zone-stat-code{font-size:10px;font-weight:700;color:var(--primary-dark);letter-spacing:.5px;opacity:.7}
.zone-stat-name{font-size:12px;font-weight:700;color:var(--primary-dark);margin:2px 0}
.zone-stat-count{font-size:16px;font-weight:800;color:var(--primary-dark)}

.zone-chips{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 20px;padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg)}
.zone-chip{padding:7px 14px;border:1px solid var(--border);border-radius:20px;font-size:12px;font-weight:600;color:var(--text-sec);text-decoration:none;transition:all .15s;display:inline-flex;align-items:center;gap:6px;background:var(--surface);cursor:pointer}
.zone-chip:hover{border-color:var(--primary);color:var(--primary-dark);background:var(--primary-light)}
.zone-chip.active{background:var(--primary);color:#fff;border-color:var(--primary)}
.zone-chip.none{border-color:var(--amber);color:var(--amber-dark)}
.zone-chip.none.active{background:var(--amber);color:#fff;border-color:var(--amber)}
.zone-chip-count{font-size:10px;font-weight:800;padding:2px 7px;border-radius:10px;background:var(--border-light);color:var(--text-sec)}
.zone-chip.active .zone-chip-count{background:rgba(255,255,255,.22);color:#fff}

.toolbar{display:flex;gap:12px;margin:0 0 16px;align-items:center;flex-wrap:wrap}
.search-wrap{position:relative;flex:1;min-width:220px}
.search-input{width:100%;padding:11px 40px 11px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500}
.search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.search-icon{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
.search-icon svg{width:18px;height:18px}
.result-count{padding:11px 16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);font-size:12px;color:var(--text-sec);font-weight:600;white-space:nowrap}

.user-list{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.user-row{display:flex;align-items:center;gap:16px;padding:16px 22px;border-bottom:1px solid var(--border-light);transition:background .15s}
.user-row:last-child{border-bottom:none}
.user-row:hover{background:var(--surface-hover)}
.user-avatar-list{width:42px;height:42px;background:linear-gradient(135deg,#7c3aed,#8b5cf6);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;flex-shrink:0}
.user-info{flex:1;min-width:200px}
.user-name{font-size:15px;font-weight:700;margin:0 0 2px}
.user-meta{font-size:12px;color:var(--text-muted);display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.user-cdsid{font-family:monospace}
.role-koord{font-size:10px;font-weight:700;padding:2px 8px;border-radius:5px;text-transform:uppercase;letter-spacing:.3px;background:var(--purple-light);color:var(--purple-dark)}

.current-zone{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700}
.current-zone.set{background:var(--primary-light);color:var(--primary-dark)}
.current-zone.unset{background:var(--amber-light);color:var(--amber-dark)}

.zone-select{padding:9px 34px 9px 14px;border:2px solid var(--border);border-radius:8px;font-size:13px;font-weight:600;font-family:inherit;background:var(--surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 12px center;appearance:none;cursor:pointer;min-width:170px;color:var(--text);transition:border-color .15s}
.zone-select:hover{border-color:var(--primary)}
.zone-select:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.zone-select.saving{border-color:var(--amber)}
.zone-select.saved{border-color:var(--green);box-shadow:0 0 0 2px rgba(5,150,105,.15)}

.empty{text-align:center;padding:50px 20px;color:var(--text-muted);font-size:14px}

.toast{position:fixed;bottom:24px;right:24px;padding:14px 20px;background:var(--green);color:#fff;border-radius:var(--r);font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.15);z-index:1000;display:none}
.toast.show{display:block}
.toast.error{background:var(--red)}

@media(max-width:900px){.main{padding:20px 16px}.stats{grid-template-columns:repeat(2,1fr)}.user-row{flex-direction:column;align-items:flex-start}}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">
    <div class="page-head">
        <h1>Koordinatoren-Zonen</h1>
        <p>Koordinatoren den Zonen (Versandbüros) zuweisen. Nur Koordinatoren mit Zone können Defekte melden.</p>
    </div>

    <div class="stats">
        <div class="stat"><div class="stat-val" style="color:var(--purple)"><?= $totalKoordinatoren ?></div><div class="stat-label">Koordinatoren gesamt</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--green)"><?= $withZone ?></div><div class="stat-label">Mit Zone</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--amber)"><?= $withoutZone ?></div><div class="stat-label">Ohne Zone</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--primary)"><?= count($koordPerZone) ?></div><div class="stat-label">Aktive Zonen</div></div>
    </div>

    <div class="zone-overview">
        <div class="zone-overview-title">Koordinatoren pro Zone</div>
        <div class="zone-grid">
            <?php foreach ($koordPerZone as $kz): ?>
                <div class="zone-stat-pill">
                    <div class="zone-stat-code"><?= htmlspecialchars($kz['code']) ?></div>
                    <div class="zone-stat-name"><?= htmlspecialchars($kz['name']) ?></div>
                    <div class="zone-stat-count"><?= $kz['count'] ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="zone-chips">
        <a href="?zone=alle" class="zone-chip <?= $filterZone === 'alle' ? 'active' : '' ?>">Alle <span class="zone-chip-count"><?= $totalKoordinatoren ?></span></a>
        <a href="?zone=keine" class="zone-chip none <?= $filterZone === 'keine' ? 'active' : '' ?>">Ohne Zone <span class="zone-chip-count"><?= $withoutZone ?></span></a>
        <?php foreach ($zones as $z):
            $cnt = 0;
            foreach ($koordPerZone as $kz) if ($kz['id'] == $z['id']) $cnt = $kz['count'];
        ?>
            <a href="?zone=<?= $z['id'] ?>" class="zone-chip <?= (string)$filterZone === (string)$z['id'] ? 'active' : '' ?>">
                <?= htmlspecialchars($z['name']) ?> <span class="zone-chip-count"><?= $cnt ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="toolbar">
        <div class="search-wrap">
            <input type="text" class="search-input" id="searchInput" placeholder="Name oder CDSID suchen...">
            <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
        </div>
        <div class="result-count" id="resultCount">Lade...</div>
    </div>

    <div class="user-list" id="userList"><div class="empty">Lade...</div></div>
</main>

<div class="toast" id="toast"></div>

<script>
var allZones = <?= json_encode($zones) ?>;
var currentZoneFilter = '<?= htmlspecialchars($filterZone) ?>';
var searchTimeout;

function loadUsers() {
    var fd = new FormData();
    fd.append('api', 'get_koordinatoren');
    fd.append('zone_filter', currentZoneFilter);
    fd.append('search', document.getElementById('searchInput').value.trim());

    fetch('koordinatoren_zonen.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            var list = document.getElementById('userList');
            var users = res.users || [];
            document.getElementById('resultCount').textContent = users.length + ' Koordinator' + (users.length !== 1 ? 'en' : '');
            if (!users.length) { list.innerHTML = '<div class="empty">Keine Koordinatoren in diesem Filter.</div>'; return; }
            var h = '';
            users.forEach(function(u) {
                var ini = ((u.vorname || ' ').charAt(0) + (u.nachname || ' ').charAt(0)).toUpperCase();
                var zoneDisplay = u.zone_name
                    ? '<span class="current-zone set"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>' + u.zone_name + '</span>'
                    : '<span class="current-zone unset">Keine Zone</span>';
                h += '<div class="user-row" data-user-id="' + u.id + '"><div class="user-avatar-list">' + ini + '</div><div class="user-info"><div class="user-name">' + u.vorname + ' ' + u.nachname + '</div><div class="user-meta"><span class="user-cdsid">' + (u.cdsid || '–') + '</span><span class="role-koord">Koordinator</span>' + zoneDisplay + '</div></div><select class="zone-select" data-user-id="' + u.id + '"><option value="">— Keine Zone —</option>';
                allZones.forEach(function(z) {
                    var sel = (parseInt(u.zone_id) === parseInt(z.id)) ? ' selected' : '';
                    h += '<option value="' + z.id + '"' + sel + '>' + z.name + '</option>';
                });
                h += '</select></div>';
            });
            list.innerHTML = h;
            document.querySelectorAll('.zone-select').forEach(function(sel) {
                sel.addEventListener('change', function() { assignZone(this); });
            });
        });
}

function assignZone(sel) {
    var userId = sel.dataset.userId;
    var zoneId = sel.value;
    sel.classList.add('saving');
    sel.classList.remove('saved');
    var fd = new FormData();
    fd.append('api', 'assign_zone');
    fd.append('user_id', userId);
    fd.append('zone_id', zoneId);
    fetch('koordinatoren_zonen.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            sel.classList.remove('saving');
            if (res.error) { showToast(res.error, true); return; }
            sel.classList.add('saved');
            setTimeout(function() { sel.classList.remove('saved'); }, 1500);
            var row = sel.closest('.user-row');
            var meta = row.querySelector('.user-meta');
            var zoneSpan = meta.querySelector('.current-zone');
            if (res.zone_name) {
                zoneSpan.outerHTML = '<span class="current-zone set"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>' + res.zone_name + '</span>';
                showToast('Zone "' + res.zone_name + '" zugewiesen');
            } else {
                zoneSpan.outerHTML = '<span class="current-zone unset">Keine Zone</span>';
                showToast('Zone entfernt');
            }
        })
        .catch(function() { sel.classList.remove('saving'); showToast('Verbindungsfehler', true); });
}

document.getElementById('searchInput').addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(loadUsers, 300);
});

var toastTimer;
function showToast(text, isError) {
    var t = document.getElementById('toast');
    t.textContent = text;
    t.classList.toggle('error', !!isError);
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function() { t.classList.remove('show'); }, 2200);
}

loadUsers();
</script>
</body>
</html>