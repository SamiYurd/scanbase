// assets/admin.js
// Erwartet globale Variable window.isSuperadmin (wird von admin.php gesetzt)

// Sidebar Navigation
document.querySelectorAll('.sb-item[data-panel]').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.sb-item').forEach(function(b){b.classList.remove('active')});
        this.classList.add('active');
        document.querySelectorAll('.panel').forEach(function(p){p.classList.remove('active')});
        document.getElementById('panel-'+this.dataset.panel).classList.add('active');
        window.scrollTo(0,0);
        if(this.dataset.panel==='geraete')loadDeviceList();
    });
});

// Helpers
function typeLabel(t){return t==='scanner'?'Scanner':(t==='kopfhoerer'?'Kopfhörer':'Ladegerät')}
function typeCls(t){return t==='scanner'?'type-scanner':(t==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet')}
function fmtDate(d){if(!d)return '–';var p=d.split(/[-T ]/);if(p.length<3)return d;return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]}
var isSuperadmin = window.isSuperadmin || false;
var statusLabels={alle:'Alle Geräte',neu:'Neu',lager:'Lager',einsatz:'Im Einsatz',reparatur:'In Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
var statusClasses={neu:'status-neu',lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};

// === Dashboard: Stat Cards ===
var panel=document.getElementById('devicePanel'),panelBody=document.getElementById('panelBody'),panelTitle=document.getElementById('panelTitle'),activeCard=null;
function loadPanel(status){
    panelBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted)">Laden...</div>';
    panelTitle.textContent=statusLabels[status]||status;
    var fd=new FormData();fd.append('api','devices_by_status');fd.append('status',status);
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        if(!res.devices||!res.devices.length){panelBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted);font-size:12px">Keine Geräte.</div>';return}
        var h='<table class="tbl"><thead><tr><th>Barcode</th><th>S/N</th><th>Typ</th><th>Modell</th><th>Status</th>'+(isSuperadmin?'<th>Mitarbeiter</th>':'')+'<th>Erfasst</th></tr></thead><tbody>';
        res.devices.forEach(function(d){h+='<tr><td><span class="device-code">'+d.barcode+'</span></td><td style="font-size:10px">'+(d.serial_number||'–')+'</td><td><span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span></td><td style="font-weight:600">'+(d.model||'–')+'</td><td><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></td>'+(isSuperadmin?'<td style="font-size:10px">'+(d.emp_vorname?d.emp_vorname+' '+d.emp_nachname:'–')+'</td>':'')+'<td style="font-size:10px;color:var(--text-muted)">'+fmtDate(d.created_at)+'</td></tr>'});
        h+='</tbody></table>';panelBody.innerHTML=h;
    });
}
document.querySelectorAll('.stat-card[data-status]').forEach(function(card){
    card.addEventListener('click',function(){
        var s=this.dataset.status;
        if(activeCard===this){panel.classList.remove('show');this.classList.remove('active');activeCard=null;return}
        if(activeCard)activeCard.classList.remove('active');this.classList.add('active');activeCard=this;panel.classList.add('show');loadPanel(s);
    });
});
var panelCloseBtn=document.getElementById('panelClose');
if(panelCloseBtn) panelCloseBtn.addEventListener('click',function(){panel.classList.remove('show');if(activeCard){activeCard.classList.remove('active');activeCard=null}});

