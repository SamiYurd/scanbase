<?php
// zonen_zuweisung.php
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

// === Berechtigung: Nur Admin oder Superadmin ===
$userRole = $_SESSION['user_role'] ?? '';
if (!in_array($userRole, ['admin', 'superadmin'], true)) {
    header('Location: index.php');
    exit;
}

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    // Zuordnung umschalten (Toggle)
    if ($_POST['api'] === 'toggle_assignment') {
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $zoneId = (int)($_POST['zone_id'] ?? 0);
        $currentUserId = $_SESSION['user_id'];

        if (!$targetUserId || !$zoneId) {
            echo json_encode(['error' => 'User und Zone erforderlich']);
            exit;
        }

        // Prüfen ob Zuordnung existiert
        $chk = $pdo->prepare("SELECT id FROM user_zones WHERE user_id = ? AND zone_id = ?");
        $chk->execute([$targetUserId, $zoneId]);
        $existing = $chk->fetch();

        if ($existing) {
            // Entfernen
            $pdo->prepare("DELETE FROM user_zones WHERE user_id = ? AND zone_id = ?")
                ->execute([$targetUserId, $zoneId]);
            echo json_encode(['success' => true, 'action' => 'removed']);
        } else {
            // Hinzufügen
            $pdo->prepare("INSERT INTO user_zones (user_id, zone_id, assigned_by) VALUES (?, ?, ?)")
                ->execute([$targetUserId, $zoneId, $currentUserId]);
            echo json_encode(['success' => true, 'action' => 'added']);
        }
        exit;
    }

    // User-Liste mit Zuordnungen neu laden
    if ($_POST['api'] === 'get_users') {
        $search = trim($_POST['search'] ?? '');
        $roleFilter = $_POST['role_filter'] ?? 'alle';

        $where = "1=1";
        $params = [];

        if ($roleFilter !== 'alle') {
            $where .= " AND u.role = ?";
            $params[] = $roleFilter;
        }

        if ($search) {
            $where .= " AND (u.vorname LIKE ? OR u.nachname LIKE ? OR u.cdsid LIKE ?)";
            $like = "%$search%";
            $params = array_merge($params, [$like, $like, $like]);
        }

        $sql = "
            SELECT u.id, u.vorname, u.nachname, u.cdsid, u.role,
                   GROUP_CONCAT(z.id ORDER BY z.sort_order) as zone_ids,
                   GROUP_CONCAT(z.name ORDER BY z.sort_order SEPARATOR ', ') as zone_names
            FROM users u
            LEFT JOIN user_zones uz ON uz.user_id = u.id
            LEFT JOIN zones z ON uz.zone_id = z.id
            WHERE $where
            GROUP BY u.id
            ORDER BY u.nachname, u.vorname
            LIMIT 200
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode(['users' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// === Zonen laden ===
$zones = $pdo->query("SELECT id, code, name FROM zones WHERE active = 1 ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

// === Stats ===
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$usersWithZone = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM user_zones")->fetchColumn();
$usersWithoutZone = $totalUsers - $usersWithZone;
$totalAssignments = (int)$pdo->query("SELECT COUNT(*) FROM user_zones")->fetchColumn();

// Pro Zone: Wie viele User?
$usersPerZone = $pdo->query("
    SELECT z.id, z.code, z.name, COUNT(uz.user_id) as user_count
    FROM zones z
    LEFT JOIN user_zones uz ON uz.zone_id = z.id
    WHERE z.active = 1
    GROUP BY z.id
    ORDER BY z.sort_order
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Zonen-Zuweisung - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--tr:.2s}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

.header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
.logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none}
.logo-icon{width:64px;height:64px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.logo-icon img{width:100%;height:100%;object-fit:contain}
.header-nav{display:flex;gap:4px}
.header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all .2s}
.header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
.header-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
.header-right{display:flex;align-items:center;gap:16px}
.header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600}
.user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}
.logout-btn{display:flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:8px;color:rgba(255,255,255,.4);transition:all .2s;text-decoration:none}
.logout-btn:hover{background:rgba(220,38,38,.15);color:#f87171}

.main{max-width:1240px;margin:0 auto;padding:28px 40px 60px}
.back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px}
.back-link:hover{background:var(--surface);color:var(--text)}
.back-link svg{width:16px;height:16px}

.page-head{margin:0 0 24px}
.page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

/* Info-Banner */
.info-banner{background:var(--primary-light);border:1px solid #bfdbfe;border-radius:var(--r);padding:14px 18px;margin:0 0 20px;display:flex;align-items:flex-start;gap:12px}
.info-banner svg{width:18px;height:18px;stroke:var(--primary-dark);flex-shrink:0;margin-top:2px}
.info-banner-text{font-size:13px;color:var(--primary-dark);line-height:1.5}

/* Stats */
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 24px}
.stat{padding:18px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);text-align:center}
.stat-val{font-size:28px;font-weight:800;letter-spacing:-.5px}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:600;margin:4px 0 0}

