<?php
// rueckbuchung.php
require_once 'auth_check.php';
$ACTIVE_PAGE = 'rueckbuchung';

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
    $action = $_POST['api'];

    // Lookup für RÜCKBUCHUNG (erwartet reparatur/defekt)
    if ($action === 'lookup_return') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $baseDevice = findDevice($pdo, $raw);
        if (!$baseDevice) {
            echo json_encode(['error' => 'Gerät nicht in der Datenbank gefunden']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT d.*, s.defect_category as swap_defect, s.created_at as swap_date, d2.barcode as replacement_barcode FROM devices d LEFT JOIN swaps s ON s.defect_device_id = d.id LEFT JOIN devices d2 ON s.replacement_device_id = d2.id WHERE d.id = ? ORDER BY s.created_at DESC LIMIT 1");
        $stmt->execute([$baseDevice['id']]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($device['status'] !== 'reparatur' && $device['status'] !== 'defekt') {
            $statusMap = ['lager'=>'Lager','einsatz'=>'Im Einsatz','ausgemustert'=>'Ausgemustert'];
            echo json_encode(['error' => 'Gerät ist nicht in Reparatur (Status: ' . ($statusMap[$device['status']] ?? $device['status']) . ')']);
        } else {
            echo json_encode(['found' => true, 'device' => $device]);
        }
        exit;
    }

    // Lookup für VERSAND
    // - defekt: direkt OK
    // - lager/einsatz: OK mit Warnung (warning=true, needs_defect_reason=true)
    // - reparatur: bereits verschickt
    // - ausgemustert: blockiert
    if ($action === 'lookup_send') {
        $raw = trim($_POST['barcode'] ?? '');
        if (!$raw) { echo json_encode(['error' => 'Kein Barcode']); exit; }
        $baseDevice = findDevice($pdo, $raw);
        if (!$baseDevice) {
            echo json_encode(['error' => 'Gerät nicht in der Datenbank gefunden']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT d.*, s.defect_category as swap_defect, s.created_at as swap_date FROM devices d LEFT JOIN swaps s ON s.defect_device_id = d.id WHERE d.id = ? ORDER BY s.created_at DESC LIMIT 1");
        $stmt->execute([$baseDevice['id']]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($device['status'] === 'reparatur') {
            echo json_encode(['error' => 'Gerät ist bereits als verschickt markiert (Status: In Reparatur)']);
            exit;
        }
        if ($device['status'] === 'ausgemustert') {
            echo json_encode(['error' => 'Ausgemusterte Geräte können nicht verschickt werden']);
            exit;
        }

        $warning = false;
        $warningText = '';
        $needsDefectReason = false;

        if ($device['status'] !== 'defekt') {
            $warning = true;
            $needsDefectReason = true;
            $statusLabel = $device['status'] === 'lager' ? 'Lager' : 'Im Einsatz';
            $warningText = 'Dieses Gerät ist nicht als defekt gemeldet (Status: ' . $statusLabel . '). Bitte gib einen Defekt-Grund an.';
        }

        echo json_encode([
            'found' => true,
            'device' => $device,
            'warning' => $warning,
            'warning_text' => $warningText,
            'needs_defect_reason' => $needsDefectReason
        ]);
        exit;
    }

    // Gerät zur Reparatur verschicken
    if ($action === 'mark_sent') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }

        $stmt = $pdo->prepare("SELECT status, barcode, defect_category FROM devices WHERE id = ?");
        $stmt->execute([$id]);
        $dev = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$dev) { echo json_encode(['error' => 'Gerät nicht gefunden']); exit; }

        if ($dev['status'] === 'reparatur') {
            echo json_encode(['error' => 'Gerät ist bereits in Reparatur']);
            exit;
        }
        if ($dev['status'] === 'ausgemustert') {
            echo json_encode(['error' => 'Ausgemusterte Geräte können nicht verschickt werden']);
            exit;
        }

        $userFull = trim(($_SESSION['user_vorname'] ?? '') . ' ' . ($_SESSION['user_nachname'] ?? ''));
        $note = trim($_POST['note'] ?? '');
        $defectReason = trim($_POST['defect_reason'] ?? '');
        $wasDefect = ($dev['status'] === 'defekt');

        // Wenn NICHT vorher defekt → Defekt-Grund ist Pflicht
        if (!$wasDefect && $defectReason === '') {
            echo json_encode(['error' => 'Für nicht-defekte Geräte muss ein Defekt-Grund angegeben werden']);
            exit;
        }

        $originalStatus = $dev['status'];

        $pdo->beginTransaction();
        try {
            // Falls nicht defekt: erst defekt-Eintrag in activities
            if (!$wasDefect) {
                $statusLabel = ['lager'=>'Lager','einsatz'=>'Im Einsatz'][$originalStatus] ?? $originalStatus;
                $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Als defekt markiert', ?)")
                    ->execute([$id, 'Direkt-Versand: Defekt-Grund "' . $defectReason . '" (vorher: ' . $statusLabel . ', durch ' . $userFull . ')']);
            }

            // defect_category setzen (überschreibt alte Kategorie falls nicht-defekt war)
            $finalDefectCategory = $wasDefect ? $dev['defect_category'] : $defectReason;

            try {
                $pdo->prepare("UPDATE devices SET status = 'reparatur', defect_category = ?, sent_for_repair_at = NOW() WHERE id = ?")
                    ->execute([$finalDefectCategory, $id]);
            } catch (Exception $e) {
                $pdo->prepare("UPDATE devices SET status = 'reparatur', defect_category = ? WHERE id = ?")
                    ->execute([$finalDefectCategory, $id]);
            }

            $actionLabel = $wasDefect ? 'Zur Reparatur verschickt' : 'Zur Reparatur verschickt (Direkt)';
            $details = 'Zur Reparatur verschickt (durch ' . $userFull . ')';
            if (!$wasDefect) $details .= ' · Direkt-Versand, Grund: ' . $defectReason;
            if ($note) $details .= ' · Notiz: ' . $note;

            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, ?, ?)")
                ->execute([$id, $actionLabel, $details]);

            $pdo->commit();

            $stmt = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'device' => $stmt->fetch(PDO::FETCH_ASSOC), 'was_direct' => !$wasDefect]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // Repariert → ins Lager
    if ($action === 'mark_repaired') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $notes = trim($_POST['notes'] ?? '');
        $pdo->beginTransaction();
        try {
            try {
                $pdo->prepare("UPDATE devices SET status = 'lager', defect_category = NULL, sent_for_repair_at = NULL, notes = ? WHERE id = ?")->execute([$notes ?: null, $id]);
            } catch (Exception $e) {
                $pdo->prepare("UPDATE devices SET status = 'lager', defect_category = NULL, notes = ? WHERE id = ?")->execute([$notes ?: null, $id]);
            }
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Repariert', ?)")->execute([$id, 'Gerät repariert und ins Lager zurückgebucht' . ($notes ? '. Notiz: ' . $notes : '')]);
            $pdo->commit();
            $stmt = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'device' => $stmt->fetch(PDO::FETCH_ASSOC)]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    // Nicht reparierbar → ausmustern
    if ($action === 'mark_unrepairable') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!$id) { echo json_encode(['error' => 'Keine Geräte-ID']); exit; }
        $reason = trim($_POST['reason'] ?? 'Nicht reparierbar');
        $pdo->beginTransaction();
        try {
            try {
                $pdo->prepare("UPDATE devices SET status = 'ausgemustert', sent_for_repair_at = NULL, notes = ? WHERE id = ?")->execute([$reason, $id]);
            } catch (Exception $e) {
                $pdo->prepare("UPDATE devices SET status = 'ausgemustert', notes = ? WHERE id = ?")->execute([$reason, $id]);
            }
            $pdo->prepare("INSERT INTO activities (device_id, action, details) VALUES (?, 'Ausgemustert', ?)")->execute([$id, 'Nicht reparierbar: ' . $reason]);
            $pdo->commit();
            $stmt = $pdo->prepare("SELECT * FROM devices WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'device' => $stmt->fetch(PDO::FETCH_ASSOC)]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['error' => 'Unbekannte Aktion']);
    exit;
}

// Default-Tab (send oder return) per GET-Parameter
$activeTab = ($_GET['tab'] ?? 'send') === 'return' ? 'return' : 'send';

// Stats
$defectCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'defekt'")->fetchColumn();
$repairCount = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE status = 'reparatur'")->fetchColumn();
$sentToday = (int)$pdo->query("SELECT COUNT(*) FROM activities WHERE action LIKE 'Zur Reparatur verschickt%' AND DATE(created_at) = CURDATE()")->fetchColumn();
$repairedToday = (int)$pdo->query("SELECT COUNT(*) FROM activities WHERE action = 'Repariert' AND DATE(created_at) = CURDATE()")->fetchColumn();

// Listen
$defectDevices = $pdo->query("SELECT d.barcode, d.device_type, d.model, d.defect_category, d.updated_at FROM devices d WHERE d.status = 'defekt' ORDER BY d.updated_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$repairDevices = $pdo->query("SELECT d.barcode, d.device_type, d.model, d.defect_category, d.updated_at FROM devices d WHERE d.status = 'reparatur' ORDER BY d.updated_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reparatur - ScanBase</title>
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
            --tr:.2s cubic-bezier(.4,0,.2,1)
        }
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;-webkit-font-smoothing:antialiased}

        .main{max-width:1100px;margin:0 auto;padding:32px 40px 60px}
        .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--text-sec);font-size:13px;font-weight:600;text-decoration:none;margin:0 0 20px;padding:6px 12px;border-radius:8px;transition:all var(--tr)}
        .back-link:hover{background:var(--surface);color:var(--text)}
        .back-link svg{width:16px;height:16px}
        .page-head{margin:0 0 20px}
        .page-head h1{font-size:24px;font-weight:800;letter-spacing:-.5px;margin:0 0 6px}
        .page-head p{font-size:14px;color:var(--text-sec)}

        /* Tabs */
        .tabs{display:flex;gap:4px;margin:0 0 24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:5px}
        .tab-btn{flex:1;padding:12px 18px;font-size:13px;font-weight:700;font-family:inherit;border:none;border-radius:10px;cursor:pointer;background:transparent;color:var(--text-sec);transition:all var(--tr);display:inline-flex;align-items:center;justify-content:center;gap:8px}
        .tab-btn:hover{color:var(--text)}
        .tab-btn.active{background:var(--primary);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .tab-btn svg{width:16px;height:16px}
        .tab-btn .tab-badge{background:rgba(255,255,255,.2);color:#fff;font-size:11px;padding:2px 8px;border-radius:10px;font-weight:800}
        .tab-btn:not(.active) .tab-badge{background:var(--border-light);color:var(--text-muted)}

        .layout{display:grid;grid-template-columns:1fr 320px;gap:24px}

        /* Stepper */
        .stepper{display:flex;align-items:center;gap:0;margin:0 0 28px;padding:18px 24px;background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg)}
        .step{display:flex;align-items:center;gap:10px;flex:1}
        .step-num{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;background:var(--border-light);color:var(--text-muted);transition:all .3s;flex-shrink:0}
        .step.active .step-num{background:var(--primary);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .step.done .step-num{background:var(--green);color:#fff}
        .step-label{font-size:12px;font-weight:600;color:var(--text-muted);transition:color .3s}
        .step.active .step-label{color:var(--text)}
        .step.done .step-label{color:var(--green-dark)}
        .step-line{flex:0 0 auto;width:50px;height:2px;background:var(--border-light);margin:0 4px;border-radius:2px;transition:background .3s}
        .step-line.done{background:var(--green)}

        /* Card */
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:28px}
        .flow-card{display:none}
        .flow-card.active{display:block;animation:fadeUp .3s ease}
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        .card h2{font-size:17px;font-weight:700;margin:0 0 4px;letter-spacing:-.2px}
        .card .sub{font-size:13px;color:var(--text-sec);margin:0 0 24px}

        /* Tab-Panel */
        .tab-panel{display:none}
        .tab-panel.active{display:block}

        /* Scan */
        .scan-group{margin:0 0 20px}
        .scan-group>label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .scan-wrap{position:relative}
        .scan-input{width:100%;padding:14px 50px 14px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .scan-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .scan-input::placeholder{color:var(--text-muted);font-weight:400}
        .scan-icon{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--text-muted)}
        .scan-icon svg{width:20px;height:20px}

        /* Device Info */
        .device-info{background:var(--surface-hover);border:1px solid var(--border);border-radius:var(--r);padding:20px;margin:0 0 20px}
        .di-header{display:flex;align-items:center;gap:14px;margin:0 0 16px}
        .di-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .di-icon svg{width:22px;height:22px}
        .di-title{font-size:16px;font-weight:800;letter-spacing:-.2px}
        .di-sub{font-size:12px;color:var(--text-sec);margin:2px 0 0}
        .di-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        .di-item{padding:12px 14px;background:var(--surface);border-radius:8px;border:1px solid var(--border-light)}
        .di-label{font-size:11px;color:var(--text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.4px}
        .di-value{font-size:14px;font-weight:700;margin:4px 0 0}
        .di-defect{grid-column:1/-1;background:var(--red-light);border-color:#fecaca}
        .di-defect .di-label{color:var(--red)}
        .di-defect .di-value{color:var(--red-dark)}

        /* Warning Banner */
        .warning-banner{background:linear-gradient(135deg,var(--amber-light),#fef3c7);border:2px solid var(--amber);border-radius:var(--r);padding:16px 20px;margin:0 0 20px;display:flex;align-items:flex-start;gap:14px}
        .warning-banner svg{width:24px;height:24px;stroke:var(--amber-dark);flex-shrink:0;margin-top:1px}
        .warning-banner .wb-text{flex:1}
        .warning-banner .wb-title{font-size:14px;font-weight:800;color:var(--amber-dark);margin:0 0 4px}
        .warning-banner .wb-desc{font-size:13px;color:var(--amber-dark);line-height:1.5;opacity:.85}

        /* Decision */
        .decision-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:0 0 20px}
        .decision-card{padding:28px 24px;border:2px solid var(--border);border-radius:var(--r-lg);cursor:pointer;text-align:center;transition:all var(--tr)}
        .decision-card:hover{border-color:var(--text-muted)}
        .decision-card.selected-green{border-color:var(--green);background:var(--green-light);box-shadow:0 0 0 3px rgba(5,150,105,.08)}
        .decision-card.selected-red{border-color:var(--red);background:var(--red-light);box-shadow:0 0 0 3px rgba(220,38,38,.08)}
        .decision-icon{width:52px;height:52px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;transition:all .3s}
        .decision-card:first-child .decision-icon{background:var(--green-light)}
        .decision-card:first-child.selected-green .decision-icon{background:var(--green);box-shadow:0 4px 12px rgba(5,150,105,.25)}
        .decision-card:first-child.selected-green .decision-icon svg{stroke:#fff}
        .decision-card:last-child .decision-icon{background:var(--red-light)}
        .decision-card:last-child.selected-red .decision-icon{background:var(--red);box-shadow:0 4px 12px rgba(220,38,38,.25)}
        .decision-card:last-child.selected-red .decision-icon svg{stroke:#fff}
        .decision-icon svg{width:24px;height:24px;transition:stroke .3s}
        .decision-card h3{font-size:15px;font-weight:700;margin:0 0 4px}
        .decision-card p{font-size:12px;color:var(--text-sec);margin:0}

        /* Form */
        .form-group{margin:0 0 16px}
        .form-group label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .form-group label .required{color:var(--red)}
        .form-control{width:100%;padding:12px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:14px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .form-control:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        textarea.form-control{resize:vertical;min-height:80px}
        select.form-control{cursor:pointer;background:var(--surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 14px center;padding-right:38px;appearance:none}

        /* Buttons */
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-size:14px;font-weight:600;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;transition:all var(--tr)}
        .btn-primary{background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 8px rgba(37,99,235,.25)}
        .btn-primary:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(37,99,235,.35)}
        .btn-primary:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}
        .btn-success{background:linear-gradient(135deg,#059669,#047857);color:#fff;box-shadow:0 2px 8px rgba(5,150,105,.25)}
        .btn-success:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(5,150,105,.35)}
        .btn-danger{background:linear-gradient(135deg,#dc2626,#b91c1c);color:#fff;box-shadow:0 2px 8px rgba(220,38,38,.25)}
        .btn-danger:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(220,38,38,.35)}
        .btn-amber{background:linear-gradient(135deg,#d97706,#b45309);color:#fff;box-shadow:0 2px 8px rgba(217,119,6,.25)}
        .btn-amber:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(217,119,6,.35)}
        .btn-secondary{background:var(--surface);color:var(--text);border:1px solid var(--border)}
        .btn-secondary:hover{background:var(--surface-hover);border-color:var(--text-muted)}
        .btn svg{width:16px;height:16px}
        .btn-row{display:flex;gap:12px;margin:24px 0 0}

        /* Alert */
        .alert{padding:14px 18px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:none;align-items:center;gap:10px}
        .alert.show{display:flex}
        .alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert svg{width:18px;height:18px;flex-shrink:0}

        /* Confirm Box */
        .confirm-box{background:var(--amber-light);border:1px solid #fde68a;border-radius:var(--r);padding:18px 20px;margin:0 0 20px}
        .confirm-box h4{font-size:14px;font-weight:700;color:var(--amber-dark);margin:0 0 6px}
        .confirm-box p{font-size:13px;color:var(--amber);margin:0}

        /* Success */
        .success-screen{text-align:center;padding:20px 0}
        .success-icon-wrap{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px}
        .success-icon-wrap svg{width:36px;height:36px}
        .success-screen h2{font-size:22px;font-weight:800;margin:0 0 8px;letter-spacing:-.3px}
        .success-screen p{font-size:14px;color:var(--text-sec);margin:0 0 8px}
        .success-detail{display:inline-flex;align-items:center;gap:10px;padding:12px 20px;border-radius:var(--r);margin:16px 0;font-size:14px;font-weight:700}

        /* Sidebar */
        .sidebar-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:24px;margin:0 0 20px}
        .sidebar-card h4{font-size:14px;font-weight:700;margin:0 0 16px;letter-spacing:-.2px}
        .sb-stat{display:flex;align-items:center;gap:14px;padding:14px 16px;background:var(--surface-hover);border-radius:var(--r);margin:0 0 10px}
        .sb-stat:last-child{margin:0}
        .sb-stat-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
        .sb-stat-icon svg{width:20px;height:20px}
        .sb-stat-label{font-size:12px;color:var(--text-muted);font-weight:500}
        .sb-stat-value{font-size:18px;font-weight:800;letter-spacing:-.3px;margin:2px 0 0}

        /* Repair List */
        .repair-item{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border-light)}
        .repair-item:last-child{border-bottom:none}
        .repair-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}
        .repair-code{font-size:13px;font-weight:700}
        .repair-meta{font-size:11px;color:var(--text-muted)}
        .repair-defect{font-size:11px;color:var(--red);font-weight:600}

        .spinner{width:18px;height:18px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite;display:none}
        @keyframes spin{to{transform:rotate(360deg)}}

        .empty-side{text-align:center;padding:20px 12px;color:var(--text-muted);font-size:12px;font-style:italic}

        @media(max-width:900px){.layout{grid-template-columns:1fr}.main{padding:24px 20px 40px}}
        @media(max-width:600px){.stepper{padding:14px 16px}.step-label{display:none}.step-line{width:24px}.decision-grid{grid-template-columns:1fr}.di-grid{grid-template-columns:1fr}.tab-btn{font-size:12px;padding:10px 12px}.tab-btn span:not(.tab-badge){display:none}}
    </style>
<link rel="stylesheet" href="includes/sidebar.css">
</head>
<body class="has-sidebar">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <a href="index.php" class="back-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück zum Dashboard</a>

    <div class="page-head">
        <h1>Reparatur-Verwaltung</h1>
        <p>Defekte Geräte verschicken oder reparierte zurückbuchen</p>
    </div>

    <!-- Tabs -->
    <div class="tabs">
        <button class="tab-btn <?= $activeTab === 'send' ? 'active' : '' ?>" data-tab="send">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
            <span>Zur Reparatur verschicken</span>
            <span class="tab-badge"><?= $defectCount ?></span>
        </button>
        <button class="tab-btn <?= $activeTab === 'return' ? 'active' : '' ?>" data-tab="return">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 00-4-4H4"/></svg>
            <span>Zurückbuchen</span>
            <span class="tab-badge"><?= $repairCount ?></span>
        </button>
    </div>

    <div class="layout">
        <div>

            <!-- ========== TAB 1: VERSENDEN ========== -->
            <div class="tab-panel <?= $activeTab === 'send' ? 'active' : '' ?>" id="panel-send">

                <!-- Stepper -->
                <div class="stepper" id="stepperSend">
                    <div class="step active" data-step="1"><div class="step-num">1</div><span class="step-label">Gerät scannen</span></div>
                    <div class="step-line" id="lineSend1"></div>
                    <div class="step" data-step="2"><div class="step-num">2</div><span class="step-label">Bestätigen</span></div>
                    <div class="step-line" id="lineSend2"></div>
                    <div class="step" data-step="3"><div class="step-num">3</div><span class="step-label">Abschluss</span></div>
                </div>

                <!-- Send Step 1: Scannen -->
                <div class="card flow-card active" id="cardSend1">
                    <h2>Gerät scannen</h2>
                    <p class="sub">Scannen Sie den Barcode des Geräts, das zur Reparatur verschickt wird.</p>

                    <div class="alert alert-error" id="alertSend1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span></span></div>

                    <div class="scan-group">
                        <label>Barcode</label>
                        <div class="scan-wrap">
                            <input type="text" class="scan-input" id="scanSendBarcode" placeholder="Barcode scannen oder eingeben..." autofocus>
                            <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
                        </div>
                    </div>

                    <div id="deviceInfoSend" style="display:none"></div>

                    <div class="btn-row" id="btnRowSend1" style="display:none">
                        <button class="btn btn-primary" id="btnToSendStep2">Weiter<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button>
                    </div>
                </div>

                <!-- Send Step 2: Bestätigen -->
                <div class="card flow-card" id="cardSend2">
                    <h2 id="sendStep2Title">Zur Reparatur verschicken</h2>
                    <p class="sub" id="sendStep2Sub">Das Gerät wird als "In Reparatur" markiert und verlässt den Bestand.</p>

                    <div class="alert alert-error" id="alertSend2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span></span></div>

                    <!-- Warning-Banner für Direkt-Versand -->
                    <div class="warning-banner" id="warningBanner" style="display:none">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <div class="wb-text">
                            <div class="wb-title">Direkt-Versand (Ausnahme)</div>
                            <div class="wb-desc" id="warningText"></div>
                        </div>
                    </div>

                    <!-- Defekt-Grund (nur bei Direkt-Versand sichtbar) -->
                    <div class="form-group" id="defectReasonGroup" style="display:none">
                        <label>Defekt-Grund <span class="required">*</span></label>
                        <select class="form-control" id="defectReasonSelect">
                            <option value="">— Bitte wählen —</option>
                            <option value="Akku defekt">Akku defekt</option>
                            <option value="Bildschirm defekt">Bildschirm defekt</option>
                            <option value="Gehäuse beschädigt">Gehäuse beschädigt</option>
                            <option value="Scanner liest nicht">Scanner liest nicht</option>
                            <option value="Audio/Mikrofon defekt">Audio/Mikrofon defekt</option>
                            <option value="Tasten defekt">Tasten defekt</option>
                            <option value="Lädt nicht">Lädt nicht</option>
                            <option value="WLAN/Verbindung">WLAN/Verbindung</option>
                            <option value="Firmware-Problem">Firmware-Problem</option>
                            <option value="__other__">Anderes (bitte angeben)</option>
                        </select>
                        <input type="text" class="form-control" id="defectReasonCustom" placeholder="Defekt-Grund eingeben..." style="display:none;margin-top:10px">
                    </div>

                    <!-- Confirm-Box nur wenn kein Direkt-Versand -->
                    <div class="confirm-box" id="confirmBoxNormal">
                        <h4>Das passiert beim Bestätigen:</h4>
                        <p>Der Status ändert sich von <strong>Defekt</strong> → <strong>In Reparatur</strong>. Das Versanddatum wird auf heute gesetzt. Die Rückbuchung erfolgt später über den Tab "Zurückbuchen".</p>
                    </div>

                    <div class="form-group">
                        <label>Notiz zur Sendung <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
                        <textarea class="form-control" id="sendNote" placeholder="z.B. Sendungsnummer, Dienstleister, RMA-Nummer..."></textarea>
                    </div>

                    <div class="btn-row">
                        <button class="btn btn-secondary" id="btnBackSend"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                        <button class="btn btn-amber" id="btnConfirmSend"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>Verschicken bestätigen<div class="spinner" id="spinnerSend"></div></button>
                    </div>
                </div>

                <!-- Send Step 3: Abschluss -->
                <div class="card flow-card" id="cardSend3">
                    <div class="success-screen" id="successSend"></div>
                </div>
            </div>

            <!-- ========== TAB 2: ZURÜCKBUCHEN ========== -->
            <div class="tab-panel <?= $activeTab === 'return' ? 'active' : '' ?>" id="panel-return">

                <!-- Stepper -->
                <div class="stepper" id="stepperReturn">
                    <div class="step active" data-step="1"><div class="step-num">1</div><span class="step-label">Gerät scannen</span></div>
                    <div class="step-line" id="lineReturn1"></div>
                    <div class="step" data-step="2"><div class="step-num">2</div><span class="step-label">Entscheidung</span></div>
                    <div class="step-line" id="lineReturn2"></div>
                    <div class="step" data-step="3"><div class="step-num">3</div><span class="step-label">Abschluss</span></div>
                </div>

                <!-- Return Step 1: Scannen -->
                <div class="card flow-card active" id="cardReturn1">
                    <h2>Gerät scannen</h2>
                    <p class="sub">Scannen Sie den Barcode des reparierten Geräts.</p>

                    <div class="alert alert-error" id="alertReturn1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span></span></div>

                    <div class="scan-group">
                        <label>Barcode</label>
                        <div class="scan-wrap">
                            <input type="text" class="scan-input" id="scanReturnBarcode" placeholder="Barcode scannen oder eingeben...">
                            <div class="scan-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
                        </div>
                    </div>

                    <div id="deviceInfoReturn" style="display:none"></div>

                    <div class="btn-row" id="btnRowReturn1" style="display:none">
                        <button class="btn btn-primary" id="btnToReturnStep2">Weiter zur Entscheidung<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></button>
                    </div>
                </div>

                <!-- Return Step 2: Entscheidung -->
                <div class="card flow-card" id="cardReturn2">
                    <h2>Reparaturergebnis</h2>
                    <p class="sub">Wurde das Gerät erfolgreich repariert?</p>

                    <div class="alert alert-error" id="alertReturn2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><span></span></div>

                    <div class="decision-grid">
                        <div class="decision-card" id="optRepaired">
                            <div class="decision-icon"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div>
                            <h3>Repariert</h3>
                            <p>Gerät funktioniert wieder, zurück ins Lager</p>
                        </div>
                        <div class="decision-card" id="optUnrepairable">
                            <div class="decision-icon"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg></div>
                            <h3>Nicht reparierbar</h3>
                            <p>Gerät wird ausgemustert</p>
                        </div>
                    </div>

                    <div id="repairedForm" style="display:none">
                        <div class="form-group">
                            <label>Notizen <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
                            <textarea class="form-control" id="repairNotes" placeholder="Was wurde repariert? z.B. Display getauscht, Firmware-Update..."></textarea>
                        </div>
                        <div class="btn-row">
                            <button class="btn btn-secondary" data-back-return="1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                            <button class="btn btn-success" id="btnConfirmRepaired"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>Ins Lager zurückbuchen<div class="spinner" id="spinnerRepaired"></div></button>
                        </div>
                    </div>

                    <div id="unrepairableForm" style="display:none">
                        <div class="confirm-box">
                            <h4>Gerät wird ausgemustert</h4>
                            <p>Das Gerät wird dauerhaft aus dem aktiven Bestand entfernt. Dieser Vorgang kann nicht rückgängig gemacht werden.</p>
                        </div>
                        <div class="form-group">
                            <label>Grund der Ausmusterung</label>
                            <textarea class="form-control" id="unrepairReason" placeholder="z.B. Mainboard defekt, wirtschaftlich nicht reparierbar..."></textarea>
                        </div>
                        <div class="btn-row">
                            <button class="btn btn-secondary" data-back-return="1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                            <button class="btn btn-danger" id="btnConfirmUnrepairable"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>Ausmustern<div class="spinner" id="spinnerUnrepairable"></div></button>
                        </div>
                    </div>

                    <div class="btn-row" id="btnRowDecision">
                        <button class="btn btn-secondary" data-back-return="1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>Zurück</button>
                    </div>
                </div>

                <!-- Return Step 3: Abschluss -->
                <div class="card flow-card" id="cardReturn3">
                    <div class="success-screen" id="successReturn"></div>
                </div>
            </div>

        </div>

        <!-- SIDEBAR -->
        <div>
            <div class="sidebar-card">
                <h4>Übersicht</h4>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--red-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg></div>
                    <div><p class="sb-stat-label">Defekt (noch hier)</p><p class="sb-stat-value"><?= $defectCount ?></p></div>
                </div>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--amber-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--amber)" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg></div>
                    <div><p class="sb-stat-label">In Reparatur</p><p class="sb-stat-value"><?= $repairCount ?></p></div>
                </div>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--primary-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg></div>
                    <div><p class="sb-stat-label">Heute verschickt</p><p class="sb-stat-value"><?= $sentToday ?></p></div>
                </div>
                <div class="sb-stat">
                    <div class="sb-stat-icon" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg></div>
                    <div><p class="sb-stat-label">Heute repariert</p><p class="sb-stat-value"><?= $repairedToday ?></p></div>
                </div>
            </div>

            <div class="sidebar-card">
                <h4>Defekt – zum Versenden</h4>
                <?php if (empty($defectDevices)): ?>
                    <div class="empty-side">Keine Defekte zum Verschicken</div>
                <?php else: foreach ($defectDevices as $d): ?>
                    <div class="repair-item">
                        <div class="repair-dot" style="background:<?= $d['device_type']==='scanner' ? 'var(--primary)' : ($d['device_type']==='kopfhoerer' ? 'var(--purple)' : 'var(--amber)') ?>"></div>
                        <div style="flex:1">
                            <div class="repair-code"><?= htmlspecialchars($d['barcode']) ?></div>
                            <div class="repair-meta"><?= $d['device_type']==='scanner' ? 'Scanner' : ($d['device_type']==='kopfhoerer' ? 'Kopfhörer' : 'Ladegerät') ?> · <?= htmlspecialchars($d['model'] ?? '–') ?></div>
                            <?php if ($d['defect_category']): ?><div class="repair-defect"><?= htmlspecialchars($d['defect_category']) ?></div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>

            <div class="sidebar-card">
                <h4>In Reparatur – warten</h4>
                <?php if (empty($repairDevices)): ?>
                    <div class="empty-side">Keine Geräte in Reparatur</div>
                <?php else: foreach ($repairDevices as $rd): ?>
                    <div class="repair-item">
                        <div class="repair-dot" style="background:<?= $rd['device_type']==='scanner' ? 'var(--primary)' : ($rd['device_type']==='kopfhoerer' ? 'var(--purple)' : 'var(--amber)') ?>"></div>
                        <div style="flex:1">
                            <div class="repair-code"><?= htmlspecialchars($rd['barcode']) ?></div>
                            <div class="repair-meta"><?= $rd['device_type']==='scanner' ? 'Scanner' : ($rd['device_type']==='kopfhoerer' ? 'Kopfhörer' : 'Ladegerät') ?> · <?= htmlspecialchars($rd['model'] ?? '–') ?></div>
                            <?php if ($rd['defect_category']): ?><div class="repair-defect"><?= htmlspecialchars($rd['defect_category']) ?></div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

</main>

<script>
(function(){
    function $(id){return document.getElementById(id)}
    function post(data,cb){
        var fd=new FormData();for(var k in data)fd.append(k,data[k]);
        fetch('rueckbuchung.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(e){alert('Fehler: '+e.message)});
    }
    function showAlert(id,t){$(id).querySelector('span').textContent=t;$(id).classList.add('show')}
    function hideAlert(id){$(id).classList.remove('show')}

    function renderDevice(d){
        var type=d.device_type==='scanner'?'Scanner':(d.device_type==='kopfhoerer'?'Kopfhörer':'Ladegerät');
        var typeBg=d.device_type==='scanner'?'var(--primary-light)':(d.device_type==='kopfhoerer'?'var(--purple-light)':'var(--amber-light)');
        var typeStroke=d.device_type==='scanner'?'var(--primary)':(d.device_type==='kopfhoerer'?'var(--purple)':'var(--amber)');
        var statusMap={lager:'Lager',einsatz:'Im Einsatz',defekt:'Defekt',reparatur:'In Reparatur',ausgemustert:'Ausgemustert'};
        var h='<div class="di-header"><div class="di-icon" style="background:'+typeBg+'"><svg viewBox="0 0 24 24" fill="none" stroke="'+typeStroke+'" stroke-width="2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div><div><div class="di-title">'+d.barcode+'</div><div class="di-sub">'+type+'</div></div></div>';
        h+='<div class="di-grid">';
        h+='<div class="di-item"><div class="di-label">Hersteller</div><div class="di-value">'+(d.manufacturer||'–')+'</div></div>';
        h+='<div class="di-item"><div class="di-label">Modell</div><div class="di-value">'+(d.model||'–')+'</div></div>';
        h+='<div class="di-item"><div class="di-label">Status</div><div class="di-value">'+(statusMap[d.status]||d.status)+'</div></div>';
        if(d.sent_for_repair_at)h+='<div class="di-item"><div class="di-label">Verschickt am</div><div class="di-value">'+d.sent_for_repair_at.substring(0,10).split('-').reverse().join('.')+'</div></div>';
        if(d.swap_defect)h+='<div class="di-item di-defect"><div class="di-label">Defekt</div><div class="di-value">'+d.swap_defect+'</div></div>';
        else if(d.defect_category)h+='<div class="di-item di-defect"><div class="di-label">Defekt</div><div class="di-value">'+d.defect_category+'</div></div>';
        h+='</div>';
        return h;
    }

    // === TAB SWITCHING ===
    document.querySelectorAll('.tab-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            var tab=this.dataset.tab;
            document.querySelectorAll('.tab-btn').forEach(function(b){b.classList.remove('active')});
            this.classList.add('active');
            document.querySelectorAll('.tab-panel').forEach(function(p){p.classList.remove('active')});
            $('panel-'+tab).classList.add('active');
            if(history.replaceState){history.replaceState(null,'','?tab='+tab)}
            setTimeout(function(){
                var inp = tab==='send'?$('scanSendBarcode'):$('scanReturnBarcode');
                if(inp)inp.focus();
            },50);
        });
    });

    setTimeout(function(){
        var initTab = <?= json_encode($activeTab) ?>;
        var inp = initTab==='send'?$('scanSendBarcode'):$('scanReturnBarcode');
        if(inp)inp.focus();
    },100);

    // ========================================
    // ===     TAB 1: VERSENDEN             ===
    // ========================================
    var sendDevice = null;
    var sendNeedsDefectReason = false;

    function goStepSend(n){
        ['cardSend1','cardSend2','cardSend3'].forEach(function(id){$(id).classList.remove('active')});
        $('cardSend'+n).classList.add('active');
        var steps = $('stepperSend').querySelectorAll('.step');
        steps.forEach(function(s,i){
            s.classList.remove('active','done');
            if(i+1<n)s.classList.add('done');else if(i+1===n)s.classList.add('active');
        });
        for(var i=1;i<=2;i++){var l=$('lineSend'+i);if(l){if(i<n)l.classList.add('done');else l.classList.remove('done')}}
    }

    var scanSendTimeout;
    function doScanSend(){
        var val=$('scanSendBarcode').value.trim();
        if(!val)return;
        hideAlert('alertSend1');
        $('deviceInfoSend').style.display='none';
        $('btnRowSend1').style.display='none';
        sendDevice=null;
        sendNeedsDefectReason=false;
        post({api:'lookup_send',barcode:val},function(res){
            $('scanSendBarcode').value='';$('scanSendBarcode').focus();
            if(res.error){showAlert('alertSend1',res.error);return}
            sendDevice=res.device;
            sendNeedsDefectReason = !!res.needs_defect_reason;
            sendDevice._warningText = res.warning_text || '';
            $('deviceInfoSend').innerHTML='<div class="device-info">'+renderDevice(res.device)+'</div>';
            $('deviceInfoSend').style.display='block';
            $('btnRowSend1').style.display='flex';
        });
    }
    $('scanSendBarcode').addEventListener('input',function(){clearTimeout(scanSendTimeout);if(this.value.trim().length>=2)scanSendTimeout=setTimeout(doScanSend,400)});
    $('scanSendBarcode').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(scanSendTimeout);doScanSend()}});

    $('btnToSendStep2').addEventListener('click',function(){
        hideAlert('alertSend2');
        $('sendNote').value='';
        $('defectReasonSelect').value='';
        $('defectReasonCustom').value='';
        $('defectReasonCustom').style.display='none';

        if(sendNeedsDefectReason){
            $('warningBanner').style.display='flex';
            $('warningText').textContent = sendDevice._warningText;
            $('defectReasonGroup').style.display='block';
            $('confirmBoxNormal').style.display='none';
            $('sendStep2Title').textContent = 'Gerät direkt verschicken';
            $('sendStep2Sub').textContent = 'Nicht als defekt gemeldet – bitte Defekt-Grund angeben.';
        } else {
            $('warningBanner').style.display='none';
            $('defectReasonGroup').style.display='none';
            $('confirmBoxNormal').style.display='block';
            $('sendStep2Title').textContent = 'Zur Reparatur verschicken';
            $('sendStep2Sub').textContent = 'Das Gerät wird als "In Reparatur" markiert und verlässt den Bestand.';
        }
        goStepSend(2);
    });
    $('btnBackSend').addEventListener('click',function(){goStepSend(1)});

    // Custom-Reason Toggle
    $('defectReasonSelect').addEventListener('change',function(){
        if(this.value==='__other__'){
            $('defectReasonCustom').style.display='block';
            $('defectReasonCustom').focus();
        } else {
            $('defectReasonCustom').style.display='none';
            $('defectReasonCustom').value='';
        }
    });

    $('btnConfirmSend').addEventListener('click',function(){
        if(!sendDevice)return;

        var defectReason = '';
        if(sendNeedsDefectReason){
            var sel = $('defectReasonSelect').value;
            if(sel === '__other__'){
                defectReason = $('defectReasonCustom').value.trim();
            } else {
                defectReason = sel;
            }
            if(!defectReason){
                showAlert('alertSend2','Bitte gib einen Defekt-Grund an');
                return;
            }
        }

        this.disabled=true;$('spinnerSend').style.display='inline-block';
        post({api:'mark_sent',device_id:sendDevice.id,note:$('sendNote').value,defect_reason:defectReason},function(res){
            $('btnConfirmSend').disabled=false;$('spinnerSend').style.display='none';
            if(res.error){showAlert('alertSend2',res.error);return}

            var extraLine = res.was_direct ? '<p style="color:var(--amber-dark);font-size:13px;margin-top:4px"><strong>Direkt-Versand</strong> · Grund: '+defectReason+'</p>' : '';

            $('successSend').innerHTML='<div class="success-icon-wrap" style="background:var(--amber-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--amber)" stroke-width="2.5"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg></div><h2>Gerät verschickt!</h2><p>Das Gerät wurde als "In Reparatur" markiert.</p>'+extraLine+'<div class="success-detail" style="background:var(--amber-light);color:var(--amber-dark)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>'+sendDevice.barcode+' → In Reparatur</div><div class="btn-row" style="justify-content:center"><a href="rueckbuchung.php?tab=send" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Nächstes Gerät</a><a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a></div>';
            goStepSend(3);
        });
    });

    // ========================================
    // ===     TAB 2: ZURÜCKBUCHEN           ===
    // ========================================
    var returnDevice = null;
    var decision = '';

    function goStepReturn(n){
        ['cardReturn1','cardReturn2','cardReturn3'].forEach(function(id){$(id).classList.remove('active')});
        $('cardReturn'+n).classList.add('active');
        var steps = $('stepperReturn').querySelectorAll('.step');
        steps.forEach(function(s,i){
            s.classList.remove('active','done');
            if(i+1<n)s.classList.add('done');else if(i+1===n)s.classList.add('active');
        });
        for(var i=1;i<=2;i++){var l=$('lineReturn'+i);if(l){if(i<n)l.classList.add('done');else l.classList.remove('done')}}
    }

    var scanReturnTimeout;
    function doScanReturn(){
        var val=$('scanReturnBarcode').value.trim();
        if(!val)return;
        hideAlert('alertReturn1');
        $('deviceInfoReturn').style.display='none';
        $('btnRowReturn1').style.display='none';
        returnDevice=null;
        post({api:'lookup_return',barcode:val},function(res){
            $('scanReturnBarcode').value='';$('scanReturnBarcode').focus();
            if(res.error){showAlert('alertReturn1',res.error);return}
            returnDevice=res.device;
            $('deviceInfoReturn').innerHTML='<div class="device-info">'+renderDevice(res.device)+'</div>';
            $('deviceInfoReturn').style.display='block';
            $('btnRowReturn1').style.display='flex';
        });
    }
    $('scanReturnBarcode').addEventListener('input',function(){clearTimeout(scanReturnTimeout);if(this.value.trim().length>=2)scanReturnTimeout=setTimeout(doScanReturn,400)});
    $('scanReturnBarcode').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();clearTimeout(scanReturnTimeout);doScanReturn()}});

    $('btnToReturnStep2').addEventListener('click',function(){goStepReturn(2);resetDecision()});

    function resetDecision(){
        decision='';
        $('optRepaired').className='decision-card';
        $('optUnrepairable').className='decision-card';
        $('repairedForm').style.display='none';
        $('unrepairableForm').style.display='none';
        $('btnRowDecision').style.display='flex';
    }

    $('optRepaired').addEventListener('click',function(){
        decision='repaired';
        this.className='decision-card selected-green';
        $('optUnrepairable').className='decision-card';
        $('repairedForm').style.display='block';
        $('unrepairableForm').style.display='none';
        $('btnRowDecision').style.display='none';
    });
    $('optUnrepairable').addEventListener('click',function(){
        decision='unrepairable';
        this.className='decision-card selected-red';
        $('optRepaired').className='decision-card';
        $('unrepairableForm').style.display='block';
        $('repairedForm').style.display='none';
        $('btnRowDecision').style.display='none';
    });

    document.querySelectorAll('[data-back-return]').forEach(function(btn){
        btn.addEventListener('click',function(){goStepReturn(1)});
    });

    $('btnConfirmRepaired').addEventListener('click',function(){
        if(!returnDevice)return;
        this.disabled=true;$('spinnerRepaired').style.display='inline-block';
        post({api:'mark_repaired',device_id:returnDevice.id,notes:$('repairNotes').value},function(res){
            $('btnConfirmRepaired').disabled=false;$('spinnerRepaired').style.display='none';
            if(res.error){showAlert('alertReturn2',res.error);return}
            $('successReturn').innerHTML='<div class="success-icon-wrap" style="background:var(--green-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--green)" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg></div><h2>Gerät zurückgebucht!</h2><p>Das Gerät wurde als repariert markiert und ist wieder im Lager verfügbar.</p><div class="success-detail" style="background:var(--green-light);color:var(--green-dark)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M20 6L9 17l-5-5"/></svg>'+returnDevice.barcode+' → Lager</div><div class="btn-row" style="justify-content:center"><a href="rueckbuchung.php?tab=return" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Nächstes Gerät</a><a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a></div>';
            goStepReturn(3);
        });
    });

    $('btnConfirmUnrepairable').addEventListener('click',function(){
        if(!returnDevice)return;
        this.disabled=true;$('spinnerUnrepairable').style.display='inline-block';
        post({api:'mark_unrepairable',device_id:returnDevice.id,reason:$('unrepairReason').value||'Nicht reparierbar'},function(res){
            $('btnConfirmUnrepairable').disabled=false;$('spinnerUnrepairable').style.display='none';
            if(res.error){showAlert('alertReturn2',res.error);return}
            $('successReturn').innerHTML='<div class="success-icon-wrap" style="background:var(--slate-light)"><svg viewBox="0 0 24 24" fill="none" stroke="var(--slate)" stroke-width="2.5"><path d="M18 6L6 18M6 6l12 12"/></svg></div><h2>Gerät ausgemustert</h2><p>Das Gerät wurde aus dem aktiven Bestand entfernt.</p><div class="success-detail" style="background:var(--red-light);color:var(--red-dark)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M18 6L6 18M6 6l12 12"/></svg>'+returnDevice.barcode+' → Ausgemustert</div><div class="btn-row" style="justify-content:center"><a href="rueckbuchung.php?tab=return" class="btn btn-primary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Nächstes Gerät</a><a href="index.php" class="btn btn-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>Dashboard</a></div>';
            goStepReturn(3);
        });
    });

})();
</script>

</body>
</html>