// === Geräte Panel ===
var allDevices=[];
var currentType='alle';     // alle | scanner | kopfhoerer | ladegeraet
var currentStatus='alle';   // alle | lager | einsatz | defekt | reparatur | ausgemustert
function loadDeviceList(){
    var body=document.getElementById('deviceListBody');
    if(!body)return;
    body.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted)">Laden...</div>';
    var fd=new FormData();fd.append('api','devices_by_status');fd.append('status',currentStatus);
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        allDevices=res.devices||[];applyDeviceFilters();
    });
}
function applyDeviceFilters(){
    var list=allDevices;
    if(currentType!=='alle'){list=list.filter(function(d){return d.device_type===currentType})}
    var se=document.getElementById('deviceSearch');
    var q=se?se.value.trim().toLowerCase():'';
    if(q){list=list.filter(function(d){return (d.barcode||'').toLowerCase().includes(q)||(d.serial_number||'').toLowerCase().includes(q)||(d.model||'').toLowerCase().includes(q)||(d.manufacturer||'').toLowerCase().includes(q)||(d.part_number||'').toLowerCase().includes(q)||(d.emp_vorname?d.emp_vorname+' '+d.emp_nachname:'').toLowerCase().includes(q)})}
    renderDeviceList(list);
}
function renderDeviceList(devices){
    var body=document.getElementById('deviceListBody');
    if(!body)return;
    if(!devices.length){body.innerHTML='<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:14px">Keine Geräte gefunden.</div>';return}
    var h='<div style="padding:4px 0">';
    devices.forEach(function(d){
        var tCls=typeCls(d.device_type);
        var tLbl=typeLabel(d.device_type);
        var sCls=statusClasses[d.status]||'';
        var sLbl=statusLabels[d.status]||d.status;
        var hasDefect=d.defect_category&&d.defect_category!=='';
        var iconBg=d.device_type==='scanner'?'var(--primary-light)':(d.device_type==='kopfhoerer'?'var(--purple-light)':'var(--amber-light)');
        var iconStroke=d.device_type==='scanner'?'var(--primary)':(d.device_type==='kopfhoerer'?'var(--purple)':'var(--amber)');
        var iconPath=d.device_type==='scanner'?'<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>':(d.device_type==='kopfhoerer'?'<path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/>':'<path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>');
        var borderLeft=d.status==='defekt'?'border-left:3px solid var(--red)':(d.status==='reparatur'?'border-left:3px solid var(--amber)':(d.status==='lager'?'border-left:3px solid var(--green)':(d.status==='neu'?'border-left:3px solid #0d9488':(d.status==='ausgemustert'?'border-left:3px solid var(--slate)':'border-left:3px solid var(--primary)'))));

        h+='<div style="display:flex;align-items:center;gap:14px;padding:14px 20px;'+borderLeft+';border-bottom:1px solid var(--border-light);transition:background .15s;cursor:default" onmouseover="this.style.background=\'var(--surface-hover)\'" onmouseout="this.style.background=\'\'">';
        h+='<div style="width:40px;height:40px;background:'+iconBg+';border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0"><svg viewBox="0 0 24 24" fill="none" stroke="'+iconStroke+'" stroke-width="2" style="width:20px;height:20px">'+iconPath+'</svg></div>';
        h+='<div style="flex:1;min-width:0">';
        h+='<div style="display:flex;align-items:center;gap:8px;margin:0 0 3px"><span style="font-size:15px;font-weight:700;color:var(--text)">'+d.barcode+'</span><span class="type-badge '+tCls+'">'+tLbl+'</span></div>';
        h+='<div style="font-size:12px;color:var(--text-sec)">';
        if(d.model) h+='<span style="font-weight:600">'+d.model+'</span>';
        if(d.model&&d.manufacturer) h+=' · ';
        if(d.manufacturer) h+=d.manufacturer;
        h+='</div></div>';
        h+='<div style="min-width:120px;text-align:right">';
        if(d.serial_number) h+='<div style="font-size:11px;color:var(--text-sec);font-family:monospace">S/N '+d.serial_number+'</div>';
        if(d.part_number) h+='<div style="font-size:11px;color:var(--text-muted);font-family:monospace">P/N '+d.part_number+'</div>';
        if(!d.serial_number&&!d.part_number) h+='<div style="font-size:11px;color:var(--text-muted)">–</div>';
        h+='</div>';
        // Gerätenummer (aufgeklebte Nummer) – einmalig zuordenbar
        h+='<div style="min-width:150px;text-align:center">';
        if(d.geraetenummer){
            h+='<div title="Einmalig zugeordnet – gesperrt" style="font-size:12px;font-weight:700;color:var(--text);background:var(--border-light);padding:4px 10px;border-radius:6px;display:inline-flex;align-items:center;gap:5px">'+d.geraetenummer+'<span style="opacity:.45;font-size:10px">🔒</span></div>';
        } else {
            h+='<button class="assign-gn-btn" data-id="'+d.id+'" data-serial="'+(d.serial_number||'')+'" data-barcode="'+d.barcode+'" style="font-size:11px;font-weight:600;font-family:inherit;border:1px dashed var(--primary);color:var(--primary);background:var(--primary-light);padding:5px 12px;border-radius:6px;cursor:pointer">+ Gerätenummer</button>';
        }
        h+='</div>';
        if(isSuperadmin){
            h+='<div style="min-width:100px;text-align:center">';
            if(d.emp_vorname) h+='<div style="font-size:12px;font-weight:600;color:var(--text)">'+d.emp_vorname+' '+d.emp_nachname+'</div>';
            else h+='<div style="font-size:11px;color:var(--text-muted)">–</div>';
            h+='</div>';
        }
        h+='<div style="min-width:90px;text-align:center"><span class="status-pill '+sCls+'">'+sLbl+'</span></div>';
        h+='<div style="min-width:110px;text-align:center">';
        if(hasDefect) h+='<span style="font-size:12px;font-weight:600;color:var(--red);background:var(--red-light);padding:3px 10px;border-radius:5px">'+d.defect_category+'</span>';
        else h+='<span style="font-size:11px;color:var(--text-muted)">–</span>';
        h+='</div>';
        h+='<div style="min-width:70px;text-align:right;font-size:11px;color:var(--text-muted)">'+fmtDate(d.created_at)+'</div>';
        h+='</div>';
    });
    h+='</div>';body.innerHTML=h;
    var countEl=document.getElementById('deviceCount');
    if(countEl) countEl.textContent=devices.length+' Ergebnis'+(devices.length!==1?'se':'');
    // Gerätenummer zuordnen
    document.querySelectorAll('.assign-gn-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            var id=this.dataset.id;
            var serial=this.dataset.serial||'(keine Seriennummer)';
            var nummer=prompt('Gerätenummer (Aufkleber) für Seriennummer '+serial+' eingeben.\n\nHinweis: Die Zuordnung ist einmalig und kann danach NICHT mehr geändert werden.');
            if(nummer===null)return;
            nummer=nummer.trim();
            if(!nummer)return;
            var fd=new FormData();fd.append('api','assign_geraetenummer');fd.append('device_id',id);fd.append('geraetenummer',nummer);
            fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
                if(res.error){alert('Fehler: '+res.error);return}
                loadDeviceList();
            });
        });
    });
}
// Status-Filter (lädt serverseitig nach Status)
document.querySelectorAll('.device-filter').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.device-filter').forEach(function(b){b.style.background='var(--surface)';b.style.color='var(--text-sec)'});
        this.style.background='var(--primary)';this.style.color='#fff';
        currentStatus=this.dataset.filter;
        loadDeviceList();
    });
});
// Gerätetyp-Tabs (sofortige Filterung, wie auf der User-Seite)
document.querySelectorAll('#deviceTypeTabs .type-tab').forEach(function(tab){
    tab.addEventListener('click',function(){
        document.querySelectorAll('#deviceTypeTabs .type-tab').forEach(function(t){t.classList.remove('active')});
        this.classList.add('active');
        currentType=this.dataset.type;
        applyDeviceFilters();
    });
});
var deviceSearchEl=document.getElementById('deviceSearch');
if(deviceSearchEl) deviceSearchEl.addEventListener('input',function(){applyDeviceFilters()});

// === Mitarbeiter Suche ===
var empTimeout;
var empSearchEl=document.getElementById('empSearch');
if(empSearchEl) empSearchEl.addEventListener('input',function(){
    clearTimeout(empTimeout);var val=this.value.trim(),res=document.getElementById('empSearchResults');
    if(val.length<1){res.innerHTML='';return}
    empTimeout=setTimeout(function(){
        var fd=new FormData();fd.append('api','search_employees');fd.append('q',val);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(data){
            if(!data.results||!data.results.length){res.innerHTML='<div style="text-align:center;padding:16px;color:var(--text-muted);font-size:12px">Kein Mitarbeiter gefunden</div>';return}
            var h='';
            data.results.forEach(function(emp){
                var ini=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
                h+='<div class="emp-card"><div class="emp-header"><div class="emp-av">'+ini+'</div><div style="flex:1"><div class="emp-name">'+emp.vorname+' '+emp.nachname+'</div><div class="emp-pnr">'+emp.personalnummer+'</div></div><div class="emp-devices-count">'+emp.devices.length+' Gerät'+(emp.devices.length!==1?'e':'')+'</div></div>';
                if(!emp.devices.length){h+='<div style="text-align:center;padding:10px;color:var(--text-muted);font-size:11px;background:var(--surface);border-radius:6px">Keine Geräte zugewiesen</div>'}
                else{emp.devices.forEach(function(d){h+='<div class="emp-dev-row"><span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span><div style="flex:1"><span style="font-weight:700;font-size:11px">'+d.barcode+'</span>';if(d.model)h+=' <span style="font-size:10px;color:var(--text-muted)">'+d.model+'</span>';h+='</div><span class="status-pill '+(statusClasses[d.status]||'')+'">'+typeLabel(d.status)+'</span></div>'})}
                h+='</div>';
            });
            res.innerHTML=h;
        });
    },250);
});

