<?php
// panels/panel_standorte.php
?>
<div class="panel" id="panel-standorte">
<div class="page-title">Standorte</div>
<div class="page-sub">Geräte-Verteilung nach Bereichen (Ansicht)</div>

<!-- Hinweis: Zuordnung erfolgt über das Dashboard -->
<div style="display:flex;align-items:center;gap:12px;padding:14px 18px;background:var(--primary-light);border:1px solid #bfdbfe;border-radius:10px;margin:0 0 20px">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;stroke:var(--primary-dark);flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <div style="font-size:13px;color:var(--primary-dark);line-height:1.5">
        <strong>Scanner-Zuordnung</strong> erfolgt über das Dashboard unter <a href="scanner_zonen.php" style="color:var(--primary-dark);text-decoration:underline;font-weight:700">Scanner-Zonen verwalten</a>. Hier siehst du nur die Verteilung.
    </div>
</div>

<?php if ($totalLocations > 0): ?>
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:0 0 20px">
    <div style="padding:14px;background:var(--primary-light);border-radius:8px;text-align:center"><div style="font-size:20px;font-weight:800;color:var(--primary-dark)"><?= $totalLocations ?></div><div style="font-size:11px;color:var(--primary-dark);font-weight:600">Bereiche</div></div>
    <div style="padding:14px;background:var(--green-light);border-radius:8px;text-align:center"><div style="font-size:20px;font-weight:800;color:var(--green-dark)"><?= $totalLocAll ?></div><div style="font-size:11px;color:var(--green-dark);font-weight:600">Zugeordnete Geräte</div></div>
    <div style="padding:14px;background:var(--amber-light);border-radius:8px;text-align:center"><div style="font-size:20px;font-weight:800;color:var(--amber-dark)"><?= $unassignedDevices ?></div><div style="font-size:11px;color:var(--amber-dark);font-weight:600">Ohne Bereich</div></div>
    <div style="padding:14px;background:var(--purple-light);border-radius:8px;text-align:center"><div style="font-size:20px;font-weight:800;color:var(--purple-dark)"><?= $totalLocAll > 0 ? round($totalLocAll / $totalLocations, 1) : 0 ?></div><div style="font-size:11px;color:var(--purple-dark);font-weight:600">Ø pro Bereich</div></div>
</div>
<?php endif; ?>

<div style="display:flex;gap:6px;margin:0 0 20px;flex-wrap:wrap">
    <button class="loc-tab-btn active" data-ltab="overview" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--primary);color:#fff;transition:all .2s">Übersicht</button>
    <button class="loc-tab-btn" data-ltab="edit" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Bearbeiten</button>
    <button class="loc-tab-btn" data-ltab="add" style="padding:10px 20px;font-size:13px;font-weight:600;font-family:inherit;border:1px solid var(--border);border-radius:20px;cursor:pointer;background:var(--surface);color:var(--text-sec);transition:all .2s">Neu anlegen</button>
</div>

<div id="loc-tab-overview">
    <?php if (empty($locationsData)): ?>
        <div class="card"><div class="card-b"><div style="text-align:center;padding:40px"><div style="font-size:15px;color:var(--text-muted);margin:0 0 16px">Noch keine Bereiche angelegt</div><p style="font-size:13px;color:var(--text-sec)">Lege unter "Neu anlegen" den ersten Bereich an.</p></div></div></div>
    <?php else: ?>

    <!-- Read-only Panel: Zeigt nur Geräte einer Zone an, keine Zuordnung mehr möglich -->
    <div id="zoneDevicePanel" style="display:none;margin:0 0 24px">
        <div class="card">
            <div class="card-h" style="background:linear-gradient(90deg,var(--primary-light),var(--surface))">
                <div>
                    <h3 id="zonePanelTitle" style="color:var(--primary-dark)">Geräte in Zone</h3>
                    <div id="zonePanelSub" style="font-size:12px;color:var(--text-muted);margin:2px 0 0"></div>
                </div>
                <button class="panel-close" id="zonePanelClose"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
            </div>
            <div id="zonePanelBody" style="max-height:500px;overflow-y:auto"></div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
    <?php
    $locIcons = [
        'BTR Büro' => '<path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4"/><path d="M9 9v0M9 12v0M9 15v0M9 18v0"/>',
        'Hardwarebox' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 7h6M9 12h6M9 17h6"/>',
        'Rampe 501' => '<path d="M1 3h15l2 4h6v10H1V3z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
        'Rampe 601' => '<path d="M1 3h15l2 4h6v10H1V3z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>',
        'Schreinerei' => '<path d="M2 3h6l4 4h10v12H2V3z"/><path d="M8 12l4-4"/>',
        'Musterbau' => '<path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5M2 12l10 5 10-5"/>',
        'PVS' => '<rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/>',
        'Vormontage' => '<circle cx="12" cy="12" r="3"/><path d="M12 1v6M12 17v6M4.22 4.22l4.24 4.24M15.54 15.54l4.24 4.24M1 12h6M17 12h6M4.22 19.78l4.24-4.24M15.54 8.46l4.24-4.24"/>',
        'Fahrzeugmontage' => '<path d="M14 16H9m10 0h3v-3.15a1 1 0 00-.84-.99L16 11l-2.7-3.6a1 1 0 00-.8-.4H5.24a2 2 0 00-1.8 1.1l-.8 1.63A6 6 0 002 12.42V16h2"/><circle cx="6.5" cy="16.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/>'
    ];
    foreach ($locationsData as $loc):
        $pct = $maxLocCount > 0 ? round($loc['real_total'] / $maxLocCount * 100) : 0;
        $icon = $locIcons[$loc['name']] ?? '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/>';
    ?>
    <div class="loc-card-click" data-locid="<?= $loc['id'] ?>" data-name="<?= htmlspecialchars($loc['name']) ?>" style="background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:16px;transition:all .2s;cursor:pointer">
        <div style="display:flex;align-items:center;gap:10px;margin:0 0 12px">
            <div style="width:36px;height:36px;background:var(--primary-light);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:18px;height:18px"><?= $icon ?></svg></div>
            <div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($loc['name']) ?></div><div style="font-size:11px;color:var(--text-muted)"><?= $loc['real_total'] ?> Geräte</div></div>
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
    <div id="locEditList"><div style="text-align:center;padding:30px;color:var(--text-muted);font-size:13px">Lade Bereiche...</div></div>
</div>

<div id="loc-tab-add" style="display:none">
    <div class="card" style="max-width:500px">
        <div class="card-h"><h3>Neuen Bereich anlegen</h3></div>
        <div class="card-b">
            <div style="margin:0 0 16px">
                <label style="font-size:12px;font-weight:600;color:var(--text-sec);display:block;margin:0 0 6px">Bereichsname</label>
                <input type="text" class="search-input" id="locNewName" placeholder="z.B. Rampe 503" style="margin:0">
            </div>
            <button id="btnLocAdd" style="padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:8px;cursor:pointer;background:var(--green);color:#fff;width:100%">Bereich anlegen</button>
            <div id="locAddAlert" style="display:none;margin:10px 0 0;padding:10px 14px;border-radius:6px;font-size:13px;font-weight:600"></div>
        </div>
    </div>
</div>
</div>