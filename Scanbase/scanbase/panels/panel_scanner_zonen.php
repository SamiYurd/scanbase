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
foreach ($_scanner_per_zone as $row) {
    $_total_scanner_zoned += (int)$row['total_count'];
    if ((int)$row['total_count'] > $_max_count) $_max_count = (int)$row['total_count'];
}

$_unassigned_scanners = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner' AND zone_id IS NULL")->fetchColumn();
$_total_scanners = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$_pct_zoned = $_total_scanners > 0 ? round(($_total_scanner_zoned / $_total_scanners) * 100) : 0;
?>

<div class="panel" id="panel-scanner_zonen" data-panel="scanner_zonen">
    <div class="panel-header">
        <div>
            <h2>Scanner pro Zone</h2>
            <p>Verteilung der Scanner auf die Scanner-Zonen (nur Anzeige)</p>
        </div>
        <div class="panel-header-info">
            <div class="info-badge">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                Nur-Lese-Ansicht
            </div>
        </div>
    </div>

    <!-- Kennzahlen -->
    <div class="sz-kpis">
        <div class="sz-kpi">
            <div class="sz-kpi-label">Scanner gesamt</div>
            <div class="sz-kpi-value"><?= $_total_scanners ?></div>
        </div>
        <div class="sz-kpi">
            <div class="sz-kpi-label">Zugeordnet</div>
            <div class="sz-kpi-value"><?= $_total_scanner_zoned ?></div>
            <div class="sz-kpi-sub"><?= $_pct_zoned ?>%</div>
        </div>
        <div class="sz-kpi">
            <div class="sz-kpi-label">Ohne Zone</div>
            <div class="sz-kpi-value" style="color:var(--amber)"><?= $_unassigned_scanners ?></div>
        </div>
        <div class="sz-kpi">
            <div class="sz-kpi-label">Aktive Zonen</div>
            <div class="sz-kpi-value"><?= count($_scanner_per_zone) ?></div>
        </div>
    </div>

    <!-- Balken-Diagramm -->
    <div class="sz-chart-card">
        <div class="sz-chart-head">
            <h3>Verteilung nach Zone</h3>
            <div class="sz-chart-sub">Gesamt-Anzahl Scanner pro Zone</div>
        </div>
        <div class="sz-chart">
            <?php foreach ($_scanner_per_zone as $row):
                $cnt = (int)$row['total_count'];
                $pct = $_max_count > 0 ? ($cnt / $_max_count) * 100 : 0;
            ?>
            <div class="sz-bar-row">
                <div class="sz-bar-label">
                    <span class="sz-bar-code"><?= htmlspecialchars($row['code']) ?></span>
                    <span class="sz-bar-name"><?= htmlspecialchars($row['name']) ?></span>
                </div>
                <div class="sz-bar-track">
                    <div class="sz-bar-fill" style="width:<?= $pct ?>%"></div>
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
                    <td style="text-align:right"><span class="sz-mini-pill sz-mini-lager"><?= (int)$row['lager_count'] ?></span></td>
                    <td style="text-align:right"><span class="sz-mini-pill sz-mini-einsatz"><?= (int)$row['einsatz_count'] ?></span></td>
                    <td style="text-align:right"><span class="sz-mini-pill sz-mini-reparatur"><?= (int)$row['reparatur_count'] ?></span></td>
                    <td style="text-align:right"><span class="sz-mini-pill sz-mini-defekt"><?= (int)$row['defekt_count'] ?></span></td>
                </tr>
                <?php endforeach; ?>
                <?php if ($_unassigned_scanners > 0): ?>
                <tr style="background:var(--amber-light,#fffbeb)">
                    <td>
                        <div class="sz-zone-cell">
                            <span class="sz-zone-code-pill" style="background:var(--amber);color:#fff">–</span>
                            <span class="sz-zone-name" style="color:var(--amber-dark,#92400e)">Ohne Zone-Zuordnung</span>
                        </div>
                    </td>
                    <td style="text-align:right"><strong><?= $_unassigned_scanners ?></strong></td>
                    <td colspan="4" style="text-align:right;font-size:12px;color:var(--text-sec)">Scanner ohne Zone werden von Usern operativ zugeordnet</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