// === Aktivitäten Stat Cards klickbar ===
(function(){
    var actPanel=document.getElementById('actCatPanel');
    if(!actPanel)return;
    var actBody=document.getElementById('actCatBody');
    var actTitle=document.getElementById('actCatTitle');
    var activeActCard=null;

    var actIcons={Tausch:'<path d="M13 3L17 7L13 11M7 17L3 13L7 9"/><path d="M17 7H8M3 13H12"/>',Angelegt:'<path d="M12 5v14M5 12h14"/>',Ausgabe:'<path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/>',Repariert:'<path d="M20 6L9 17l-5-5"/>',Ausgemustert:'<path d="M18 6L6 18M6 6l12 12"/>'};
    var actBg={Tausch:'var(--red-light)',Angelegt:'var(--green-light)',Ausgabe:'var(--primary-light)',Repariert:'#ecfdf5',Ausgemustert:'var(--slate-light)',Rückgabe:'var(--amber-light)'};
    var actStroke={Tausch:'var(--red)',Angelegt:'var(--green)',Ausgabe:'var(--primary)',Repariert:'#047857',Ausgemustert:'var(--slate)',Rückgabe:'var(--amber)'};

    function loadActCategory(action){
        actBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted)">Laden...</div>';
        actTitle.textContent=action==='alle'?'Alle Aktivitäten heute':'Heute: '+action;
        var fd=new FormData();fd.append('api','activities_today');fd.append('action_filter',action);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            if(!res.activities||!res.activities.length){actBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted);font-size:13px">Keine Aktivitäten.</div>';return}
            var h='<div style="padding:16px 20px">';
            res.activities.forEach(function(a){
                var icon=actIcons[a.action]||'<circle cx="12" cy="12" r="3"/>';
                var bg=actBg[a.action]||'var(--border-light)';
                var stroke=actStroke[a.action]||'var(--text-muted)';
                var tCls=a.device_type==='scanner'?'type-scanner':(a.device_type==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                var tLbl=a.device_type==='scanner'?'Scanner':(a.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
                var time=a.created_at?a.created_at.substring(11,16):'';

                h+='<div style="display:flex;gap:14px;margin:0 0 14px">';
                h+='<div style="width:36px;height:36px;background:'+bg+';border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0"><svg viewBox="0 0 24 24" fill="none" stroke="'+stroke+'" stroke-width="2" style="width:16px;height:16px">'+icon+'</svg></div>';
                h+='<div style="flex:1">';
                h+='<div style="display:flex;align-items:center;gap:8px;margin:0 0 3px;flex-wrap:wrap"><span class="act-badge act-'+a.action+'">'+a.action+'</span><span class="type-badge '+tCls+'">'+tLbl+'</span><span style="font-size:12px;color:var(--text-muted);margin-left:auto">'+time+'</span></div>';
                h+='<div style="font-size:14px;font-weight:700">'+a.barcode+'</div>';
                if(a.details)h+='<div style="font-size:12px;color:var(--text-sec);margin:2px 0 0">'+a.details+'</div>';
                h+='</div></div>';
            });
            h+='</div>';actBody.innerHTML=h;
        });
    }

    document.querySelectorAll('.act-stat-card').forEach(function(card){
        card.addEventListener('click',function(){
            var action=this.dataset.action;
            if(activeActCard===this){actPanel.style.display='none';this.style.borderColor='transparent';activeActCard=null;return}
            if(activeActCard)activeActCard.style.borderColor='transparent';
            this.style.borderColor='var(--primary)';activeActCard=this;
            actPanel.style.display='block';actPanel.scrollIntoView({behavior:'smooth',block:'nearest'});
            loadActCategory(action);
        });
    });

    var actCatCloseBtn=document.getElementById('actCatClose');
    if(actCatCloseBtn) actCatCloseBtn.addEventListener('click',function(){
        actPanel.style.display='none';
        if(activeActCard){activeActCard.style.borderColor='transparent';activeActCard=null}
    });
})();

