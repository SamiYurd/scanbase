<?php
// api/api_employees.php
// Erwartet: $pdo bereits verfügbar, $_POST['api'] bereits geprüft

if ($_POST['api'] === 'search_employees') {
    $q = trim($_POST['q'] ?? '');
    if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
    $like = "%$q%";
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE (personalnummer LIKE ? OR vorname LIKE ? OR nachname LIKE ? OR CONCAT(vorname,' ',nachname) LIKE ?) AND aktiv = 1 ORDER BY nachname ASC LIMIT 20");
    $stmt->execute([$like, $like, $like, $like]);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($employees as &$emp) {
        $devStmt = $pdo->prepare("SELECT id, barcode, device_type, model, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
        $devStmt->execute([$emp['id']]);
        $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    echo json_encode(['results' => $employees]);
    exit;
}

if ($_POST['api'] === 'all_employees') {
    $stmt = $pdo->query("SELECT e.*, (SELECT COUNT(*) FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_count, (SELECT GROUP_CONCAT(CONCAT(device_type,':',barcode) SEPARATOR '|') FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_list FROM employees e WHERE e.aktiv = 1 ORDER BY e.nachname ASC");
    echo json_encode(['employees' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_POST['api'] === 'emp_by_category') {
    $cat = $_POST['category'] ?? '';
    $results = [];

    if ($cat === 'gesamt') {
        $stmt = $pdo->query("SELECT e.vorname, e.nachname, e.personalnummer, (SELECT COUNT(*) FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_count, (SELECT GROUP_CONCAT(CONCAT(device_type,':',barcode,':',IFNULL(model,'')) SEPARATOR '|') FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_list FROM employees e WHERE e.aktiv = 1 ORDER BY e.nachname ASC");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($cat === 'mit_geraeten') {
        $stmt = $pdo->query("SELECT e.vorname, e.nachname, e.personalnummer, (SELECT COUNT(*) FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_count, (SELECT GROUP_CONCAT(CONCAT(device_type,':',barcode,':',IFNULL(model,'')) SEPARATOR '|') FROM devices WHERE employee_id = e.id AND status = 'einsatz') as device_list FROM employees e WHERE e.aktiv = 1 AND e.id IN (SELECT DISTINCT employee_id FROM devices WHERE employee_id IS NOT NULL) ORDER BY e.nachname ASC");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($cat === 'ohne_geraete') {
        $stmt = $pdo->query("SELECT e.vorname, e.nachname, e.personalnummer, 0 as device_count, NULL as device_list FROM employees e WHERE e.aktiv = 1 AND e.id NOT IN (SELECT DISTINCT employee_id FROM devices WHERE employee_id IS NOT NULL) ORDER BY e.nachname ASC");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($cat === 'geraete_ohne_ma') {
        $stmt = $pdo->query("SELECT d.barcode, d.device_type, d.model, d.manufacturer, d.status FROM devices d WHERE d.status = 'einsatz' AND (d.employee_id IS NULL OR d.employee_id = 0) ORDER BY d.device_type ASC");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode(['category' => $cat, 'results' => $results]);
    exit;
}

if ($_POST['api'] === 'ma_all') {
    $stmt = $pdo->query("SELECT e.* FROM employees e WHERE e.aktiv = 1 ORDER BY e.nachname ASC");
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($employees as &$emp) {
        $devStmt = $pdo->prepare("SELECT id, barcode, device_type, model, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
        $devStmt->execute([$emp['id']]);
        $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    echo json_encode(['employees' => $employees]);
    exit;
}

if ($_POST['api'] === 'ma_search') {
    $q = trim($_POST['q'] ?? '');
    if (strlen($q) < 1) { echo json_encode(['results' => []]); exit; }
    $like = "%$q%";
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE (personalnummer LIKE ? OR vorname LIKE ? OR nachname LIKE ? OR CONCAT(vorname,' ',nachname) LIKE ?) AND aktiv = 1 ORDER BY nachname ASC LIMIT 20");
    $stmt->execute([$like, $like, $like, $like]);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($employees as &$emp) {
        $devStmt = $pdo->prepare("SELECT id, barcode, device_type, model, status FROM devices WHERE employee_id = ? ORDER BY device_type ASC");
        $devStmt->execute([$emp['id']]);
        $emp['devices'] = $devStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    echo json_encode(['results' => $employees]);
    exit;
}

if ($_POST['api'] === 'ma_create') {
    $vorname = trim($_POST['vorname'] ?? '');
    $nachname = trim($_POST['nachname'] ?? '');
    $personalnummer = trim($_POST['personalnummer'] ?? '');
    if (!$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }
    $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ?"); $check->execute([$personalnummer]);
    if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }
    $pdo->prepare("INSERT INTO employees (personalnummer, vorname, nachname) VALUES (?, ?, ?)")->execute([$personalnummer, $vorname, $nachname]);
    echo json_encode(['success' => true]);
    exit;
}

if ($_POST['api'] === 'ma_update') {
    $id = (int)($_POST['employee_id'] ?? 0);
    $vorname = trim($_POST['vorname'] ?? '');
    $nachname = trim($_POST['nachname'] ?? '');
    $personalnummer = trim($_POST['personalnummer'] ?? '');
    if (!$id || !$vorname || !$nachname || !$personalnummer) { echo json_encode(['error' => 'Alle Felder ausfüllen']); exit; }
    $check = $pdo->prepare("SELECT id FROM employees WHERE personalnummer = ? AND id != ?"); $check->execute([$personalnummer, $id]);
    if ($check->fetch()) { echo json_encode(['error' => 'Personalnummer existiert bereits']); exit; }
    $pdo->prepare("UPDATE employees SET vorname = ?, nachname = ?, personalnummer = ? WHERE id = ?")->execute([$vorname, $nachname, $personalnummer, $id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($_POST['api'] === 'ma_delete') {
    $id = (int)($_POST['employee_id'] ?? 0);
    if (!$id) { echo json_encode(['error' => 'Keine ID']); exit; }
    $pdo->beginTransaction();
    try {
        $devs = $pdo->prepare("SELECT id FROM devices WHERE employee_id = ?"); $devs->execute([$id]);
        foreach ($devs->fetchAll(PDO::FETCH_ASSOC) as $dev) {
            $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$dev['id']]);
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Mitarbeiter gelöscht')")->execute([$dev['id']]);
        }
        $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) { $pdo->rollBack(); echo json_encode(['error' => $e->getMessage()]); }
    exit;
}

if ($_POST['api'] === 'ma_unassign') {
    $device_id = (int)($_POST['device_id'] ?? 0);
    if (!$device_id) { echo json_encode(['error' => 'Keine ID']); exit; }
    $pdo->prepare("UPDATE devices SET employee_id = NULL, status = 'lager' WHERE id = ?")->execute([$device_id]);
    $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Rückgabe', 'Gerät vom Mitarbeiter entfernt')")->execute([$device_id]);
    echo json_encode(['success' => true]);
    exit;
}
