<?php
// zone_zuordnen.php
require_once 'auth_check.php';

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

require_once 'barcode_helper.php';

// === API ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');

    if ($_POST['api'] === 'assign_device') {
        $barcode = trim($_POST['barcode'] ?? '');
        $location_id = (int)($_POST['location_id'] ?? 0);

        if (!$barcode || !$location_id) {
            echo json_encode(['error' => 'Barcode und Zone erforderlich']);
            exit;
        }

        // Gerät suchen (auch mit bereinigtem Barcode)
        $cleaned = fixScannerLayout($barcode);
        $stmt = $pdo->prepare("SELECT d.*, l.name as old_location_name FROM devices d LEFT JOIN locations l ON d.location_id = l.id WHERE d.barcode = ? OR d.barcode = ? OR d.serial_number = ? OR d.serial_number = ?");
        $stmt->execute([$barcode, $cleaned, $barcode, $cleaned]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);

        // Gerät nicht gefunden → automatisch anlegen
        if (!$device) {
            $mac = detectMacAddress($barcode);
            if ($mac) {
                $type = $mac['device_type'];
                $model = $mac['model'];
                $manufacturer = $mac['manufacturer'];
                $part_number = $mac['part_number'];
            } else {
                // Scanner-Erkennung: Barcodes die mit G beginnen + Ziffern = Datalogic Skorpio X5
                $type = 'scanner';
                $model = 'Skorpio X5';
                $manufacturer = 'Datalogic';
                $part_number = '943500046';
            }

            $useBarcode = $cleaned ?: $barcode;

            // Prüfen ob Barcode schon existiert
            $chk = $pdo->prepare("SELECT id FROM devices WHERE barcode = ?");
            $chk->execute([$useBarcode]);
            if ($chk->fetch()) {
                echo json_encode(['error' => 'Barcode existiert bereits: ' . $useBarcode]);
                exit;
            }

            // Neues Gerät anlegen
            $pdo->prepare("INSERT INTO devices (barcode, serial_number, part_number, device_type, model, manufacturer, status, location_id) VALUES (?, ?, ?, ?, ?, ?, 'lager', ?)")
                ->execute([$useBarcode, $useBarcode, $part_number, $type, $model, $manufacturer, $location_id]);
            $newId = $pdo->lastInsertId();

            // Zone Name
            $locStmt = $pdo->prepare("SELECT name FROM locations WHERE id = ?");
            $locStmt->execute([$location_id]);
            $locName = $locStmt->fetchColumn() ?: '';

            // Activity Logs
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Angelegt', ?)")
                ->execute([$newId, "Automatisch angelegt via Zone-Zuordnung. Modell: $model, Zone: $locName"]);
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")
                ->execute([$newId, "Zone: $locName"]);

            echo json_encode([
                'success' => true,
                'created' => true,
                'device' => [
                    'barcode' => $useBarcode,
                    'model' => $model,
                    'device_type' => $type,
                    'old_location' => null,
                    'new_location' => $locName
                ]
            ]);
            exit;
        }

        // Zone laden
        $locStmt = $pdo->prepare("SELECT * FROM locations WHERE id = ?");
        $locStmt->execute([$location_id]);
        $location = $locStmt->fetch(PDO::FETCH_ASSOC);

        if (!$location) {
            echo json_encode(['error' => 'Zone nicht gefunden']);
            exit;
        }

        // Zuordnung aktualisieren
        $pdo->prepare("UPDATE devices SET location_id = ? WHERE id = ?")->execute([$location_id, $device['id']]);

        // Activity log
        $details = 'Zone: ' . $location['name'];
        if ($device['old_location_name']) {
            $details = 'Zone gewechselt: ' . $device['old_location_name'] . ' → ' . $location['name'];
        }
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', ?)")->execute([$device['id'], $details]);

        echo json_encode([
            'success' => true,
            'device' => [
                'barcode' => $device['barcode'],
                'model' => $device['model'],
                'device_type' => $device['device_type'],
                'old_location' => $device['old_location_name'],
                'new_location' => $location['name']
            ]
        ]);
        exit;
    }

    if ($_POST['api'] === 'unassign_device') {
        $barcode = trim($_POST['barcode'] ?? '');
        $stmt = $pdo->prepare("SELECT * FROM devices WHERE barcode = ?");
        $stmt->execute([$barcode]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }
        $pdo->prepare("UPDATE devices SET location_id = NULL WHERE id = ?")->execute([$device['id']]);
        $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Zone', 'Zuordnung entfernt')")->execute([$device['id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($_POST['api'] === 'location_devices') {
        $location_id = (int)($_POST['location_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT d.*, e.vorname, e.nachname FROM devices d LEFT JOIN employees e ON d.employee_id = e.id WHERE d.location_id = ? ORDER BY d.device_type, d.barcode ASC");
        $stmt->execute([$location_id]);
        echo json_encode(['devices' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Zonen laden
$locations = $pdo->query("SELECT * FROM locations ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
// Ungeordnete Geräte zählen
$unassignedCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id IS NULL")->fetchColumn();
$totalCount = (int)$pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$assignedCount = $totalCount - $unassignedCount;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Zone zuordnen - ScanBase</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#f0f2f5;--surface:#fff;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;--amber:#d97706;--amber-light:#fffbeb;--amber-dark:#92400e;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--purple:#7c3aed;--purple-light:#f5f3ff;--purple-dark:#5b21b6}
body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;padding:28px 36px;max-width:1200px;margin:0 auto}
.header{display:flex;align-items:center;gap:16px;margin:0 0 24px}
.logo{width:56px;height:56px;object-fit:contain}
.title{font-size:24px;font-weight:800;letter-spacing:-.3px;margin:0}
.subtitle{font-size:14px;color:var(--text-sec)}
.back-btn{margin-left:auto;padding:10px 18px;font-size:13px;font-weight:600;background:var(--surface);border:1px solid var(--border);border-radius:10px;color:var(--text-sec);text-decoration:none;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:6px}
.back-btn:hover{background:var(--primary-light);color:var(--primary-dark)}

/* Stats */
.stats{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin:0 0 24px}
.stat{padding:16px 20px;background:var(--surface);border:1px solid var(--border);border-radius:12px;display:flex;align-items:center;gap:14px}
.stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center}
.stat-val{font-size:22px;font-weight:800;letter-spacing:-.3px}
.stat-lbl{font-size:12px;color:var(--text-sec);font-weight:600}

/* Main Panel */
.main{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:28px;margin:0 0 20px}
.step{margin:0 0 24px}
.step-num{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;background:var(--primary);color:#fff;border-radius:50%;font-size:13px;font-weight:800;margin:0 10px 0 0}
.step-title{font-size:16px;font-weight:700;display:inline-flex;align-items:center}
.step-desc{font-size:13px;color:var(--text-sec);margin:8px 0 14px;padding:0 0 0 38px}

/* Zone Selector */
.zones-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;padding:0 0 0 38px}
.zone-btn{padding:16px 14px;background:var(--surface);border:2px solid var(--border);border-radius:12px;cursor:pointer;font-family:inherit;font-size:14px;font-weight:700;text-align:center;transition:all .2s;color:var(--text)}
.zone-btn:hover{border-color:var(--primary);background:var(--primary-light)}
.zone-btn.active{border-color:var(--primary);background:var(--primary);color:#fff;box-shadow:0 4px 12px rgba(37,99,235,.25)}
.zone-btn-count{display:block;font-size:11px;font-weight:600;margin:4px 0 0;opacity:.7}

/* Scanner Input */
.scan-wrap{padding:0 0 0 38px}
.scan-input{width:100%;padding:20px 24px;border:2px solid var(--border);border-radius:12px;font-size:18px;font-family:monospace;font-weight:600;transition:border-color .2s}
.scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 4px rgba(37,99,235,.1)}
.scan-input:disabled{background:var(--border-light);cursor:not-allowed;opacity:.5}
.scan-btn{padding:0 24px;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;border:none;border-radius:12px;font-family:inherit;font-size:15px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:8px;transition:all .2s;white-space:nowrap;box-shadow:0 2px 8px rgba(37,99,235,.25)}
.scan-btn:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 4px 16px rgba(37,99,235,.35)}
.scan-btn:disabled{opacity:.4;cursor:not-allowed;filter:grayscale(.4);box-shadow:none;pointer-events:none}
.scan-hint{font-size:12px;color:var(--text-muted);margin:8px 0 0;display:flex;align-items:center;gap:6px}

/* Results Feed */
.feed{padding:0 0 0 38px;margin:24px 0 0}
.feed-empty{padding:20px;text-align:center;color:var(--text-muted);font-size:13px;background:var(--border-light);border-radius:10px}
.feed-item{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface);border:1px solid var(--border);border-radius:10px;margin:0 0 8px;animation:slideIn .3s ease}
.feed-item.success{border-left:4px solid var(--green);background:var(--green-light)}
.feed-item.error{border-left:4px solid var(--red);background:var(--red-light)}
@keyframes slideIn{from{opacity:0;transform:translateX(-10px)}to{opacity:1;transform:translateX(0)}}
.feed-icon{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.feed-text{flex:1}
.feed-title{font-size:14px;font-weight:700;margin:0 0 2px}
.feed-sub{font-size:12px;color:var(--text-sec)}
.feed-time{font-size:11px;color:var(--text-muted);font-variant-numeric:tabular-nums}

.type-badge{font-size:11px;font-weight:700;padding:3px 9px;border-radius:5px;display:inline-block}
.type-scanner{background:var(--primary-light);color:var(--primary-dark)}
.type-kopfhoerer{background:var(--purple-light);color:var(--purple-dark)}
.type-ladegeraet{background:var(--amber-light);color:var(--amber-dark)}

@media(max-width:768px){body{padding:16px}.zones-grid{padding:0}.scan-wrap,.step-desc,.feed{padding:0}.step-num{display:block;margin:0 0 8px}}
</style>
</head>
<body>

<div class="header">
    <img src="Ford-Motor-Company-Logo.png" alt="Logo" class="logo">
    <div>
        <div class="title">Zone zuordnen</div>
        <div class="subtitle">Geräte einem Bereich zuweisen</div>
    </div>
    <a href="admin.php" class="back-btn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
        Zurück zum Admin
    </a>
</div>

<!-- Statistiken -->
<div class="stats">
    <div class="stat">
        <div class="stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2" style="width:22px;height:22px"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
        <div><div class="stat-val"><?= $totalCount ?></div><div class="stat-lbl">Geräte gesamt</div></div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:22px;height:22px"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
        <div><div class="stat-val" style="color:var(--green-dark)"><?= $assignedCount ?></div><div class="stat-lbl">Zugeordnet</div></div>
    </div>
    <div class="stat">
        <div class="stat-icon" style="background:var(--amber-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--amber)" stroke-width="2" style="width:22px;height:22px"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg></div>
        <div><div class="stat-val" style="color:var(--amber-dark)"><?= $unassignedCount ?></div><div class="stat-lbl">Ohne Zone</div></div>
    </div>
</div>

<!-- Hauptpanel -->
<div class="main">

    <!-- Schritt 1: Zone wählen -->
    <div class="step">
        <span class="step-num">1</span>
        <span class="step-title">Zone auswählen</span>
        <div class="step-desc">Wähle den Bereich, in dem die Geräte eingesetzt werden.</div>
        <div class="zones-grid">
            <?php foreach ($locations as $loc):
                $cnt = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE location_id = " . (int)$loc['id'])->fetchColumn();
            ?>
            <button class="zone-btn" data-zone-id="<?= $loc['id'] ?>" data-zone-name="<?= htmlspecialchars($loc['name']) ?>">
                <?= htmlspecialchars($loc['name']) ?>
                <span class="zone-btn-count"><?= $cnt ?> Geräte</span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Schritt 2: Scannen -->
    <div class="step">
        <span class="step-num">2</span>
        <span class="step-title">Barcode scannen oder eingeben</span>
        <div class="step-desc">Scanner: Barcode wird automatisch nach dem Scan zugeordnet. Manuelle Eingabe: Enter drücken oder "Zuordnen" klicken.</div>
        <div class="scan-wrap">
            <div style="display:flex;gap:10px">
                <input type="text" class="scan-input" id="barcodeInput" placeholder="Barcode scannen oder eingeben..." disabled autocomplete="off" style="flex:1">
                <button type="button" id="btnAssign" class="scan-btn" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:16px;height:16px"><path d="M20 6L9 17l-5-5"/></svg>
                    Zuordnen
                </button>
            </div>
            <div class="scan-hint" id="hintText">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                Bitte zuerst eine Zone auswählen
            </div>
        </div>
    </div>

    <!-- Schritt 3: Feed -->
    <div class="step" style="margin:0">
        <span class="step-num">3</span>
        <span class="step-title">Zuordnungen</span>
        <div class="step-desc">Alle Zuordnungen dieser Session.</div>
        <div class="feed" id="feed">
            <div class="feed-empty">Noch keine Geräte zugeordnet</div>
        </div>
    </div>

</div>

<script>
var selectedZoneId = null;
var selectedZoneName = '';
var input = document.getElementById('barcodeInput');
var btnAssign = document.getElementById('btnAssign');
var hint = document.getElementById('hintText');
var feed = document.getElementById('feed');
var hasEntries = false;

function updateBtnState() {
    // Button nur aktiv wenn Zone gewählt UND Barcode eingegeben
    var hasBarcode = input.value.trim().length > 0;
    btnAssign.disabled = !(selectedZoneId && hasBarcode);
}

// Zone-Auswahl
document.querySelectorAll('.zone-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.zone-btn').forEach(function(b) { b.classList.remove('active'); });
        this.classList.add('active');
        selectedZoneId = this.dataset.zoneId;
        selectedZoneName = this.dataset.zoneName;
        input.disabled = false;
        input.focus();
        updateBtnState();
        hint.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:14px;height:14px"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Zone: <strong style="color:var(--green-dark)">' + selectedZoneName + '</strong> · Scanner nutzen oder Barcode eingeben und "Zuordnen" klicken';
    });
});