// === Mitarbeiter Stat Cards klickbar ===
(function(){
    var catPanel=document.getElementById('empCatPanel');
    if(!catPanel) return;
    var catBody=document.getElementById('empCatBody');
    var catTitle=document.getElementById('empCatTitle');
    var activeStatCard=null;
    var catLabels={gesamt:'Alle Mitarbeiter',mit_geraeten:'Mitarbeiter mit Geräten',ohne_geraete:'Mitarbeiter ohne Geräte',geraete_ohne_ma:'Geräte ohne Mitarbeiter'};

    function loadCategory(cat){
        catBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted)">Laden...</div>';
        catTitle.textContent=catLabels[cat]||cat;
        var fd=new FormData();fd.append('api','emp_by_category');fd.append('category',cat);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            if(!res.results||!res.results.length){catBody.innerHTML='<div style="text-align:center;padding:24px;color:var(--text-muted);font-size:13px">Keine Einträge.</div>';return}

            if(cat==='geraete_ohne_ma'){
                var h='<table class="tbl"><thead><tr><th>Barcode</th><th>Typ</th><th>Modell</th><th>Hersteller</th><th>Status</th></tr></thead><tbody>';
                res.results.forEach(function(d){
                    h+='<tr><td><span class="device-code">'+d.barcode+'</span></td><td><span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span></td><td style="font-weight:600">'+(d.model||'–')+'</td><td style="color:var(--text-sec)">'+(d.manufacturer||'–')+'</td><td><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></td></tr>';
                });
                h+='</tbody></table>';catBody.innerHTML=h;
            } else {
                var h='<div style="padding:16px 20px">';
                res.results.forEach(function(emp){
                    var ini=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
                    h+='<div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border-light)">';
                    h+='<div style="width:34px;height:34px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;flex-shrink:0">'+ini+'</div>';
                    h+='<div style="flex:1;min-width:0"><div style="font-size:13px;font-weight:700">'+emp.vorname+' '+emp.nachname+'</div><div style="font-size:11px;color:var(--text-muted)">'+emp.personalnummer+'</div></div>';
                    if(emp.device_list){
                        var devs=emp.device_list.split('|');
                        h+='<div style="display:flex;gap:4px;flex-wrap:wrap;justify-content:flex-end">';
                        devs.forEach(function(dv){
                            var parts=dv.split(':');
                            var dt=parts[0]||'';var bc=parts[1]||'';var mdl=parts[2]||'';
                            h+='<div style="padding:4px 10px;background:var(--surface-hover);border-radius:6px;font-size:11px"><span class="type-badge '+typeCls(dt)+'" style="margin-right:4px">'+typeLabel(dt)+'</span><span style="font-weight:700">'+bc+'</span>';
                            if(mdl) h+=' <span style="color:var(--text-muted)">'+mdl+'</span>';
                            h+='</div>';
                        });
                        h+='</div>';
                    } else {
                        h+='<span style="font-size:11px;color:var(--amber);font-weight:600">Keine Geräte</span>';
                    }
                    h+='</div>';
                });
                h+='</div>';catBody.innerHTML=h;
            }
        });
    }

    document.querySelectorAll('.emp-stat-card').forEach(function(card){
        card.addEventListener('click',function(){
            var cat=this.dataset.cat;
            if(activeStatCard===this){catPanel.style.display='none';this.style.borderColor='transparent';activeStatCard=null;return}
            if(activeStatCard)activeStatCard.style.borderColor='transparent';
            this.style.borderColor='var(--primary)';activeStatCard=this;
            catPanel.style.display='block';catPanel.scrollIntoView({behavior:'smooth',block:'nearest'});
            loadCategory(cat);
        });
    });

    var empCatCloseBtn=document.getElementById('empCatClose');
    if(empCatCloseBtn) empCatCloseBtn.addEventListener('click',function(){
        catPanel.style.display='none';
        if(activeStatCard){activeStatCard.style.borderColor='transparent';activeStatCard=null}
    });
})();

// === MA-Verwaltung ===
(function(){
    var maSearchEl=document.getElementById('maSearchInput');
    if(!maSearchEl) return;

    function renderMaCard(emp){
        var ini=(emp.vorname.charAt(0)+emp.nachname.charAt(0)).toUpperCase();
        var h='<div style="background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;margin:0 0 12px">';
        h+='<div style="display:flex;align-items:center;gap:14px;margin:0 0 12px">';
        h+='<div style="width:44px;height:44px;background:linear-gradient(135deg,#7c3aed,#a78bfa);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;color:#fff;flex-shrink:0">'+ini+'</div>';
        h+='<div style="flex:1"><div style="font-size:16px;font-weight:700">'+emp.vorname+' '+emp.nachname+'</div><div style="font-size:13px;color:var(--text-muted)">'+emp.personalnummer+'</div></div>';
        h+='<div style="display:flex;gap:6px">';
        h+='<button onclick="maEdit('+emp.id+',\''+emp.vorname+'\',\''+emp.nachname+'\',\''+emp.personalnummer+'\')" style="padding:6px 14px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-sec)">Bearbeiten</button>';
        h+='<button onclick="maDelete('+emp.id+',\''+emp.vorname+' '+emp.nachname+'\')" style="padding:6px 14px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-muted)">Löschen</button>';
        h+='</div></div>';
        h+='<div id="maEditForm_'+emp.id+'" style="display:none;padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:8px;margin:0 0 12px">';
        h+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:0 0 8px"><input type="text" class="search-input" id="maEV_'+emp.id+'" value="'+emp.vorname+'" style="margin:0;padding:10px 14px;font-size:14px"><input type="text" class="search-input" id="maEN_'+emp.id+'" value="'+emp.nachname+'" style="margin:0;padding:10px 14px;font-size:14px"></div>';
        h+='<div style="margin:0 0 10px"><input type="text" class="search-input" id="maEP_'+emp.id+'" value="'+emp.personalnummer+'" style="margin:0;padding:10px 14px;font-size:14px"></div>';
        h+='<div style="display:flex;gap:8px"><button onclick="maSave('+emp.id+')" style="padding:8px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:6px;cursor:pointer;background:var(--green);color:#fff">Speichern</button><button onclick="document.getElementById(\'maEditForm_'+emp.id+'\').style.display=\'none\'" style="padding:8px 16px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-sec)">Abbrechen</button></div>';
        h+='</div>';
        if(!emp.devices||!emp.devices.length){
            h+='<div style="text-align:center;padding:12px;color:var(--text-muted);font-size:13px;background:var(--surface);border-radius:8px">Keine Geräte zugewiesen</div>';
        } else {
            emp.devices.forEach(function(d){
                h+='<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--surface);border-radius:8px;margin:0 0 5px">';
                h+='<span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span>';
                h+='<div style="flex:1"><span style="font-weight:700;font-size:13px">'+d.barcode+'</span>';
                if(d.model) h+=' <span style="font-size:12px;color:var(--text-muted)">'+d.model+'</span>';
                h+='</div><span class="status-pill '+(statusClasses[d.status]||'')+'">'+typeLabel(d.status)+'</span>';
                h+='<button onclick="maUnassign('+d.id+',\''+d.barcode+'\')" style="padding:4px 10px;font-size:11px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:5px;cursor:pointer;background:var(--surface);color:var(--text-muted)">Entfernen</button>';
                h+='</div>';
            });
        }
        h+='</div>';
        return h;
    }

    document.querySelectorAll('.ma-tab-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            document.querySelectorAll('.ma-tab-btn').forEach(function(b){b.style.background='var(--surface)';b.style.color='var(--text-sec)'});
            this.style.background='var(--primary)';this.style.color='#fff';
            var tab=this.getAttribute('data-mtab');
            document.getElementById('ma-tab-search').style.display=tab==='search'?'block':'none';
            document.getElementById('ma-tab-all').style.display=tab==='all'?'block':'none';
            document.getElementById('ma-tab-new').style.display=tab==='new'?'block':'none';
            if(tab==='all')maLoadAll();
            if(tab==='search')maSearchEl.focus();
        });
    });

    var maTimeout;
    maSearchEl.addEventListener('input',function(){
        clearTimeout(maTimeout);var val=this.value.trim(),res=document.getElementById('maSearchResults');
        if(val.length<1){res.innerHTML='';return}
        maTimeout=setTimeout(function(){
            var fd=new FormData();fd.append('api','ma_search');fd.append('q',val);
            fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(data){
                if(!data.results||!data.results.length){res.innerHTML='<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:14px">Kein Mitarbeiter gefunden</div>';return}
                res.innerHTML=data.results.map(renderMaCard).join('');
            });
        },250);
    });

    window.maLoadAll=function(){
        var fd=new FormData();fd.append('api','ma_all');
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(data){
            var el=document.getElementById('maAllList');
            if(!data.employees||!data.employees.length){el.innerHTML='<div style="text-align:center;padding:20px;color:var(--text-muted);font-size:14px">Keine Mitarbeiter</div>';return}
            el.innerHTML=data.employees.map(renderMaCard).join('');
        });
    };

    window.maEdit=function(id){document.getElementById('maEditForm_'+id).style.display=document.getElementById('maEditForm_'+id).style.display==='none'?'block':'none'};
    window.maSave=function(id){
        var fd=new FormData();fd.append('api','ma_update');fd.append('employee_id',id);
        fd.append('vorname',document.getElementById('maEV_'+id).value);
        fd.append('nachname',document.getElementById('maEN_'+id).value);
        fd.append('personalnummer',document.getElementById('maEP_'+id).value);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){alert(r.error);return}
            var sv=document.getElementById('maSearchInput').value.trim();
            if(sv)document.getElementById('maSearchInput').dispatchEvent(new Event('input'));
            else if(document.getElementById('ma-tab-all').style.display!=='none')maLoadAll();
        });
    };

    window.maDelete=function(id,name){
        if(!confirm('Mitarbeiter "'+name+'" löschen?\n\nAlle Geräte werden zurück ins Lager gelegt.'))return;
        var fd=new FormData();fd.append('api','ma_delete');fd.append('employee_id',id);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){alert(r.error);return}
            var sv=document.getElementById('maSearchInput').value.trim();
            if(sv)document.getElementById('maSearchInput').dispatchEvent(new Event('input'));
            else if(document.getElementById('ma-tab-all').style.display!=='none')maLoadAll();
        });
    };

    window.maUnassign=function(devId,barcode){
        if(!confirm('Gerät "'+barcode+'" vom Mitarbeiter entfernen?'))return;
        var fd=new FormData();fd.append('api','ma_unassign');fd.append('device_id',devId);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){alert(r.error);return}
            var sv=document.getElementById('maSearchInput').value.trim();
            if(sv)document.getElementById('maSearchInput').dispatchEvent(new Event('input'));
            else if(document.getElementById('ma-tab-all').style.display!=='none')maLoadAll();
        });
    };

    var btnMaCreate=document.getElementById('btnMaCreate');
    if(btnMaCreate) btnMaCreate.addEventListener('click',function(){
        var v=document.getElementById('maNewVorname').value.trim();
        var n=document.getElementById('maNewNachname').value.trim();
        var p=document.getElementById('maNewPnr').value.trim();
        var al=document.getElementById('maNewAlert');
        if(!v||!n||!p){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent='Bitte alle Felder ausfüllen';return}
        var fd=new FormData();fd.append('api','ma_create');fd.append('vorname',v);fd.append('nachname',n);fd.append('personalnummer',p);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent=r.error;return}
            al.style.display='block';al.style.background='var(--green-light)';al.style.color='var(--green-dark)';al.textContent=v+' '+n+' erfolgreich angelegt!';
            document.getElementById('maNewVorname').value='';document.getElementById('maNewNachname').value='';document.getElementById('maNewPnr').value='';
        });
    });
})();

