<?php
// panels/panel_dashboard.php
// Erwartet: alle Stats-Variablen aus includes/stats.php verfügbar
?>
<div class="panel active" id="panel-dashboard">
<div style="display:flex;align-items:center;justify-content:space-between">
    <div><div class="page-title">Dashboard</div><div class="page-sub">Alle Kennzahlen auf einen Blick · <?= date('d.m.Y H:i') ?></div></div>
    <button class="btn-export" id="btnExport"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV</button>
</div>

<?php if ($hasWarning): ?>
<div class="warning-bar">
    <div class="warning-icon-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:16px;height:16px"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
    <div><div class="warning-title">Lagerbestand niedrig</div><div class="warning-items">
        <?php if ($warnScanner): ?><span class="warning-chip scanner">Scanner: <?= $lagerScanner ?> (Min: <?= $minScanner ?>)</span><?php endif; ?>
        <?php if ($warnKopfhoerer): ?><span class="warning-chip kopfhoerer">Kopfhörer: <?= $lagerKopfhoerer ?> (Min: <?= $minKopfhoerer ?>)</span><?php endif; ?>
        <?php if ($warnLadegeraet): ?><span class="warning-chip ladegeraet">Ladegerät: <?= $lagerLadegeraet ?> (Min: <?= $minLadegeraet ?>)</span><?php endif; ?>
    </div></div>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card c-blue" data-status="alle"><div class="stat-label">Gesamt</div><div class="stat-value"><?= $total ?></div><div class="stat-sub">Geräte</div></div>
    <div class="stat-card c-green" data-status="lager"><div class="stat-label">Lager</div><div class="stat-value"><?= $lager ?></div><div class="stat-sub">Verfügbar</div></div>
    <div class="stat-card c-indigo" data-status="einsatz"><div class="stat-label">Einsatz</div><div class="stat-value"><?= $einsatz ?></div><div class="stat-sub">Aktiv</div></div>
    <div class="stat-card c-amber" data-status="reparatur"><div class="stat-label">Reparatur</div><div class="stat-value"><?= $reparatur ?></div><div class="stat-sub">Beim Hersteller</div></div>
    <div class="stat-card c-red" data-status="defekt"><div class="stat-label">Defekt</div><div class="stat-value"><?= $defekt ?></div><div class="stat-sub">Gemeldet</div></div>
    <div class="stat-card c-slate" data-status="ausgemustert"><div class="stat-label">Ausgemustert</div><div class="stat-value"><?= $ausgemustert ?></div><div class="stat-sub"><?= $retireRate ?>%</div></div>
</div>
<div class="device-panel" id="devicePanel"><div class="card"><div class="card-h"><h3 id="panelTitle">Geräte</h3><button class="panel-close" id="panelClose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div><div id="panelBody"></div></div></div>

