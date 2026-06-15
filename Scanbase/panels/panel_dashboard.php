<?php
// panels/panel_dashboard.php
// Erwartet: alle Stats-Variablen aus includes/stats.php verfügbar
?>
<div class="panel active" id="panel-dashboard">
<div style="display:flex;align-items:center;justify-content:space-between">
    <div><div class="page-title">Dashboard</div><div class="page-sub">Alle Kennzahlen auf einen Blick · <?= date('d.m.Y H:i') ?></div></div>
    <button class="btn-export" id="btnExport"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV</button>
</div>

<?php
// === Aktions-Center: wichtigste Hinweise gebündelt (nur lesend) ===
$acItems = [];
if (!empty($hasWarning)) {
    $low = [];
    if (!empty($warnScanner)) $low[] = 'Scanner';
    if (!empty($warnKopfhoerer)) $low[] = 'Kopfhörer';
    if (!empty($warnLadegeraet)) $low[] = 'Ladegerät';
    $acItems[] = ['cls'=>'ac-red','val'=>count($low),'label'=>'Niedriger Bestand','sub'=>implode(', ', $low),'href'=>'lagerbestand.php','ico'=>'<path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>'];
}
if (!empty($repPipelineOverdue)) {
    $acItems[] = ['cls'=>'ac-amber','val'=>$repPipelineOverdue,'label'=>'Überfällige Reparaturen','sub'=>'länger als 14 Tage','href'=>'lagerbestand.php','ico'=>'<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'];
}
if (!empty($scannerOhneZone)) {
    $acItems[] = ['cls'=>'ac-amber','val'=>$scannerOhneZone,'label'=>'Scanner ohne Zone','sub'=>'Zone fehlt','href'=>'scanner_zonen.php','ico'=>'<path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/>'];
}
if (!empty($neu)) {
    $acItems[] = ['cls'=>'ac-teal','val'=>$neu,'label'=>'Neue Geräte','sub'=>'im Wareneingang','href'=>'lagerbestand.php','ico'=>'<path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/>'];
}
?>
<div class="section-title">Aktions-Center</div>
<div class="action-center">
    <?php if (empty($acItems)): ?>
    <div class="ac-card ac-ok">
        <div class="ac-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div>
        <div><div class="ac-label">Alles im grünen Bereich</div><div class="ac-sub">Keine offenen Hinweise</div></div>
    </div>
    <?php else: foreach ($acItems as $ac): ?>
    <a class="ac-card <?= $ac['cls'] ?>" href="<?= $ac['href'] ?>">
        <div class="ac-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><?= $ac['ico'] ?></svg></div>
        <div><div class="ac-val"><?= (int)$ac['val'] ?></div><div class="ac-label"><?= htmlspecialchars($ac['label']) ?></div><div class="ac-sub"><?= htmlspecialchars($ac['sub']) ?></div></div>
    </a>
    <?php endforeach; endif; ?>
</div>

<div class="section-title">Status-Übersicht</div>
<div class="stats-grid">
    <div class="stat-card c-blue" data-status="alle"><div class="stat-label">Gesamt</div><div class="stat-value"><?= $total ?></div><div class="stat-sub">Geräte</div></div>
    <div class="stat-card c-teal" data-status="neu"><div class="stat-label">Neu</div><div class="stat-value"><?= $neu ?></div><div class="stat-sub">Ungenutzt</div></div>
    <div class="stat-card c-green" data-status="lager"><div class="stat-label">Lager</div><div class="stat-value"><?= $lager ?></div><div class="stat-sub">Verfügbar</div></div>
    <div class="stat-card c-indigo" data-status="einsatz"><div class="stat-label">Einsatz</div><div class="stat-value"><?= $einsatz ?></div><div class="stat-sub">Aktiv</div></div>
    <div class="stat-card c-amber" data-status="reparatur"><div class="stat-label">Reparatur</div><div class="stat-value"><?= $reparatur ?></div><div class="stat-sub">Beim Hersteller</div></div>
    <div class="stat-card c-red" data-status="defekt"><div class="stat-label">Defekt</div><div class="stat-value"><?= $defekt ?></div><div class="stat-sub">Gemeldet</div></div>
    <div class="stat-card c-slate" data-status="ausgemustert"><div class="stat-label">Ausgemustert</div><div class="stat-value"><?= $ausgemustert ?></div><div class="stat-sub"><?= $retireRate ?>%</div></div>