// === Standorte Card Click ===
var activeLocCard = null;
var activeLocId = null;
var activeLocName = '';
document.querySelectorAll('.loc-card-click').forEach(function(card){
    card.addEventListener('click',function(){
        var id=this.dataset.locid;
        var name=this.dataset.name;
        var panel=document.getElementById('zoneDevicePanel');
        var body=document.getElementById('zonePanelBody');
        var title=document.getElementById('zonePanelTitle');
        var sub=document.getElementById('zonePanelSub');

        if (activeLocCard === this) {
            panel.style.display = 'none';
            this.style.borderColor = 'var(--border)';
            activeLocCard = null;
            activeLocId = null;
            return;
        }

        document.querySelectorAll('.loc-card-click').forEach(function(c){c.style.borderColor='var(--border)'});
        this.style.borderColor = 'var(--primary)';
        activeLocCard = this;
        activeLocId = id;
        activeLocName = name;

        // Assign-Input zurücksetzen
        var assignInp = document.getElementById('zoneAssignInput');
        var assignBtn = document.getElementById('zoneAssignBtn');
        var assignMsg = document.getElementById('zoneAssignMsg');
        if(assignInp){ assignInp.value=''; assignInp.placeholder = 'Barcode für "'+name+'" scannen oder eingeben...'; }
        if(assignBtn){ assignBtn.disabled = true; }
        if(assignMsg){ assignMsg.style.display='none'; }

        title.textContent = 'Geräte in ' + name;
        sub.textContent = 'Lade...';
        body.innerHTML = '<div style="text-align:center;padding:40px;color:var(--text-muted);font-size:13px">Lade Geräte...</div>';
        panel.style.display = 'block';
        panel.scrollIntoView({behavior:'smooth', block:'start'});

        var fd = new FormData();
        fd.append('api','devices_by_location');
        fd.append('location_id', id);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            var devs = res.devices || [];
            sub.textContent = devs.length + ' Geräte zugeordnet';

            if (!devs.length) {
                body.innerHTML = '<div style="text-align:center;padding:40px"><div style="color:var(--text-muted);font-size:14px;margin:0 0 14px">Noch keine Geräte dieser Zone zugeordnet</div><a href="zone_zuordnen.php" style="display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:var(--primary);color:#fff;text-decoration:none;border-radius:8px;font-size:13px;font-weight:600">Geräte zuordnen</a></div>';
                return;
            }

            var groups = {scanner:[], kopfhoerer:[], ladegeraet:[]};
            devs.forEach(function(d){ if(groups[d.device_type]) groups[d.device_type].push(d); });

            var h = '';
            var typeConfig = {
                scanner: {label:'Scanner', bg:'var(--primary-light)', color:'var(--primary-dark)', accent:'var(--primary)'},
                kopfhoerer: {label:'Kopfhörer', bg:'var(--purple-light)', color:'var(--purple-dark)', accent:'var(--purple)'},
                ladegeraet: {label:'Ladegeräte', bg:'var(--amber-light)', color:'var(--amber-dark)', accent:'var(--amber)'}
            };

            Object.keys(groups).forEach(function(t){
                if (!groups[t].length) return;
                var cfg = typeConfig[t];
                h += '<div style="padding:14px 22px;background:'+cfg.bg+';display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border)">';
                h += '<span style="font-size:13px;font-weight:700;color:'+cfg.color+'">'+cfg.label+'</span>';
                h += '<span style="font-size:12px;font-weight:600;color:'+cfg.color+';background:rgba(255,255,255,.5);padding:2px 10px;border-radius:10px">'+groups[t].length+'</span>';
                h += '</div>';
                groups[t].forEach(function(d){
                    var sCls = statusClasses[d.status] || '';
                    var sLbl = statusLabels[d.status] || d.status;
                    h += '<div style="display:flex;align-items:center;gap:14px;padding:12px 22px;border-bottom:1px solid var(--border-light);transition:background .15s" onmouseover="this.style.background=\'var(--surface-hover)\'" onmouseout="this.style.background=\'\'">';
                    h += '<div style="font-size:14px;font-weight:700;min-width:130px">'+d.barcode+'</div>';
                    h += '<div style="flex:1;font-size:12px;color:var(--text-sec)">'+(d.model||'–');
                    if(d.manufacturer) h += ' · '+d.manufacturer;
                    h += '</div>';
                    if (isSuperadmin) {
                        h += '<div style="min-width:140px;font-size:12px;text-align:right">';
                        h += d.emp_vorname ? '<span style="color:var(--text);font-weight:600">'+d.emp_vorname+' '+d.emp_nachname+'</span>' : '<span style="color:var(--text-muted)">Kein MA</span>';
                        h += '</div>';
                    }
                    h += '<span class="status-pill '+sCls+'">'+sLbl+'</span>';
                    h += '</div>';
                });
            });

            body.innerHTML = h;
        }).catch(function(){
            body.innerHTML = '<div style="text-align:center;padding:40px;color:var(--red)">Fehler beim Laden</div>';
        });
    });
});

