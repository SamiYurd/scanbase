<?php
// api/assign_geraetenummer.php
// Ordnet einer Seriennummer/einem Gerät EINMALIG eine aufgeklebte Gerätenummer zu.
// Erwartet: $pdo verfügbar, $_POST['device_id'] und $_POST['geraetenummer'].
// Antwortet als JSON. Ist bereits eine Gerätenummer gesetzt, bleibt sie gesperrt.

$deviceId = (int)($_POST['device_id'] ?? 0);
$nummer   = trim($_POST['geraetenummer'] ?? '');

if (!$deviceId) { echo json_encode(['error' => 'Kein Gerät angegeben']); exit; }
if ($nummer === '') { echo json_encode(['error' => 'Bitte eine Gerätenummer eingeben']); exit; }
if (mb_strlen($nummer) > 50) { echo json_encode(['error' => 'Gerätenummer zu lang (max. 50 Zeichen)']); exit; }

// Gerät laden
$st = $pdo->prepare("SELECT id, barcode, serial_number, geraetenummer FROM devices WHERE id = ?");
$st->execute([$deviceId]);
$dev = $st->fetch(PDO::FETCH_ASSOC);
if (!$dev) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }

// Einmalig: bereits zugeordnet -> gesperrt
if (trim((string)$dev['geraetenummer']) !== '') {
    echo json_encode(['error' => 'Dieses Gerät hat bereits die Gerätenummer "' . $dev['geraetenummer'] . '" und kann nicht mehr geändert werden.']);
    exit;
}

// Eindeutigkeit prüfen (Nummer darf nicht doppelt vergeben sein)
$chk = $pdo->prepare("SELECT barcode FROM devices WHERE geraetenummer = ? AND id != ?");
$chk->execute([$nummer, $deviceId]);
$other = $chk->fetchColumn();
if ($other) {
    echo json_encode(['error' => 'Diese Gerätenummer ist bereits dem Gerät "' . $other . '" zugeordnet.']);
    exit;
}

// Zuordnen
try {
    $pdo->prepare("UPDATE devices SET geraetenummer = ? WHERE id = ?")->execute([$nummer, $deviceId]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Speichern fehlgeschlagen: ' . $e->getMessage()]);
    exit;
}

// Aktivität protokollieren (nicht kritisch)
try {
    $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Gerätenummer', ?)")
        ->execute([$deviceId, 'Gerätenummer "' . $nummer . '" zugeordnet (Seriennummer: ' . ($dev['serial_number'] ?: '–') . ')']);
} catch (Exception $e) { /* Logging optional */ }

echo json_encode(['success' => true, 'geraetenummer' => $nummer, 'barcode' => $dev['barcode']]);
exit;
