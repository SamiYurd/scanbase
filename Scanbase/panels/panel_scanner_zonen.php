<?php
// panels/panel_scanner_zonen.php
// Read-Only Anzeige: Scanner pro Zone für Admin/Superadmin

$_scanner_per_zone = $pdo->query("
    SELECT z.id, z.code, z.name,
           COUNT(CASE WHEN d.device_type = 'scanner' THEN d.id END) as total_count,
           SUM(CASE WHEN d.device_type = 'scanner' AND d.status = 'lager' THEN 1 ELSE 0 END) as lager_count,
           SUM(CASE WHEN d.device_type = 'scanner' AND d.status = 'einsatz' THEN 1 ELSE 0 END) as einsatz_count,
           SUM(CASE WHEN d.device_type = 'scanner' AND d.status = 'reparatur' THEN 1 ELSE 0 END) as reparatur_count,
           SUM(CASE WHEN d.device_type = 'scanner' AND d.status = 'defekt' THEN 1 ELSE 0 END) as defekt_count
    FROM zones z
    LEFT JOIN devices d ON d.zone_id = z.id
    WHERE z.active = 1
    GROUP BY z.id
    ORDER BY z.sort_order
")->fetchAll(PDO::FETCH_ASSOC);

$_total_scanner_zoned = 0;
$_max_count = 1;
$_sum_lager = 0; $_sum_einsatz = 0; $_sum_reparatur = 0; $_sum_defekt = 0;
foreach ($_scanner_per_zone as $row) {
    $_total_scanner_zoned += (int)$row['total_count'];
    if ((int)$row['total_count'] > $_max_count) $_max_count = (int)$row['total_count'];
    $_sum_lager += (int)$row['lager_count'];
    $_sum_einsatz += (int)$row['einsatz_count'];
    $_sum_reparatur += (int)$row['reparatur_count'];
    $_sum_defekt += (int)$row['defekt_count'];
}

$_unassigned_scanners = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL")->fetchColumn();
$_total_scanners = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$_pct_zoned = $_total_scanners > 0 ? round(($_total_scanner_zoned / $_total_scanners) * 100) : 0;

// Segment-Definition für gestapelte Balken
$_segs = [
    ['key' => 'lager_count',     'color' => '#10b981', 'label' => 'Lager'],
    ['key' => 'einsatz_count',   'color' => '#3b82f6', 'label' => 'Einsatz'],
    ['key' => 'reparatur_count', 'color' => '#f59e0b', 'label' => 'Reparatur'],
    ['key' => 'defekt_count',    'color' => '#ef4444', 'label' => 'Defekt'],
];
?>

<div class="panel" id="panel-scanner_zonen" data-panel="scanner_zonen">

    <!-- Header -->
    <div class="sz-head">
        <div class="sz-head-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>
        </div>
        <div class="sz-head-text">
            <h2>Scanner pro Zone</h2>
            <p>Verteilung der Scanner auf die Scanner-Zonen</p>
        </div>
        <div class="info-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            Nur-Lese-Ansicht
        </div>
    </div>

    <!-- Kennzahlen -->
    <div class="sz-kpis">
        <div class="sz-kpi k-blue">
            <div class="sz-kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg></div>
            <div><div class="sz-kpi-label">Scanner gesamt</div><div class="sz-kpi-value"><?= $_total_scanners ?></div></div>
        </div>
        <div class="sz-kpi k-green">
            <div class="sz-kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div>
            <div><div class="sz-kpi-label">Zugeordnet</div><div class="sz-kpi-value"><?= $_total_scanner_zoned ?> <span class="sz-kpi-pct"><?= $_pct_zoned ?>%</span></div></div>
        </div>
        <div class="sz-kpi k-amber">
            <div class="sz-kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
            <div><div class="sz-kpi-label">Ohne Zone</div><div class="sz-kpi-value" style="color:var(--amber,#d97706)"><?= $_unassigned_scanners ?></div></div>
        </div>
        <div class="sz-kpi k-indigo">
            <div class="sz-kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg></div>
            <div><div class="sz-kpi-label">Aktive Zonen</div><div class="sz-kpi-value"><?= count($_scanner_per_zone) ?></div></div>
        </div>
    </div>

    <!-- Gestapeltes Balken-Diagramm -->
    <div class="sz-chart-card">
        <div class="sz-chart-head">
            <div>
                <h3>Verteilung nach Zone</h3>
                <div class="sz-chart-sub">Scanner pro Zone, aufgeteilt nach Status</div>
            </div>
            <div class="sz-legend">
                <?php foreach ($_segs as $s): ?>
                <span class="sz-leg"><i style="background:<?= $s['color'] ?>"></i><?= $s['label'] ?></span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="sz-chart">
            <?php foreach ($_scanner_per_zone as $row):
                $cnt = (int)$row['total_count'];
                $outer = $_max_count > 0 ? round($cnt / $_max_count * 100) : 0;
            ?>
            <div class="sz-bar-row">
                <div class="sz-bar-label">
                    <span class="sz-bar-code"><?= htmlspecialchars($row['code']) ?></span>
                    <span class="sz-bar-name"><?= htmlspecialchars($row['name']) ?></span>
                </div>
                <div class="sz-bar-track">
                    <?php if ($cnt > 0): ?>
                    <div class="sz-bar-stack" style="width:<?= max($outer, 3) ?>%">
                        <?php foreach ($_segs as $s): $sc = (int)$row[$s['key']]; if ($sc <= 0) continue; $w = round($sc / $cnt * 100); ?>
                        <div class="sz-seg" style="width:<?= $w ?>%;background:<?= $s['color'] ?>" title="<?= $s['label'] ?>: <?= $sc ?>"><?= $w >= 16 ? $sc : '' ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <span class="sz-bar-empty">keine Scanner</span>
                    <?php endif; ?>
                </div>
                <div class="sz-bar-count"><?= $cnt ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Detail-Tabelle -->
    <div class="sz-table-card">
        <div class="sz-table-head">
            <h3>Detailübersicht</h3>
            <span class="sz-table-sub"><?= count($_scanner_per_zone) ?> Zonen</span>
        </div>
        <table class="sz-table">
            <thead>
                <tr>
                    <th>Zone</th>
                    <th style="text-align:right">Gesamt</th>
                    <th style="text-align:right">Im Lager</th>
                    <th style="text-align:right">Im Einsatz</th>
                    <th style="text-align:right">Reparatur</th>
                    <th style="text-align:right">Defekt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($_scanner_per_zone as $row): ?>
                <tr>
                    <td>
                        <div class="sz-zone-cell">
                            <span class="sz-zone-code-pill"><?= htmlspecialchars($row['code']) ?></span>
                            <span class="sz-zone-name"><?= htmlspecialchars($row['name']) ?></span>
                        </div>
                    </td>
                    <td style="text-align:right"><strong><?= (int)$row['total_count'] ?></strong></td>
                    <td style="text-align:right"><?= (int)$row['lager_count'] > 0 ? '<span class="sz-mini-pill sz-mini-lager">'.(int)$row['lager_count'].'</span>' : '<span class="sz-zero">–</span>' ?></td>
                    <td style="text-align:right"><?= (int)$row['einsatz_count'] > 0 ? '<span class="sz-mini-pill sz-mini-einsatz">'.(int)$row['einsatz_count'].'</span>' : '<span class="sz-zero">–</span>' ?></td>
                    <td style="text-align:right"><?= (int)$row['reparatur_count'] > 0 ? '<span class="sz-mini-pill sz-mini-reparatur">'.(int)$row['reparatur_count'].'</span>' : '<span class="sz-zero">–</span>' ?></td>
                    <td style="text-align:right"><?= (int)$row['defekt_count'] > 0 ? '<span class="sz-mini-pill sz-mini-defekt">'.(int)$row['defekt_count'].'</span>' : '<span class="sz-zero">–</span>' ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if ($_unassigned_scanners > 0): ?>
                <tr class="sz-row-warn">
                    <td>
                        <div class="sz-zone-cell">
                            <span class="sz-zone-code-pill" style="background:var(--amber,#d97706);color:#fff">!</span>
                            <span class="sz-zone-name" style="color:var(--amber-dark,#92400e)">Ohne Zone-Zuordnung</span>
                        </div>
                    </td>
                    <td style="text-align:right"><strong><?= $_unassigned_scanners ?></strong></td>
                    <td colspan="4" style="text-align:right;font-size:12px;color:var(--text-sec,#6b7280)">Werden von Usern operativ zugeordnet</td>
                </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="sz-row-total">
                    <td>Summe (zugeordnet)</td>
                    <td style="text-align:right"><?= $_total_scanner_zoned ?></td>
                    <td style="text-align:right"><?= $_sum_lager ?></td>
                    <td style="text-align:right"><?= $_sum_einsatz ?></td>
                    <td style="text-align:right"><?= $_sum_reparatur ?></td>
                    <td style="text-align:right"><?= $_sum_defekt ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<style>
/* Header */
.sz-head{display:flex;align-items:center;gap:16px;margin:0 0 22px}
.sz-head-icon{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,#3b82f6,#1d4ed8);display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 6px 16px rgba(37,99,235,.28)}
.sz-head-icon svg{width:24px;height:24px}
.sz-head-text{flex:1}
.sz-head-text h2{font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0 0 2px}
.sz-head-text p{font-size:13px;color:var(--text-sec,#6b7280);margin:0}
.info-badge{display:inline-flex;align-items:center;gap:6px;padding:7px 13px;background:var(--slate-light,#f1f5f9);color:#475569;font-size:11px;font-weight:700;border-radius:20px;letter-spacing:.3px;text-transform:uppercase}

/* KPIs */
.sz-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:0 0 22px}
.sz-kpi{display:flex;align-items:center;gap:14px;padding:16px 18px;background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:14px;position:relative;overflow:hidden;transition:box-shadow .2s,transform .2s}
.sz-kpi:hover{box-shadow:0 8px 22px rgba(0,0,0,.06);transform:translateY(-1px)}
.sz-kpi::before{content:'';position:absolute;top:0;left:0;width:100%;height:3px}
.sz-kpi.k-blue::before{background:linear-gradient(90deg,#3b82f6,#60a5fa)}
.sz-kpi.k-green::before{background:linear-gradient(90deg,#059669,#34d399)}
.sz-kpi.k-amber::before{background:linear-gradient(90deg,#d97706,#fbbf24)}
.sz-kpi.k-indigo::before{background:linear-gradient(90deg,#4f46e5,#818cf8)}
.sz-kpi-ico{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sz-kpi-ico svg{width:20px;height:20px}
.k-blue .sz-kpi-ico{background:#eff6ff;color:#2563eb}
.k-green .sz-kpi-ico{background:#ecfdf5;color:#059669}
.k-amber .sz-kpi-ico{background:#fffbeb;color:#d97706}
.k-indigo .sz-kpi-ico{background:#eef2ff;color:#4f46e5}
.sz-kpi-label{font-size:11px;font-weight:700;color:var(--text-muted,#9ca3af);text-transform:uppercase;letter-spacing:.5px;margin:0 0 4px}
.sz-kpi-value{font-size:24px;font-weight:800;letter-spacing:-.5px;line-height:1}
.sz-kpi-pct{font-size:13px;font-weight:700;color:var(--green-dark,#065f46);margin-left:4px}

/* Chart */
.sz-chart-card{background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:14px;overflow:hidden;margin:0 0 22px}
.sz-chart-head{padding:18px 22px;border-bottom:1px solid var(--border,#e3e8ef);display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.sz-chart-head h3{font-size:15px;font-weight:700;margin:0 0 2px}
.sz-chart-sub{font-size:12px;color:var(--text-muted,#9ca3af)}
.sz-legend{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.sz-leg{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--text-sec,#6b7280)}
.sz-leg i{width:11px;height:11px;border-radius:3px;display:inline-block}
.sz-chart{padding:18px 22px;display:flex;flex-direction:column;gap:13px}
.sz-bar-row{display:grid;grid-template-columns:190px 1fr 54px;align-items:center;gap:14px}
.sz-bar-label{display:flex;align-items:center;gap:8px;min-width:0}
.sz-bar-code{padding:3px 9px;border-radius:6px;background:var(--primary-light,#eff6ff);color:var(--primary-dark,#1d4ed8);font-size:10px;font-weight:800;letter-spacing:.5px;flex-shrink:0}
.sz-bar-name{font-size:13px;font-weight:600;color:var(--text,#111827);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sz-bar-track{height:30px;background:var(--border-light,#f0f2f5);border-radius:7px;overflow:hidden;position:relative;display:flex;align-items:center}
.sz-bar-stack{height:100%;display:flex;border-radius:7px;overflow:hidden;min-width:6px;transition:width .6s ease}
.sz-seg{height:100%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;min-width:3px;transition:width .6s ease}
.sz-bar-empty{font-size:12px;color:var(--text-muted,#9ca3af);padding:0 12px}
.sz-bar-count{font-size:16px;font-weight:800;text-align:right;color:var(--text,#111827);font-variant-numeric:tabular-nums}

/* Table */
.sz-table-card{background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:14px;overflow:hidden}
.sz-table-head{padding:18px 22px;border-bottom:1px solid var(--border,#e3e8ef);display:flex;align-items:center;justify-content:space-between}
.sz-table-head h3{font-size:15px;font-weight:700;margin:0}
.sz-table-sub{font-size:12px;color:var(--text-muted,#9ca3af);font-weight:600}
.sz-table{width:100%;border-collapse:collapse}
.sz-table th{text-align:left;padding:12px 22px;font-size:11px;font-weight:700;color:var(--text-muted,#9ca3af);background:var(--surface-hover,#fafbfc);border-bottom:1px solid var(--border,#e3e8ef);text-transform:uppercase;letter-spacing:.6px}
.sz-table td{padding:13px 22px;font-size:13px;border-bottom:1px solid var(--border-light,#f0f2f5);color:var(--text,#111827);vertical-align:middle}
.sz-table tbody tr{transition:background .15s}
.sz-table tbody tr:hover{background:var(--surface-hover,#fafbfc)}
.sz-row-warn{background:var(--amber-light,#fffbeb)}
.sz-row-warn:hover{background:#fef3c7 !important}
.sz-row-total td{border-top:2px solid var(--border,#e3e8ef);border-bottom:none;font-weight:800;background:var(--surface-hover,#fafbfc);font-size:13px}
.sz-zone-cell{display:flex;align-items:center;gap:10px}
.sz-zone-code-pill{padding:4px 10px;border-radius:6px;background:var(--primary-light,#eff6ff);color:var(--primary-dark,#1d4ed8);font-size:11px;font-weight:800;letter-spacing:.3px}
.sz-zone-name{font-size:13px;font-weight:600}
.sz-mini-pill{display:inline-block;min-width:32px;padding:3px 10px;border-radius:10px;font-size:12px;font-weight:700;text-align:center}
.sz-mini-lager{background:#ecfdf5;color:#065f46}
.sz-mini-einsatz{background:#eff6ff;color:#1d4ed8}
.sz-mini-reparatur{background:#fffbeb;color:#92400e}
.sz-mini-defekt{background:#fef2f2;color:#991b1b}
.sz-zero{color:var(--text-muted,#cbd5e1)}

@media(max-width:900px){
    .sz-kpis{grid-template-columns:repeat(2,1fr)}
    .sz-bar-row{grid-template-columns:110px 1fr 40px;gap:8px}
    .sz-bar-name{display:none}
    .sz-table th:nth-child(3),.sz-table td:nth-child(3),
    .sz-table th:nth-child(4),.sz-table td:nth-child(4){display:none}
}
</style>