var zonePanelCloseBtn=document.getElementById('zonePanelClose');
if(zonePanelCloseBtn) zonePanelCloseBtn.addEventListener('click',function(){
    document.getElementById('zoneDevicePanel').style.display = 'none';
    if (activeLocCard) { activeLocCard.style.borderColor = 'var(--border)'; activeLocCard = null; activeLocId = null; }
});

// === Zone: Gerät zuordnen (Scan/Manual aus Admin-Panel) ===
(function(){
    var assignInp = document.getElementById('zoneAssignInput');
    var assignBtn = document.getElementById('zoneAssignBtn');
    var assignMsg = document.getElementById('zoneAssignMsg');
    if(!assignInp || !assignBtn) return;

    function showMsg(text, type){
        assignMsg.style.display='block';
        assignMsg.textContent = text;
        if(type==='error'){
            assignMsg.style.background='var(--red-light)';
            assignMsg.style.color='var(--red-dark)';
        } else if(type==='success'){
            assignMsg.style.background='var(--green-light)';
            assignMsg.style.color='var(--green-dark)';
        }
    }

    function updateBtn(){
        assignBtn.disabled = !(activeLocId && assignInp.value.trim().length > 0);
    }

    function reloadZoneDevices(){
        if(!activeLocId) return;
        var body = document.getElementById('zonePanelBody');
        var sub = document.getElementById('zonePanelSub');
        var fd = new FormData();
        fd.append('api','devices_by_location');
        fd.append('location_id', activeLocId);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            var devs = res.devices || [];
            sub.textContent = devs.length + ' Geräte zugeordnet';

            if (!devs.length) {
                body.innerHTML = '<div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Noch keine Geräte zugeordnet</div>';
                return;
            }

            var groups = {scanner:[], kopfhoerer:[], ladegeraet:[]};
            devs.forEach(function(d){ if(groups[d.device_type]) groups[d.device_type].push(d); });

            var typeConfig = {
                scanner: {label:'Scanner', bg:'var(--primary-light)', color:'var(--primary-dark)'},
                kopfhoerer: {label:'Kopfhörer', bg:'var(--purple-light)', color:'var(--purple-dark)'},
                ladegeraet: {label:'Ladegeräte', bg:'var(--amber-light)', color:'var(--amber-dark)'}
            };
            var statusLabels={neu:'Neu',lager:'Lager',einsatz:'Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
            var statusClasses={neu:'status-neu',lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};
            var isSA = window.isSuperadmin || false;

            var h = '';
            Object.keys(groups).forEach(function(t){
                if (!groups[t].length) return;
                var cfg = typeConfig[t];
                h += '<div style="padding:14px 22px;background:'+cfg.bg+';display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border)">';
                h += '<span style="font-size:13px;font-weight:700;color:'+cfg.color+'">'+cfg.label+'</span>';
                h += '<span style="font-size:12px;font-weight:600;color:'+cfg.color+';background:rgba(255,255,255,.5);padding:2px 10px;border-radius:10px">'+groups[t].length+'</span>';
                h += '</div>';
                groups[t].forEach(function(d){
                    var sCls = statusClasses[d.status] || '';
                    var sLbl = statusLabels[d.status] || d.status;
                    h += '<div style="display:flex;align-items:center;gap:14px;padding:12px 22px;border-bottom:1px solid var(--border-light)">';
                    h += '<div style="font-size:14px;font-weight:700;min-width:130px">'+d.barcode+'</div>';
                    h += '<div style="flex:1;font-size:12px;color:var(--text-sec)">'+(d.model||'–');
                    if(d.manufacturer) h += ' · '+d.manufacturer;
                    h += '</div>';
                    if (isSA) {
                        h += '<div style="min-width:140px;font-size:12px;text-align:right">';
                        h += d.emp_vorname ? '<span style="color:var(--text);font-weight:600">'+d.emp_vorname+' '+d.emp_nachname+'</span>' : '<span style="color:var(--text-muted)">Kein MA</span>';
                        h += '</div>';
                    }
                    h += '<span class="status-pill '+sCls+'">'+sLbl+'</span>';
                    h += '</div>';
                });
            });
            body.innerHTML = h;
        });
    }

    function submitAssign(){
        var barcode = assignInp.value.trim();
        if(!barcode){ showMsg('Bitte Barcode eingeben', 'error'); return; }
        if(!activeLocId){ showMsg('Keine Zone ausgewählt', 'error'); return; }

        assignBtn.disabled = true;
        var originalText = assignBtn.innerHTML;
        assignBtn.innerHTML = 'Wird zugeordnet...';

        var fd = new FormData();
        fd.append('api','zone_assign_device');
        fd.append('barcode', barcode);
        fd.append('location_id', activeLocId);

        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
            assignBtn.innerHTML = originalText;

            if(res.error){ showMsg('Fehler: '+res.error, 'error'); updateBtn(); return; }

            var d = res.device || {};
            var prefix = res.created ? 'Neu angelegt + zugeordnet: ' : 'Zugeordnet: ';
            var suffix = d.old_location ? ' (vorher: '+d.old_location+')' : '';
            showMsg(prefix + d.barcode + suffix, 'success');

            assignInp.value = '';
            assignInp.focus();
            updateBtn();
            reloadZoneDevices();
        }).catch(function(){
            assignBtn.innerHTML = originalText;
            showMsg('Netzwerk-Fehler', 'error');
            updateBtn();
        });
    }

    assignInp.addEventListener('input', updateBtn);
    assignInp.addEventListener('keydown', function(e){
        if(e.key==='Enter'){
            e.preventDefault();
            submitAssign();
        }
    });
    assignBtn.addEventListener('click', submitAssign);
})();