</div>
<div class="device-panel" id="devicePanel"><div class="card"><div class="card-h"><h3 id="panelTitle">Geräte</h3><button class="panel-close" id="panelClose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div><div id="panelBody"></div></div></div>

<div class="section-title">Bestand &amp; Verfügbarkeit</div>
<div class="grid-3">
    <div class="card"><div class="card-h"><h3>Gerätetypen</h3></div><div class="card-b">
        <div style="font-size:11px;font-weight:700;color:var(--text-sec);text-transform:uppercase;letter-spacing:.5px;margin:0 0 8px">Geräte nach Typ</div>
        <div class="type-bar"><?php if($scannerCount):?><div class="type-seg" style="width:<?=round($scannerCount/$total*100)?>%;background:#2563eb"><?=$scannerCount?></div><?php endif;?><?php if($kopfhoererCount):?><div class="type-seg" style="width:<?=round($kopfhoererCount/$total*100)?>%;background:#7c3aed"><?=$kopfhoererCount?></div><?php endif;?><?php if($ladegeraetCount):?><div class="type-seg" style="width:<?=round($ladegeraetCount/$total*100)?>%;background:#d97706"><?=$ladegeraetCount?></div><?php endif;?></div>
        <div class="type-legend"><div class="type-leg"><div class="type-dot" style="background:#2563eb"></div>Scanner</div><div class="type-leg"><div class="type-dot" style="background:#7c3aed"></div>Kopfhörer</div><div class="type-leg"><div class="type-dot" style="background:#d97706"></div>Ladegerät</div></div>
        <?php
        $stColors=['neu'=>'#0d9488','lager'=>'var(--green)','einsatz'=>'var(--primary)','reparatur'=>'var(--amber)','defekt'=>'var(--red)','ausgemustert'=>'var(--slate)'];
        $stLbl=['neu'=>'Neu','lager'=>'Lager','einsatz'=>'Einsatz','reparatur'=>'Reparatur','defekt'=>'Defekt','ausgemustert'=>'Ausgemustert'];
        $typeNames=['scanner'=>'Scanner','kopfhoerer'=>'Kopfhörer','ladegeraet'=>'Ladegerät'];
        $sbtByType=[]; $maxSBT=1;
        foreach($statusByType as $row){ $sbtByType[$row['device_type']][]=$row; if((int)$row['cnt']>$maxSBT)$maxSBT=(int)$row['cnt']; }
        ?>
        <div style="font-size:11px;font-weight:700;color:var(--text-sec);text-transform:uppercase;letter-spacing:.5px;margin:18px 0 10px">Status je Gerätetyp</div>
        <?php foreach($typeNames as $tk=>$tname): if(empty($sbtByType[$tk])) continue; ?>
        <div style="margin:0 0 14px">
            <div style="font-size:12px;font-weight:800;color:var(--text);margin:0 0 6px"><?= $tname ?></div>
            <?php foreach($sbtByType[$tk] as $row): $pct=round((int)$row['cnt']/$maxSBT*100); $col=$stColors[$row['status']]??'var(--text-muted)'; ?>
            <div style="display:flex;align-items:center;gap:8px;margin:0 0 5px">
                <div style="width:88px;font-size:11px;font-weight:600;color:var(--text-sec);flex-shrink:0"><?= $stLbl[$row['status']] ?? $row['status'] ?></div>
                <div style="flex:1;height:14px;background:var(--border-light);border-radius:5px;overflow:hidden"><div style="height:100%;width:<?= max($pct,3) ?>%;background:<?= $col ?>;border-radius:5px"></div></div>
                <span style="font-size:12px;font-weight:800;min-width:22px;text-align:right"><?= (int)$row['cnt'] ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div></div>
    <div class="card"><div class="card-h"><h3>Kennzahlen</h3></div><div class="card-b">
        <div class="hbar"><div class="hbar-top"><span class="hbar-name">Aktiv-Quote</span><span class="hbar-val" style="color:var(--green)"><?=$activeRate?>%</span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=$activeRate?>%;background:var(--green)"></div></div></div>
        <div class="hbar"><div class="hbar-top"><span class="hbar-name">Defekt-Quote</span><span class="hbar-val" style="color:var(--red)"><?=$defectRate?>%</span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=$defectRate?>%;background:var(--red)"></div></div></div>
        <div class="hbar"><div class="hbar-top"><span class="hbar-name">Ausmusterung</span><span class="hbar-val" style="color:var(--slate)"><?=$retireRate?>%</span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=$retireRate?>%;background:var(--slate)"></div></div></div>
        <div style="margin:14px 0 0"><div class="mini-grid"><div class="mini-item"><div class="mini-val" style="color:var(--primary)"><?=$totalSwaps?></div><div class="mini-label">Tausch</div></div><div class="mini-item"><div class="mini-val" style="color:var(--green)"><?=$todayAct?></div><div class="mini-label">Heute</div></div><div class="mini-item"><div class="mini-val" style="color:var(--amber)"><?=$weekAct?></div><div class="mini-label">Woche</div></div><div class="mini-item"><div class="mini-val" style="color:var(--purple)"><?=$totalAct?></div><div class="mini-label">Gesamt</div></div></div></div>
    </div></div>
    <div class="card"><div class="card-h"><h3>Verfügbarkeit</h3><span><?=$verfuegbarPct?>%</span></div><div class="card-b">
        <?php $ringColor=$verfuegbarPct>=80?'var(--green)':($verfuegbarPct>=50?'var(--amber)':'var(--red)');?>
        <div style="text-align:center;margin:0 0 12px"><div style="position:relative;width:110px;height:110px;margin:0 auto"><svg viewBox="0 0 120 120" style="transform:rotate(-90deg)"><circle cx="60" cy="60" r="50" fill="none" stroke="var(--border-light)" stroke-width="12"/><circle cx="60" cy="60" r="50" fill="none" stroke="<?=$ringColor?>" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?=round($verfuegbarPct*3.14)?> 314"/></svg><div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center"><div style="font-size:24px;font-weight:800;color:<?=$ringColor?>"><?=$verfuegbarPct?>%</div></div></div></div>
        <div style="display:flex;gap:6px"><?php foreach(['lager'=>['Lager','var(--green)',$lager],'einsatz'=>['Einsatz','var(--primary)',$einsatz],'defekt'=>['Defekt','var(--red)',$defekt],'reparatur'=>['Rep.','var(--amber)',$reparatur]] as $k=>$v):?><div style="flex:1;text-align:center;padding:8px;background:var(--surface-hover);border-radius:6px"><div style="font-size:14px;font-weight:800;color:<?=$v[1]?>"><?=$v[2]?></div><div style="font-size:9px;color:var(--text-muted)"><?=$v[0]?></div></div><?php endforeach;?></div>
    </div></div>
