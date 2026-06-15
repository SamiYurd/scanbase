<?php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'lagerbestand';

$host = 'localhost';
$db   = 'scanbase';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB-Verbindung fehlgeschlagen: " . $e->getMessage());
}

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');
    $action = $_POST['api'];

    if ($action === 'list') {
        $where = [];
        $params = [];

        $status = $_POST['status'] ?? '';
        if ($status && $status !== 'alle') {
            $where[] = "d.status = ?";
            $params[] = $status;
        }

        $type = $_POST['device_type'] ?? '';
        if ($type && $type !== 'alle') {
            $where[] = "d.device_type = ?";
            $params[] = $type;
        }

        $search = trim($_POST['search'] ?? '');
        if ($search) {
            $where[] = "(d.barcode LIKE ? OR d.model LIKE ? OR d.manufacturer LIKE ? OR d.serial_number LIKE ? OR d.geraetenummer LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sort = $_POST['sort'] ?? 'updated_at';
        $dir = ($_POST['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
        $allowed = ['barcode','device_type','model','manufacturer','status','created_at','updated_at'];
        if (!in_array($sort, $allowed)) $sort = 'updated_at';

        $page = max(1, (int)($_POST['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $countSQL = "SELECT COUNT(*) FROM devices d $whereSQL";
        $stmt = $pdo->prepare($countSQL);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $sql = "SELECT d.*, e.vorname AS emp_vorname, e.nachname AS emp_nachname, e.personalnummer AS emp_pnr FROM devices d LEFT JOIN employees e ON d.employee_id = e.id $whereSQL ORDER BY d.$sort $dir LIMIT $perPage OFFSET $offset";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'devices' => $devices,
            'total' => $total,
            'page' => $page,
            'pages' => ceil($total / $perPage),
            'perPage' => $perPage
        ]);
        exit;
    }

    if ($action === 'export') {
        $stmt = $pdo->query("SELECT barcode, serial_number, geraetenummer, device_type, model, manufacturer, status, defect_category, notes, created_at, updated_at FROM devices ORDER BY barcode ASC");
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['devices' => $devices]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $pdo->beginTransaction();
        try {
            // Zuerst Aktivitäten löschen (FK constraint)
            $pdo->prepare("DELETE FROM activities WHERE device_id = ?")->execute([$id]);
            // Swaps löschen
            $pdo->prepare("DELETE FROM swaps WHERE defect_device_id = ? OR replacement_device_id = ?")->execute([$id, $id]);
            // Gerät löschen
            $pdo->prepare("DELETE FROM devices WHERE id = ?")->execute([$id]);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    if ($action === 'assign_geraetenummer') {
        require 'api/assign_geraetenummer.php';
        exit;
    }

    if ($action === 'update') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $st = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
        $st->execute([$id]);
        $dev = $st->fetch(PDO::FETCH_ASSOC);
        if (!$dev) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }

        $device_type = $_POST['device_type'] ?? $dev['device_type'];
        if (!in_array($device_type, ['scanner','kopfhoerer','ladegeraet'])) $device_type = $dev['device_type'];
        $status = $_POST['status'] ?? $dev['status'];
        if (!in_array($status, ['neu','lager','einsatz','defekt','reparatur','ausgemustert'])) $status = $dev['status'];
        $model = trim($_POST['model'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $serial_number = trim($_POST['serial_number'] ?? '');
        $part_number = trim($_POST['part_number'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        // Seriennummer-Eindeutigkeit prüfen (falls geändert)
        if ($serial_number !== '' && $serial_number !== (string)$dev['serial_number']) {
            $chk = $pdo->prepare("SELECT barcode FROM devices WHERE serial_number = ? AND id != ?");
            $chk->execute([$serial_number, $id]);
            $other = $chk->fetchColumn();
            if ($other) { echo json_encode(['error' => 'Diese Seriennummer ist bereits dem Gerät ' . $other . ' zugeordnet.']); exit; }
        }

        try {
            $pdo->prepare("UPDATE devices SET device_type = ?, model = ?, manufacturer = ?, serial_number = ?, part_number = ?, status = ?, notes = ? WHERE id = ?")
                ->execute([$device_type, $model ?: null, $manufacturer ?: null, $serial_number ?: null, $part_number ?: null, $status, $notes ?: null, $id]);
        } catch (Exception $e) {
            echo json_encode(['error' => 'Speichern fehlgeschlagen: ' . $e->getMessage()]);
            exit;
        }

        try {
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Bearbeitet', ?)")
                ->execute([$id, 'Gerätedaten im Lagerbestand bearbeitet']);
        } catch (Exception $e) { /* Logging optional */ }

        echo json_encode(['success' => true]);
        exit;
    }

    // Mitarbeiter suchen (für Ausgabe)
    if ($action === 'search_employee') {
        $q = trim($_POST['q'] ?? '');
        if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
        $like = "%$q%";
        $stmt = $pdo->prepare("SELECT id, vorname, nachname, personalnummer FROM employees WHERE (personalnummer LIKE ? OR vorname LIKE ? OR nachname LIKE ? OR CONCAT(vorname,' ',nachname) LIKE ?) AND aktiv = 1 ORDER BY nachname ASC LIMIT 10");
        $stmt->execute([$like, $like, $like, $like]);
        echo json_encode(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    // Neuen Mitarbeiter anlegen (für Ausgabe)
    if ($action === 'create_employee') {
        $vorname = trim($_POST['vorname'] ?? '');
        $nachname = trim($_POST['nachname'] ?? '');
        $personalnummer = trim($_POST['personalnummer'] ?? '');
        if (!$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Bitte Vorname, Nachname und Personalnummer ausfüllen']); exit; }
        $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ?");
        $check->execute([$personalnummer]);
        if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }
        $pdo->prepare("INSERT INTO employees (personalnummer, vorname, nachname) VALUES (?, ?, ?)")->execute([$personalnummer, $vorname, $nachname]);
        $id = $pdo->lastInsertId();
        echo json_encode(['success' => true, 'employee' => ['id' => $id, 'vorname' => $vorname, 'nachname' => $nachname, 'personalnummer' => $personalnummer]]);
        exit;
    }

    // Gerät ausgeben (an Mitarbeiter, Status -> Einsatz)
    if ($action === 'issue') {
        $device_id = (int)($_POST['device_id'] ?? 0);
        $employee_id = (int)($_POST['employee_id'] ?? 0);
        if (!$device_id || !$employee_id) { echo json_encode(['error' => 'Gerät und Mitarbeiter erforderlich']); exit; }
        $st = $pdo->prepare("SELECT status, barcode FROM devices WHERE id = ?");
        $st->execute([$device_id]);
        $dev = $st->fetch(PDO::FETCH_ASSOC);
        if (!$dev) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }
        if ($dev['status'] !== 'lager') { echo json_encode(['error' => 'Nur Geräte mit Status „Lager" können ausgegeben werden.']); exit; }
        $emp = $pdo->prepare("SELECT vorname, nachname, personalnummer FROM employees WHERE id = ?");
        $emp->execute([$employee_id]);
        $empData = $emp->fetch(PDO::FETCH_ASSOC);
        if (!$empData) { echo json_encode(['error' => 'Mitarbeiter nicht gefunden']); exit; }
        $pdo->prepare("UPDATE devices SET employee_id = ?, status = 'einsatz' WHERE id = ?")->execute([$employee_id, $device_id]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgabe', ?)")
            ->execute([$device_id, 'Ausgegeben an: ' . $empData['vorname'] . ' ' . $empData['nachname'] . ' (' . $empData['personalnummer'] . ')']);
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Stats
$total = $pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$neu = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'neu'")->fetchColumn();
$lager = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'lager'")->fetchColumn();
$einsatz = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'einsatz'")->fetchColumn();
$reparatur = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$defekt = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();
$ausgemustert = $pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'ausgemustert'")->fetchColumn();
$scannerCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'scanner'")->fetchColumn();
$kopfhoererCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'kopfhoerer'")->fetchColumn();
$ladegeraetCount = $pdo->query("SELECT COUNT(*) FROM devices WHERE device_type = 'ladegeraet'")->fetchColumn();

// Zähler-Matrix [Gerätetyp][Status] – damit die Status-Filter zum gewählten Typ-Tab passen
$statusKeys = ['neu','lager','einsatz','reparatur','defekt','ausgemustert'];
$typeKeys = ['alle','scanner','kopfhoerer','ladegeraet'];
$countMatrix = [];
foreach ($typeKeys as $tk) {
    $countMatrix[$tk] = ['alle' => 0];
    foreach ($statusKeys as $sk) $countMatrix[$tk][$sk] = 0;
}
$matrixRows = $pdo->query("SELECT device_type, status, COUNT(*) AS cnt FROM devices GROUP BY device_type, status")->fetchAll(PDO::FETCH_ASSOC);
foreach ($matrixRows as $r) {
    $t = $r['device_type']; $s = $r['status']; $c = (int)$r['cnt'];
    if (!isset($countMatrix[$t]) || !array_key_exists($s, $countMatrix[$t])) continue;
    $countMatrix[$t][$s] += $c;
    $countMatrix[$t]['alle'] += $c;
    $countMatrix['alle'][$s] += $c;
    $countMatrix['alle']['alle'] += $c;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lagerbestand - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --bg:#f0f2f5;--surface:#fff;--surface-hover:#fafbfc;
            --border:#e3e8ef;--border-light:#f0f2f5;
            --text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;
            --primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;
            --green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;
            --amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;
            --red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;
            --purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6;
            --slate:#64748b;--slate-light:#f1f5f9;
            --r:12px;--r-lg:16px;
            --sh-md:0 4px 6px -1px rgba(0,0,0,.07),0 2px 4px -2px rgba(0,0,0,.05);
            --tr:.2s cubic-bezier(.4,0,.2,1)
        }
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

        .header{background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);padding:0 40px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100;border-bottom:1px solid rgba(255,255,255,.06)}
        .logo{display:flex;align-items:center;gap:12px;color:#fff;font-size:19px;font-weight:700;text-decoration:none;letter-spacing:-.3px}
        .logo-icon{width:64px;height:64px;border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden}
        .logo-icon img{width:100%;height:100%;object-fit:contain}
        .header-nav{display:flex;align-items:center;gap:4px}
        .header-nav a{color:rgba(255,255,255,.55);font-size:13px;font-weight:500;text-decoration:none;padding:8px 14px;border-radius:8px;transition:all var(--tr)}
        .header-nav a:hover{color:#fff;background:rgba(255,255,255,.08)}
        .header-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
        .header-right{display:flex;align-items:center;gap:16px}
        .header-time{color:rgba(255,255,255,.4);font-size:13px;font-weight:500}
        .header-divider{width:1px;height:24px;background:rgba(255,255,255,.1)}
        .header-user{display:flex;align-items:center;gap:10px;color:rgba(255,255,255,.8);font-size:13px;font-weight:600;padding:6px 12px 6px 6px;border-radius:10px}
        .user-avatar{width:32px;height:32px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}

        .main{max-width:1240px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-top{display:flex;align-items:center;justify-content:space-between;margin:0 0 24px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 4px}
        .page-head p{font-size:14px;color:var(--text-sec)}

        /* Type Tabs */
        .type-tabs{display:flex;gap:6px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:6px;margin:0 0 16px}
        .type-tab{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 16px;font-size:13px;font-weight:700;font-family:inherit;border:none;border-radius:10px;cursor:pointer;background:transparent;color:var(--text-sec);transition:all var(--tr)}
        .type-tab:hover{background:var(--surface-hover);color:var(--text)}
        .type-tab.active{background:var(--primary);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .type-tab-count{font-size:11px;font-weight:800;padding:2px 8px;border-radius:20px;background:var(--border-light);color:var(--text-sec)}
        .type-tab.active .type-tab-count{background:rgba(255,255,255,.25);color:#fff}
        @media(max-width:600px){.type-tab-label{font-size:12px}.type-tab{padding:10px 8px}}

        /* Stats Row */
        .stats-row{display:flex;gap:10px;margin:0 0 24px;flex-wrap:wrap}
        .mini-stat{display:flex;align-items:center;gap:10px;padding:12px 16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r);cursor:pointer;transition:all var(--tr);flex:1;min-width:120px}
        .mini-stat:hover{border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.06)}
        .mini-stat.active{border-color:var(--primary);background:var(--primary-light);box-shadow:0 0 0 3px rgba(37,99,235,.06)}
        .mini-stat-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
        .mini-stat-info{flex:1}
        .mini-stat-label{font-size:11px;color:var(--text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.3px}
        .mini-stat-val{font-size:18px;font-weight:800;letter-spacing:-.3px;margin:1px 0 0}

        /* Toolbar */
        .toolbar{display:flex;align-items:center;gap:12px;margin:0 0 16px;flex-wrap:wrap}
        .search-wrap{position:relative;flex:1;min-width:220px}
        .search-input{width:100%;padding:10px 14px 10px 38px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .search-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .search-input::placeholder{color:var(--text-muted)}
        .search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .search-icon svg{width:16px;height:16px}
        .filter-select{padding:10px 32px 10px 14px;border:1px solid var(--border);border-radius:var(--r);font-size:13px;font-family:inherit;font-weight:600;background:var(--surface);cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;transition:border-color var(--tr)}
        .filter-select:focus{outline:none;border-color:var(--primary)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;font-size:13px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .btn svg{width:15px;height:15px}

        /* Table */
        .table-wrap{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden}
        #tableBody{overflow-x:auto}
        #tableBody table{min-width:880px}
        /* Aktions-Spalte rechts fixieren, damit die Buttons immer sichtbar bleiben */
        #tableBody thead th:last-child,
        #tableBody tbody td:last-child{position:sticky;right:0;z-index:2}
        #tableBody thead th:last-child{background:var(--surface-hover);z-index:3}
        #tableBody tbody td:last-child{background:var(--surface);box-shadow:-6px 0 8px -6px rgba(15,23,42,.12)}
        #tableBody tbody tr:hover td:last-child{background:var(--surface-hover)}
        .table-header{padding:16px 24px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--border)}
        .table-header h3{font-size:15px;font-weight:700;margin:0}
        .table-count{font-size:12px;color:var(--text-muted);font-weight:500}
        table{width:100%;border-collapse:collapse}
        thead th{text-align:left;padding:10px 20px;font-size:11px;font-weight:700;color:var(--text-muted);background:var(--surface-hover);border-bottom:1px solid var(--border);text-transform:uppercase;letter-spacing:.6px;cursor:pointer;user-select:none;transition:color var(--tr);white-space:nowrap}
        thead th:hover{color:var(--text)}
        thead th.sorted{color:var(--primary)}
        thead th .sort-arrow{display:inline-block;margin-left:4px;font-size:10px}
        tbody td{padding:14px 20px;font-size:13px;border-bottom:1px solid var(--border-light);color:var(--text-sec);vertical-align:middle}
        tbody tr{transition:background var(--tr)}
        tbody tr:hover td{background:var(--surface-hover)}
        tbody tr:last-child td{border-bottom:none}
        .device-code{font-weight:700;color:var(--text);font-size:13px;white-space:nowrap}
        .type-badge{font-size:11px;font-weight:700;padding:4px 10px;border-radius:6px;display:inline-block;white-space:nowrap}
        .type-scanner{background:var(--primary-light);color:var(--primary-dark)}
        .type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}
        .type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}
        .status-pill{font-size:11px;font-weight:700;padding:4px 12px;border-radius:20px;display:inline-block;white-space:nowrap}
        .status-neu{background:#ccfbf1;color:#0f766e}
        .status-lager{background:var(--green-light);color:var(--green-dark)}
        .status-einsatz{background:var(--primary-light);color:var(--primary-dark)}
        .status-reparatur{background:var(--amber-light);color:var(--amber-dark)}
        .status-defekt{background:var(--red-light);color:var(--red-dark)}
        .status-ausgemustert{background:var(--slate-light);color:#475569}
        .model-text{font-weight:600;color:var(--text)}
        .mfr-text{color:var(--text-sec)}
        .date-text{font-variant-numeric:tabular-nums;white-space:nowrap}

        /* Action Buttons */
        .del-btn{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .del-btn:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
        .edit-btn{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .edit-btn:hover{background:var(--primary-light);border-color:var(--primary);color:var(--primary)}
        .edit-btn svg{width:15px;height:15px}
        .issue-btn{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted);transition:all var(--tr)}
        .issue-btn:hover{background:var(--green-light);border-color:var(--green);color:var(--green-dark)}
        .issue-btn svg{width:15px;height:15px}
        .row-actions{display:flex;gap:6px;justify-content:flex-end}
        .emp-tag{font-size:11px;color:var(--text-muted);font-weight:600;margin:3px 0 0}

        /* Mitarbeiter-Suche im Ausgabe-Modal */
        .emp-results{max-height:210px;overflow:auto;margin:0 0 4px}
        .emp-result{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;border:1px solid var(--border);border-radius:8px;margin:0 0 6px;cursor:pointer;transition:all var(--tr);background:var(--surface)}
        .emp-result:hover{border-color:var(--primary);background:var(--primary-light)}
        .er-name{font-size:13px;font-weight:700;color:var(--text)}
        .er-meta{font-size:12px;color:var(--text-muted)}
        .is-selected{display:none;align-items:center;gap:8px;padding:11px 14px;background:var(--green-light);border:1px solid var(--green);border-radius:8px;font-size:13px;font-weight:700;color:var(--green-dark);margin:0 0 8px}
        .is-selected.show{display:flex}
        .is-new summary{cursor:pointer;font-size:12px;font-weight:700;color:var(--primary)}

        /* Notiz-Spalte */
        .note-cell-text{display:inline-flex;align-items:center;gap:5px;max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:12px;color:var(--text-sec)}
        .note-cell-text svg{width:13px;height:13px;flex-shrink:0;color:var(--amber)}

        /* Edit Modal */
        .modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.45);display:none;align-items:center;justify-content:center;z-index:1000;padding:20px}
        .modal-overlay.show{display:flex;animation:fadeUp .2s ease}
        .modal{background:var(--surface);border-radius:var(--r-lg);width:100%;max-width:560px;max-height:90vh;overflow:auto;box-shadow:0 20px 50px rgba(0,0,0,.3)}
        .modal-head{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border)}
        .modal-head h3{font-size:17px;font-weight:800}
        .modal-close{width:32px;height:32px;border:1px solid var(--border);border-radius:8px;background:var(--surface);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-muted)}
        .modal-close:hover{background:var(--red-light);border-color:var(--red);color:var(--red)}
        .modal-close svg{width:16px;height:16px}
        .modal-body{padding:20px 22px}
        .modal-foot{display:flex;justify-content:flex-end;gap:10px;padding:16px 22px;border-top:1px solid var(--border)}
        .ef-barcode{font-size:13px;color:var(--text-sec);background:var(--border-light);border:1px solid var(--border);border-radius:8px;padding:10px 14px;margin:0 0 16px}
        .ef-row{display:flex;gap:14px}
        .ef-group{flex:1;margin:0 0 14px}
        .ef-group label{display:block;font-size:12px;font-weight:700;color:var(--text-sec);margin:0 0 5px}
        .ef-input{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:14px;font-family:inherit;background:var(--surface);color:var(--text)}
        .ef-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        textarea.ef-input{resize:vertical;min-height:60px}
        .ef-alert{display:none;background:var(--red-light);color:var(--red-dark);border-radius:8px;padding:10px 14px;font-size:13px;font-weight:600;margin:4px 0 0}
        .ef-alert.show{display:block}
        @media(max-width:560px){.ef-row{flex-direction:column;gap:0}}

        /* Pagination */
        .pagination{display:flex;align-items:center;justify-content:space-between;padding:14px 24px;border-top:1px solid var(--border)}
        .pagination-info{font-size:12px;color:var(--text-muted);font-weight:500}
        .pagination-btns{display:flex;gap:4px}
        .page-btn{width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:1px solid var(--border);border-radius:8px;font-size:13px;font-weight:600;background:var(--surface);color:var(--text-sec);cursor:pointer;transition:all var(--tr)}
        .page-btn:hover{border-color:var(--primary);color:var(--primary)}
        .page-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}
        .page-btn:disabled{opacity:.4;cursor:not-allowed}
        .page-btn svg{width:14px;height:14px}

        /* Empty */
        .empty{text-align:center;padding:56px 20px;color:var(--text-muted)}
        .empty svg{width:48px;height:48px;margin:0 0 14px;stroke:var(--border)}
        .empty p{font-size:14px;line-height:1.6}

        /* Loading */
        .loading-overlay{display:none;align-items:center;justify-content:center;padding:60px;color:var(--text-muted);font-size:14px;gap:10px}
        .loading-overlay.show{display:flex}
        .loader{width:20px;height:20px;border:2px solid var(--border);border-top-color:var(--primary);border-radius:50%;animation:spin .6s linear infinite}
        @keyframes spin{to{transform:rotate(360deg)}}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .fade-up{animation:fadeUp .3s ease}

        @media(max-width:900px){.main{padding:24px 20px 40px}.header{padding:0 20px}.stats-row{gap:8px}.toolbar{flex-direction:column;align-items:stretch}.search-wrap{min-width:auto}}
        @media(max-width:600px){.header-nav{display:none}.page-top{flex-direction:column;align-items:flex-start;gap:16px}table th:nth-child(4),table td:nth-child(4),table th:nth-child(6),table td:nth-child(6){display:none}.stats-row .mini-stat{min-width:calc(50% - 5px);flex:none}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-top">
        <div class="page-head">
            <h1>Lagerbestand</h1>
            <p><?= $total ?> Geräte insgesamt · <?= $scannerCount ?> Scanner · <?= $kopfhoererCount ?> Kopfhörer</p>
        </div>
        <div style="display:flex;gap:10px">
            <a href="anlegen.php" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Neues Gerät</a>
            <button class="btn btn-secondary" id="btnExport"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>Export CSV</button>
        </div>
    </div>

    <!-- Geräte-Typ Tabs -->
    <div class="type-tabs" id="typeTabs">
        <button class="type-tab active" data-type="alle"><span class="type-tab-label">Alle</span><span class="type-tab-count"><?= $total ?></span></button>
        <button class="type-tab" data-type="scanner"><span class="type-tab-label">Scanner</span><span class="type-tab-count"><?= $scannerCount ?></span></button>
        <button class="type-tab" data-type="kopfhoerer"><span class="type-tab-label">Kopfhörer</span><span class="type-tab-count"><?= $kopfhoererCount ?></span></button>
        <button class="type-tab" data-type="ladegeraet"><span class="type-tab-label">Ladegerät</span><span class="type-tab-count"><?= $ladegeraetCount ?></span></button>
    </div>

    <!-- Status Filter -->
    <div class="stats-row" id="statusFilter">
        <div class="mini-stat active" data-status="alle">
            <div class="mini-stat-dot" style="background:var(--primary)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Alle</div><div class="mini-stat-val"><?= $total ?></div></div>
        </div>
        <div class="mini-stat" data-status="neu">
            <div class="mini-stat-dot" style="background:#0d9488"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Neu</div><div class="mini-stat-val"><?= $neu ?></div></div>
        </div>
        <div class="mini-stat" data-status="lager">
            <div class="mini-stat-dot" style="background:var(--green)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Lager</div><div class="mini-stat-val"><?= $lager ?></div></div>
        </div>
        <div class="mini-stat" data-status="einsatz">
            <div class="mini-stat-dot" style="background:var(--primary)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Einsatz</div><div class="mini-stat-val"><?= $einsatz ?></div></div>
        </div>
        <div class="mini-stat" data-status="reparatur">
            <div class="mini-stat-dot" style="background:var(--amber)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Reparatur</div><div class="mini-stat-val"><?= $reparatur ?></div></div>
        </div>
        <div class="mini-stat" data-status="defekt">
            <div class="mini-stat-dot" style="background:var(--red)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Defekt</div><div class="mini-stat-val"><?= $defekt ?></div></div>
        </div>
        <div class="mini-stat" data-status="ausgemustert">
            <div class="mini-stat-dot" style="background:var(--slate)"></div>
            <div class="mini-stat-info"><div class="mini-stat-label">Ausgemustert</div><div class="mini-stat-val"><?= $ausgemustert ?></div></div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar">
        <div class="search-wrap">
            <div class="search-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg></div>
            <input type="text" class="search-input" id="searchInput" placeholder="Barcode, Modell oder Hersteller suchen...">
        </div>
    </div>

    <!-- Table -->
    <div class="table-wrap">
        <div class="table-header">
            <h3>Geräteliste</h3>
            <span class="table-count" id="tableCount"></span>
        </div>
        <div class="loading-overlay" id="loading"><div class="loader"></div>Laden...</div>
        <div id="tableBody"></div>
        <div class="pagination" id="pagination" style="display:none">
            <span class="pagination-info" id="paginationInfo"></span>
            <div class="pagination-btns" id="paginationBtns"></div>
        </div>
    </div>

</main>

<!-- Bearbeiten-Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <div class="modal-head">
            <h3>Gerät bearbeiten</h3>
            <button class="modal-close" id="editClose" title="Schließen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <div class="ef-barcode">Barcode: <strong id="efBarcode"></strong> · Gerätenummer: <strong id="efGeraetenummer"></strong></div>
            <input type="hidden" id="efId">
            <div class="ef-row">
                <div class="ef-group">
                    <label>Gerätetyp</label>
                    <select class="ef-input" id="efType">
                        <option value="scanner">Scanner</option>
                        <option value="kopfhoerer">Kopfhörer</option>
                        <option value="ladegeraet">Ladegerät</option>
                    </select>
                </div>
                <div class="ef-group">
                    <label>Status</label>
                    <select class="ef-input" id="efStatus">
                        <option value="neu">Neu</option>
                        <option value="lager">Lager</option>
                        <option value="einsatz">Im Einsatz</option>
                        <option value="reparatur">Reparatur</option>
                        <option value="defekt">Defekt</option>
                        <option value="ausgemustert">Ausgemustert</option>
                    </select>
                </div>
            </div>
            <div class="ef-row">
                <div class="ef-group"><label>Modell</label><input class="ef-input" id="efModel" type="text"></div>
                <div class="ef-group"><label>Hersteller</label><input class="ef-input" id="efMfr" type="text"></div>
            </div>
            <div class="ef-row">
                <div class="ef-group"><label>Seriennummer</label><input class="ef-input" id="efSerial" type="text"></div>
                <div class="ef-group"><label>Teilenummer (P/N)</label><input class="ef-input" id="efPart" type="text"></div>
            </div>
            <div class="ef-group" style="margin:0"><label>Notizen</label><textarea class="ef-input" id="efNotes"></textarea></div>
            <div class="ef-alert" id="efAlert"></div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-secondary" id="editCancel">Abbrechen</button>
            <button class="btn btn-primary" id="editSave">Speichern</button>
        </div>
    </div>
</div>

<!-- Ausgabe-Modal -->
<div class="modal-overlay" id="issueModal">
    <div class="modal">
        <div class="modal-head">
            <h3>Gerät ausgeben</h3>
            <button class="modal-close" id="issueClose" title="Schließen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <div class="ef-barcode">Gerät: <strong id="isDevInfo"></strong></div>
            <input type="hidden" id="isDevId">
            <div class="ef-group" style="margin:0 0 8px">
                <label>Mitarbeiter suchen (Name oder Personalnummer)</label>
                <input class="ef-input" id="isEmpSearch" type="text" placeholder="z. B. Mustermann oder P-1001" autocomplete="off">
            </div>
            <div class="emp-results" id="isEmpResults"></div>
            <div class="is-selected" id="isSelected"></div>
            <details class="is-new" id="isNewWrap">
                <summary>Mitarbeiter nicht gefunden? Neuen anlegen</summary>
                <div class="ef-row" style="margin-top:10px">
                    <div class="ef-group"><label>Vorname</label><input class="ef-input" id="isNewVorname" type="text"></div>
                    <div class="ef-group"><label>Nachname</label><input class="ef-input" id="isNewNachname" type="text"></div>
                </div>
                <div class="ef-group"><label>Personalnummer</label><input class="ef-input" id="isNewPnr" type="text"></div>
                <button class="btn btn-secondary" id="isCreateBtn" type="button">Anlegen &amp; auswählen</button>
            </details>
            <div class="ef-alert" id="isAlert"></div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-secondary" id="issueCancel">Abbrechen</button>
            <button class="btn btn-primary" id="issueConfirm" disabled>Ausgeben</button>
        </div>
    </div>
</div>

<script>
(function(){
    var countMatrix = <?= json_encode($countMatrix, JSON_UNESCAPED_UNICODE) ?>;
    var currentStatus = 'alle';
    var currentType = 'alle';
    var currentSearch = '';
    var currentSort = 'updated_at';
    var currentDir = 'DESC';
    var currentPage = 1;
    var currentDevices = [];

    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('lagerbestand.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){console.error(e)});
    }

    var statusLabels={neu:'Neu',lager:'Lager',einsatz:'Im Einsatz',reparatur:'Reparatur',defekt:'Defekt',ausgemustert:'Ausgemustert'};
    var statusClasses={neu:'status-neu',lager:'status-lager',einsatz:'status-einsatz',reparatur:'status-reparatur',defekt:'status-defekt',ausgemustert:'status-ausgemustert'};

    function formatDate(d){if(!d)return '–';var p=d.split(/[-T ]/);if(p.length<3)return d;return p[2].substring(0,2)+'.'+p[1]+'.'+p[0]}
    function esc(s){return (s==null?'':String(s)).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

    function loadData(){
        $('loading').classList.add('show');
        $('tableBody').innerHTML='';
        post({
            api:'list',
            status:currentStatus,
            device_type:currentType,
            search:currentSearch,
            sort:currentSort,
            dir:currentDir,
            page:currentPage
        },function(res){
            $('loading').classList.remove('show');
            currentDevices = res.devices || [];
            $('tableCount').textContent=res.total+' Gerät'+(res.total!==1?'e':'');
            if(!res.devices.length){
                $('tableBody').innerHTML='<div class="empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg><p>Keine Geräte gefunden.</p></div>';
                $('pagination').style.display='none';
                return;
            }
            var sortArrow=function(col){
                if(col!==currentSort)return '';
                return '<span class="sort-arrow">'+(currentDir==='ASC'?'▲':'▼')+'</span>';
            };
            var html='<table><thead><tr>';
            html+='<th class="'+(currentSort==='barcode'?'sorted':'')+'" data-sort="barcode">Barcode'+sortArrow('barcode')+'</th>';
            html+='<th class="'+(currentSort==='device_type'?'sorted':'')+'" data-sort="device_type">Typ'+sortArrow('device_type')+'</th>';
            html+='<th class="'+(currentSort==='model'?'sorted':'')+'" data-sort="model">Modell'+sortArrow('model')+'</th>';
            html+='<th class="'+(currentSort==='manufacturer'?'sorted':'')+'" data-sort="manufacturer">Hersteller'+sortArrow('manufacturer')+'</th>';
            html+='<th>Gerätenummer</th>';
            html+='<th class="'+(currentSort==='status'?'sorted':'')+'" data-sort="status">Status'+sortArrow('status')+'</th>';
            html+='<th class="'+(currentSort==='updated_at'?'sorted':'')+'" data-sort="updated_at">Aktualisiert'+sortArrow('updated_at')+'</th>';
            html+='<th>Notiz</th>';
            html+='<th style="width:96px"></th>';
            html+='</tr></thead><tbody>';
            res.devices.forEach(function(d){
                var typeLabel=d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
                var typeCls=d.device_type==='scanner'?'type-scanner':(d.device_type==='kopfhoerer'?'type-kopfhoerer':'type-ladegeraet');
                html+='<tr>';
                html+='<td><span class="device-code">'+d.barcode+'</span></td>';
                html+='<td><span class="type-badge '+typeCls+'">'+typeLabel+'</span></td>';
                html+='<td><span class="model-text">'+(d.model||'–')+'</span></td>';
                html+='<td><span class="mfr-text">'+(d.manufacturer||'–')+'</span></td>';
                if(d.geraetenummer){
                    html+='<td><span title="Einmalig zugeordnet – gesperrt" style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:var(--text);background:var(--border-light);padding:3px 9px;border-radius:5px">'+d.geraetenummer+'<span style="opacity:.45;font-size:10px">🔒</span></span></td>';
                } else {
                    html+='<td><button class="assign-gn-btn" data-id="'+d.id+'" data-serial="'+(d.serial_number||'')+'" style="font-size:11px;font-weight:600;font-family:inherit;border:1px dashed var(--primary);color:var(--primary);background:transparent;padding:4px 10px;border-radius:6px;cursor:pointer">+ zuordnen</button></td>';
                }
                html+='<td><span class="status-pill '+(statusClasses[d.status]||'')+'">'+(statusLabels[d.status]||d.status)+'</span>'+(d.emp_vorname?'<div class="emp-tag">→ '+esc(d.emp_vorname+' '+d.emp_nachname)+'</div>':'')+'</td>';
                html+='<td><span class="date-text">'+formatDate(d.updated_at)+'</span></td>';
                html+='<td>'+(d.notes&&d.notes.trim()?'<span class="note-cell-text" title="'+esc(d.notes)+'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>'+esc(d.notes)+'</span>':'<span style="color:var(--text-muted)">–</span>')+'</td>';
                html+='<td><div class="row-actions">'+(d.status==='lager'?'<button class="issue-btn" data-id="'+d.id+'" title="Ausgeben"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></button>':'')+'<button class="edit-btn" data-id="'+d.id+'" title="Bearbeiten"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg></button><button class="del-btn" data-id="'+d.id+'" data-barcode="'+d.barcode+'" title="Löschen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:15px;height:15px"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg></button></div></td>';
                html+='</tr>';
            });
            html+='</tbody></table>';
            $('tableBody').innerHTML=html;

            // Sortierung
            document.querySelectorAll('thead th[data-sort]').forEach(function(th){
                th.addEventListener('click',function(){
                    var col=this.dataset.sort;
                    if(currentSort===col){currentDir=currentDir==='ASC'?'DESC':'ASC'}
                    else{currentSort=col;currentDir='ASC'}
                    currentPage=1;
                    loadData();
                });
            });

            // Löschen
            document.querySelectorAll('.del-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var id=this.dataset.id;
                    var barcode=this.dataset.barcode;
                    if(!confirm('Gerät "'+barcode+'" wirklich löschen?\n\nDas Gerät und seine gesamte Historie werden unwiderruflich entfernt.'))return;
                    post({api:'delete',device_id:id},function(res){
                        if(res.error){alert('Fehler: '+res.error);return}
                        loadData();
                    });
                });
            });

            // Bearbeiten
            document.querySelectorAll('.edit-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var id=this.dataset.id;
                    var d=currentDevices.filter(function(x){return String(x.id)===String(id)})[0];
                    if(d) openEdit(d);
                });
            });

            // Ausgeben
            document.querySelectorAll('.issue-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var id=this.dataset.id;
                    var d=currentDevices.filter(function(x){return String(x.id)===String(id)})[0];
                    if(d) openIssue(d);
                });
            });

            // Gerätenummer zuordnen (einmalig)
            document.querySelectorAll('.assign-gn-btn').forEach(function(btn){
                btn.addEventListener('click',function(){
                    var id=this.dataset.id;
                    var serial=this.dataset.serial||'(keine Seriennummer)';
                    var nummer=prompt('Gerätenummer (Aufkleber) für Seriennummer '+serial+' eingeben.\n\nHinweis: Die Zuordnung ist einmalig und kann danach NICHT mehr geändert werden.');
                    if(nummer===null)return;
                    nummer=nummer.trim();
                    if(!nummer)return;
                    post({api:'assign_geraetenummer',device_id:id,geraetenummer:nummer},function(res){
                        if(res.error){alert('Fehler: '+res.error);return}
                        loadData();
                    });
                });
            });

            // Pagination
            if(res.pages>1){
                $('pagination').style.display='flex';
                var start=(res.page-1)*res.perPage+1;
                var end=Math.min(res.page*res.perPage,res.total);
                $('paginationInfo').textContent=start+'–'+end+' von '+res.total;
                var btns='';
                btns+='<button class="page-btn" data-page="'+(res.page-1)+'" '+(res.page<=1?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg></button>';
                var startP=Math.max(1,res.page-2);
                var endP=Math.min(res.pages,res.page+2);
                for(var i=startP;i<=endP;i++){
                    btns+='<button class="page-btn'+(i===res.page?' active':'')+'" data-page="'+i+'">'+i+'</button>';
                }
                btns+='<button class="page-btn" data-page="'+(res.page+1)+'" '+(res.page>=res.pages?'disabled':'')+'><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg></button>';
                $('paginationBtns').innerHTML=btns;
                document.querySelectorAll('.page-btn[data-page]').forEach(function(btn){
                    btn.addEventListener('click',function(){
                        if(this.disabled)return;
                        currentPage=parseInt(this.dataset.page);
                        loadData();
                        document.querySelector('.table-wrap').scrollIntoView({behavior:'smooth',block:'start'});
                    });
                });
            } else {
                $('pagination').style.display='none';
            }
        });
    }

    // Status-Zähler an den gewählten Gerätetyp anpassen (damit Zähler und Liste übereinstimmen)
    function updateStatusCounts(){
        var m = countMatrix[currentType] || countMatrix['alle'];
        document.querySelectorAll('.mini-stat[data-status]').forEach(function(el){
            var s = el.dataset.status;
            var v = (s === 'alle') ? m['alle'] : (m[s] || 0);
            var valEl = el.querySelector('.mini-stat-val');
            if(valEl) valEl.textContent = v;
        });
    }

    // Status Filter
    document.querySelectorAll('.mini-stat[data-status]').forEach(function(el){
        el.addEventListener('click',function(){
            document.querySelectorAll('.mini-stat').forEach(function(e){e.classList.remove('active')});
            this.classList.add('active');
            currentStatus=this.dataset.status;
            currentPage=1;
            loadData();
        });
    });

    // Geräte-Typ Tabs
    document.querySelectorAll('.type-tab').forEach(function(tab){
        tab.addEventListener('click',function(){
            document.querySelectorAll('.type-tab').forEach(function(t){t.classList.remove('active')});
            this.classList.add('active');
            currentType=this.dataset.type;
            currentPage=1;
            updateStatusCounts();
            loadData();
        });
    });

    // Search (Tippen filtert live; ein Scan zeigt den Treffer und leert danach das Feld)
    var searchTimeout;
    var lastKeyTime = 0;
    var rapidCount = 0;
    var searchEl = $('searchInput');

    function runSearch(val, clearAfter){
        currentSearch = val;
        currentPage = 1;
        loadData();              // Treffer bleibt in der Liste sichtbar
        if(clearAfter){
            searchEl.value = ''; // nur das Eingabefeld wird geleert
            searchEl.focus();    // bereit für den nächsten Scan
        }
    }

    searchEl.addEventListener('input',function(){
        clearTimeout(searchTimeout);
        var now = Date.now();
        // Scanner tippen extrem schnell (< 40 ms je Zeichen) -> als Scan erkennen
        if(now - lastKeyTime < 40) rapidCount++; else rapidCount = 0;
        lastKeyTime = now;
        var val = this.value.trim();
        var looksLikeScan = rapidCount >= 3;
        searchTimeout = setTimeout(function(){
            runSearch(val, looksLikeScan && !!val);
            rapidCount = 0;
        }, looksLikeScan ? 120 : 300);
    });

    // Scanner mit Enter-Suffix: sofort suchen und Feld leeren
    searchEl.addEventListener('keydown',function(e){
        if(e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(searchTimeout);
        var val = this.value.trim();
        if(val) runSearch(val, true); else { this.value=''; this.focus(); }
        rapidCount = 0;
    });

    // CSV Export
    $('btnExport').addEventListener('click',function(){
        post({api:'export'},function(res){
            if(!res.devices||!res.devices.length){alert('Keine Daten zum Exportieren');return}
            var headers=['Barcode','Seriennummer','Gerätenummer','Typ','Modell','Hersteller','Status','Defekt','Notizen','Erstellt','Aktualisiert'];
            var csv=headers.join(';')+'\n';
            res.devices.forEach(function(d){
                csv+=[d.barcode,d.serial_number||'',d.geraetenummer||'',d.device_type,d.model||'',d.manufacturer||'',d.status,d.defect_category||'','"'+(d.notes||'').replace(/"/g,'""')+'"',d.created_at,d.updated_at].join(';')+'\n';
            });
            var blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8;'});
            var url=URL.createObjectURL(blob);
            var a=document.createElement('a');
            a.href=url;a.download='scanbase_lagerbestand_'+new Date().toISOString().slice(0,10)+'.csv';
            document.body.appendChild(a);a.click();document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });
    });

    // === Bearbeiten-Modal ===
    function openEdit(d){
        $('efId').value = d.id;
        $('efBarcode').textContent = d.barcode || '–';
        $('efGeraetenummer').textContent = d.geraetenummer || '—';
        $('efType').value = d.device_type || 'scanner';
        $('efStatus').value = d.status || 'lager';
        $('efModel').value = d.model || '';
        $('efMfr').value = d.manufacturer || '';
        $('efSerial').value = d.serial_number || '';
        $('efPart').value = d.part_number || '';
        $('efNotes').value = d.notes || '';
        $('efAlert').classList.remove('show');
        $('editModal').classList.add('show');
    }
    function closeEdit(){ $('editModal').classList.remove('show'); }
    function saveEdit(){
        var alertEl = $('efAlert');
        alertEl.classList.remove('show');
        $('editSave').disabled = true;
        post({
            api: 'update',
            device_id: $('efId').value,
            device_type: $('efType').value,
            status: $('efStatus').value,
            model: $('efModel').value.trim(),
            manufacturer: $('efMfr').value.trim(),
            serial_number: $('efSerial').value.trim(),
            part_number: $('efPart').value.trim(),
            notes: $('efNotes').value.trim()
        }, function(res){
            $('editSave').disabled = false;
            if(res.error){ alertEl.textContent = 'Fehler: ' + res.error; alertEl.classList.add('show'); return; }
            closeEdit();
            loadData();
        });
    }
    $('editSave').addEventListener('click', saveEdit);
    $('editCancel').addEventListener('click', closeEdit);
    $('editClose').addEventListener('click', closeEdit);
    $('editModal').addEventListener('click', function(e){ if(e.target === this) closeEdit(); });
    document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeEdit(); });

    // === Ausgabe-Modal ===
    var issueEmpTimeout = null;
    var issueSelectedEmp = null;
    function openIssue(d){
        $('isDevId').value = d.id;
        var tl = d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        $('isDevInfo').textContent = d.barcode + ' · ' + tl + (d.model?(' · '+d.model):'');
        $('isEmpSearch').value = '';
        $('isEmpResults').innerHTML = '';
        $('isSelected').classList.remove('show');
        $('isSelected').innerHTML = '';
        $('isNewVorname').value=''; $('isNewNachname').value=''; $('isNewPnr').value='';
        $('isNewWrap').open = false;
        $('isAlert').classList.remove('show');
        issueSelectedEmp = null;
        $('issueConfirm').disabled = true;
        $('issueModal').classList.add('show');
        setTimeout(function(){ $('isEmpSearch').focus(); }, 50);
    }
    function closeIssue(){ $('issueModal').classList.remove('show'); }
    function renderEmpResults(list){
        var box = $('isEmpResults');
        if(!list.length){ box.innerHTML = '<div style="font-size:12px;color:var(--text-muted);padding:6px 2px">Kein Mitarbeiter gefunden. Du kannst unten einen neuen anlegen.</div>'; return; }
        var h='';
        list.forEach(function(e){
            var nm=(e.vorname||'')+' '+(e.nachname||'');
            h+='<div class="emp-result" data-id="'+e.id+'" data-name="'+esc(nm)+'" data-pnr="'+esc(e.personalnummer||'')+'"><span class="er-name">'+esc(nm)+'</span><span class="er-meta">'+esc(e.personalnummer||'')+'</span></div>';
        });
        box.innerHTML = h;
        box.querySelectorAll('.emp-result').forEach(function(el){
            el.addEventListener('click',function(){
                selectEmp({ id:this.dataset.id, name:this.dataset.name, pnr:this.dataset.pnr });
            });
        });
    }
    function selectEmp(emp){
        issueSelectedEmp = emp;
        var sel = $('isSelected');
        sel.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M20 6L9 17l-5-5"/></svg> Ausgabe an: '+esc(emp.name)+' ('+esc(emp.pnr)+')';
        sel.classList.add('show');
        $('isEmpResults').innerHTML = '';
        $('isEmpSearch').value = '';
        $('issueConfirm').disabled = false;
    }
    $('isEmpSearch').addEventListener('input', function(){
        clearTimeout(issueEmpTimeout);
        var val = this.value.trim();
        if(val.length < 1){ $('isEmpResults').innerHTML=''; return; }
        issueEmpTimeout = setTimeout(function(){
            post({ api:'search_employee', q:val }, function(res){ renderEmpResults(res.results||[]); });
        }, 250);
    });
    $('isCreateBtn').addEventListener('click', function(){
        var v=$('isNewVorname').value.trim(), n=$('isNewNachname').value.trim(), pnr=$('isNewPnr').value.trim();
        var a=$('isAlert'); a.classList.remove('show');
        if(!v||!n||!pnr){ a.textContent='Bitte Vorname, Nachname und Personalnummer ausfüllen'; a.classList.add('show'); return; }
        post({ api:'create_employee', vorname:v, nachname:n, personalnummer:pnr }, function(res){
            if(res.error){ a.textContent='Fehler: '+res.error; a.classList.add('show'); return; }
            selectEmp({ id:res.employee.id, name:res.employee.vorname+' '+res.employee.nachname, pnr:res.employee.personalnummer });
        });
    });
    function confirmIssue(){
        if(!issueSelectedEmp) return;
        var a=$('isAlert'); a.classList.remove('show');
        $('issueConfirm').disabled = true;
        post({ api:'issue', device_id:$('isDevId').value, employee_id:issueSelectedEmp.id }, function(res){
            $('issueConfirm').disabled = false;
            if(res.error){ a.textContent='Fehler: '+res.error; a.classList.add('show'); return; }
            closeIssue();
            loadData();
        });
    }
    $('issueConfirm').addEventListener('click', confirmIssue);
    $('issueCancel').addEventListener('click', closeIssue);
    $('issueClose').addEventListener('click', closeIssue);
    $('issueModal').addEventListener('click', function(e){ if(e.target===this) closeIssue(); });
    document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeIssue(); });

    // Init
    loadData();
})();
</script>

</body>
</html>