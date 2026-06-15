<?php
// standorte.php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'standorte';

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

// === API-ROUTER (für Standorte-Aktionen) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $api = $_POST['api'];
    $locApis = ['get_locations', 'devices_by_location', 'update_location', 'add_location', 'delete_location', 'zone_assign_device'];
    if (in_array($api, $locApis, true)) {
        require 'api/api_locations.php';
    } else {
        echo json_encode(['error' => 'Unbekannte Aktion: ' . htmlspecialchars($api)]);
    }
    exit;
}

$userRole = $_SESSION['user_role'] ?? 'user';
$isUser = ($userRole === 'user');
$isSuperadmin = ($userRole === 'superadmin');

// Nur User darf auf diese Seite
if (!$isUser) {
    header('Location: index.php');
    exit;
}

require_once 'includes/stats_standorte.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Standorte - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="includes/sidebar.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;--slate:#64748b;--slate-light:#f1f5f9;--r:12px;--r-lg:16px;--sh-md:0 4px 6px -1px rgba(0,0,0,.07),0 2px 4px -2px rgba(0,0,0,.05)}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

.main{max-width:1240px;margin:0 auto;padding:28px 40px 60px}

.page-head{margin:0 0 24px}
.page-head h1{font-size:26px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
.page-head p{font-size:14px;color:var(--text-sec)}

.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 24px}
.stat-box{padding:16px 20px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);text-align:center}
.stat-val{font-size:26px;font-weight:800;letter-spacing:-.5px;line-height:1}
.stat-label{font-size:11px;color:var(--text-muted);font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin:6px 0 0}

.loc-tab-btn{padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s}
.loc-tab-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}

.panel-close{background:transparent;border:none;width:30px;height:30px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted)}
.panel-close:hover{background:var(--surface-hover);color:var(--text)}
.card-h{padding:18px 22px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border)}
.card-h h3{font-size:15px;font-weight:700;margin:0}
.card-b{padding:22px}
.search-input{width:100%;padding:12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500}
.search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}

