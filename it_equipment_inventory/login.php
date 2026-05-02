<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username !== '' && $password !== '') {
        $stmt = $pdo->prepare("SELECT TOP 1 * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user'] = $user;

            $sites = normalize_site_codes($user['site'] ?? '');
            $_SESSION['user']['site'] = implode(',', $sites);
            $_SESSION['user']['site_access'] = $sites;
            $_SESSION['active_site'] = $sites[0] ?? '';

            header('Location: dashboard.php');
            exit;
        }

        $error = 'Invalid username or password.';
    } else {
        $error = 'Please enter your username and password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - BSMS Stock Management System</title>
    <link rel="stylesheet" href="assets/style.css?v=40">
    <link rel="stylesheet" href="style.css?v=40">

<style>
body.login-page{
  margin:0;
  min-height:100vh;
  background:
    radial-gradient(circle at top left, rgba(96,165,250,.18), transparent 28%),
    radial-gradient(circle at bottom right, rgba(37,99,235,.18), transparent 32%),
    linear-gradient(180deg,#eef4ff 0%, #f7faff 100%);
  color:#0f172a;
  font-family:Arial,sans-serif;
}
.login-shell{
  min-height:100vh;
  display:grid;
  grid-template-columns:minmax(0,1.2fr) minmax(360px,460px);
  gap:32px;
  align-items:center;
  padding:36px;
}
.login-showcase{padding:24px 8px 24px 12px;}
.login-badge{
  display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border-radius:999px;
  background:rgba(37,99,235,.1);color:#1d4ed8;font-weight:700;font-size:13px;margin-bottom:18px;
}
.login-showcase h1{margin:0 0 14px;font-size:clamp(36px,4vw,56px);line-height:1.06;letter-spacing:-.04em;max-width:900px}
.login-showcase > p{margin:0 0 28px;max-width:760px;font-size:18px;line-height:1.7;color:#334155}
.login-feature-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;max-width:900px}
.login-feature-card{
  display:flex;gap:14px;align-items:flex-start;padding:18px;border-radius:22px;border:1px solid #dbe7fb;
  background:rgba(255,255,255,.82);box-shadow:0 18px 40px rgba(15,23,42,.06);backdrop-filter:blur(8px)
}
.login-feature-icon{
  width:42px;height:42px;border-radius:14px;display:flex;align-items:center;justify-content:center;
  background:linear-gradient(135deg,#dbeafe,#eff6ff);font-size:18px;flex:0 0 auto
}
.login-feature-card strong{display:block;margin:2px 0 6px;font-size:18px}
.login-feature-card p{margin:0;color:#475569;line-height:1.6}
.login-panel{display:flex;justify-content:center}
.login-card.premium-login-card{
  width:100%;max-width:460px;border-radius:28px;border:1px solid #dbe7fb;background:rgba(255,255,255,.92);
  box-shadow:0 28px 60px rgba(15,23,42,.14);padding:28px;backdrop-filter:blur(10px)
}
.login-brand-row{display:flex;gap:14px;align-items:center;margin-bottom:22px}
.login-brand-icon{
  width:54px;height:54px;border-radius:18px;background:linear-gradient(135deg,#0f172a,#2563eb);color:#fff;
  display:flex;align-items:center;justify-content:center;font-weight:800;box-shadow:0 14px 28px rgba(37,99,235,.25)
}
.login-brand-row h2{margin:0;font-size:36px;line-height:1.1;letter-spacing:-.03em}
.login-brand-row .muted{margin:6px 0 0;color:#64748b}
.login-form-grid{display:grid;gap:16px}
.login-form-grid label{display:block;margin:0 0 8px;font-weight:700;color:#0f172a}
.login-form-grid input{
  width:100%;box-sizing:border-box;border:1px solid #cbd8ee;border-radius:14px;padding:14px 16px;font-size:15px;
  background:#fff;outline:none;transition:border-color .15s ease, box-shadow .15s ease, transform .15s ease
}
.login-form-grid input:focus{border-color:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.12);transform:translateY(-1px)}
.btn.login-submit-btn{
  margin-top:6px;width:100%;min-height:48px;border:none;border-radius:14px;background:linear-gradient(135deg,#1d4ed8,#2563eb 55%,#60a5fa);
  color:#fff;font-size:16px;font-weight:800;box-shadow:0 16px 32px rgba(37,99,235,.28);cursor:pointer
}
.login-help-card{margin-top:18px;padding:16px 18px;border-radius:18px;background:linear-gradient(180deg,#f8fbff 0%,#eef5ff 100%);border:1px solid #dbe7fb}
.login-help-card strong{display:block;margin-bottom:4px}
.login-help-card .small{margin:0;color:#64748b;line-height:1.6}
.alert.alert-danger{margin-bottom:16px;padding:12px 14px;border-radius:14px;background:#fff1f2;color:#b91c1c;border:1px solid #fecdd3}
@media (max-width:1080px){
  .login-shell{grid-template-columns:1fr;gap:18px;padding:22px}
  .login-showcase{padding:0}
  .login-feature-grid{grid-template-columns:1fr}
  .login-card.premium-login-card{max-width:none}
}
</style>

</head>
<body class="login-page">
<div class="login-shell">
    <section class="login-showcase">
        <div class="login-badge">BSMS</div>
        <h1>BSMS Stock Management System</h1>
        <p>Manage stock, item release, dispatch tracking, finance requests, and site receiving in one organized workflow.</p>

        <div class="login-feature-grid">
            <div class="login-feature-card">
                <span class="login-feature-icon">📦</span>
                <div>
                    <strong>Inventory control</strong>
                    <p>Monitor stock levels and serialized assets.</p>
                </div>
            </div>
            <div class="login-feature-card">
                <span class="login-feature-icon">🚚</span>
                <div>
                    <strong>Dispatch tracking</strong>
                    <p>Follow requests from release to receiving.</p>
                </div>
            </div>
            <div class="login-feature-card">
                <span class="login-feature-icon">💼</span>
                <div>
                    <strong>Finance workflow</strong>
                    <p>Assign serials and manage delivery status.</p>
                </div>
            </div>
            <div class="login-feature-card">
                <span class="login-feature-icon">📊</span>
                <div>
                    <strong>Reports and audit</strong>
                    <p>Review device dispatch and LCD replacements.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card premium-login-card">
            <div class="login-brand-row">
                <div class="login-brand-icon">BSMS</div>
                <div>
                    <h2>BSMS</h2>
                    <p class="muted">Sign in to continue to Stock Management System</p>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="login-form-grid">
                <div>
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Enter your username" required>
                </div>
                <div>
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter your password" required>
                </div>
                <button class="btn login-submit-btn" type="submit">Sign In</button>
            </form>

            <div class="login-help-card">
                <strong>Quick access</strong>
                <p class="small">Use your assigned account for admin, finance, or site access.</p>
                
            </div>
        </div>
    </section>
</div>
</body>
</html>