</div>

<div class="grid-3">
    <div class="card">
        <div class="card-h"><h3>Lager-Reichweite</h3><span>So viele Wochen reicht der Lagerbestand beim aktuellen Defekt-Tempo</span></div>
        <div class="card-b">
            <?php
            $rwScannerColor = $reichweiteScanner <= 3 ? 'var(--red)' : ($reichweiteScanner <= 6 ? 'var(--amber)' : 'var(--green)');
            $rwKhColor = $reichweiteKh <= 3 ? 'var(--red)' : ($reichweiteKh <= 6 ? 'var(--amber)' : 'var(--green)');
            $rwScannerLabel = $reichweiteScanner >= 999 ? 'Keine Defekte' : $reichweiteScanner . ' Wochen';
            $rwKhLabel = $reichweiteKh >= 999 ? 'Keine Defekte' : $reichweiteKh . ' Wochen';
            ?>
            <div style="display:flex;gap:12px;margin:0 0 16px">
                <div style="flex:1;text-align:center;padding:16px;background:var(--primary-light);border-radius:10px">
                    <div style="font-size:11px;color:var(--primary-dark);font-weight:600;margin:0 0 4px">Scanner</div>
                    <div style="font-size:28px;font-weight:800;color:<?= $rwScannerColor ?>"><?= $reichweiteScanner >= 999 ? '∞' : $reichweiteScanner ?></div>
                    <div style="font-size:12px;color:var(--text-muted)"><?= $rwScannerLabel ?></div>
                </div>
                <div style="flex:1;text-align:center;padding:16px;background:var(--purple-light);border-radius:10px">
                    <div style="font-size:11px;color:var(--purple-dark);font-weight:600;margin:0 0 4px">Kopfhörer</div>
                    <div style="font-size:28px;font-weight:800;color:<?= $rwKhColor ?>"><?= $reichweiteKh >= 999 ? '∞' : $reichweiteKh ?></div>
                    <div style="font-size:12px;color:var(--text-muted)"><?= $rwKhLabel ?></div>
                </div>
            </div>
            <div style="font-size:12px;color:var(--text-muted);padding:10px 14px;background:var(--surface-hover);border-radius:8px">
                <div style="display:flex;justify-content:space-between;margin:0 0 4px"><span>Defekte/Woche (Scanner):</span><span style="font-weight:700"><?= $defScannerPerWeek ?></span></div>
                <div style="display:flex;justify-content:space-between;margin:0 0 4px"><span>Defekte/Woche (Kopfhörer):</span><span style="font-weight:700"><?= $defKhPerWeek ?></span></div>
                <div style="display:flex;justify-content:space-between"><span>Im Lager (Scanner / KH):</span><span style="font-weight:700"><?= $lagerScanner ?> / <?= $lagerKopfhoerer ?></span></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-h"><h3>Reparatur-Dauer</h3><span>Letzte 6 Monate</span></div>
        <div class="card-b">
            <div style="text-align:center;margin:0 0 16px">
                <div style="font-size:36px;font-weight:800;color:<?= $repDauer > 14 ? 'var(--red)' : ($repDauer > 7 ? 'var(--amber)' : 'var(--green)') ?>"><?= $repDauer ?: '–' ?></div>
                <div style="font-size:13px;color:var(--text-muted)">Tage Ø bis Reparatur/Ausmusterung</div>
            </div>
            <?php if (!empty($wartend)): ?>
            <div style="font-size:13px;font-weight:700;margin:0 0 8px">Aktuell wartend</div>
            <?php foreach ($wartend as $w):
                $wColor = $w['tage'] > 14 ? 'var(--red)' : ($w['tage'] > 7 ? 'var(--amber)' : 'var(--text-sec)');
                $tCls = $w['device_type']==='scanner'?'type-scanner':($w['device_type']==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
            ?>
            <div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--border-light)">
                <span class="type-badge <?= $tCls ?>"><?= $w['device_type']==='scanner'?'Scanner':($w['device_type']==='kopfhoerer'?'KH':'LG') ?></span>
                <div style="flex:1"><span style="font-size:12px;font-weight:700"><?= htmlspecialchars($w['barcode']) ?></span> <span style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($w['model'] ?? '') ?></span></div>
                <span style="font-size:13px;font-weight:800;color:<?= $wColor ?>"><?= $w['tage'] ?> Tage</span>
            </div>
            <?php endforeach; ?>
            <?php else: ?>
            <div style="text-align:center;padding:12px;background:var(--green-light);border-radius:8px"><span style="color:var(--green-dark);font-weight:600;font-size:13px">Keine Geräte warten auf Reparatur</span></div>
            <?php endif; ?>
        </div>
    </div>