.status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block}
.status-lager{background:var(--green-light);color:var(--green-dark)}
.status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
.status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
.status-defekt{background:var(--red-light);color:var(--red-dark)}
.status-ausgemustert{background:var(--slate-light);color:#475569}

@media(max-width:900px){
    .main{padding:20px 16px}
    .stats-grid{grid-template-columns:repeat(2,1fr)}
}
</style>
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

<div class="page-head">
    <h1>Standorte</h1>
    <p>Geräte-Verteilung nach Bereichen</p>
</div>

<?php if ($totalLocations > 0): ?>
<div class="stats-grid">
    <div class="stat-box">
        <div class="stat-val" style="color:var(--primary-dark)"><?= $totalLocations ?></div>
        <div class="stat-label">Bereiche</div>
    </div>
    <div class="stat-box">
        <div class="stat-val" style="color:var(--green-dark)"><?= $totalLocAll ?></div>
        <div class="stat-label">Zugeordnete Geräte</div>
    </div>
    <div class="stat-box">
        <div class="stat-val" style="color:var(--amber-dark)"><?= $unassignedDevices ?></div>
        <div class="stat-label">Ohne Bereich</div>
    </div>
    <div class="stat-box">
        <div class="stat-val" style="color:var(--purple-dark)"><?= $totalLocAll > 0 ? round($totalLocAll / $totalLocations, 1) : 0 ?></div>
        <div class="stat-label">Ø pro Bereich</div>
    </div>
</div>
<?php endif; ?>

<div style="display:flex;gap:6px;margin:0 0 20px;flex-wrap:wrap">
    <button class="loc-tab-btn active" data-ltab="overview">Übersicht</button>
    <button class="loc-tab-btn" data-ltab="edit">Bearbeiten</button>
    <button class="loc-tab-btn" data-ltab="add">Neu anlegen</button>
</div>

<div id="loc-tab-overview">
    <?php if (empty($locationsData)): ?>
        <div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:40px;text-align:center">
            <div style="font-size:15px;color:var(--text-muted);margin:0 0 16px">Noch keine Bereiche angelegt</div>
        </div>
    <?php else: ?>

    <div id="zoneDevicePanel" style="display:none;margin:0 0 24px">
        <div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden">
            <div class="card-h" style="background:linear-gradient(90deg,var(--primary-light),var(--surface))">
                <div>
                    <h3 id="zonePanelTitle" style="color:var(--primary-dark)">Geräte in Zone</h3>
                    <div id="zonePanelSub" style="font-size:12px;color:var(--text-muted);margin:2px 0 0"></div>
                </div>
                <button class="panel-close" id="zonePanelClose">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div style="padding:16px 22px;border-bottom:1px solid var(--border);background:var(--surface-hover)">
                <div style="font-size:12px;font-weight:700;color:var(--text-sec);margin:0 0 8px;text-transform:uppercase;letter-spacing:.5px">Gerät zu diesem Bereich hinzufügen</div>
                <div style="display:flex;gap:10px">
                    <input type="text" id="zoneAssignInput" placeholder="Barcode scannen oder eingeben..." autocomplete="off" style="flex:1;padding:12px 16px;border:2px solid var(--border);border-radius:10px;font-family:monospace;font-size:14px;font-weight:600">
                    <button type="button" id="zoneAssignBtn" disabled style="padding:0 20px;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;border:none;border-radius:10px;font-family:inherit;font-size:13px;font-weight:700;cursor:pointer">Zuordnen</button>
                </div>
                <div id="zoneAssignMsg" style="display:none;margin:8px 0 0;padding:8px 12px;border-radius:6px;font-size:12px;font-weight:600"></div>
            </div>
            <div id="zonePanelBody" style="max-height:500px;overflow-y:auto"></div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
    <?php foreach ($locationsData as $loc): ?>
    <div class="loc-card-click" data-locid="<?= $loc['id'] ?>" data-name="<?= htmlspecialchars($loc['name']) ?>" style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:16px;transition:all .2s;cursor:pointer">
        <div style="display:flex;align-items:center;gap:10px;margin:0 0 12px">
            <div style="width:36px;height:36px;background:var(--primary-light);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                <svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:18px;height:18px"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
            </div>
            <div style="flex:1;min-width:0">
                <div style="font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($loc['name']) ?></div>
                <div style="font-size:11px;color:var(--text-muted)"><?= $loc['real_total'] ?> Geräte</div>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin:0 0 10px">
            <div style="text-align:center;padding:6px 4px;background:var(--primary-light);border-radius:6px"><div style="font-size:14px;font-weight:800;color:var(--primary-dark)"><?= $loc['real_scanner'] ?></div><div style="font-size:9px;color:var(--primary-dark);font-weight:600">Scan</div></div>
            <div style="text-align:center;padding:6px 4px;background:var(--purple-light);border-radius:6px"><div style="font-size:14px;font-weight:800;color:var(--purple-dark)"><?= $loc['real_kh'] ?></div><div style="font-size:9px;color:var(--purple-dark);font-weight:600">KH</div></div>
            <div style="text-align:center;padding:6px 4px;background:var(--amber-light);border-radius:6px"><div style="font-size:14px;font-weight:800;color:var(--amber-dark)"><?= $loc['real_lg'] ?></div><div style="font-size:9px;color:var(--amber-dark);font-weight:600">LG</div></div>
        </div>
        <?php if ($loc['notes']): ?>
            <div style="font-size:11px;color:var(--text-sec);padding:6px 8px;background:var(--surface-hover);border-radius:5px"><?= htmlspecialchars($loc['notes']) ?></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div id="loc-tab-edit" style="display:none">
    <div id="locEditList">
        <div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Lade Bereiche...</div>
    </div>
</div>

<div id="loc-tab-add" style="display:none">
    <div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);max-width:500px;overflow:hidden">
        <div class="card-h"><h3>Neuen Bereich anlegen</h3></div>
        <div class="card-b">
            <div style="margin:0 0 16px">
                <label style="font-size:12px;font-weight:600;color:var(--text-sec);display:block;margin:0 0 6px">Bereichsname</label>
                <input type="text" class="search-input" id="locNewName" placeholder="z.B. Rampe 503">
            </div>
            <button id="btnLocAdd" style="padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;background:var(--green);color:#fff;width:100%">Bereich anlegen</button>
            <div id="locAddAlert" style="display:none;margin:10px 0 0;padding:10px 14px;border-radius:6px;font-size:13px;font-weight:600"></div>
        </div>
    </div>
</div>

</main>