/* Zonen-Übersicht */
.zone-overview{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;margin:0 0 24px}
.zone-overview-title{font-size:14px;font-weight:700;margin:0 0 14px;color:var(--text)}
.zone-overview-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px}
.zone-stat-pill{padding:10px 12px;background:var(--primary-light);border-radius:8px;text-align:center}
.zone-stat-code{font-size:10px;font-weight:700;color:var(--primary-dark);letter-spacing:.5px;opacity:.7}
.zone-stat-name{font-size:12px;font-weight:700;color:var(--primary-dark);margin:2px 0}
.zone-stat-count{font-size:16px;font-weight:800;color:var(--primary-dark)}

/* Toolbar */
.toolbar{display:flex;gap:12px;margin:0 0 16px;flex-wrap:wrap;align-items:center}
.search-wrap{position:relative;flex:1;min-width:220px}
.search-input{width:100%;padding:11px 40px 11px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500}
.search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
.search-icon{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
.search-icon svg{width:18px;height:18px}
.role-pills{display:flex;gap:6px}
.role-pill{padding:8px 14px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s}
.role-pill.active{background:var(--primary);color:#fff;border-color:var(--primary)}
.result-count{padding:11px 16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);font-size:12px;color:var(--text-sec);font-weight:600;white-space:nowrap}

/* User-Liste */
.user-list{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
.user-row{display:flex;align-items:center;gap:16px;padding:16px 22px;border-bottom:1px solid var(--border-light);transition:background .15s}
.user-row:last-child{border-bottom:none}
.user-row:hover{background:var(--surface-hover)}
.user-avatar-list{width:42px;height:42px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#fff;flex-shrink:0}
.user-info{flex:1;min-width:200px}
.user-name{font-size:15px;font-weight:700;margin:0 0 2px}
.user-meta{font-size:12px;color:var(--text-muted);display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.user-cdsid{font-family:monospace}
.role-badge{font-size:10px;font-weight:700;padding:2px 8px;border-radius:5px;text-transform:uppercase;letter-spacing:.3px}
.role-user{background:var(--primary-light);color:var(--primary-dark)}
.role-admin{background:var(--amber-light);color:var(--amber-dark)}
.role-superadmin{background:var(--red-light);color:var(--red-dark)}

.zone-toggles{display:flex;gap:6px;flex-wrap:wrap;min-width:400px;justify-content:flex-end}
.zone-toggle{padding:6px 11px;font-size:11px;font-weight:700;font-family:inherit;border:1.5px solid var(--border);border-radius:8px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .15s;display:flex;align-items:center;gap:4px}
.zone-toggle:hover{border-color:var(--primary);color:var(--primary-dark)}
.zone-toggle.active{background:var(--primary);color:#fff;border-color:var(--primary);box-shadow:0 2px 6px rgba(37,99,235,.25)}
.zone-toggle.saving{opacity:.6;cursor:wait}
.zone-toggle-code{font-size:9px;opacity:.6;font-weight:700}
.zone-toggle.active .zone-toggle-code{opacity:.8}

.empty{text-align:center;padding:50px 20px;color:var(--text-muted);font-size:14px}

.toast{position:fixed;bottom:24px;right:24px;padding:14px 20px;background:var(--green);color:#fff;border-radius:var(--r);font-size:13px;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,.15);z-index:1000;display:none;animation:slideIn .3s ease}
.toast.show{display:block}
.toast.error{background:var(--red)}
@keyframes slideIn{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}

@media(max-width:900px){
    .main{padding:20px 16px}.header{padding:0 20px}.header-nav{display:none}
    .stats{grid-template-columns:repeat(2,1fr)}
    .user-row{flex-direction:column;align-items:flex-start}
    .zone-toggles{min-width:0;width:100%;justify-content:flex-start}
}
</style>
</head>
<body>

<header class="header">
    <a href="index.php" class="logo"><div class="logo-icon"><img src="Ford-Motor-Company-Logo.png" alt="Logo"></div>ScanBase</a>
    <nav class="header-nav">
        <a href="index.php">Dashboard</a>
        <a href="zonen_zuweisung.php" class="active">Zonen-Zuweisung</a>
        <a href="scanner_zonen.php">Scanner-Zonen</a>
        <a href="defekt_uebersicht.php">Defekte</a>
    </nav>
    <div class="header-right">
        <div class="header-user"><div class="user-avatar"><?= strtoupper(substr($_SESSION['user_vorname'] ?? 'U', 0, 1) . substr($_SESSION['user_nachname'] ?? '', 0, 1)) ?></div><?= htmlspecialchars(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? '')) ?></div>
        <a href="logout.php" class="logout-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg></a>
    </div>
</header>

<main class="main">
    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-head">
        <h1>Zonen-Zuweisung</h1>
        <p>Ordne Koordinatoren ihre Zonen zu. Nur zugeordnete User können Defekte aus der jeweiligen Zone melden.</p>
    </div>

    <div class="info-banner">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <div class="info-banner-text">
            <strong>Hinweis:</strong> Admins und Superadmins dürfen Defekte aus allen Zonen melden (Notfall/Test). Normale User können nur aus ihren zugewiesenen Zonen melden. User ohne Zuordnung sind vom Melden ausgeschlossen.
        </div>
    </div>

    <!-- Stats -->
    <div class="stats">
        <div class="stat"><div class="stat-val" style="color:var(--primary)"><?= $totalUsers ?></div><div class="stat-label">User gesamt</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--green)"><?= $usersWithZone ?></div><div class="stat-label">Mit Zone zugeordnet</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--amber)"><?= $usersWithoutZone ?></div><div class="stat-label">Ohne Zuordnung</div></div>
        <div class="stat"><div class="stat-val" style="color:var(--purple)"><?= $totalAssignments ?></div><div class="stat-label">Zuordnungen gesamt</div></div>
    </div>

    <!-- Zonen-Übersicht -->
    <div class="zone-overview">
        <div class="zone-overview-title">Koordinatoren pro Zone</div>
        <div class="zone-overview-grid">
            <?php foreach ($usersPerZone as $upz): ?>
                <div class="zone-stat-pill">
                    <div class="zone-stat-code"><?= htmlspecialchars($upz['code']) ?></div>
                    <div class="zone-stat-name"><?= htmlspecialchars($upz['name']) ?></div>
                    <div class="zone-stat-count"><?= $upz['user_count'] ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="search-wrap">
            <input type="text" class="search-input" id="searchInput" placeholder="Name oder CDSID suchen...">
            <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
        </div>
        <div class="role-pills">
            <button class="role-pill active" data-role="alle">Alle</button>
            <button class="role-pill" data-role="user">User</button>
            <button class="role-pill" data-role="admin">Admin</button>
            <?php if ($userRole === 'superadmin'): ?>
            <button class="role-pill" data-role="superadmin">Superadmin</button>
            <?php endif; ?>
        </div>
        <div class="result-count" id="resultCount">Lade...</div>
    </div>

    <!-- User-Liste -->
    <div class="user-list" id="userList">
        <div class="empty">Lade User...</div>
    </div>
</main>

<div class="toast" id="toast"></div>

<script>
var allZones = <?= json_encode($zones) ?>;
var currentRole = 'alle';
var searchTimeout;

function loadUsers() {
    var fd = new FormData();
    fd.append('api', 'get_users');
    fd.append('role_filter', currentRole);
    fd.append('search', document.getElementById('searchInput').value.trim());

    fetch('zonen_zuweisung.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            var list = document.getElementById('userList');
            var users = res.users || [];
            document.getElementById('resultCount').textContent = users.length + ' User';

            if (!users.length) {
                list.innerHTML = '<div class="empty">Keine User gefunden.</div>';
                return;
            }

            var h = '';
            users.forEach(function(u) {
                var ini = ((u.vorname || ' ').charAt(0) + (u.nachname || ' ').charAt(0)).toUpperCase();
                var assignedIds = u.zone_ids ? u.zone_ids.split(',').map(Number) : [];
                var roleCls = 'role-' + u.role;
                var roleLbl = u.role.charAt(0).toUpperCase() + u.role.slice(1);

                h += '<div class="user-row" data-user-id="' + u.id + '">';
                h += '<div class="user-avatar-list">' + ini + '</div>';
                h += '<div class="user-info">';
                h += '<div class="user-name">' + u.vorname + ' ' + u.nachname + '</div>';
                h += '<div class="user-meta"><span class="user-cdsid">' + (u.cdsid || '–') + '</span><span class="role-badge ' + roleCls + '">' + roleLbl + '</span>';
                if (assignedIds.length) {
                    h += '<span style="color:var(--green-dark);font-weight:600">' + assignedIds.length + ' Zone' + (assignedIds.length !== 1 ? 'n' : '') + '</span>';
                } else {
                    h += '<span style="color:var(--amber-dark);font-weight:600">keine Zone</span>';
                }
                h += '</div></div>';

                h += '<div class="zone-toggles">';
                allZones.forEach(function(z) {
                    var isActive = assignedIds.indexOf(parseInt(z.id)) !== -1;
                    h += '<button class="zone-toggle ' + (isActive ? 'active' : '') + '" data-user-id="' + u.id + '" data-zone-id="' + z.id + '">';
                    h += '<span class="zone-toggle-code">' + z.code + '</span>';
                    h += z.name.replace('Zone ', '');
                    h += '</button>';
                });
                h += '</div>';
                h += '</div>';
            });
            list.innerHTML = h;

            // Event-Listener für Zone-Toggles
            document.querySelectorAll('.zone-toggle').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    toggleZone(this);
                });
            });
        });
}