</div>

<div class="section-title">Defekte &amp; Auswertung</div>
<div class="grid-2">
    <div class="card"><div class="card-h"><h3>Defekt-Kategorien</h3><span><?= count($defectStats) ?> Kategorien</span></div><div class="card-b"><?php if(empty($defectStats)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Defekte erfasst</div><?php else:$maxDef=max(array_column($defectStats,'cnt'));foreach($defectStats as $ds):?><div class="hbar"><div class="hbar-top"><span class="hbar-name"><?=htmlspecialchars($ds['defect_category'])?></span><span class="hbar-val" style="color:var(--red)"><?=$ds['cnt']?></span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=round($ds['cnt']/$maxDef*100)?>%;background:var(--red)"></div></div></div><?php endforeach;endif;?></div></div>
    <div class="card"><div class="card-h"><h3>Aktionen-Verteilung</h3><span><?= $totalAct ?> gesamt</span></div><div class="card-b"><?php if(empty($actionStats)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Aktionen</div><?php else:$maxAct=max(array_column($actionStats,'cnt'));$actColors=['Tausch'=>'var(--red)','Angelegt'=>'var(--green)','Repariert'=>'#047857','Ausgabe'=>'var(--primary)','Ausgemustert'=>'var(--slate)','Rückgabe'=>'var(--amber)'];foreach($actionStats as $as):$col=$actColors[$as['action']]??'var(--text-muted)';?><div class="hbar"><div class="hbar-top"><span class="hbar-name"><?=htmlspecialchars($as['action'])?></span><span class="hbar-val" style="color:<?=$col?>"><?=$as['cnt']?></span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=round($as['cnt']/$maxAct*100)?>%;background:<?=$col?>"></div></div></div><?php endforeach;endif;?></div></div>
</div>

<div class="card">
    <div class="card-h"><h3>Defekte pro Zone</h3><span><?= count($defectsByZone) ?> Zonen</span></div>
    <div class="card-b">
        <?php if (empty($defectsByZone)): ?>
            <div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Defekte pro Zone erfasst</div>
        <?php else: foreach ($defectsByZone as $dz): $pct = round((int)$dz['cnt'] / $maxDefZone * 100); ?>
            <div class="hbar">
                <div class="hbar-top">
                    <span class="hbar-name"><a href="defekt_uebersicht.php?zone=<?= (int)$dz['id'] ?>" style="color:inherit;text-decoration:none"><?= htmlspecialchars($dz['name']) ?> <span style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($dz['code']) ?></span></a></span>
                    <span class="hbar-val" style="color:var(--red)"><?= (int)$dz['cnt'] ?></span>
                </div>
                <div class="hbar-track"><div class="hbar-fill" style="width:<?= max($pct,2) ?>%;background:var(--red)"></div></div>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-h"><h3>Defekte pro Hersteller</h3><span><?= count($defectsByManufacturer) ?> Hersteller</span></div>
    <div class="card-b">
        <?php if (empty($defectsByManufacturer)): ?>
            <div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine defekten Geräte</div>
        <?php else: foreach ($defectsByManufacturer as $m): $pct = round((int)$m['cnt'] / $maxDefMfr * 100); ?>
            <div class="hbar">
                <div class="hbar-top"><span class="hbar-name"><?= htmlspecialchars($m['manufacturer']) ?></span><span class="hbar-val" style="color:var(--red)"><?= (int)$m['cnt'] ?></span></div>
                <div class="hbar-track"><div class="hbar-fill" style="width:<?= max($pct,2) ?>%;background:var(--red)"></div></div>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<div class="grid-2">
    <div class="card"><div class="card-h"><h3>Defekte pro Woche</h3><span>Letzte 8 Wochen</span></div><div class="card-b"><?php if(array_sum(array_column($defWeekBars,'cnt'))===0):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Defekte im Zeitraum</div><?php else:?><div class="bar-chart" style="height:110px"><?php foreach($defWeekBars as $bar):$pct=$maxDefWeek>0?round($bar['cnt']/$maxDefWeek*100):0;?><div class="bar-col"><span class="bar-val"><?=$bar['cnt']?:''?></span><div class="bar-fill" style="height:<?=max($pct,2)?>%;background:var(--red)"></div><span class="bar-label"><?=$bar['label']?></span></div><?php endforeach;?></div><?php endif;?></div></div>
    <div class="card"><div class="card-h"><h3>Anfälligste Modelle</h3><span>Top 5</span></div><div class="card-bc"><?php if(empty($defectModels)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Daten</div><?php else:foreach($defectModels as $i=>$dm):?><div class="model-item"><div class="model-rank" style="background:<?=$i===0?'var(--red-light)':($i===1?'var(--amber-light)':'var(--border-light)')?>;color:<?=$i===0?'var(--red-dark)':($i===1?'var(--amber-dark)':'var(--text-sec)')?>"><?=$i+1?></div><div style="flex:1"><div style="font-size:13px;font-weight:700"><?=htmlspecialchars($dm['model'])?></div><div style="font-size:12px;color:var(--text-muted)"><?=htmlspecialchars($dm['manufacturer']??'–')?></div></div><div style="font-size:14px;font-weight:800;color:var(--red)"><?=$dm['cnt']?>x</div></div><?php endforeach;endif;?></div></div>
</div>

<div class="section-title">Trends &amp; Aktivität</div>
<div class="grid-2">
    <div class="card">
        <div class="card-h"><h3>Defekt-Trend</h3><span>Diesen Monat vs. Vormonat</span></div>
        <div class="card-b">
            <?php
            // Mehr Defekte = schlecht (rot), weniger = gut (grün)
            $trendColor = $defTrendDiff > 0 ? 'var(--red)' : ($defTrendDiff < 0 ? 'var(--green)' : 'var(--text-muted)');
            $trendArrow = $defTrendDiff > 0 ? '▲' : ($defTrendDiff < 0 ? '▼' : '■');
            ?>
            <div style="text-align:center;margin:0 0 14px">
                <div style="font-size:42px;font-weight:800;color:var(--text)"><?= $defThisMonth ?></div>
                <div style="font-size:13px;color:var(--text-muted)">Defektmeldungen diesen Monat</div>
            </div>
            <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin:0 0 14px">
                <span style="font-size:18px;font-weight:800;color:<?= $trendColor ?>"><?= $trendArrow ?></span>
                <span style="font-size:18px;font-weight:800;color:<?= $trendColor ?>"><?= $defTrendDiff > 0 ? '+' : '' ?><?= $defTrendDiff ?></span>
                <span style="font-size:13px;color:var(--text-muted)">(<?= $defTrendPct > 0 ? '+' : '' ?><?= $defTrendPct ?>%) ggü. Vormonat</span>
            </div>
            <div style="display:flex;gap:8px">
                <div style="flex:1;text-align:center;padding:10px;background:var(--surface-hover);border-radius:8px"><div style="font-size:18px;font-weight:800;color:var(--red)"><?= $defThisMonth ?></div><div style="font-size:11px;color:var(--text-muted)">Aktueller Monat</div></div>
                <div style="flex:1;text-align:center;padding:10px;background:var(--surface-hover);border-radius:8px"><div style="font-size:18px;font-weight:800;color:var(--text-sec)"><?= $defLastMonth ?></div><div style="font-size:11px;color:var(--text-muted)">Vormonat</div></div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-h"><h3>Aktivste Zonen</h3><span>Nach Aktivitäten</span></div>
        <div class="card-b">
            <?php if (empty($activeZones)): ?>
                <div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Daten</div>
            <?php else: foreach ($activeZones as $az): $pct = round((int)$az['cnt'] / $maxActZone * 100); ?>
                <div class="hbar">
                    <div class="hbar-top"><span class="hbar-name"><?= htmlspecialchars($az['name']) ?> <span style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($az['code']) ?></span></span><span class="hbar-val" style="color:var(--primary)"><?= (int)$az['cnt'] ?></span></div>
                    <div class="hbar-track"><div class="hbar-fill" style="width:<?= max($pct,2) ?>%;background:var(--primary)"></div></div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-h"><h3>Reparatur-Pipeline</h3><span><?= $repPipelineCount ?> beim Hersteller<?= $repPipelineOverdue ? ' · ' . $repPipelineOverdue . ' überfällig' : '' ?></span></div>
        <div class="card-b">
            <?php if (empty($repPipeline)): ?>
                <div style="text-align:center;padding:12px;background:var(--green-light);border-radius:8px"><span style="color:var(--green-dark);font-weight:600;font-size:13px">Keine Geräte in Reparatur</span></div>
            <?php else: foreach ($repPipeline as $rp):
                $rpColor = $rp['tage'] > 14 ? 'var(--red)' : ($rp['tage'] > 7 ? 'var(--amber)' : 'var(--text-sec)');
                $rpCls = $rp['device_type']==='scanner'?'type-scanner':($rp['device_type']==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
            ?>
            <div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--border-light)">
                <span class="type-badge <?= $rpCls ?>"><?= $rp['device_type']==='scanner'?'Scanner':($rp['device_type']==='kopfhoerer'?'KH':'LG') ?></span>
                <div style="flex:1;min-width:0"><span style="font-size:12px;font-weight:700"><?= htmlspecialchars($rp['barcode']) ?></span> <span style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($rp['model'] ?? '') ?></span></div>
                <?php if ($rp['tage'] > 14): ?><span class="status-pill status-defekt" style="font-size:9px">überfällig</span><?php endif; ?>
                <span style="font-size:13px;font-weight:800;color:<?= $rpColor ?>"><?= (int)$rp['tage'] ?> Tage</span>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-h"><h3>Letzte Aktivitäten</h3><span>Aktuellste <?= count($recentAct) ?></span></div>
        <div class="card-b" style="max-height:380px;overflow-y:auto">
            <?php if (empty($recentAct)): ?>
                <div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Aktivitäten</div>
            <?php else: foreach ($recentAct as $ra):
                $raCls = $ra['device_type']==='scanner'?'type-scanner':($ra['device_type']==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                $raTl = $ra['device_type']==='scanner'?'Scanner':($ra['device_type']==='kopfhoerer'?'KH':'LG');
            ?>
            <div style="display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid var(--border-light)">
                <span class="act-badge act-<?= htmlspecialchars($ra['action']) ?>"><?= htmlspecialchars($ra['action']) ?></span>
                <div style="flex:1;min-width:0"><span style="font-size:12px;font-weight:700"><?= htmlspecialchars($ra['barcode']) ?></span> <span style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($ra['model'] ?? '') ?></span></div>
                <span class="type-badge <?= $raCls ?>" style="font-size:9px"><?= $raTl ?></span>
                <span style="font-size:10px;color:var(--text-muted);white-space:nowrap"><?= date('d.m H:i', strtotime($ra['created_at'])) ?></span>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>
</div>