<script>
var isSuperadmin = <?= $isSuperadmin ? 'true' : 'false' ?>;
var statusLabels={alle:'Alle',lager:'Lager',einsatz:'Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
var statusClasses={lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};

var activeLocCard = null, activeLocId = null;
document.querySelectorAll('.loc-card-click').forEach(function(card){
    card.addEventListener('click',function(){
        var id = this.dataset.locid, name = this.dataset.name;
        var panel = document.getElementById('zoneDevicePanel');
        var body = document.getElementById('zonePanelBody');
        var title = document.getElementById('zonePanelTitle');
        var sub = document.getElementById('zonePanelSub');
        if (activeLocCard === this) { panel.style.display='none'; this.style.borderColor='var(--border)'; activeLocCard=null; activeLocId=null; return; }
        document.querySelectorAll('.loc-card-click').forEach(function(c){c.style.borderColor='var(--border)'});
        this.style.borderColor = 'var(--primary)';
        activeLocCard = this; activeLocId = id;
        var assignInp = document.getElementById('zoneAssignInput');
        var assignBtn = document.getElementById('zoneAssignBtn');
        var assignMsg = document.getElementById('zoneAssignMsg');
        if(assignInp){ assignInp.value=''; assignInp.placeholder='Barcode für "'+name+'" scannen...'; }
        if(assignBtn){ assignBtn.disabled=true; }
        if(assignMsg){ assignMsg.style.display='none'; }
        title.textContent = 'Geräte in ' + name;
        sub.textContent = 'Lade...';
        body.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px">Lade...</div>';
        panel.style.display = 'block';
        panel.scrollIntoView({behavior:'smooth', block:'start'});
        loadZoneDevices(id);
    });
});

function loadZoneDevices(locId){
    var body = document.getElementById('zonePanelBody');
    var sub = document.getElementById('zonePanelSub');
    var fd = new FormData(); fd.append('api','devices_by_location'); fd.append('location_id', locId);
    fetch('standorte.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        var devs = res.devices || [];
        sub.textContent = devs.length + ' Geräte zugeordnet';
        if (!devs.length) { body.innerHTML = '<div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Noch keine Geräte</div>'; return; }
        var groups = {scanner:[], kopfhoerer:[], ladegeraet:[]};
        devs.forEach(function(d){ if(groups[d.device_type]) groups[d.device_type].push(d); });
        var typeConfig = { scanner:{label:'Scanner',bg:'var(--primary-light)',color:'var(--primary-dark)'}, kopfhoerer:{label:'Kopfhörer',bg:'var(--purple-light)',color:'var(--purple-dark)'}, ladegeraet:{label:'Ladegeräte',bg:'var(--amber-light)',color:'var(--amber-dark)'} };
        var h = '';
        Object.keys(groups).forEach(function(t){
            if (!groups[t].length) return;
            var cfg = typeConfig[t];
            h += '<div style="padding:14px 22px;background:'+cfg.bg+';display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border)"><span style="font-size:13px;font-weight:700;color:'+cfg.color+'">'+cfg.label+'</span><span style="font-size:12px;font-weight:600;color:'+cfg.color+';background:rgba(255,255,255,.5);padding:2px 10px;border-radius:10px">'+groups[t].length+'</span></div>';
            groups[t].forEach(function(d){
                var sCls = statusClasses[d.status] || ''; var sLbl = statusLabels[d.status] || d.status;
                h += '<div style="display:flex;align-items:center;gap:14px;padding:12px 22px;border-bottom:1px solid var(--border-light)"><div style="font-size:14px;font-weight:700;min-width:130px">'+d.barcode+'</div><div style="flex:1;font-size:12px;color:var(--text-sec)">'+(d.model||'–');
                if(d.manufacturer) h += ' · '+d.manufacturer;
                h += '</div>';
                if (isSuperadmin) { h += '<div style="min-width:140px;font-size:12px;text-align:right">'; h += d.emp_vorname ? '<span style="color:var(--text);font-weight:600">'+d.emp_vorname+' '+d.emp_nachname+'</span>' : '<span style="color:var(--text-muted)">Kein MA</span>'; h += '</div>'; }
                h += '<span class="status-pill '+sCls+'">'+sLbl+'</span></div>';
            });
        });
        body.innerHTML = h;
    });
}

var zonePanelCloseBtn = document.getElementById('zonePanelClose');
if(zonePanelCloseBtn) zonePanelCloseBtn.addEventListener('click',function(){
    document.getElementById('zoneDevicePanel').style.display = 'none';
    if (activeLocCard) { activeLocCard.style.borderColor = 'var(--border)'; activeLocCard = null; activeLocId = null; }
});

