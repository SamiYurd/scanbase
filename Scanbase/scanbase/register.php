<?php
session_start();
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

// Bereits eingeloggt?
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vorname = trim($_POST['vorname'] ?? '');
    $nachname = trim($_POST['nachname'] ?? '');
    $cdsid = trim($_POST['cdsid'] ?? '');
    $personalnummer = trim($_POST['personalnummer'] ?? '');
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if (!$vorname || !$nachname || !$cdsid || !$personalnummer || !$password || !$password2) {
        $error = 'Bitte alle Felder ausfüllen.';
    } elseif (strlen($password) < 6) {
        $error = 'Passwort muss mindestens 6 Zeichen haben.';
    } elseif ($password !== $password2) {
        $error = 'Passwörter stimmen nicht überein.';
    } else {
        // 1) Personalnummer in authorized_users prüfen
        $authCheck = $pdo->prepare("SELECT id, role, registered FROM authorized_users WHERE personalnummer = ?");
        $authCheck->execute([$personalnummer]);
        $authUser = $authCheck->fetch(PDO::FETCH_ASSOC);

        if (!$authUser) {
            $error = 'Diese Personalnummer ist nicht autorisiert. Bitte wenden Sie sich an den Administrator.';
        } elseif ($authUser['registered']) {
            $error = 'Diese Personalnummer wurde bereits registriert.';
        } else {
            // 2) CDSID prüfen
            $check = $pdo->prepare("SELECT id FROM users WHERE cdsid = ?");
            $check->execute([$cdsid]);
            if ($check->fetch()) {
                $error = 'Diese CDSID ist bereits registriert.';
            } else {
                // 3) Benutzer anlegen mit Rolle aus authorized_users
                $role = $authUser['role'];
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (vorname, nachname, cdsid, personalnummer, password, role) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$vorname, $nachname, $cdsid, $personalnummer, $hash, $role]);

                // 4) authorized_users als registriert markieren
                $pdo->prepare("UPDATE authorized_users SET registered = 1 WHERE id = ?")->execute([$authUser['id']]);

                $success = true;
                $assignedRole = $role;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrieren - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --bg:#f0f2f5;--surface:#fff;
            --border:#e3e8ef;--border-light:#f0f2f5;
            --text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;
            --primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;
            --green:#059669;--green-light:#ecfdf5;--green-dark:#065f46;
            --red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;
            --r:12px;--r-lg:16px;
            --tr:.2s cubic-bezier(.4,0,.2,1)
        }
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;align-items:center;justify-content:center;-webkit-font-smoothing:antialiased;padding:20px 0}

        .reg-wrap{width:100%;max-width:480px;padding:20px}

        /* Logo */
        .reg-logo{display:flex;align-items:center;justify-content:center;gap:12px;margin:0 0 36px}
        .reg-logo-icon{width:44px;height:44px;background:linear-gradient(135deg,#3b82f6,#2563eb);border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(37,99,235,.25)}
        .reg-logo-icon svg{width:22px;height:22px;stroke:#fff}
        .reg-logo-text{font-size:24px;font-weight:800;letter-spacing:-.5px}

        /* Card */
        .reg-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:36px;box-shadow:0 4px 24px rgba(0,0,0,.04)}
        .reg-card h1{font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0 0 4px;text-align:center}
        .reg-card .sub{font-size:14px;color:var(--text-sec);text-align:center;margin:0 0 28px}

        /* Alert */
        .alert{padding:12px 16px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:flex;align-items:center;gap:10px}
        .alert-error{background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert-success{background:var(--green-light);color:var(--green-dark);border:1px solid #a7f3d0}
        .alert svg{width:18px;height:18px;flex-shrink:0}

        /* Form */
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:0 0 14px}
        .form-group{margin:0 0 14px}
        .form-group label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .form-group label span{font-weight:400;color:var(--text-muted)}
        .form-control{width:100%;padding:13px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .form-control:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .form-control::placeholder{color:var(--text-muted);font-weight:400}

        /* Password Wrapper */
        .pw-wrap{position:relative}
        .pw-wrap .form-control{padding-right:48px}
        .pw-toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px;display:flex;align-items:center;justify-content:center;transition:color var(--tr)}
        .pw-toggle:hover{color:var(--text)}
        .pw-toggle svg{width:20px;height:20px}

        /* Strength */
        .pw-strength{display:flex;gap:4px;margin:8px 0 0}
        .pw-bar{flex:1;height:4px;background:var(--border-light);border-radius:2px;transition:background .3s}
        .pw-hint{font-size:11px;color:var(--text-muted);margin:6px 0 0}

        /* Button */
        .btn-register{width:100%;padding:14px 24px;font-size:15px;font-weight:700;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;background:linear-gradient(135deg,#059669,#047857);color:#fff;box-shadow:0 2px 10px rgba(5,150,105,.25);transition:all var(--tr);display:flex;align-items:center;justify-content:center;gap:8px;margin:20px 0 0}
        .btn-register:hover{transform:translateY(-1px);box-shadow:0 4px 18px rgba(5,150,105,.35)}
        .btn-register:active{transform:scale(.98)}
        .btn-register svg{width:18px;height:18px}

        /* Footer */
        .reg-footer{text-align:center;margin:24px 0 0;font-size:13px;color:var(--text-sec)}
        .reg-footer a{color:var(--primary);font-weight:700;text-decoration:none;transition:color var(--tr)}
        .reg-footer a:hover{color:var(--primary-dark);text-decoration:underline}

        /* Success */
        .success-wrap{text-align:center;padding:16px 0}
        .success-icon{width:64px;height:64px;background:var(--green-light);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px}
        .success-icon svg{width:32px;height:32px;stroke:var(--green)}
        .success-wrap h2{font-size:20px;font-weight:800;margin:0 0 8px}
        .success-wrap p{font-size:14px;color:var(--text-sec);margin:0 0 24px}
        .btn-to-login{display:inline-flex;align-items:center;gap:8px;padding:12px 28px;font-size:14px;font-weight:700;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 10px rgba(37,99,235,.25);transition:all var(--tr);text-decoration:none}
        .btn-to-login:hover{transform:translateY(-1px);box-shadow:0 4px 18px rgba(37,99,235,.35)}
        .btn-to-login svg{width:16px;height:16px}

        /* Divider */
        .divider{display:flex;align-items:center;gap:14px;margin:20px 0}
        .divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border)}
        .divider span{font-size:12px;color:var(--text-muted);font-weight:500}

        @keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
        .reg-wrap{animation:fadeUp .5s ease}

        @media(max-width:500px){.form-row{grid-template-columns:1fr}}
    </style>
</head>
<body>

<div class="reg-wrap">

    <!-- Logo -->
    <div class="reg-logo">
        <div class="reg-logo-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke-width="2.2">
                <path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/>
                <line x1="7" y1="12" x2="17" y2="12"/>
            </svg>
        </div>
        <span class="reg-logo-text">ScanBase</span>
    </div>

    <!-- Card -->
    <div class="reg-card">

        <?php if ($success): ?>
            <div class="success-wrap">
                <div class="success-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg></div>
                <h2>Registrierung erfolgreich!</h2>
                <p>Ihr Konto wurde erstellt. Sie können sich jetzt anmelden.</p>
                <div style="display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:8px;font-size:13px;font-weight:700;margin:0 0 20px;<?= ($assignedRole ?? 'user') === 'admin' ? 'background:var(--amber-light);color:var(--amber-dark)' : 'background:var(--primary-light);color:var(--primary-dark)' ?>">
                    Zugewiesene Rolle: <?= ($assignedRole ?? 'user') === 'admin' ? 'Administrator' : 'Benutzer' ?>
                </div>
                <a href="login.php" class="btn-to-login">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
                    Zum Login
                </a>
            </div>
        <?php else: ?>
            <h1>Konto erstellen</h1>
            <p class="sub">Registrieren Sie sich für ScanBase</p>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php">
                <div class="form-row">
                    <div class="form-group" style="margin:0">
                        <label for="vorname">Vorname</label>
                        <input type="text" class="form-control" id="vorname" name="vorname" placeholder="Max" value="<?= htmlspecialchars($_POST['vorname'] ?? '') ?>" required>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label for="nachname">Nachname</label>
                        <input type="text" class="form-control" id="nachname" name="nachname" placeholder="Mustermann" value="<?= htmlspecialchars($_POST['nachname'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="margin:0">
                        <label for="cdsid">CDSID</label>
                        <input type="text" class="form-control" id="cdsid" name="cdsid" placeholder="z.B. mmuster" value="<?= htmlspecialchars($_POST['cdsid'] ?? '') ?>" required>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label for="personalnummer">Personalnummer</label>
                        <input type="text" class="form-control" id="personalnummer" name="personalnummer" placeholder="z.B. P-12345" value="<?= htmlspecialchars($_POST['personalnummer'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Passwort <span>(mind. 6 Zeichen)</span></label>
                    <div class="pw-wrap">
                        <input type="password" class="form-control" id="password" name="password" placeholder="Passwort erstellen..." required minlength="6">
                        <button type="button" class="pw-toggle" onclick="togglePw('password',this)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <div class="pw-strength" id="pwStrength">
                        <div class="pw-bar" id="bar1"></div>
                        <div class="pw-bar" id="bar2"></div>
                        <div class="pw-bar" id="bar3"></div>
                        <div class="pw-bar" id="bar4"></div>
                    </div>
                    <p class="pw-hint" id="pwHint"></p>
                </div>

                <div class="form-group">
                    <label for="password2">Passwort bestätigen</label>
                    <div class="pw-wrap">
                        <input type="password" class="form-control" id="password2" name="password2" placeholder="Passwort wiederholen..." required>
                        <button type="button" class="pw-toggle" onclick="togglePw('password2',this)">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-register">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/></svg>
                    Konto erstellen
                </button>
            </form>

            <div class="divider"><span>oder</span></div>

            <div class="reg-footer">
                Bereits registriert? <a href="login.php">Zum Login</a>
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
function togglePw(id, btn) {
    var input = document.getElementById(id);
    var svg = btn.querySelector('svg');
    if (input.type === 'password') {
        input.type = 'text';
        svg.innerHTML = '<path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>';
    } else {
        input.type = 'password';
        svg.innerHTML = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    }
}

// Password Strength
document.getElementById('password').addEventListener('input', function(){
    var pw = this.value;
    var score = 0;
    if (pw.length >= 6) score++;
    if (pw.length >= 10) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/[0-9]/.test(pw) || /[^a-zA-Z0-9]/.test(pw)) score++;

    var colors = ['#dc2626','#d97706','#d97706','#059669'];
    var hints = ['Schwach','Mittel','Gut','Stark'];

    for (var i = 1; i <= 4; i++) {
        var bar = document.getElementById('bar' + i);
        if (i <= score) {
            bar.style.background = colors[score - 1];
        } else {
            bar.style.background = 'var(--border-light)';
        }
    }

    var hint = document.getElementById('pwHint');
    if (pw.length === 0) {
        hint.textContent = '';
    } else {
        hint.textContent = hints[score - 1] || 'Zu kurz';
        hint.style.color = score >= 3 ? 'var(--green)' : (score >= 2 ? 'var(--amber)' : 'var(--red)');
    }
});
</script>

</body>
</html>