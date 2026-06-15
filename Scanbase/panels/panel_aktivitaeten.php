<?php
// panels/panel_aktivitaeten.php
?>
<div class="panel" id="panel-aktivitaeten">
<div class="page-title">Aktivitäten</div>
<div class="page-sub">Tages-Zusammenfassung und Verlauf</div>

<?php if ($todayTotal > 0): ?>
<div class="card" style="margin:0 0 20px">
    <div class="card-h"><h3>Heute im Überblick</h3><span><?= date('d.m.Y') ?> · <?= $todayTotal ?> Aktionen</span></div>
    <div class="card-b">
        <?php
        $actColorsHeute = ['Tausch'=>['var(--red-light)','var(--red-dark)','var(--red)'],'Angelegt'=>['var(--green-light)','var(--green-dark)','var(--green)'],'Ausgabe'=>['var(--primary-light)','var(--primary-dark)','var(--primary)'],'Repariert'=>['#ecfdf5','#065f46','#047857'],'Ausgemustert'=>['var(--slate-light)','#475569','var(--slate)'],'Rückgabe'=>['var(--amber-light)','var(--amber-dark)','var(--amber)']];
        ?>
        <div style="display:grid;grid-template-columns:repeat(<?= min(count($todaySummary), 5) ?>,1fr);gap:10px">
            <?php foreach($todaySummary as $ts):
                $col = $actColorsHeute[$ts['action']] ?? ['var(--border-light)','var(--text-sec)','var(--text-muted)'];
            ?>
            <div class="act-stat-card" data-action="<?= htmlspecialchars($ts['action']) ?>" style="padding:14px;background:<?=$col[0]?>;border-radius:8px;text-align:center;cursor:pointer;transition:all .2s;border:2px solid transparent">
                <div style="font-size:22px;font-weight:800;color:<?=$col[1]?>"><?= $ts['cnt'] ?></div>
                <div style="font-size:12px;color:<?=$col[1]?>;font-weight:600"><?= htmlspecialchars($ts['action']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="margin:14px 0 0;padding:12px 14px;background:var(--surface-hover);border-radius:8px;font-size:12px;color:var(--text-sec);text-align:center">
            <?php
            $diff = $todayTotal - ($weekAct - $todayAct) / 6;
            if ($diff > 2) echo '<span style="color:var(--amber-dark);font-weight:700">Mehr Aktivität als üblich</span> (' . round($diff,1) . ' über Tagesdurchschnitt)';
            elseif ($diff < -2) echo '<span style="color:var(--slate);font-weight:700">Weniger Aktivität als üblich</span> (' . round(abs($diff),1) . ' unter Tagesdurchschnitt)';
            else echo '<span style="font-weight:700">Normale Aktivität</span>';
            ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card" style="margin:0 0 20px">
    <div class="card-b">
        <div style="text-align:center;padding:24px;color:var(--text-muted);font-size:14px">Heute noch keine Aktivitäten erfasst</div>
    </div>
</div>
<?php endif; ?>

<div id="actCatPanel" style="display:none;margin:0 0 20px">
    <div class="card">
        <div class="card-h"><h3 id="actCatTitle">Details</h3><button class="panel-close" id="actCatClose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div>
        <div id="actCatBody"></div>
    </div>
</div>

<div class="card" style="margin:0 0 20px"><div class="card-h"><h3>Aktivität 14 Tage</h3><span><?= $weekAct ?> letzte 7 Tage</span></div><div class="card-b"><div class="bar-chart" style="height:120px"><?php foreach($dayBars as $bar):$pct=round($bar['cnt']/$maxDaily*100);?><div class="bar-col"><span class="bar-val"><?=$bar['cnt']?:''?></span><div class="bar-fill" style="height:<?=max($pct,2)?>%;background:var(--primary)"></div><span class="bar-label"><?=$bar['label']?></span></div><?php endforeach;?></div></div></div>

<div class="card">
    <div class="card-h"><h3>Letzte Aktivitäten</h3><span><?= $totalAct ?> gesamt</span></div>
    <div class="card-b">
        <?php if (empty($recentAct)): ?>
            <div style="text-align:center;padding:24px;color:var(--text-muted);font-size:13px">Keine Aktivitäten</div>
        <?php else:
            $actIcons = ['Tausch'=>'<path d="M13 3L17 7L13 11M7 17L3 13L7 9"/><path d="M17 7H8M3 13H12"/>','Angelegt'=>'<path d="M12 5v14M5 12h14"/>','Ausgabe'=>'<path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/>','Repariert'=>'<path d="M20 6L9 17l-5-5"/>','Ausgemustert'=>'<path d="M18 6L6 18M6 6l12 12"/>'];
            $actBg = ['Tausch'=>'var(--red-light)','Angelegt'=>'var(--green-light)','Ausgabe'=>'var(--primary-light)','Repariert'=>'#ecfdf5','Ausgemustert'=>'var(--slate-light)','Rückgabe'=>'var(--amber-light)'];
            $actStroke = ['Tausch'=>'var(--red)','Angelegt'=>'var(--green)','Ausgabe'=>'var(--primary)','Repariert'=>'#047857','Ausgemustert'=>'var(--slate)','Rückgabe'=>'var(--amber)'];
            foreach ($recentAct as $a):
                $icon = $actIcons[$a['action']] ?? '<circle cx="12" cy="12" r="3"/>';
                $bg = $actBg[$a['action']] ?? 'var(--border-light)';
                $stroke = $actStroke[$a['action']] ?? 'var(--text-muted)';
                $tCls = $a['device_type']==='scanner'?'type-scanner':($a['device_type']==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                $tLbl = $a['device_type']==='scanner'?'Scanner':($a['device_type']==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        ?>
            <div style="display:flex;gap:12px;padding:10px 0;border-bottom:1px solid var(--border-light)">
                <div style="width:32px;height:32px;background:<?=$bg?>;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0"><svg viewBox="0 0 24 24" fill="none" stroke="<?=$stroke?>" stroke-width="2" style="width:14px;height:14px"><?=$icon?></svg></div>
                <div style="flex:1;min-width:0">
                    <div style="display:flex;align-items:center;gap:6px;margin:0 0 2px;flex-wrap:wrap"><span class="act-badge act-<?=$a['action']?>"><?=htmlspecialchars($a['action'])?></span><span class="type-badge <?=$tCls?>"><?=$tLbl?></span><span style="font-size:11px;color:var(--text-muted);margin-left:auto"><?=date('d.m H:i', strtotime($a['created_at']))?></span></div>
                    <div style="font-size:13px;font-weight:700"><?=htmlspecialchars($a['barcode'])?><?php if($a['model']):?> <span style="font-size:11px;color:var(--text-muted);font-weight:500">(<?=htmlspecialchars($a['model'])?>)</span><?php endif;?></div>
                    <?php if($a['details']):?><div style="font-size:12px;color:var(--text-sec);margin:1px 0 0"><?=htmlspecialchars($a['details'])?></div><?php endif;?>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>
</div>