<div class="grid-2">
    <div class="card"><div class="card-h"><h3>Defekt-Kategorien</h3><span><?= count($defectStats) ?> Kategorien</span></div><div class="card-b"><?php if(empty($defectStats)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Defekte erfasst</div><?php else:$maxDef=max(array_column($defectStats,'cnt'));foreach($defectStats as $ds):?><div class="hbar"><div class="hbar-top"><span class="hbar-name"><?=htmlspecialchars($ds['defect_category'])?></span><span class="hbar-val" style="color:var(--red)"><?=$ds['cnt']?></span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=round($ds['cnt']/$maxDef*100)?>%;background:var(--red)"></div></div></div><?php endforeach;endif;?></div></div>
    <div class="card"><div class="card-h"><h3>Aktionen-Verteilung</h3><span><?= $totalAct ?> gesamt</span></div><div class="card-b"><?php if(empty($actionStats)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Aktionen</div><?php else:$maxAct=max(array_column($actionStats,'cnt'));$actColors=['Tausch'=>'var(--red)','Angelegt'=>'var(--green)','Repariert'=>'#047857','Ausgabe'=>'var(--primary)','Ausgemustert'=>'var(--slate)','Rückgabe'=>'var(--amber)'];foreach($actionStats as $as):$col=$actColors[$as['action']]??'var(--text-muted)';?><div class="hbar"><div class="hbar-top"><span class="hbar-name"><?=htmlspecialchars($as['action'])?></span><span class="hbar-val" style="color:<?=$col?>"><?=$as['cnt']?></span></div><div class="hbar-track"><div class="hbar-fill" style="width:<?=round($as['cnt']/$maxAct*100)?>%;background:<?=$col?>"></div></div></div><?php endforeach;endif;?></div></div>
</div>
<div class="grid-2">
    <div class="card"><div class="card-h"><h3>Defekte pro Woche</h3><span>Letzte 8 Wochen</span></div><div class="card-b"><?php if(array_sum(array_column($defWeekBars,'cnt'))===0):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Defekte im Zeitraum</div><?php else:?><div class="bar-chart" style="height:110px"><?php foreach($defWeekBars as $bar):$pct=$maxDefWeek>0?round($bar['cnt']/$maxDefWeek*100):0;?><div class="bar-col"><span class="bar-val"><?=$bar['cnt']?:''?></span><div class="bar-fill" style="height:<?=max($pct,2)?>%;background:var(--red)"></div><span class="bar-label"><?=$bar['label']?></span></div><?php endforeach;?></div><?php endif;?></div></div>
    <div class="card"><div class="card-h"><h3>Anfälligste Modelle</h3><span>Top 5</span></div><div class="card-bc"><?php if(empty($defectModels)):?><div style="text-align:center;padding:16px;color:var(--text-muted);font-size:13px">Keine Daten</div><?php else:foreach($defectModels as $i=>$dm):?><div class="model-item"><div class="model-rank" style="background:<?=$i===0?'var(--red-light)':($i===1?'var(--amber-light)':'var(--border-light)')?>;color:<?=$i===0?'var(--red-dark)':($i===1?'var(--amber-dark)':'var(--text-sec)')?>"><?=$i+1?></div><div style="flex:1"><div style="font-size:13px;font-weight:700"><?=htmlspecialchars($dm['model'])?></div><div style="font-size:12px;color:var(--text-muted)"><?=htmlspecialchars($dm['manufacturer']??'–')?></div></div><div style="font-size:14px;font-weight:800;color:var(--red)"><?=$dm['cnt']?>x</div></div><?php endforeach;endif;?></div></div>
</div>

<div class="grid-3">
    <div class="card"><div class="card-h"><h3>Gerätetypen</h3></div><div class="card-b">
        <div class="type-bar"><?php if($scannerCount):?><div class="type-seg" style="width:<?=round($scannerCount/$total*100)?>%;background:#2563eb"><?=$scannerCount?></div><?php endif;?><?php if($kopfhoererCount):?><div class="type-seg" style="width:<?=round($kopfhoererCount/$total*100)?>%;background:#7c3aed"><?=$kopfhoererCount?></div><?php endif;?><?php if($ladegeraetCount):?><div class="type-seg" style="width:<?=round($ladegeraetCount/$total*100)?>%;background:#d97706"><?=$ladegeraetCount?></div><?php endif;?></div>
        <div class="type-legend"><div class="type-leg"><div class="type-dot" style="background:#2563eb"></div>Scanner</div><div class="type-leg"><div class="type-dot" style="background:#7c3aed"></div>Kopfhörer</div><div class="type-leg"><div class="type-dot" style="background:#d97706"></div>Ladegerät</div></div>
        <?php $stColors=['lager'=>'var(--green)','einsatz'=>'var(--primary)','reparatur'=>'var(--amber)','defekt'=>'var(--red)','ausgemustert'=>'var(--slate)'];$stLbl=['lager'=>'Lager','einsatz'=>'Einsatz','reparatur'=>'Reparatur','defekt'=>'Defekt','ausgemustert'=>'Ausgem.'];$maxSBT=1;foreach($statusByType as $row){if((int)$row['cnt']>$maxSBT)$maxSBT=(int)$row['cnt'];}?>
        <div style="margin:14px 0 0"><?php foreach($statusByType as $row):$tLbl=$row['device_type']==='scanner'?'Scanner':($row['device_type']==='kopfhoerer'?'KH':'LG');$pct=round((int)$row['cnt']/$maxSBT*100);$col=$stColors[$row['status']]??'var(--text-muted)';?><div style="display:flex;align-items:center;gap:8px;margin:0 0 6px"><div style="width:28px;font-size:9px;font-weight:700;color:var(--text-sec);flex-shrink:0"><?=$tLbl?></div><div style="flex:1;height:18px;background:var(--border-light);border-radius:5px;overflow:hidden"><div style="height:100%;width:<?=$pct?>%;background:<?=$col?>;border-radius:5px;display:flex;align-items:center;padding:0 6px"><?php if($pct>15):?><span style="font-size:9px;font-weight:700;color:#fff"><?=$stLbl[$row['status']]??''?></span><?php endif;?></div></div><span style="font-size:10px;font-weight:800;min-width:20px;text-align:right"><?=$row['cnt']?></span></div><?php endforeach;?></div>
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
        <div class="card-h"><h3>Lager-Reichweite</h3><span>Bei aktuellem Defekt-Tempo</span></div>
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

    <?php if ($_SESSION['user_role'] === 'superadmin'): ?>
    <div class="card">
        <div class="card-h"><h3>Ausstattungsquote</h3><span><?= $totalEmployees ?> Mitarbeiter</span></div>
        <div class="card-b">
            <div style="margin:0 0 16px">
                <div style="display:flex;align-items:center;justify-content:space-between;margin:0 0 6px">
                    <span style="font-size:13px;font-weight:600">Scanner</span>
                    <span style="font-size:14px;font-weight:800;color:<?= $scannerQuote >= 90 ? 'var(--green)' : ($scannerQuote >= 70 ? 'var(--amber)' : 'var(--red)') ?>"><?= $scannerQuote ?>%</span>
                </div>
                <div style="height:24px;background:var(--border-light);border-radius:8px;overflow:hidden;position:relative">
                    <div style="height:100%;width:<?= $scannerQuote ?>%;background:var(--primary);border-radius:8px;display:flex;align-items:center;justify-content:center;transition:width .8s ease">
                        <?php if ($scannerQuote > 15): ?><span style="font-size:11px;font-weight:700;color:#fff"><?= $empMitScanner ?> / <?= $totalEmployees ?></span><?php endif; ?>
                    </div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin:4px 0 0"><?= $empMitScanner ?> von <?= $totalEmployees ?> Mitarbeitern haben einen Scanner</div>
            </div>
            <div style="margin:0 0 16px">
                <div style="display:flex;align-items:center;justify-content:space-between;margin:0 0 6px">
                    <span style="font-size:13px;font-weight:600">Kopfhörer</span>
                    <span style="font-size:14px;font-weight:800;color:<?= $khQuote >= 90 ? 'var(--green)' : ($khQuote >= 70 ? 'var(--amber)' : 'var(--red)') ?>"><?= $khQuote ?>%</span>
                </div>
                <div style="height:24px;background:var(--border-light);border-radius:8px;overflow:hidden;position:relative">
                    <div style="height:100%;width:<?= $khQuote ?>%;background:var(--purple);border-radius:8px;display:flex;align-items:center;justify-content:center;transition:width .8s ease">
                        <?php if ($khQuote > 15): ?><span style="font-size:11px;font-weight:700;color:#fff"><?= $empMitKh ?> / <?= $totalEmployees ?></span><?php endif; ?>
                    </div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin:4px 0 0"><?= $empMitKh ?> von <?= $totalEmployees ?> Mitarbeitern haben einen Kopfhörer</div>
            </div>
            <div style="padding:12px 14px;background:var(--surface-hover);border-radius:8px;font-size:12px;color:var(--text-sec)">
                <?php if ($scannerQuote >= 90 && $khQuote >= 90): ?>
                    <span style="color:var(--green-dark);font-weight:700">Alle Mitarbeiter sind gut ausgestattet.</span>
                <?php elseif ($scannerQuote < 70 || $khQuote < 70): ?>
                    <span style="color:var(--red-dark);font-weight:700">Nachbestellung empfohlen – viele Mitarbeiter warten auf Geräte.</span>
                <?php else: ?>
                    <span style="color:var(--amber-dark);font-weight:700">Einige Mitarbeiter warten noch auf Geräte.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>