// Submit (für Scanner-Enter und manuellen Button-Klick)
function submitBarcode() {
    var barcode = input.value.trim();
    if (!barcode) return;
    if (!selectedZoneId) { alert('Bitte erst Zone auswählen'); return; }
    assignDevice(barcode);
    input.value = '';
    updateBtnState();
    input.focus();
}

// Enter-Taste (Scanner oder manuell)
input.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        submitBarcode();
    }
});

// Eingabe tracken für Button-State
input.addEventListener('input', updateBtnState);

// Zuordnen-Button Klick
btnAssign.addEventListener('click', submitBarcode);

function assignDevice(barcode) {
    var fd = new FormData();
    fd.append('api', 'assign_device');
    fd.append('barcode', barcode);
    fd.append('location_id', selectedZoneId);
    fetch('zone_zuordnen.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(r) {
            var now = new Date();
            var time = now.getHours().toString().padStart(2,'0') + ':' + now.getMinutes().toString().padStart(2,'0') + ':' + now.getSeconds().toString().padStart(2,'0');

            if (!hasEntries) {
                feed.innerHTML = '';
                hasEntries = true;
            }

            if (r.error) {
                var errHtml = '<div class="feed-item error">';
                errHtml += '<div class="feed-icon" style="background:var(--red-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2" style="width:18px;height:18px"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg></div>';
                errHtml += '<div class="feed-text"><div class="feed-title" style="color:var(--red-dark)">Fehler: ' + barcode + '</div><div class="feed-sub" style="color:var(--red-dark)">' + r.error + '</div></div>';
                errHtml += '<div class="feed-time">' + time + '</div>';
                errHtml += '</div>';
                feed.insertAdjacentHTML('afterbegin', errHtml);
                return;
            }

            var d = r.device;
            var tCls = d.device_type === 'scanner' ? 'type-scanner' : (d.device_type === 'kopfhoerer' ? 'type-kopfhoerer' : 'type-ladegeraet');
            var tLbl = d.device_type === 'scanner' ? 'Scanner' : (d.device_type === 'kopfhoerer' ? 'Kopfhörer' : 'Ladegerät');
            var subText = d.old_location ? 'Gewechselt: ' + d.old_location + ' → ' + d.new_location : 'Neu zugeordnet zu ' + d.new_location;
            var createdTag = r.created ? ' <span style="background:var(--primary-light);color:var(--primary-dark);font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;margin-left:4px">Neu angelegt</span>' : '';

            var html = '<div class="feed-item success">';
            html += '<div class="feed-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2" style="width:18px;height:18px"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>';
            html += '<div class="feed-text">';
            html += '<div class="feed-title">' + d.barcode + ' <span class="type-badge ' + tCls + '" style="margin-left:4px">' + tLbl + '</span>' + createdTag + (d.model ? ' <span style="color:var(--text-muted);font-weight:500;font-size:12px">' + d.model + '</span>' : '') + '</div>';
            html += '<div class="feed-sub">' + subText + '</div>';
            html += '</div>';
            html += '<div class="feed-time">' + time + '</div>';
            html += '</div>';
            feed.insertAdjacentHTML('afterbegin', html);
        })
        .catch(function() {
            alert('Fehler beim Speichern');
        });
}
</script>
</body>
</html>