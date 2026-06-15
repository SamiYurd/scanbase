<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'lagerbestand';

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

        $status = $_POST['status'] ?? '';
        if ($status && $status !== 'alle') {
            $where[] = "d.status = ?";
            $params[] = $status;
        }

        $type = $_POST['device_type'] ?? '';
        if ($type && $type !== 'alle') {
            $where[] = "d.device_type = ?";
            $params[] = $type;
        }

        $search = trim($_POST['search'] ?? '');
        if ($search) {
            $where[] = "(d.barcode LIKE ? OR d.model LIKE ? OR d.manufacturer LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sort = $_POST['sort'] ?? 'updated_at';
        $dir = ($_POST['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
        $allowed = ['barcode','device_type','model','manufacturer','status','created_at','updated_at'];
        if (!in_array($sort, $allowed)) $sort = 'updated_at';

        $page = max(1, (int)($_POST['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $countSQL = "SELECT COUNT(*) FROM devices d $whereSQL";
        $stmt = $pdo->prepare($countSQL);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $sql = "SELECT d.* FROM devices d $whereSQL ORDER BY d.$sort $dir LIMIT $perPage OFFSET $offset";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'devices' => $devices,
            'total' => $total,
            'page' => $page,
            'pages' => ceil($total / $perPage),
            'perPage' => $perPage
        ]);
        exit;
    }

    if ($action === 'export') {
        $stmt = $pdo->query("SELECT barcode, device_type, model, manufacturer, status, defect_category, notes, created_at, updated_at FROM devices ORDER BY barcode ASC");
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['devices' => $devices]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $pdo->beginTransaction();
        try {
            // Zuerst Aktivitäten löschen (FK constraint)
            $pdo->prepare("DELETE FROM activities WHERE device_id = ?")->execute([$id]);
            // Swaps löschen
            $pdo->prepare("DELETE FROM swaps WHERE defect_device_id = ? OR replacement_device_id = ?")->execute([$id, $id]);
            // Gerät löschen
            $pdo->prepare("DELETE FROM devices WHERE id = ?")->execute([$id]);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Stats
$total = $pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$lager = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'lager'")->fetchColumn();
$einsatz = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz'")->fetchColumn();
$reparatur = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$defekt = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();
$ausgemustert = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'ausgemustert'")->fetchColumn();
$scannerCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$kopfhoererCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lagerbestand - ScanBase</title>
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
        .stats-row{display:flex;gap:10px;margin:0 0 24px;flex-wrap:wrap}
        .mini-stat{display:flex;align-items:center;gap:10px;padding:12px 16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);cursor:pointer;transition:all var(--tr);flex:1;min-width:120px}
        .mini-stat:hover{border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.06)}
        .mini-stat.active{border-color:var(--primary);background:var(--primary-light);box-shadow:0 0 0 3px rgba(37,99,235,.06)}
        .mini-stat-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
        .mini-stat-info{flex:1}
        .mini-stat-label{font-size:11px;color:var(--text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.3px}
        .mini-stat-val{font-size:18px;font-weight:800;letter-spacing:-.3px;margin:1px 0 0}

        /* Toolbar */
        .toolbar{display:flex;align-items:center;gap:12px;margin:0 0 16px;flex-wrap:wrap}
        .search-wrap{position:relative;flex:1;min-width:220px}
        .search-input{width:100%;padding:10px 14px 10px 38px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .search-input::placeholder{color:var(--text-muted)}
        .search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .search-icon svg{width:16px;height:16px}
        .filter-select{padding:10px 32px 10px 14px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:600;background:var(--surface);cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;transition:border-color var(--tr)}
        .filter-select:focus{outline:none;border-color:var(--primary)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .btn svg{width:15px;height:15px}

        /* Table */
        .table-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
        .table-header{padding:16px 24px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border)}
        .table-header h3{font-size:15px;font-weight:700;margin:0}
        .table-count{font-size:12px;color:var(--text-muted);font-weight:500}
        table{width:100%;border-collapse:collapse}
        thead th{text-align:left;padding:10px 20px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px;cursor:pointer;user-select:none;transition:color var(--tr);white-space:nowrap}
        thead th:hover{color:var(--text)}
        thead th.sorted{color:var(--primary)}
        thead th .sort-arrow{display:inline-block;margin-left:4px;font-size:10px}
        tbody td{padding:14px 20px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec);vertical-align:middle}
        tbody tr{transition:background var(--tr)}
        tbody tr:hover td{background:var(--surface-hover)}
        tbody tr:last-child td{border-bottom:none}
        .device-code{font-weight:700;color:var(--text);font-size:13px;white-space:nowrap}
        .type-badge{font-size:11px;font-weight:700;padding:4px 10px;border-radius:6px;display:inline-block;white-space:nowrap}
        .type-scanner{background:var(--primary-light);color:var(--primary-dark)}
        .type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}
        .type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}
        .status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block;white-space:nowrap}
        .status-lager{background:var(--green-light);color:var(--green-dark)}
        .status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
        .status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
        .status-defekt{background:var(--red-light);color:var(--red-dark)}
        .status-ausgemustert{background:var(--slate-light);color:#475569}
        .model-text{font-weight:600;color:var(--text)}
        .mfr-text{color:var(--text-sec)}
        .date-text{font-variant-numeric:tabular-nums;white-space:nowrap}

        /* Delete Button */
        .del-btn{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .del-btn:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}

        /* Pagination */
        .pagination{display:flex;align-items:center;justify-content:space-between;padding:14px 24px;border-top:1px solid var(--border)}
        .pagination-info{font-size:12px;color:var(--text-muted);font-weight:500}
        .pagination-btns{display:flex;gap:4px}
        .page-btn{width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);border-radius:8px;font-size:13px;font-weight:600;background:var(--surface);color:var(--text-sec);cursor:pointer;transition:all var(--tr)}
        .page-btn:hover{border-color:var(--primary);color:var(--primary)}
        .page-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
        .page-btn:disabled{opacity:.4;cursor:not-allowed}
        .page-btn svg{width:14px;height:14px}

        /* Empty */
        .empty{text-align:center;padding:56px 20px;color:var(--text-muted)}
        .empty svg{width:48px;height:48px;margin:0 0 14px;stroke:var(--border)}
        .empty p{font-size:14px;line-height:1.6}

        /* Loading */
        .loading-overlay{display:none;align-items:center;justify-content:center;padding:60px;color:var(--text-muted);font-size:14px;gap:10px}
        .loading-overlay.show{display:flex}
        .loader{width:20px;height:20px;border:2px solid var(--border);border-top-color:var(--primary);border-radius:50%;animation:spin .6s linear infinite}
        @keyframes spin{to{transform:rotate(360deg)}}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .fade-up{animation:fadeUp .3s ease}

        @media(max-width:900px){.main{padding:24px 20px 40px}.header{padding:0 20px}.stats-row{gap:8px}.toolbar{flex-direction:column;align-items:stretch}.search-wrap{min-width:auto}}
        @media(max-width:600px){.header-nav{display:none}.page-top{flex-direction:column;align-items:flex-start;gap:16px}table th:nth-child(4),table td:nth-child(4),table th:nth-child(6),table td:nth-child(6){display:none}.stats-row .mini-stat{min-width:calc(50% - 5px);flex:none}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-top">
        <div class="page-head">
            <h1>Lagerbestand</h1>
            <p><?= $total ?> Geräte insgesamt · <?= $scannerCount ?> Scanner · <?= $kopfhoererCount ?> Kopfhörer</p>
        </div>
        <div style="display:flex;gap:10px">
            <a href="anlegen.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Neues Gerät</a>
            <button class="btn btn-secondary" id="btnExport"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV</button>
        </div>
    </div>

    <!-- Status Filter -->
    <div class="stats-row" id="statusFilter">
        <div class="mini-stat active" data-status="alle">
            <div class="mini-stat-dot" style="background:var(--primary)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Alle</div><div class="mini-stat-val"><?= $total ?></div></div>
        </div>
        <div class="mini-stat" data-status="lager">
            <div class="mini-stat-dot" style="background:var(--green)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Lager</div><div class="mini-stat-val"><?= $lager ?></div></div>
        </div>
        <div class="mini-stat" data-status="einsatz">
            <div class="mini-stat-dot" style="background:var(--primary)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Einsatz</div><div class="mini-stat-val"><?= $einsatz ?></div></div>
        </div>
        <div class="mini-stat" data-status="reparatur">
            <div class="mini-stat-dot" style="background:var(--amber)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Reparatur</div><div class="mini-stat-val"><?= $reparatur ?></div></div>
        </div>
        <div class="mini-stat" data-status="defekt">
            <div class="mini-stat-dot" style="background:var(--red)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Defekt</div><div class="mini-stat-val"><?= $defekt ?></div></div>
        </div>
        <div class="mini-stat" data-status="ausgemustert">
            <div class="mini-stat-dot" style="background:var(--slate)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Ausgemustert</div><div class="mini-stat-val"><?= $ausgemustert ?></div></div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="search-wrap">
            <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
            <input type="text" class="search-input" id="searchInput" placeholder="Barcode, Modell oder Hersteller suchen...">
        </div>
        <select class="filter-select" id="typeFilter">
            <option value="alle">Alle Typen</option>
            <option value="scanner">Scanner</option>
            <option value="kopfhoerer">Kopfhörer</option>
            <option value="ladegeraet">Ladegerät</option>
        </select>
    </div>

    <!-- Table -->
    <div class="table-wrap">
        <div class="table-header">
            <h3>Geräteliste</h3>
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
    var currentStatus = 'alle';
    var currentType = 'alle';
    var currentSearch = '';
    var currentSort = 'updated_at';
    var currentDir = 'DESC';
    var currentPage = 1;

    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('lagerbestand.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){console.error(e)});
    }

    var statusLabels={lager:'Lager',einsatz:'Im Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
    var statusClasses={lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};

    function formatDate(d){if(!d)return '–';var p=d.split(/[-T ]/);if(p.length<3)return d;return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]}

    function loadData(){
        $('loading').classList.add('show');
        $('tableBody').innerHTML='';
        post({
            api:'list',
            status:currentStatus,
            device_type:currentType,
            search:currentSearch,
            sort:currentSort,
            dir:currentDir,
            page:currentPage
        },function(res){
            $('loading').classList.remove('show');
            $('tableCount').textContent=res.total+' Gerät'+(res.total!==1?'e':'');
            if(!res.devices.length){
                $('tableBody').innerHTML='<div class="empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg><p>Keine Geräte gefunden.</p></div>';
                $('pagination').style.display='none';
                return;
            }
            var sortArrow=function(col){
                if(col!==currentSort)return '';
                return '<span class="sort-arrow">'+(currentDir==='ASC'?'▲':'▼')+'</span>';
            };
            var html='<table><thead><tr>';
            html+='<th class="'+(currentSort==='barcode'?'sorted':'')+'" data-sort="barcode">Barcode'+sortArrow('barcode')+'</th>';
            html+='<th class="'+(currentSort==='device_type'?'sorted':'')+'" data-sort="device_type">Typ'+sortArrow('device_type')+'</th>';
            html+='<th class="'+(currentSort==='model'?'sorted':'')+'" data-sort="model">Modell'+sortArrow('model')+'</th>';
            html+='<th class="'+(currentSort==='manufacturer'?'sorted':'')+'" data-sort="manufacturer">Hersteller'+sortArrow('manufacturer')+'</th>';
            html+='<th class="'+(currentSort==='status'?'sorted':'')+'" data-sort="status">Status'+sortArrow('status')+'</th>';
            html+='<th class="'+(currentSort==='updated_at'?'sorted':'')+'" data-sort="updated_at">Aktualisiert'+sortArrow('updated_at')+'</th>';
            html+='<th style="width:50px"></th>';
            html+='</tr></thead><tbody>';
            res.devices.forEach(function(d){
                var typeLabel=d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
                var typeCls=d.device_type==='scanner'?'type-scanner':(d.device_type==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                html+='<tr>';
                html+='<td><span class="device-code">'+d.barcode+'</span></td>';
                html+='<td><span class="type-badge '+typeCls+'">'+typeLabel+'</span></td>';
                html+='<td><span class="model-text">'+(d.model||'–')+'</span></td>';
                html+='<td><span class="mfr-text">'+(d.manufacturer||'–')+'</span></td>';
                html+='<td><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></td>';
                html+='<td><span class="date-text">'+formatDate(d.updated_at)+'</span></td>';
                html+='<td><button class="del-btn" data-id="'+d.id+'" data-barcode="'+d.barcode+'" title="Löschen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg></button></td>';
                html+='</tr>';
            });
            html+='</tbody></table>';
            $('tableBody').innerHTML=html;

            // Sortierung
            document.querySelectorAll('thead th[data-sort]').forEach(function(th){
                th.addEventListener('click',function(){
                    var col=this.dataset.sort;
                    if(currentSort===col){currentDir=currentDir==='ASC'?'DESC':'ASC'}
                    else{currentSort=col;currentDir='ASC'}
                    currentPage=1;
                    loadData();
                });
            });

            // Löschen
            document.querySelectorAll('.del-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var id=this.dataset.id;
                    var barcode=this.dataset.barcode;
                    if(!confirm('Gerät "'+barcode+'" wirklich löschen?\n\nDas Gerät und seine gesamte Historie werden unwiderruflich entfernt.'))return;
                    post({api:'delete',device_id:id},function(res){
                        if(res.error){alert('Fehler: '+res.error);return}
                        loadData();
                    });
                });
            });

            // Pagination
            if(res.pages>1){
                $('pagination').style.display='flex';
                var start=(res.page-1)*res.perPage+1;
                var end=Math.min(res.page*res.perPage,res.total);
                $('paginationInfo').textContent=start+'–'+end+' von '+res.total;
                var btns='';
                btns+='<button class="page-btn" data-page="'+(res.page-1)+'" '+(res.page<=1?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg></button>';
                var startP=Math.max(1,res.page-2);
                var endP=Math.min(res.pages,res.page+2);
                for(var i=startP;i<=endP;i++){
                    btns+='<button class="page-btn'+(i===res.page?' active':'')+'" data-page="'+i+'">'+i+'</button>';
                }
                btns+='<button class="page-btn" data-page="'+(res.page+1)+'" '+(res.page>=res.pages?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg></button>';
                $('paginationBtns').innerHTML=btns;
                document.querySelectorAll('.page-btn[data-page]').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        if(this.disabled)return;
                        currentPage=parseInt(this.dataset.page);
                        loadData();
                        document.querySelector('.table-wrap').scrollIntoView({behavior:'smooth',block:'start'});
                    });
                });
            } else {
                $('pagination').style.display='none';
            }
        });
    }

    // Status Filter
    document.querySelectorAll('.mini-stat[data-status]').forEach(function(el){
        el.addEventListener('click',function(){
            document.querySelectorAll('.mini-stat').forEach(function(e){e.classList.remove('active')});
            this.classList.add('active');
            currentStatus=this.dataset.status;
            currentPage=1;
            loadData();
        });
    });

    // Type Filter
    $('typeFilter').addEventListener('change',function(){
        currentType=this.value;
        currentPage=1;
        loadData();
    });

    // Search
    var searchTimeout;
    $('searchInput').addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var val=this.value.trim();
        searchTimeout=setTimeout(function(){
            currentSearch=val;
            currentPage=1;
            loadData();
        },300);
    });

    // CSV Export
    $('btnExport').addEventListener('click',function(){
        post({api:'export'},function(res){
            if(!res.devices||!res.devices.length){alert('Keine Daten zum Exportieren');return}
            var headers=['Barcode','Typ','Modell','Hersteller','Status','Defekt','Notizen','Erstellt','Aktualisiert'];
            var csv=headers.join(';')+'\n';
            res.devices.forEach(function(d){
                csv+=[d.barcode,d.device_type,d.model||'',d.manufacturer||'',d.status,d.defect_category||'','"'+(d.notes||'').replace(/"/g,'""')+'"',d.created_at,d.updated_at].join(';')+'\n';
            });
            var blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8;'});
            var url=URL.createObjectURL(blob);
            var a=document.createElement('a');
            a.href=url;a.download='scanbase_lagerbestand_'+new Date().toISOString().slice(0,10)+'.csv';
            document.body.appendChild(a);a.click();document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });
    });

    // Init
    loadData();
})();
</script>

</body>
</html>