document.querySelectorAll('.loc-card-save').forEach(function(btn){
    btn.addEventListener('click',function(e){
        e.stopPropagation();
        var id=this.dataset.id;
        var form=document.getElementById('locEditForm_'+id);
        var fd=new FormData();
        fd.append('api','update_location');
        fd.append('id',id);
        fd.append('scanner_count',form.querySelector('.loc-inp-s').value);
        fd.append('kopfhoerer_count',form.querySelector('.loc-inp-k').value);
        fd.append('ladegeraet_count',form.querySelector('.loc-inp-lg').value);
        fd.append('notes',form.querySelector('.loc-inp-n').value);
        var b=this;
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){alert(r.error);return}
            b.textContent='Gespeichert!';b.style.background='var(--green-dark)';
            setTimeout(function(){location.reload()},800);
        });
    });
});

document.querySelectorAll('.loc-card-del').forEach(function(btn){
    btn.addEventListener('click',function(e){
        e.stopPropagation();
        if(!confirm('Bereich "'+this.dataset.name+'" löschen?'))return;
        var fd=new FormData();fd.append('api','delete_location');fd.append('id',this.dataset.id);
        fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
            if(r.error){alert(r.error);return}
            location.reload();
        });
    });
});

// === Standorte Tabs ===
document.querySelectorAll('.loc-tab-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
        document.querySelectorAll('.loc-tab-btn').forEach(function(b){b.style.background='var(--surface)';b.style.color='var(--text-sec)'});
        this.style.background='var(--primary)';this.style.color='#fff';
        var tab=this.getAttribute('data-ltab');
        document.getElementById('loc-tab-overview').style.display=tab==='overview'?'block':'none';
        document.getElementById('loc-tab-edit').style.display=tab==='edit'?'block':'none';
        document.getElementById('loc-tab-add').style.display=tab==='add'?'block':'none';
        if(tab==='edit')loadLocEdit();
    });
});

function loadLocEdit(){
    var fd=new FormData();fd.append('api','get_locations');
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        var el=document.getElementById('locEditList');
        if(!res.locations||!res.locations.length){el.innerHTML='<div style="text-align:center;padding:30px;color:var(--text-muted)">Keine Bereiche</div>';return}
        var h='';
        res.locations.forEach(function(l){
            h+='<div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:18px;margin:0 0 10px" data-loc-id="'+l.id+'">';
            h+='<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">';
            h+='<div style="font-size:15px;font-weight:700;min-width:140px">'+l.name+'</div>';
            h+='<div style="display:flex;align-items:center;gap:4px"><span style="font-size:11px;font-weight:700;color:var(--primary-dark)">S</span><input type="number" class="loc-e-s" value="'+l.scanner_count+'" min="0" style="width:70px;padding:8px;border:2px solid var(--border);border-radius:6px;font-size:15px;font-family:inherit;font-weight:700;text-align:center"></div>';
            h+='<div style="display:flex;align-items:center;gap:4px"><span style="font-size:11px;font-weight:700;color:var(--purple-dark)">K</span><input type="number" class="loc-e-k" value="'+l.kopfhoerer_count+'" min="0" style="width:70px;padding:8px;border:2px solid #e9d5ff;border-radius:6px;font-size:15px;font-family:inherit;font-weight:700;text-align:center"></div>';
            h+='<div style="display:flex;align-items:center;gap:4px"><span style="font-size:11px;font-weight:700;color:var(--amber-dark)">L</span><input type="number" class="loc-e-l" value="'+l.ladegeraet_count+'" min="0" style="width:70px;padding:8px;border:2px solid #fde68a;border-radius:6px;font-size:15px;font-family:inherit;font-weight:700;text-align:center"></div>';
            h+='<input type="text" class="loc-e-n" value="'+(l.notes||'')+'" placeholder="Notiz..." style="flex:1;min-width:120px;padding:8px 12px;border:2px solid var(--border);border-radius:6px;font-size:13px;font-family:inherit">';
            h+='<button class="loc-save-btn" data-id="'+l.id+'" style="padding:8px 16px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:6px;cursor:pointer;background:var(--green);color:#fff">Speichern</button>';
            h+='<button class="loc-del-btn" data-id="'+l.id+'" data-name="'+l.name+'" style="padding:8px 14px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:6px;cursor:pointer;background:var(--surface);color:var(--text-muted)">Löschen</button>';
            h+='</div></div>';
        });
        el.innerHTML=h;

        document.querySelectorAll('.loc-save-btn').forEach(function(btn){
            btn.addEventListener('click',function(){
                var card=this.closest('[data-loc-id]'),b=this;
                var fd2=new FormData();fd2.append('api','update_location');fd2.append('id',this.dataset.id);
                fd2.append('scanner_count',card.querySelector('.loc-e-s').value);
                fd2.append('kopfhoerer_count',card.querySelector('.loc-e-k').value);
                fd2.append('ladegeraet_count',card.querySelector('.loc-e-l').value);
                fd2.append('notes',card.querySelector('.loc-e-n').value);
                fetch('admin.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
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
                fetch('admin.php',{method:'POST',body:fd2}).then(function(r){return r.json()}).then(function(r){
                    if(r.error){alert(r.error);return}
                    loadLocEdit();
                });
            });
        });
    });
}

