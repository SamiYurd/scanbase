<?php
// panels/panel_geraete.php
?>
<div class="panel" id="panel-geraete">
<div style="display:flex;align-items:center;justify-content:space-between;margin:0 0 24px">
    <div><div class="page-title">Geräte</div><div class="page-sub" style="margin:0">Alle Geräte durchsuchen und filtern</div></div>
    <div style="padding:10px 18px;background:var(--surface);border:1px solid var(--border);border-radius:10px;font-size:13px;color:var(--text-sec)"><span style="font-weight:800;color:var(--text);font-size:18px"><?=$total?></span> Geräte insgesamt</div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin:0 0 24px">
    <?php
    $typeCards = [
        ['Scanner', $totalScanner, $lagerScanner, $einsatzScanner, $defektScanner, 'var(--primary)', 'var(--primary-light)', 'var(--primary-dark)', '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>'],
        ['Kopfhörer', $totalKopfhoerer, $lagerKopfhoerer, $einsatzKh, $defektKh, 'var(--purple)', 'var(--purple-light)', 'var(--purple-dark)', '<path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/>'],
        ['Ladegeräte', $totalLadegeraet, $lagerLadegeraet, $einsatzLg, $defektLg, 'var(--amber)', 'var(--amber-light)', 'var(--amber-dark)', '<path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>']
    ];
    foreach ($typeCards as $tc):
        $pctLager = $tc[1] > 0 ? round($tc[2] / $tc[1] * 100) : 0;
        $pctEinsatz = $tc[1] > 0 ? round($tc[3] / $tc[1] * 100) : 0;
        $pctDefekt = $tc[1] > 0 ? round($tc[4] / $tc[1] * 100) : 0;
    ?>
    <div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:22px;position:relative;overflow:hidden">
        <div style="position:absolute;top:0;left:0;right:0;height:3px;background:<?=$tc[5]?>"></div>
        <div style="display:flex;align-items:center;gap:14px;margin:0 0 18px">
            <div style="width:48px;height:48px;background:<?=$tc[6]?>;border-radius:12px;display:flex;align-items:center;justify-content:center"><svg viewBox="0 0 24 24" fill="none" stroke="<?=$tc[5]?>" stroke-width="2" style="width:24px;height:24px"><?=$tc[8]?></svg></div>
            <div><div style="font-size:13px;color:var(--text-sec);font-weight:600"><?=$tc[0]?></div><div style="font-size:28px;font-weight:800;color:<?=$tc[7]?>;letter-spacing:-.5px"><?=$tc[1]?></div></div>
        </div>
        <div style="display:flex;height:8px;border-radius:4px;overflow:hidden;margin:0 0 14px;background:var(--border-light)">
            <?php if($pctLager > 0):?><div style="width:<?=$pctLager?>%;background:var(--green)"></div><?php endif;?>
            <?php if($pctEinsatz > 0):?><div style="width:<?=$pctEinsatz?>%;background:<?=$tc[5]?>"></div><?php endif;?>
            <?php if($pctDefekt > 0):?><div style="width:<?=$pctDefekt?>%;background:var(--red)"></div><?php endif;?>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
            <div style="text-align:center;padding:8px;background:var(--green-light);border-radius:6px"><div style="font-size:16px;font-weight:800;color:var(--green-dark)"><?=$tc[2]?></div><div style="font-size:10px;color:var(--green-dark);font-weight:600">Lager</div></div>
            <div style="text-align:center;padding:8px;background:<?=$tc[6]?>;border-radius:6px"><div style="font-size:16px;font-weight:800;color:<?=$tc[7]?>"><?=$tc[3]?></div><div style="font-size:10px;color:<?=$tc[7]?>;font-weight:600">Einsatz</div></div>
            <div style="text-align:center;padding:8px;background:var(--red-light);border-radius:6px"><div style="font-size:16px;font-weight:800;color:var(--red-dark)"><?=$tc[4]?></div><div style="font-size:10px;color:var(--red-dark);font-weight:600">Defekt/Rep</div></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div style="display:flex;gap:12px;align-items:center;margin:0 0 16px">
    <div class="search-wrap" style="flex:1;margin:0"><input type="text" class="search-input" id="deviceSearch" placeholder="Barcode, Modell, Hersteller, Seriennummer oder Teilenummer suchen..."><div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div></div>
    <div id="deviceCount" style="padding:10px 16px;background:var(--surface);border:1px solid var(--border);border-radius:10px;font-size:13px;color:var(--text-sec);white-space:nowrap;font-weight:600"></div>
</div>

<!-- Gerätetyp-Tabs (wie auf der User-Seite) -->
<div class="type-tabs" id="deviceTypeTabs">
    <button class="type-tab active" data-type="alle"><span class="type-tab-label">Alle</span><span class="type-tab-count"><?= $total ?></span></button>
    <button class="type-tab" data-type="scanner"><span class="type-tab-label">Scanner</span><span class="type-tab-count"><?= $totalScanner ?></span></button>
    <button class="type-tab" data-type="kopfhoerer"><span class="type-tab-label">Kopfhörer</span><span class="type-tab-count"><?= $totalKopfhoerer ?></span></button>
    <button class="type-tab" data-type="ladegeraet"><span class="type-tab-label">Ladegerät</span><span class="type-tab-count"><?= $totalLadegeraet ?></span></button>
</div>

<!-- Status-Filter -->
<div style="display:flex;gap:6px;margin:0 0 16px;flex-wrap:wrap;align-items:center">
    <button class="device-filter active" data-filter="alle" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--primary);color:#fff;transition:all .2s">Alle Status</button>
    <button class="device-filter" data-filter="neu" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Neu</button>
    <button class="device-filter" data-filter="lager" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Lager</button>
    <button class="device-filter" data-filter="einsatz" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Einsatz</button>
    <button class="device-filter" data-filter="defekt" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Defekt</button>
    <button class="device-filter" data-filter="reparatur" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Reparatur</button>
    <button class="device-filter" data-filter="ausgemustert" style="padding:8px 18px;font-size:12px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Ausgemustert</button>
</div>

<div class="card"><div id="deviceListBody"><div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Lade Geräte...</div></div></div>
</div>
