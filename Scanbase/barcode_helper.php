<?php
function fixScannerLayout($raw) {
    $raw = trim($raw);
    $raw = str_replace('ß', '-', $raw);
    $raw = str_replace('´', '-', $raw);
    $raw = str_replace('`', '-', $raw);
    return $raw;
}

function cleanBarcode($raw) {
    $raw = fixScannerLayout(trim($raw));
    $prefixes = array(
        '/^S(?=\d)/i',
        '/^\(S\)/i',
        '/^1P/i',
        '/^\(1P\)/i',
        '/^2P/i',
        '/^\(2P\)/i',
        '/^S\/N:\s*/i',
        '/^P\/N:\s*/i',
        '/^SN:\s*/i',
        '/^PN:\s*/i'
    );
    $cleaned = $raw;
    foreach ($prefixes as $pattern) {
        $cleaned = preg_replace($pattern, '', $cleaned);
    }
    return trim($cleaned);
}

function detectScanType($raw) {
    $raw = fixScannerLayout(trim($raw));
    if (preg_match('/^1P/i', $raw)) return 'part_number';
    if (preg_match('/^\(1P\)/i', $raw)) return 'part_number';
    if (preg_match('/^P\/N:/i', $raw)) return 'part_number';
    if (preg_match('/^PN:/i', $raw)) return 'part_number';
    if (preg_match('/^S\d/i', $raw)) return 'serial_number';
    if (preg_match('/^\(S\)/i', $raw)) return 'serial_number';
    if (preg_match('/^S\/N:/i', $raw)) return 'serial_number';
    if (preg_match('/^SN:/i', $raw)) return 'serial_number';
    return 'unknown';
}

function findPartNumber($pdo, $raw) {
    $raw = fixScannerLayout($raw);
    $cleaned = cleanBarcode($raw);
    $stmt = $pdo->prepare("SELECT * FROM part_numbers WHERE part_number = ? OR part_number = ?");
    $stmt->execute(array($raw, $cleaned));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) return $row;
    return null;
}

function detectMacAddress($raw) {
    $raw = fixScannerLayout(trim($raw));
    if (preg_match('/^[0-9A-Fa-f]{12}$/', $raw)) {
        return array(
            'is_mac' => true,
            'barcode' => strtoupper($raw),
            'device_type' => 'kopfhoerer',
            'model' => 'HS3100',
            'manufacturer' => 'Zebra',
            'part_number' => 'HS3100-OTH'
        );
    }
    return null;
}

// Bekannte Datalogic Part Numbers -> Modell/Typ
function datalogicParts() {
    return array(
        '943500046' => array('model' => 'Skorpio X5', 'device_type' => 'scanner'),
        // Weitere Part Numbers hier ergänzen: 'PARTNUMBER' => array('model' => '...', 'device_type' => 'scanner'),
    );
}

// Erkennt den Datalogic-Kombi-Barcode "PartNumber-Serial" (z.B. 943500046-G23M46417)
// Nur für bekannte Part Numbers. Gibt Part Number, Seriennummer (= eindeutige ID) und Modell zurück.
function detectDatalogic($raw) {
    $raw = fixScannerLayout(trim($raw));
    if (preg_match('/^(\d{6,})-([A-Za-z0-9]{3,})$/', $raw, $m)) {
        $parts = datalogicParts();
        if (isset($parts[$m[1]])) {
            return array(
                'is_datalogic' => true,
                'part_number'  => $m[1],
                'serial'       => strtoupper($m[2]),
                'barcode'      => strtoupper($m[2]),
                'device_type'  => $parts[$m[1]]['device_type'],
                'model'        => $parts[$m[1]]['model'],
                'manufacturer' => 'Datalogic'
            );
        }
    }
    return null;
}

function findDevice($pdo, $rawBarcode) {
    $rawBarcode = fixScannerLayout($rawBarcode);
    $cleaned = cleanBarcode($rawBarcode);

    $stmt = $pdo->prepare("SELECT * FROM devices WHERE barcode = ? OR serial_number = ? OR barcode = ? OR serial_number = ?");
    $stmt->execute(array($rawBarcode, $rawBarcode, $cleaned, $cleaned));
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        $stmt = $pdo->prepare("SELECT * FROM devices WHERE barcode LIKE ? OR serial_number LIKE ? LIMIT 1");
        $stmt->execute(array('%' . $cleaned . '%', '%' . $cleaned . '%'));
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) return null;
    }

    if ($device && empty($device['model'])) {
        $mac = detectMacAddress($device['barcode']);
        if ($mac) {
            $pdo->prepare("UPDATE devices SET model = ?, manufacturer = ?, part_number = ?, device_type = ? WHERE id = ?")
                ->execute(array($mac['model'], $mac['manufacturer'], $mac['part_number'], $mac['device_type'], $device['id']));
            $device['model'] = $mac['model'];
            $device['manufacturer'] = $mac['manufacturer'];
            $device['part_number'] = $mac['part_number'];
            $device['device_type'] = $mac['device_type'];
        }
    }

    return $device;
}