(function(){
    var assignInp = document.getElementById('zoneAssignInput');
    var assignBtn = document.getElementById('zoneAssignBtn');
    var assignMsg = document.getElementById('zoneAssignMsg');
    if(!assignInp || !assignBtn) return;
    function showMsg(text, type){
        assignMsg.style.display='block'; assignMsg.textContent = text;
        if(type==='error'){ assignMsg.style.background='var(--red-light)'; assignMsg.style.color='var(--red-dark)'; }
        else if(type==='success'){ assignMsg.style.background='var(--green-light)'; assignMsg.style.color='var(--green-dark)'; }
    }
    function updateBtn(){ assignBtn.disabled = !(activeLocId && assignInp.value.trim().length > 0); }
    function submitAssign(){
        var barcode = assignInp.value.trim();
        if(!barcode){ showMsg('Bitte Barcode eingeben', 'error'); return; }
        if(!activeLocId){ showMsg('Keinen Bereich ausgewählt', 'error'); return; }
        assignBtn.disabled = true;
        var orig = assignBtn.innerHTML; assignBtn.innerHTML = 'Wird zugeordnet...';
        var fd = new FormData(); fd.append('api','zone_assign_device'); fd.append('barcode', barcode); fd.append('location_id', activeLocId);
        fetch('standorte.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            assignBtn.innerHTML = orig;
            if(res.error){ showMsg('Fehler: '+res.error, 'error'); updateBtn(); return; }
            var d = res.device || {};
            var prefix = res.created ? 'Neu angelegt + zugeordnet: ' : 'Zugeordnet: ';
            var suffix = d.old_location ? ' (vorher: '+d.old_location+')' : '';
            showMsg(prefix + d.barcode + suffix, 'success');
            assignInp.value = ''; assignInp.focus(); updateBtn();
            loadZoneDevices(activeLocId);
        }).catch(function(){ assignBtn.innerHTML = orig; showMsg('Netzwerk-Fehler', 'error'); updateBtn(); });
    }
    assignInp.addEventListener('input', updateBtn);
    assignInp.addEventListener('keydown', function(e){ if(e.key==='Enter'){ e.preventDefault(); submitAssign(); } });
    assignBtn.addEventListener('click', submitAssign);
})();

document.querySelectorAll('.loc-tab-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.loc-tab-btn').forEach(function(b){b.classList.remove('active')});
        this.classList.add('active');
        var tab=this.getAttribute('data-ltab');
        var o = document.getElementById('loc-tab-overview');
        var e = document.getElementById('loc-tab-edit');
        var a = document.getElementById('loc-tab-add');
        if(o) o.style.display=tab==='overview'?'block':'none';
        if(e) e.style.display=tab==='edit'?'block':'none';
        if(a) a.style.display=tab==='add'?'block':'none';
        if(tab==='edit') loadLocEdit();
    });
});

function loadLocEdit(){
    var fd=new FormData();fd.append('api','get_locations');
    fetch('standorte.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        var el=document.getElementById('locEditList'); if(!el) return;
        if(!res.locations||!res.locations.length){el.innerHTML='<div style="text-align:center;padding:30px;color:var(--text-muted)">Keine Bereiche</div>';return}
        var h='';
        res.locations.forEach(function(l){
            h+='<div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;margin:0 0 10px" data-loc-id="'+l.id+'"><div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap"><div style="font-size:15px;font-weight:700;min-width:140px">'+l.name+'</div><input type="text" class="loc-e-n" value="'+(l.notes||'').replace(/"/g,'&quot;')+'" placeholder="Notiz..." style="flex:1;min-width:120px;padding:8px 12px;border:2px solid var(--border);border-radius:6px;font-size:13px;font-family:inherit"><button class="loc-save-btn" data-id="'+l.id+'" style="padding:8px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:6px;cursor:pointer;background:var(--green);color:#fff">Speichern</button><button class="loc-del-btn" data-id="'+l.id+'" data-name="'+l.name+'" style="padding:8px 14px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-muted)">Löschen</button></div></div>';
        });
        el.innerHTML=h;
        document.querySelectorAll('.loc-save-btn').forEach(function(btn){
            btn.addEventListener('click',function(){
                var card=this.closest('[data-loc-id]'),b=this;
                var fd2=new FormData();fd2.append('api','update_location');fd2.append('id',this.dataset.id);
                fd2.append('notes',card.querySelector('.loc-e-n').value);
                fetch('standorte.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
                    if(r.error){alert(r.error);return}
                    b.textContent='Gespeichert!';b.style.background='var(--green-dark)';
                    setTimeout(function(){b.textContent='Speichern';b.style.background='var(--green)'},1500);
                });
            });
        });
        document.querySelectorAll('.loc-del-btn').forEach(function(btn){
            btn.addEventListener('click',function(){
                if(!confirm('Bereich "'+this.dataset.name+'" löschen?'))return;
                var fd2=new FormData();fd2.append('api','delete_location');fd2.append('id',this.dataset.id);
                fetch('standorte.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){ if(r.error){alert(r.error);return} loadLocEdit(); });
            });
        });
    });
}

var btnLocAdd=document.getElementById('btnLocAdd');
if(btnLocAdd) btnLocAdd.addEventListener('click',function(){
    var name=document.getElementById('locNewName').value.trim(),al=document.getElementById('locAddAlert');
    if(!name){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent='Bitte einen Namen eingeben';return}
    var fd=new FormData();fd.append('api','add_location');fd.append('name',name);
    fetch('standorte.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
        if(r.error){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent=r.error;return}
        al.style.display='block';al.style.background='var(--green-light)';al.style.color='var(--green-dark)';al.textContent='Bereich "'+name+'" angelegt!';
        document.getElementById('locNewName').value='';
        setTimeout(function(){location.reload()},1200);
    });
});
</script>
</body>
</html>