.panel-header-info{display:flex;align-items:center;gap:10px}
.info-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;background:var(--slate-light,#f1f5f9);color:#475569;font-size:11px;font-weight:700;border-radius:20px;letter-spacing:.3px;text-transform:uppercase}

.sz-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 20px}
.sz-kpi{padding:16px 20px;background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:12px}
.sz-kpi-label{font-size:11px;font-weight:700;color:var(--text-muted,#9ca3af);text-transform:uppercase;letter-spacing:.5px;margin:0 0 6px}
.sz-kpi-value{font-size:26px;font-weight:800;letter-spacing:-.5px;line-height:1}
.sz-kpi-sub{font-size:12px;color:var(--text-sec,#6b7280);margin:4px 0 0;font-weight:600}

.sz-chart-card{background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:14px;overflow:hidden;margin:0 0 20px}
.sz-chart-head{padding:18px 22px;border-bottom:1px solid var(--border,#e3e8ef)}
.sz-chart-head h3{font-size:14px;font-weight:700;margin:0 0 2px}
.sz-chart-sub{font-size:12px;color:var(--text-muted,#9ca3af)}
.sz-chart{padding:20px 22px;display:flex;flex-direction:column;gap:14px}
.sz-bar-row{display:grid;grid-template-columns:180px 1fr 60px;align-items:center;gap:14px}
.sz-bar-label{display:flex;align-items:center;gap:8px}
.sz-bar-code{padding:3px 9px;border-radius:6px;background:var(--primary-light,#eff6ff);color:var(--primary-dark,#1d4ed8);font-size:10px;font-weight:800;letter-spacing:.5px}
.sz-bar-name{font-size:13px;font-weight:600;color:var(--text,#111827)}
.sz-bar-track{height:28px;background:var(--border-light,#f0f2f5);border-radius:6px;overflow:hidden;position:relative}
.sz-bar-fill{height:100%;background:linear-gradient(90deg,#3b82f6,#2563eb);border-radius:6px;transition:width .6s ease;min-width:2px}
.sz-bar-count{font-size:15px;font-weight:800;text-align:right;color:var(--text,#111827);font-variant-numeric:tabular-nums}

.sz-table-card{background:var(--surface,#fff);border:1px solid var(--border,#e3e8ef);border-radius:14px;overflow:hidden}
.sz-table-head{padding:18px 22px;border-bottom:1px solid var(--border,#e3e8ef)}
.sz-table-head h3{font-size:14px;font-weight:700;margin:0}
.sz-table{width:100%;border-collapse:collapse}
.sz-table th{text-align:left;padding:12px 22px;font-size:11px;font-weight:700;color:var(--text-muted,#9ca3af);background:var(--surface-hover,#fafbfc);border-bottom:1px solid var(--border,#e3e8ef);text-transform:uppercase;letter-spacing:.6px}
.sz-table td{padding:14px 22px;font-size:13px;border-bottom:1px solid var(--border-light,#f0f2f5);color:var(--text,#111827);vertical-align:middle}
.sz-table tr:last-child td{border-bottom:none}
.sz-zone-cell{display:flex;align-items:center;gap:10px}
.sz-zone-code-pill{padding:4px 10px;border-radius:6px;background:var(--primary-light,#eff6ff);color:var(--primary-dark,#1d4ed8);font-size:11px;font-weight:800;letter-spacing:.3px}
.sz-zone-name{font-size:13px;font-weight:600}
.sz-mini-pill{display:inline-block;min-width:32px;padding:3px 10px;border-radius:10px;font-size:12px;font-weight:700;text-align:center}
.sz-mini-lager{background:#ecfdf5;color:#065f46}
.sz-mini-einsatz{background:#eff6ff;color:#1d4ed8}
.sz-mini-reparatur{background:#fffbeb;color:#92400e}
.sz-mini-defekt{background:#fef2f2;color:#991b1b}

@media(max-width:900px){
    .sz-kpis{grid-template-columns:repeat(2,1fr)}
    .sz-bar-row{grid-template-columns:120px 1fr 40px;gap:8px}
    .sz-bar-name{display:none}
    .sz-table th:nth-child(3),.sz-table td:nth-child(3),
    .sz-table th:nth-child(4),.sz-table td:nth-child(4){display:none}
}
</style>