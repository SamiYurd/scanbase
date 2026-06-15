<?php
// login.php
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

// Bereits eingeloggt? → Je nach Rolle weiterleiten
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? 'user';
    if ($role === 'koordinator') {
        header('Location: defekt_melden.php');
    } elseif ($role === 'admin' || $role === 'superadmin') {
        header('Location: admin.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cdsid = trim($_POST['cdsid'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$cdsid || !$password) {
        $error = 'Bitte alle Felder ausfüllen.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE cdsid = ?");
        $stmt->execute([$cdsid]);
        $userData = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($userData && password_verify($password, $userData['password'])) {
            // Aktiv-Check: Konto muss freigeschaltet sein
            if ((int)($userData['active'] ?? 1) !== 1) {
                $error = 'Ihr Konto wurde noch nicht freigeschaltet. Bitte wenden Sie sich an einen Administrator.';
            } else {
            $_SESSION['user_id'] = $userData['id'];
            $_SESSION['user_vorname'] = $userData['vorname'];
            $_SESSION['user_nachname'] = $userData['nachname'];
            $_SESSION['user_cdsid'] = $userData['cdsid'];
            $_SESSION['user_role'] = $userData['role'];
            $_SESSION['user_personalnummer'] = $userData['personalnummer'];

            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$userData['id']]);

            // Redirect nach Rolle
            if ($userData['role'] === 'koordinator') {
                header('Location: defekt_melden.php');
            } elseif ($userData['role'] === 'admin' || $userData['role'] === 'superadmin') {
                header('Location: admin.php');
            } else {
                header('Location: index.php');
            }
            exit;
            }
        } else {
            $error = 'CDSID oder Passwort falsch.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ScanBase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--bg:#f0f2f5;--surface:#fff;--border:#e3e8ef;--border-light:#f0f2f5;--text:#111827;--text-sec:#6b7280;--text-muted:#9ca3af;--primary:#2563eb;--primary-light:#eff6ff;--primary-dark:#1d4ed8;--red:#dc2626;--red-light:#fef2f2;--red-dark:#991b1b;--r:12px;--r-lg:16px;--tr:.2s cubic-bezier(.4,0,.2,1)}
        body{font-family:'Plus Jakarta Sans',-apple-system,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;align-items:center;justify-content:center;-webkit-font-smoothing:antialiased}
        .login-wrap{width:100%;max-width:440px;padding:20px}
        .login-logo{display:flex;align-items:center;justify-content:center;gap:12px;margin:0 0 36px}
        .login-logo-icon{width:44px;height:44px;background:linear-gradient(135deg,#3b82f6,#2563eb);border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(37,99,235,.25)}
        .login-logo-icon svg{width:22px;height:22px;stroke:#fff}
        .login-logo-text{font-size:24px;font-weight:800;letter-spacing:-.5px}
        .login-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:36px;box-shadow:0 4px 24px rgba(0,0,0,.04)}
        .login-card h1{font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0 0 4px;text-align:center}
        .login-card .sub{font-size:14px;color:var(--text-sec);text-align:center;margin:0 0 28px}
        .alert{padding:12px 16px;border-radius:var(--r);font-size:13px;font-weight:500;margin:0 0 20px;display:flex;align-items:center;gap:10px;background:var(--red-light);color:var(--red-dark);border:1px solid #fecaca}
        .alert svg{width:18px;height:18px;flex-shrink:0}
        .form-group{margin:0 0 18px}
        .form-group label{display:block;font-size:13px;font-weight:600;color:var(--text);margin:0 0 8px}
        .form-control{width:100%;padding:13px 16px;border:2px solid var(--border);border-radius:var(--r);font-size:15px;font-family:inherit;font-weight:500;transition:border-color var(--tr);background:var(--surface)}
        .form-control:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(37,99,235,.08)}
        .form-control::placeholder{color:var(--text-muted);font-weight:400}
        .pw-wrap{position:relative}
        .pw-wrap .form-control{padding-right:48px}
        .pw-toggle{position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px;display:flex;align-items:center;justify-content:center;transition:color var(--tr)}
        .pw-toggle:hover{color:var(--text)}
        .pw-toggle svg{width:20px;height:20px}
        .btn-login{width:100%;padding:14px 24px;font-size:15px;font-weight:700;font-family:inherit;border:none;border-radius:var(--r);cursor:pointer;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;box-shadow:0 2px 10px rgba(37,99,235,.25);transition:all var(--tr);display:flex;align-items:center;justify-content:center;gap:8px;margin:24px 0 0}
        .btn-login:hover{transform:translateY(-1px);box-shadow:0 4px 18px rgba(37,99,235,.35)}
        .btn-login:active{transform:scale(.98)}
        .btn-login svg{width:18px;height:18px}
        .login-footer{text-align:center;margin:24px 0 0;font-size:13px;color:var(--text-sec)}
        .login-footer a{color:var(--primary);font-weight:700;text-decoration:none;transition:color var(--tr)}
        .login-footer a:hover{color:var(--primary-dark);text-decoration:underline}
        .divider{display:flex;align-items:center;gap:14px;margin:24px 0}
        .divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border)}
        .divider span{font-size:12px;color:var(--text-muted);font-weight:500}
        @keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
        .login-wrap{animation:fadeUp .5s ease}
    </style>
</head>
<body>
<div class="login-wrap">
    <div class="login-logo">
        <div class="login-logo-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="2.2"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></div>
        <span class="login-logo-text">ScanBase</span>
    </div>
    <div class="login-card">
        <h1>Anmelden</h1>
        <p class="sub">Melden Sie sich mit Ihrer CDSID an</p>
        <?php if ($error): ?>
        <div class="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST" action="login.php">
            <div class="form-group"><label for="cdsid">CDSID</label><input type="text" class="form-control" id="cdsid" name="cdsid" placeholder="Ihre CDSID eingeben..." value="<?= htmlspecialchars($_POST['cdsid'] ?? '') ?>" autofocus required></div>
            <div class="form-group"><label for="password">Passwort</label><div class="pw-wrap"><input type="password" class="form-control" id="password" name="password" placeholder="Passwort eingeben..." required><button type="button" class="pw-toggle" id="pwToggle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" id="eyeIcon"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
            <button type="submit" class="btn-login"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>Anmelden</button>
        </form>
        <div class="divider"><span>oder</span></div>
        <div class="login-footer">Noch kein Konto? <a href="register.php">Jetzt registrieren</a></div>
    </div>
</div>
<script>
document.getElementById('pwToggle').addEventListener('click', function(){
    var pw = document.getElementById('password');
    if (pw.type === 'password') {
        pw.type = 'text';
        document.getElementById('eyeIcon').innerHTML = '<path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>';
    } else {
        pw.type = 'password';
        document.getElementById('eyeIcon').innerHTML = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    }
});
</script>
</body>
</html>