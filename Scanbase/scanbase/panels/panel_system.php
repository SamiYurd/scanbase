<?php
// panels/panel_system.php
?>
<div class="panel" id="panel-system">
<div class="page-title">System</div>
<div class="page-sub">Systeminformationen und Einstellungen</div>

<div class="grid-2">
    <div class="card">
        <div class="card-h"><h3>System-Info</h3></div>
        <div class="card-b">
            <div class="sys-item"><span class="sys-label">PHP Version</span><span class="sys-val"><?= phpversion() ?></span></div>
            <div class="sys-item"><span class="sys-label">Datenbank</span><span class="sys-val">MySQL</span></div>
            <div class="sys-item"><span class="sys-label">Umgebung</span><span class="sys-val">Laragon</span></div>
            <div class="sys-item"><span class="sys-label">Benutzer insgesamt</span><span class="sys-val"><?= $userCount ?></span></div>
            <div class="sys-item"><span class="sys-label">Administratoren</span><span class="sys-val" style="color:var(--primary)"><?= $adminCount ?></span></div>
            <?php if ($_SESSION['user_role'] === 'superadmin'): ?>
            <div class="sys-item"><span class="sys-label">Mitarbeiter (aktiv)</span><span class="sys-val"><?= $totalEmployees ?></span></div>
            <?php endif; ?>
            <div class="sys-item"><span class="sys-label">Bereiche angelegt</span><span class="sys-val"><?= $totalLocations ?></span></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h"><h3>Mindestbestand</h3><span>Warnschwellen</span></div>
        <div class="card-b">
            <div style="padding:14px;background:var(--surface-hover);border-radius:8px;margin:0 0 10px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 6px">
                    <span style="font-size:13px;font-weight:700">Scanner</span>
                    <span style="font-size:13px;color:var(--text-muted)">Mindest: <?= $minScanner ?></span>
                </div>
                <div style="display:flex;align-items:center;gap:10px">
                    <div style="flex:1;height:8px;background:var(--border-light);border-radius:4px;overflow:hidden"><div style="height:100%;width:<?= min(100, round($lagerScanner / max($minScanner * 2, 1) * 100)) ?>%;background:<?= $warnScanner ? 'var(--red)' : 'var(--green)' ?>"></div></div>
                    <span style="font-size:14px;font-weight:800;color:<?= $warnScanner ? 'var(--red)' : 'var(--green)' ?>;min-width:40px;text-align:right"><?= $lagerScanner ?></span>
                </div>
            </div>
            <div style="padding:14px;background:var(--surface-hover);border-radius:8px;margin:0 0 10px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 6px">
                    <span style="font-size:13px;font-weight:700">Kopfhörer</span>
                    <span style="font-size:13px;color:var(--text-muted)">Mindest: <?= $minKopfhoerer ?></span>
                </div>
                <div style="display:flex;align-items:center;gap:10px">
                    <div style="flex:1;height:8px;background:var(--border-light);border-radius:4px;overflow:hidden"><div style="height:100%;width:<?= min(100, round($lagerKopfhoerer / max($minKopfhoerer * 2, 1) * 100)) ?>%;background:<?= $warnKopfhoerer ? 'var(--red)' : 'var(--green)' ?>"></div></div>
                    <span style="font-size:14px;font-weight:800;color:<?= $warnKopfhoerer ? 'var(--red)' : 'var(--green)' ?>;min-width:40px;text-align:right"><?= $lagerKopfhoerer ?></span>
                </div>
            </div>
            <div style="padding:14px;background:var(--surface-hover);border-radius:8px">
                <div style="display:flex;justify-content:space-between;align-items:center;margin:0 0 6px">
                    <span style="font-size:13px;font-weight:700">Ladegerät</span>
                    <span style="font-size:13px;color:var(--text-muted)">Mindest: <?= $minLadegeraet ?></span>
                </div>
                <div style="display:flex;align-items:center;gap:10px">
                    <div style="flex:1;height:8px;background:var(--border-light);border-radius:4px;overflow:hidden"><div style="height:100%;width:<?= min(100, round($lagerLadegeraet / max($minLadegeraet * 2, 1) * 100)) ?>%;background:<?= $warnLadegeraet ? 'var(--red)' : 'var(--green)' ?>"></div></div>
                    <span style="font-size:14px;font-weight:800;color:<?= $warnLadegeraet ? 'var(--red)' : 'var(--green)' ?>;min-width:40px;text-align:right"><?= $lagerLadegeraet ?></span>
                </div>
            </div>
            <div style="margin:14px 0 0;padding:10px 14px;background:var(--primary-light);border-radius:6px;font-size:12px;color:var(--primary-dark)">
                Mindestbestände sind aktuell in <code style="font-family:monospace;background:rgba(37,99,235,.15);padding:1px 4px;border-radius:3px">includes/stats.php</code> hardcodiert.
            </div>
        </div>
    </div>
</div>
</div>
