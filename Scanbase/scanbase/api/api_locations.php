<?php
// api/api_locations.php
// Erwartet: $pdo bereits verfügbar, $_POST['api'] bereits geprüft
// Endpoints: get_locations, devices_by_location, update_location, add_location,
//            delete_location, zone_assign_device

if ($_POST['api'] === 'get_locations') {
    $stmt = $pdo->query("SELECT * FROM locations ORDER BY name ASC");
    echo json_encode(['locations' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_POST['api'] === 'devices_by_location') {
    $location_id = (int)($_POST['location_id'] ?? 0);
    if (!$location_id) { echo json_encode(['devices' => []]); exit; }
    $stmt = $pdo->prepare("SELECT d.*, e.vorname as emp_vorname, e.nachname as emp_nachname FROM devices d LEFT JOIN employees e ON d.employee_id = e.id WHERE d.location_id = ? ORDER BY d.device_type, d.barcode ASC");
    $stmt->execute([$location_id]);
    echo json_encode(['devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_POST['api'] === 'update_location') {
    $id = (int)($_POST['id'] ?? 0);
    $scanner = (int)($_POST['scanner_count'] ?? 0);
    $kh = (int)($_POST['kopfhoerer_count'] ?? 0);
    $lg = (int)($_POST['ladegeraet_count'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    if (!$id) { echo json_encode(['error' => 'Keine ID']); exit; }
    $pdo->prepare("UPDATE locations SET scanner_count = ?, kopfhoerer_count = ?, ladegeraet_count = ?, notes = ? WHERE id = ?")->execute([$scanner, $kh, $lg, $notes, $id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($_POST['api'] === 'add_location') {
    $name = trim($_POST['name'] ?? '');
    if (!$name) { echo json_encode(['error' => 'Kein Name']); exit; }
    $check = $pdo->prepare("SELECT id FROM locations WHERE name = ?"); $check->execute([$name]);
    if ($check->fetch()) { echo json_encode(['error' => 'Bereich existiert bereits']); exit; }
    $pdo->prepare("INSERT INTO locations (name) VALUES (?)")->execute([$name]);
    echo json_encode(['success' => true]);
    exit;
}

if ($_POST['api'] === 'delete_location') {
    $id = (int)($_POST['id'] ?? 0);
    if (!$id) { echo json_encode(['error' => 'Keine ID']); exit; }
    $pdo->prepare("DELETE FROM locations WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

// Gerät zu Zone zuordnen (aus index.php-Standorte-Sektion)
if ($_POST['api'] === 'zone_assign_device') {
    require_once 'barcode_helper.php';
    $barcode = trim($_POST['barcode'] ?? '');
    $location_id = (int)($_POST['location_id'] ?? 0);

    if (!$barcode || !$location_id) {
        echo json_encode(['error' => 'Barcode und Zone erforderlich']);
        exit;
    }

    // Zone validieren
    $locStmt = $pdo->prepare("SELECT name FROM locations WHERE id = ?");
    $locStmt->execute([$location_id]);
    $locName = $locStmt->fetchColumn();
    if (!$locName) { echo json_encode(['error' => 'Zone nicht gefunden']); exit; }

    // Gerät suchen (mit Fuzzy-Suche aus barcode_helper)
    $cleaned = fixScannerLayout($barcode);
    $stmt = $pdo->prepare("SELECT d.*, l.name as old_location_name FROM devices d LEFT JOIN locations l ON d.location_id = l.id WHERE d.barcode = ? OR d.barcode = ? OR d.serial_number = ? OR d.serial_number = ?");
    $stmt->execute([$barcode, $cleaned, $barcode, $cleaned]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        // Gerät nicht gefunden → automatisch anlegen
        $mac = detectMacAddress($barcode);
        if ($mac) {
            $type = $mac['device_type'];
            $model = $mac['model'];
            $manufacturer = $mac['manufacturer'];
            $part_number = $mac['part_number'];
        } else {
            $type = 'scanner';
            $model = 'Skorpio X5';
            $manufacturer = 'Datalogic';
            $part_number = '943500046';
        }

        $useBarcode = $cleaned ?: $barcode;
        $chk = $pdo->prepare("SELECT id FROM devices WHERE barcode = ?");
        $chk->execute([$useBarcode]);
        if ($chk->fetch()) { echo json_encode(['error' => 'Barcode existiert bereits: ' . $useBarcode]); exit; }

        $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, location_id) VALUES (?, ?, ?, ?, ?, ?, 'lager', ?)")
            ->execute([$useBarcode, $useBarcode, $part_number, $type, $model, $manufacturer, $location_id]);
        $newId = $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', ?)")
            ->execute([$newId, "Automatisch angelegt via Standort-Panel. Modell: $model, Zone: $locName"]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")
            ->execute([$newId, "Zone: $locName"]);

        echo json_encode([
            'success' => true,
            'created' => true,
            'device' => ['barcode' => $useBarcode, 'model' => $model, 'device_type' => $type, 'old_location' => null, 'new_location' => $locName]
        ]);
        exit;
    }

    // Bestehendes Gerät: Zone aktualisieren
    $pdo->prepare("UPDATE devices SET location_id = ? WHERE id = ?")->execute([$location_id, $device['id']]);
    $details = $device['old_location_name']
        ? 'Zone gewechselt: ' . $device['old_location_name'] . ' → ' . $locName
        : 'Zone: ' . $locName;
    $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")->execute([$device['id'], $details]);

    echo json_encode([
        'success' => true,
        'created' => false,
        'device' => ['barcode' => $device['barcode'], 'model' => $device['model'], 'device_type' => $device['device_type'], 'old_location' => $device['old_location_name'], 'new_location' => $locName]
    ]);
    exit;
}