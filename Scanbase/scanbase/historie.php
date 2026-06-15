<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'historie';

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

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');
    $action = $_POST['api'];

    if ($action === 'list') {
        $where = [];
        $params = [];

        $filter = $_POST['action_filter'] ?? '';
        if ($filter && $filter !== 'alle') {
            $where[] = "a.action = ?";
            $params[] = $filter;
        }

        $type = $_POST['device_type'] ?? '';
        if ($type && $type !== 'alle') {
            $where[] = "d.device_type = ?";
            $params[] = $type;
        }

        $search = trim($_POST['search'] ?? '');
        if ($search) {
            $where[] = "(d.barcode LIKE ? OR a.details LIKE ? OR d.model LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $dateFrom = $_POST['date_from'] ?? '';
        if ($dateFrom) {
            $where[] = "DATE(a.created_at) >= ?";
            $params[] = $dateFrom;
        }

        $dateTo = $_POST['date_to'] ?? '';
        if ($dateTo) {
            $where[] = "DATE(a.created_at) <= ?";
            $params[] = $dateTo;
        }

        $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $page = max(1, (int)($_POST['page'] ?? 1));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $countSQL = "SELECT COUNT(*) FROM activities a JOIN devices d ON a.device_id = d.id $whereSQL";
        $stmt = $pdo->prepare($countSQL);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $sql = "SELECT a.id, a.action, a.details, a.created_at, d.barcode, d.device_type, d.model, d.status
                FROM activities a
                JOIN devices d ON a.device_id = d.id
                $whereSQL
                ORDER BY a.created_at DESC
                LIMIT $perPage OFFSET $offset";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => ceil($total / $perPage),
            'perPage' => $perPage
        ]);
        exit;
    }

    if ($action === 'export') {
        $sql = "SELECT a.created_at, d.barcode, d.device_type, d.model, d.manufacturer, a.action, a.details, d.status
                FROM activities a
                JOIN devices d ON a.device_id = d.id
                ORDER BY a.created_at DESC";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['rows' => $rows]);
        exit;
    }

    if ($action === 'stats') {
        $totalAct = $pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();
        $todayAct = $pdo->query("SELECT COUNT(*) FROM activities WHERE DATE(created_at) = CURDATE()")->fetchColumn();
        $weekAct = $pdo->query("SELECT COUNT(*) FROM activities WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();

        $byAction = $pdo->query("SELECT action, COUNT(*) as cnt FROM activities GROUP BY action ORDER BY cnt DESC")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'total' => $totalAct,
            'today' => $todayAct,
            'week' => $weekAct,
            'byAction' => $byAction
        ]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Stats für Header
$totalActivities = $pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();
$todayActivities = $pdo->query("SELECT COUNT(*) FROM activities WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$weekActivities = $pdo->query("SELECT COUNT(*) FROM activities WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$actionStats = $pdo->query("SELECT action, COUNT(*) as cnt FROM activities GROUP BY action ORDER BY cnt DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historie - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;
            --border:#e3e8ef;--border-light:#f0f2f5;
            --text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;
            --primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;
            --green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;
            --amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;
            --red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;
            --purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;
            --slate:#64748b;--slate-light:#f1f5f9;
            --r:12px;--r-lg:16px;
            --sh-md:0 4px 6px -1px rgba(0,0,0,.07),0 2px 4px -2px rgba(0,0,0,.05);
            --tr:.2s cubic-bezier(.4,0,.2,1)
        }
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

        .header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100;border-bottom:1px solid rgba(255,255,255,.06)}
        .logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none;letter-spacing:-.3px}
        .logo-icon{width:64px;height:64px;border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden}
        .logo-icon img{width:100%;height:100%;object-fit:contain}
        .header-nav{display:flex;align-items:center;gap:4px}
        .header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all var(--tr)}
        .header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
        .header-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
        .header-right{display:flex;align-items:center;gap:16px}
        .header-time{color:rgba(255,255,255,.4);font-size:13px;font-weight:500}
        .header-divider{width:1px;height:24px;background:rgba(255,255,255,.1)}
        .header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600;padding:6px 12px 6px 6px;border-radius:10px}
        .user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}

        .main{max-width:1240px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-top{display:flex;align-items:center;justify-content:space-between;margin:0 0 24px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
        .page-head p{font-size:14px;color:var(--text-sec)}

        /* Stats Row */
        .stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:0 0 24px}
        .mini-stat{background:var(--surface);border:1px solid var(--border);border-radius:var(--r);padding:18px 20px;position:relative;overflow:hidden}
        .mini-stat::before{content:'';position:absolute;top:0;left:0;width:100%;height:3px}
        .mini-stat:nth-child(1)::before{background:linear-gradient(90deg,#3b82f6,#60a5fa)}
        .mini-stat:nth-child(2)::before{background:linear-gradient(90deg,#059669,#34d399)}
        .mini-stat:nth-child(3)::before{background:linear-gradient(90deg,#7c3aed,#a78bfa)}
        .mini-stat:nth-child(4)::before{background:linear-gradient(90deg,#d97706,#fbbf24)}
        .mini-stat-label{font-size:12px;color:var(--text-muted);font-weight:600;margin:0 0 6px}
        .mini-stat-value{font-size:24px;font-weight:800;letter-spacing:-.5px}
        .mini-stat-sub{font-size:11px;color:var(--text-muted);margin:4px 0 0}

        /* Toolbar */
        .toolbar{display:flex;align-items:center;gap:12px;margin:0 0 16px;flex-wrap:wrap}
        .search-wrap{position:relative;flex:1;min-width:200px}
        .search-input{width:100%;padding:10px 14px 10px 38px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .search-input::placeholder{color:var(--text-muted)}
        .search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .search-icon svg{width:16px;height:16px}
        .filter-select{padding:10px 32px 10px 14px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:600;background:var(--surface);cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;transition:border-color var(--tr)}
        .filter-select:focus{outline:none;border-color:var(--primary)}
        .date-input{padding:10px 14px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:500;background:var(--surface);transition:border-color var(--tr);width:150px}
        .date-input:focus{outline:none;border-color:var(--primary)}
        .date-sep{font-size:12px;color:var(--text-muted);font-weight:500}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn-ghost{background:transparent;color:var(--text-sec);border:none;padding:10px 12px}
        .btn-ghost:hover{color:var(--text);background:var(--surface-hover)}
        .btn svg{width:15px;height:15px}

        /* Table */
        .table-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
        .table-header{padding:16px 24px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border)}
        .table-header h3{font-size:15px;font-weight:700;margin:0}
        .table-count{font-size:12px;color:var(--text-muted);font-weight:500}
        table{width:100%;border-collapse:collapse}
        thead th{text-align:left;padding:10px 20px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px;white-space:nowrap}
        tbody td{padding:14px 20px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec);vertical-align:middle}
        tbody tr{transition:background var(--tr)}
        tbody tr:hover td{background:var(--surface-hover)}
        tbody tr:last-child td{border-bottom:none}
        .device-code{font-weight:700;color:var(--text);font-size:13px;white-space:nowrap}
        .type-badge{font-size:11px;font-weight:700;padding:4px 10px;border-radius:6px;display:inline-block;white-space:nowrap}
        .type-scanner{background:var(--primary-light);color:var(--primary-dark)}
        .type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}
        .type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}

        /* Action Badges */
        .action-badge{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
        .action-badge svg{width:12px;height:12px}
        .action-tausch{background:var(--red-light);color:var(--red-dark)}
        .action-angelegt{background:var(--green-light);color:var(--green-dark)}
        .action-repariert{background:#ecfdf5;color:#065f46}
        .action-ausgabe{background:var(--primary-light);color:var(--primary-dark)}
        .action-ausgemustert{background:var(--slate-light);color:#475569}
        .action-default{background:var(--border-light);color:var(--text-sec)}

        .details-text{font-size:12px;color:var(--text-muted);max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .date-text{font-variant-numeric:tabular-nums;white-space:nowrap;font-size:12px}

        /* Status */
        .status-dot{width:8px;height:8px;border-radius:50%;display:inline-block;margin-right:6px}

        /* Pagination */
        .pagination{display:flex;align-items:center;justify-content:space-between;padding:14px 24px;border-top:1px solid var(--border)}
        .pagination-info{font-size:12px;color:var(--text-muted);font-weight:500}
        .pagination-btns{display:flex;gap:4px}
        .page-btn{width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);border-radius:8px;font-size:13px;font-weight:600;background:var(--surface);color:var(--text-sec);cursor:pointer;transition:all var(--tr)}
        .page-btn:hover{border-color:var(--primary);color:var(--primary)}
        .page-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
        .page-btn:disabled{opacity:.4;cursor:not-allowed}
        .page-btn svg{width:14px;height:14px}

        /* Empty / Loading */
        .empty{text-align:center;padding:56px 20px;color:var(--text-muted)}
        .empty svg{width:48px;height:48px;margin:0 0 14px;stroke:var(--border)}
        .empty p{font-size:14px}
        .loading-overlay{display:none;align-items:center;justify-content:center;padding:60px;color:var(--text-muted);font-size:14px;gap:10px}
        .loading-overlay.show{display:flex}
        .loader{width:20px;height:20px;border:2px solid var(--border);border-top-color:var(--primary);border-radius:50%;animation:spin .6s linear infinite}
        @keyframes spin{to{transform:rotate(360deg)}}

        /* Action Stats */
        .action-stats{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 24px}
        .action-stat{display:flex;align-items:center;gap:8px;padding:8px 14px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);cursor:pointer;transition:all var(--tr);font-size:12px;font-weight:600}
        .action-stat:hover{border-color:var(--primary)}
        .action-stat.active{border-color:var(--primary);background:var(--primary-light)}
        .action-stat-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
        .action-stat-count{font-weight:800;color:var(--text);margin-left:2px}

        @media(max-width:900px){.main{padding:24px 20px 40px}.header{padding:0 20px}.stats-row{grid-template-columns:repeat(2,1fr)}.toolbar{flex-direction:column;align-items:stretch}.search-wrap{min-width:auto}.date-input{width:100%}}
        @media(max-width:600px){.header-nav{display:none}.page-top{flex-direction:column;align-items:flex-start;gap:16px}.stats-row{grid-template-columns:1fr 1fr}table th:nth-child(5),table td:nth-child(5),table th:nth-child(6),table td:nth-child(6){display:none}.action-stats{flex-direction:column}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-top">
        <div class="page-head">
            <h1>Historie</h1>
            <p>Kompletter Verlauf aller Geräte-Aktivitäten</p>
        </div>
        <button class="btn btn-secondary" id="btnExport"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV</button>
    </div>

    <!-- Stats -->
    <div class="stats-row">
        <div class="mini-stat">
            <div class="mini-stat-label">Gesamt Einträge</div>
            <div class="mini-stat-value"><?= $totalActivities ?></div>
            <div class="mini-stat-sub">Alle Aktivitäten</div>
        </div>
        <div class="mini-stat">
            <div class="mini-stat-label">Heute</div>
            <div class="mini-stat-value"><?= $todayActivities ?></div>
            <div class="mini-stat-sub"><?= date('d.m.Y') ?></div>
        </div>
        <div class="mini-stat">
            <div class="mini-stat-label">Letzte 7 Tage</div>
            <div class="mini-stat-value"><?= $weekActivities ?></div>
            <div class="mini-stat-sub">Diese Woche</div>
        </div>
        <div class="mini-stat">
            <div class="mini-stat-label">Aktionstypen</div>
            <div class="mini-stat-value"><?= count($actionStats) ?></div>
            <div class="mini-stat-sub">Verschiedene Typen</div>
        </div>
    </div>

    <!-- Action Filter Pills -->
    <div class="action-stats" id="actionFilter">
        <div class="action-stat active" data-action="alle">
            <div class="action-stat-dot" style="background:var(--primary)"></div>
            Alle<span class="action-stat-count"><?= $totalActivities ?></span>
        </div>
        <?php
        $actionColors = [
            'Tausch' => 'var(--red)',
            'Angelegt' => 'var(--green)',
            'Repariert' => '#059669',
            'Ausgabe' => 'var(--primary)',
            'Ausgemustert' => 'var(--slate)'
        ];
        foreach ($actionStats as $as):
            $col = $actionColors[$as['action']] ?? 'var(--text-muted)';
        ?>
        <div class="action-stat" data-action="<?= htmlspecialchars($as['action']) ?>">
            <div class="action-stat-dot" style="background:<?= $col ?>"></div>
            <?= htmlspecialchars($as['action']) ?><span class="action-stat-count"><?= $as['cnt'] ?></span>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="search-wrap">
            <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
            <input type="text" class="search-input" id="searchInput" placeholder="Barcode, Details oder Modell suchen...">
        </div>
        <select class="filter-select" id="typeFilter">
            <option value="alle">Alle Typen</option>
            <option value="scanner">Scanner</option>
            <option value="kopfhoerer">Kopfhörer</option>
            <option value="ladegeraet">Ladegerät</option>
        </select>
        <input type="date" class="date-input" id="dateFrom" title="Von Datum">
        <span class="date-sep">bis</span>
        <input type="date" class="date-input" id="dateTo" title="Bis Datum">
        <button class="btn btn-ghost" id="btnClearFilters" title="Filter zurücksetzen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
    </div>

    <!-- Table -->
    <div class="table-wrap">
        <div class="table-header">
            <h3>Aktivitäten</h3>
            <span class="table-count" id="tableCount"></span>
        </div>
        <div class="loading-overlay" id="loading"><div class="loader"></div>Laden...</div>
        <div id="tableBody"></div>
        <div class="pagination" id="pagination" style="display:none">
            <span class="pagination-info" id="paginationInfo"></span>
            <div class="pagination-btns" id="paginationBtns"></div>
        </div>
    </div>

</main>

<script>
(function(){
    var currentAction='alle',currentType='alle',currentSearch='',currentDateFrom='',currentDateTo='',currentPage=1;

    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('historie.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){console.error(e)});
    }

    function fmtDate(d){if(!d)return '–';var p=d.split(/[-T ]/);if(p.length<3)return d;return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]}
    function fmtDateTime(d){if(!d)return '–';var p=d.split(/[-T :]/);if(p.length<5)return fmtDate(d);return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]+' '+p[3]+':'+p[4]}

    var actionBadge={
        'Tausch':'action-tausch',
        'Angelegt':'action-angelegt',
        'Repariert':'action-repariert',
        'Ausgabe':'action-ausgabe',
        'Ausgemustert':'action-ausgemustert'
    };
    var actionIcons={
        'Tausch':'<path d="M7 3L3 7L7 11M11 13L15 17L11 21"/><path d="M3 7H10M15 17H8"/>',
        'Angelegt':'<path d="M6 6v12M6 6l6 6-6 6"/>',
        'Repariert':'<path d="M3 9L8 14L13 3"/>',
        'Ausgabe':'<path d="M5 12h14M12 5l7 7-7 7"/>',
        'Ausgemustert':'<path d="M4 4L14 14M14 4L4 14"/>'
    };

    function loadData(){
        $('loading').classList.add('show');
        $('tableBody').innerHTML='';
        post({
            api:'list',
            action_filter:currentAction,
            device_type:currentType,
            search:currentSearch,
            date_from:currentDateFrom,
            date_to:currentDateTo,
            page:currentPage
        },function(res){
            $('loading').classList.remove('show');
            $('tableCount').textContent=res.total+' Eintr'+String.fromCharCode(228)+'ge';

            if(!res.rows.length){
                $('tableBody').innerHTML='<div class="empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg><p>Keine Aktivit'+String.fromCharCode(228)+'ten gefunden.</p></div>';
                $('pagination').style.display='none';
                return;
            }

            var html='<table><thead><tr><th>Datum</th><th>Gerät</th><th>Typ</th><th>Aktion</th><th>Details</th><th>Status</th></tr></thead><tbody>';
            res.rows.forEach(function(r){
                var typeLabel=r.device_type==='scanner'?'Scanner':(r.device_type==='kopfhoerer'?'Kopfh'+String.fromCharCode(246)+'rer':'Ladeger'+String.fromCharCode(228)+'t');
                var typeCls=r.device_type==='scanner'?'type-scanner':(r.device_type==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                var badgeCls=actionBadge[r.action]||'action-default';
                var icon=actionIcons[r.action]||'';
                var iconSvg=icon?'<svg viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.5" style="width:12px;height:12px">'+icon+'</svg>':'';

                var statusMap={lager:'Lager',einsatz:'Im Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
                var statusColors={lager:'var(--green)',einsatz:'var(--primary)',reparatur:'var(--amber)',defekt:'var(--red)',ausgemustert:'var(--slate)'};

                html+='<tr>';
                html+='<td><span class="date-text">'+fmtDateTime(r.created_at)+'</span></td>';
                html+='<td><span class="device-code">'+r.barcode+'</span></td>';
                html+='<td><span class="type-badge '+typeCls+'">'+typeLabel+'</span></td>';
                html+='<td><span class="action-badge '+badgeCls+'">'+iconSvg+r.action+'</span></td>';
                html+='<td><span class="details-text">'+(r.details||'–')+'</span></td>';
                html+='<td><span class="status-dot" style="background:'+(statusColors[r.status]||'var(--slate)')+'"></span>'+(statusMap[r.status]||r.status)+'</td>';
                html+='</tr>';
            });
            html+='</tbody></table>';
            $('tableBody').innerHTML=html;

            // Pagination
            if(res.pages>1){
                $('pagination').style.display='flex';
                var start=(res.page-1)*res.perPage+1;
                var end=Math.min(res.page*res.perPage,res.total);
                $('paginationInfo').textContent=start+'–'+end+' von '+res.total;
                var btns='<button class="page-btn" data-page="'+(res.page-1)+'" '+(res.page<=1?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg></button>';
                var sp=Math.max(1,res.page-2),ep=Math.min(res.pages,res.page+2);
                for(var i=sp;i<=ep;i++) btns+='<button class="page-btn'+(i===res.page?' active':'')+'" data-page="'+i+'">'+i+'</button>';
                btns+='<button class="page-btn" data-page="'+(res.page+1)+'" '+(res.page>=res.pages?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg></button>';
                $('paginationBtns').innerHTML=btns;
                document.querySelectorAll('.page-btn[data-page]').forEach(function(b){
                    b.addEventListener('click',function(){if(!this.disabled){currentPage=parseInt(this.dataset.page);loadData();document.querySelector('.table-wrap').scrollIntoView({behavior:'smooth',block:'start'})}});
                });
            } else {
                $('pagination').style.display='none';
            }
        });
    }

    // Action Filter
    document.querySelectorAll('.action-stat').forEach(function(el){
        el.addEventListener('click',function(){
            document.querySelectorAll('.action-stat').forEach(function(e){e.classList.remove('active')});
            this.classList.add('active');
            currentAction=this.dataset.action;
            currentPage=1;
            loadData();
        });
    });

    // Type Filter
    $('typeFilter').addEventListener('change',function(){currentType=this.value;currentPage=1;loadData()});

    // Search
    var searchTimeout;
    $('searchInput').addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var val=this.value.trim();
        searchTimeout=setTimeout(function(){currentSearch=val;currentPage=1;loadData()},300);
    });

    // Date Filter
    $('dateFrom').addEventListener('change',function(){currentDateFrom=this.value;currentPage=1;loadData()});
    $('dateTo').addEventListener('change',function(){currentDateTo=this.value;currentPage=1;loadData()});

    // Clear Filters
    $('btnClearFilters').addEventListener('click',function(){
        currentAction='alle';currentType='alle';currentSearch='';currentDateFrom='';currentDateTo='';currentPage=1;
        $('searchInput').value='';$('typeFilter').value='alle';$('dateFrom').value='';$('dateTo').value='';
        document.querySelectorAll('.action-stat').forEach(function(e){e.classList.remove('active')});
        document.querySelector('.action-stat[data-action="alle"]').classList.add('active');
        loadData();
    });

    // CSV Export
    $('btnExport').addEventListener('click',function(){
        post({api:'export'},function(res){
            if(!res.rows||!res.rows.length){alert('Keine Daten');return}
            var headers=['Datum','Barcode','Typ','Modell','Hersteller','Aktion','Details','Status'];
            var csv=headers.join(';')+'\n';
            res.rows.forEach(function(r){
                csv+=[r.created_at,r.barcode,r.device_type,r.model||'',r.manufacturer||'',r.action,'"'+(r.details||'').replace(/"/g,'""')+'"',r.status].join(';')+'\n';
            });
            var blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8;'});
            var url=URL.createObjectURL(blob);
            var a=document.createElement('a');
            a.href=url;a.download='scanbase_historie_'+new Date().toISOString().slice(0,10)+'.csv';
            document.body.appendChild(a);a.click();document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });
    });

    loadData();
})();
</script>

</body>
</html>