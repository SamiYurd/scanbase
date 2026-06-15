<?php
// panels/panel_mitarbeiter.php
// Nur für Superadmin
if ($_SESSION['user_role'] !== 'superadmin') return;
?>
<div class="panel" id="panel-mitarbeiter">
<div class="page-title">Mitarbeiter</div>
<div class="page-sub">Mitarbeiter suchen und zugewiesene Geräte anzeigen</div>
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:0 0 20px">
    <div class="emp-stat-card" data-cat="gesamt" style="text-align:center;padding:14px;background:var(--primary-light);border-radius:8px;cursor:pointer;transition:all .2s;border:2px solid transparent"><div style="font-size:20px;font-weight:800;color:var(--primary-dark)"><?=$totalEmployees?></div><div style="font-size:11px;color:var(--primary-dark);font-weight:600">Gesamt</div></div>
    <div class="emp-stat-card" data-cat="mit_geraeten" style="text-align:center;padding:14px;background:var(--green-light);border-radius:8px;cursor:pointer;transition:all .2s;border:2px solid transparent"><div style="font-size:20px;font-weight:800;color:var(--green-dark)"><?=$empWithDevices?></div><div style="font-size:11px;color:var(--green-dark);font-weight:600">Mit Geräten</div></div>
    <div class="emp-stat-card" data-cat="ohne_geraete" style="text-align:center;padding:14px;background:var(--amber-light);border-radius:8px;cursor:pointer;transition:all .2s;border:2px solid transparent"><div style="font-size:20px;font-weight:800;color:var(--amber-dark)"><?=$empWithoutDevices?></div><div style="font-size:11px;color:var(--amber-dark);font-weight:600">Ohne Geräte</div></div>
    <div class="emp-stat-card" data-cat="geraete_ohne_ma" style="text-align:center;padding:14px;background:var(--red-light);border-radius:8px;cursor:pointer;transition:all .2s;border:2px solid transparent"><div style="font-size:20px;font-weight:800;color:var(--red-dark)"><?=$devicesNoEmp?></div><div style="font-size:11px;color:var(--red-dark);font-weight:600">Geräte ohne MA</div></div>
</div>

<div id="empCatPanel" style="display:none;margin:0 0 20px">
    <div class="card">
        <div class="card-h"><h3 id="empCatTitle">Details</h3><button class="panel-close" id="empCatClose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div>
        <div id="empCatBody"></div>
    </div>
</div>
<div class="search-wrap"><input type="text" class="search-input" id="empSearch" placeholder="Name oder Personalnummer suchen..."><div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div></div>
<div id="empSearchResults"></div>

<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin:24px 0 0">
    <div class="card"><div class="card-h"><h3>Geräte pro Mitarbeiter</h3></div><div class="card-bc">
        <?php if(empty($topDeviceHolders)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Zuweisungen</div><?php else:foreach($topDeviceHolders as $h):?><div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border-light)"><div style="width:28px;height:28px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff;flex-shrink:0"><?=strtoupper(substr($h['vorname'],0,1).substr($h['nachname'],0,1))?></div><div style="flex:1"><div style="font-size:12px;font-weight:700"><?=htmlspecialchars($h['vorname'].' '.$h['nachname'])?></div><div style="font-size:10px;color:var(--text-muted)"><?=htmlspecialchars($h['personalnummer'])?></div></div><div style="display:flex;gap:3px"><?php if($h['scanner_cnt']>0):?><span class="type-badge type-scanner"><?=$h['scanner_cnt']?>x S</span><?php endif;?><?php if($h['kh_cnt']>0):?><span class="type-badge type-kopfhoerer"><?=$h['kh_cnt']?>x K</span><?php endif;?></div></div><?php endforeach;endif;?>
    </div></div>

    <div class="card"><div class="card-h"><h3>Meiste Defekte / Tausch</h3><span style="color:var(--red)">Top 8</span></div><div class="card-bc">
        <?php if(empty($topDefectEmployees)):?>
            <div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Daten</div>
        <?php else:
            $maxEmpDef = max(array_column($topDefectEmployees, 'defect_count'));
            foreach($topDefectEmployees as $i => $td):
                $pct = round($td['defect_count'] / $maxEmpDef * 100);
                $rankBg = $i===0 ? 'var(--red-light)' : ($i===1 ? 'var(--amber-light)' : ($i===2 ? 'var(--amber-light)' : 'var(--border-light)'));
                $rankColor = $i===0 ? 'var(--red-dark)' : ($i===1 ? 'var(--amber-dark)' : ($i===2 ? 'var(--amber-dark)' : 'var(--text-sec)'));
        ?>
            <div style="margin:0 0 10px">
                <div style="display:flex;align-items:center;gap:8px;margin:0 0 4px">
                    <div style="width:22px;height:22px;border-radius:5px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;flex-shrink:0;background:<?=$rankBg?>;color:<?=$rankColor?>"><?=$i+1?></div>
                    <div style="flex:1;min-width:0">
                        <span style="font-size:12px;font-weight:700"><?=htmlspecialchars($td['vorname'].' '.$td['nachname'])?></span>
                        <span style="font-size:10px;color:var(--text-muted);margin-left:4px"><?=htmlspecialchars($td['personalnummer'])?></span>
                    </div>
                    <div style="display:flex;gap:4px;flex-shrink:0">
                        <?php if($td['scanner_defects']>0):?><span style="font-size:10px;font-weight:700;color:var(--primary);background:var(--primary-light);padding:1px 6px;border-radius:4px"><?=$td['scanner_defects']?>x S</span><?php endif;?>
                        <?php if($td['kh_defects']>0):?><span style="font-size:10px;font-weight:700;color:var(--purple);background:var(--purple-light);padding:1px 6px;border-radius:4px"><?=$td['kh_defects']?>x K</span><?php endif;?>
                    </div>
                    <span style="font-size:13px;font-weight:800;color:var(--red);min-width:28px;text-align:right"><?=$td['defect_count']?>x</span>
                </div>
                <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden"><div style="height:100%;width:<?=$pct?>%;background:var(--red);border-radius:3px;transition:width .8s ease"></div></div>
            </div>
        <?php endforeach;endif;?>
    </div></div>

    <div class="card"><div class="card-h"><h3>Noch nicht ausgestattet</h3></div><div class="card-bc">
        <?php if(empty($empNoDevices)):?><div style="text-align:center;padding:16px;background:var(--green-light);border-radius:6px"><span style="color:var(--green-dark);font-weight:600;font-size:13px">Alle Mitarbeiter haben Geräte</span></div><?php else:foreach($empNoDevices as $ne):?><div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border-light)"><div style="width:28px;height:28px;background:var(--amber-light);border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:var(--amber-dark);flex-shrink:0"><?=strtoupper(substr($ne['vorname'],0,1).substr($ne['nachname'],0,1))?></div><div style="flex:1"><div style="font-size:12px;font-weight:700"><?=htmlspecialchars($ne['vorname'].' '.$ne['nachname'])?></div><div style="font-size:10px;color:var(--text-muted)"><?=htmlspecialchars($ne['personalnummer'])?></div></div><span style="font-size:10px;font-weight:600;color:var(--amber);background:var(--amber-light);padding:2px 8px;border-radius:4px">Offen</span></div><?php endforeach;endif;?>
    </div></div>
</div>
</div>
