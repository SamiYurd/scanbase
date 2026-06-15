<?php
// api/api_devices.php
// Erwartet: $pdo bereits verfügbar, $_POST['api'] bereits geprüft

if ($_POST['api'] === 'devices_by_status') {
    $status = $_POST['status'] ?? '';
    if ($status === 'alle') {
        $stmt = $pdo->query("SELECT d.id, d.barcode, d.serial_number, d.geraetenummer, d.part_number, d.device_type, d.model, d.manufacturer, d.status, d.defect_category, d.notes, d.created_at, d.updated_at, e.vorname as emp_vorname, e.nachname as emp_nachname, e.personalnummer as emp_pnr FROM devices d LEFT JOIN employees e ON d.employee_id = e.id ORDER BY d.updated_at DESC");
    } else {
        $stmt = $pdo->prepare("SELECT d.id, d.barcode, d.serial_number, d.geraetenummer, d.part_number, d.device_type, d.model, d.manufacturer, d.status, d.defect_category, d.notes, d.created_at, d.updated_at, e.vorname as emp_vorname, e.nachname as emp_nachname, e.personalnummer as emp_pnr FROM devices d LEFT JOIN employees e ON d.employee_id = e.id WHERE d.status = ? ORDER BY d.updated_at DESC");
        $stmt->execute([$status]);
    }
    echo json_encode(['devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_POST['api'] === 'export_all') {
    $stmt = $pdo->query("SELECT d.barcode, d.serial_number, d.geraetenummer, d.part_number, d.device_type, d.model, d.manufacturer, d.status, d.defect_category, d.notes, d.created_at, d.updated_at, e.vorname as emp_vorname, e.nachname as emp_nachname, e.personalnummer as emp_pnr FROM devices d LEFT JOIN employees e ON d.employee_id = e.id ORDER BY d.device_type, d.barcode ASC");
    echo json_encode(['devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_POST['api'] === 'activities_today') {
    $action = $_POST['action_filter'] ?? 'alle';
    if ($action === 'alle') {
        $stmt = $pdo->query("SELECT a.action, a.details, a.created_at, d.barcode, d.model, d.device_type FROM activities a JOIN devices d ON a.device_id = d.id WHERE DATE(a.created_at) = CURDATE() ORDER BY a.created_at DESC LIMIT 50");
    } else {
        $stmt = $pdo->prepare("SELECT a.action, a.details, a.created_at, d.barcode, d.model, d.device_type FROM activities a JOIN devices d ON a.device_id = d.id WHERE DATE(a.created_at) = CURDATE() AND a.action = ? ORDER BY a.created_at DESC LIMIT 50");
        $stmt->execute([$action]);
    }
    echo json_encode(['activities' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}
