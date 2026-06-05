<?php
require_once __DIR__ . '/includes/auth.php';

// Already logged in — redirect
if (!empty($_SESSION['user_id'])) {
    header('Location: pages/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } else {
        $result = attemptLogin($username, $password);
        if ($result['ok']) {
            header('Location: pages/dashboard.php');
            exit;
        }
        $error = $result['msg'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Login — Bank Fraud Detection System</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="assets/css/main.css"/>
</head>
<body>
<div class="login-page">
  <div class="login-box">
    <div class="login-logo">
      <div class="login-logo-icon">🛡</div>
      <h1>BFDS</h1>
      <p>BANK FRAUD DETECTION SYSTEM</p>
    </div>

    <?php if ($error): ?>
      <div class="login-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="" novalidate id="loginForm">
      <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>"/>

      <div class="form-group" style="margin-bottom:14px">
        <label for="username">Username</label>
        <input type="text" id="username" name="username"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
               autocomplete="username" required
               placeholder="Enter your username"/>
        <div class="field-error" id="err-username">Username is required.</div>
      </div>

      <div class="form-group" style="margin-bottom:22px">
        <label for="password">Password</label>
        <input type="password" id="password" name="password"
               autocomplete="current-password" required
               placeholder="••••••••"/>
        <div class="field-error" id="err-password">Password is required.</div>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:11px">
        SIGN IN →
      </button>
    </form>

    <p style="text-align:center;font-size:10px;color:var(--text3);margin-top:22px;font-family:var(--mono)">
      IMSciences · BSSE-A · Database Systems Lab
    </p>
  </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', function(e) {
  let ok = true;
  const u = document.getElementById('username');
  const p = document.getElementById('password');
  const eu = document.getElementById('err-username');
  const ep = document.getElementById('err-password');
  eu.classList.remove('visible'); ep.classList.remove('visible');
  u.classList.remove('error');    p.classList.remove('error');
  if (!u.value.trim()) { u.classList.add('error'); eu.classList.add('visible'); ok = false; }
  if (!p.value)        { p.classList.add('error'); ep.classList.add('visible'); ok = false; }
  if (!ok) e.preventDefault();
});
</script>
</body>
</html>