var btnLocAdd=document.getElementById('btnLocAdd');
if(btnLocAdd) btnLocAdd.addEventListener('click',function(){
    var name=document.getElementById('locNewName').value.trim(),al=document.getElementById('locAddAlert');
    if(!name){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent='Bitte einen Namen eingeben';return}
    var fd=new FormData();fd.append('api','add_location');fd.append('name',name);
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){
        if(r.error){al.style.display='block';al.style.background='var(--red-light)';al.style.color='var(--red-dark)';al.textContent=r.error;return}
        al.style.display='block';al.style.background='var(--green-light)';al.style.color='var(--green-dark)';al.textContent='Bereich "'+name+'" angelegt!';
        document.getElementById('locNewName').value='';
    });
});

// === CSV Export ===
var btnExport=document.getElementById('btnExport');
if(btnExport) btnExport.addEventListener('click',function(){
    var btn=this;btn.disabled=true;btn.textContent='Exportiere...';
    var fd=new FormData();fd.append('api','export_all');
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(res){
        btn.disabled=false;btn.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV';
        if(!res.devices||!res.devices.length){alert('Keine Daten');return}
        var tm={scanner:'Scanner',kopfhoerer:'Kopfhörer',ladegeraet:'Ladegerät'};
        var headers=['Barcode','Seriennummer','Gerätenummer','Teilenummer','Gerätetyp','Modell','Hersteller','Status','Defekt'];
        if(isSuperadmin)headers.push('Mitarbeiter');
        headers.push('Notizen','Erfasst','Aktualisiert');
        var csv=headers.join(';')+'\n';
        res.devices.forEach(function(d){
            var row=[(d.barcode||''),(d.serial_number||''),(d.geraetenummer||''),(d.part_number||''),(tm[d.device_type]||d.device_type),(d.model||''),(d.manufacturer||''),(d.status||''),(d.defect_category||'')];
            if(isSuperadmin)row.push(d.emp_vorname?d.emp_vorname+' '+d.emp_nachname+' ('+d.emp_pnr+')':'');
            row.push('"'+(d.notes||'').replace(/"/g,'""')+'"',(d.created_at||''),(d.updated_at||''));
            csv+=row.join(';')+'\n';
        });
        var blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8;'});var url=URL.createObjectURL(blob);var a=document.createElement('a');a.href=url;a.download='scanbase_export_'+new Date().toISOString().slice(0,10)+'.csv';document.body.appendChild(a);a.click();document.body.removeChild(a);URL.revokeObjectURL(url);
    });
});

// === Globale Suche ===
(function(){
    var input=document.getElementById('globalSearchInput');
    var box=document.getElementById('gsResults');
    var wrap=document.getElementById('globalSearch');
    if(!input||!box)return;
    var timer=null;
    function esc(s){return (s==null?'':String(s)).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
    function gotoPanel(panel){
        var btn=document.querySelector('.sb-item[data-panel="'+panel+'"]');
        if(btn)btn.click();
    }
    function hide(){box.classList.remove('show');box.innerHTML=''}
    function render(data){
        var h='';
        if(data.devices&&data.devices.length){
            h+='<div class="gs-group-title">Ger\u00E4te</div>';
            data.devices.forEach(function(d){
                var sub=[typeLabel(d.device_type),(d.model||''),(d.serial_number||'')].filter(Boolean).join(' \u00B7 ');
                h+='<a href="#" class="gs-item" data-kind="device" data-q="'+esc(d.barcode)+'">'
                    +'<span class="type-badge '+typeCls(d.device_type)+'">'+typeLabel(d.device_type)+'</span>'
                    +'<span class="gs-item-main"><span class="gs-item-title">'+esc(d.barcode)+'</span><span class="gs-item-sub">'+esc(sub)+'</span></span>'
                    +'<span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span></a>';
            });
        }
        if(data.zones&&data.zones.length){
            h+='<div class="gs-group-title">Zonen</div>';
            data.zones.forEach(function(z){
                h+='<a href="defekt_uebersicht.php?zone='+encodeURIComponent(z.id)+'" class="gs-item">'
                    +'<span class="gs-zone-code">'+esc(z.code)+'</span>'
                    +'<span class="gs-item-main"><span class="gs-item-title">'+esc(z.name)+'</span><span class="gs-item-sub">Defekte dieser Zone anzeigen</span></span></a>';
            });
        }
        if(!h){h='<div class="gs-empty">Keine Treffer</div>'}
        box.innerHTML=h;
        box.classList.add('show');
        box.querySelectorAll('.gs-item[data-kind="device"]').forEach(function(a){
            a.addEventListener('click',function(ev){
                ev.preventDefault();
                gotoPanel('geraete');
                var ds=document.getElementById('deviceSearch');
                if(ds){ds.value=this.dataset.q;ds.dispatchEvent(new Event('input'))}
                hide();input.value='';
            });
        });
    }
    input.addEventListener('input',function(){
        clearTimeout(timer);
        var q=this.value.trim();
        if(q.length<2){hide();return}
        timer=setTimeout(function(){
            var fd=new FormData();fd.append('api','global_search');fd.append('q',q);
            fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(data){
                render(data||{});
            }).catch(function(){hide()});
        },220);
    });
    input.addEventListener('keydown',function(e){if(e.key==='Escape'){hide();this.blur()}});
    document.addEventListener('click',function(e){if(wrap&&!wrap.contains(e.target))hide()});
})();