function toggleZone(btn) {
    if (btn.classList.contains('saving')) return;
    btn.classList.add('saving');

    var fd = new FormData();
    fd.append('api', 'toggle_assignment');
    fd.append('user_id', btn.dataset.userId);
    fd.append('zone_id', btn.dataset.zoneId);

    fetch('zonen_zuweisung.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            btn.classList.remove('saving');
            if (res.error) {
                showToast(res.error, true);
                return;
            }

            if (res.action === 'added') {
                btn.classList.add('active');
                showToast('Zone zugeordnet');
            } else {
                btn.classList.remove('active');
                showToast('Zone entfernt');
            }

            // User-Meta aktualisieren (Zonen-Counter in der Zeile)
            var row = btn.closest('.user-row');
            var activeCount = row.querySelectorAll('.zone-toggle.active').length;
            var meta = row.querySelector('.user-meta');
            var countSpan = meta.querySelectorAll('span')[2];
            if (activeCount > 0) {
                countSpan.textContent = activeCount + ' Zone' + (activeCount !== 1 ? 'n' : '');
                countSpan.style.color = 'var(--green-dark)';
            } else {
                countSpan.textContent = 'keine Zone';
                countSpan.style.color = 'var(--amber-dark)';
            }
        })
        .catch(function() {
            btn.classList.remove('saving');
            showToast('Verbindungsfehler', true);
        });
}

// Role Filter
document.querySelectorAll('.role-pill').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.role-pill').forEach(function(b) { b.classList.remove('active'); });
        this.classList.add('active');
        currentRole = this.dataset.role;
        loadUsers();
    });
});

// Search
document.getElementById('searchInput').addEventListener('input', function() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(loadUsers, 300);
});

// Toast
var toastTimer;
function showToast(text, isError) {
    var t = document.getElementById('toast');
    t.textContent = text;
    t.classList.toggle('error', !!isError);
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function() { t.classList.remove('show'); }, 2000);
}

// Initial load
loadUsers();
</script>
</body>
</html>