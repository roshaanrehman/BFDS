<?php
// includes/header.php — shared layout header
// $pageTitle must be set before including this file
requireLogin();
$csrf = csrfToken();
$userName = currentUserName();
$userRole = currentUserRole();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title><?= htmlspecialchars($pageTitle ?? 'BFDS') ?> — Bank Fraud Detection System</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="../assets/css/main.css"/>
</head>
<body>

<!-- ── Sidebar ─────────────────────────────────────────── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">🛡</div>
    <div>
      <div class="brand-name">BFDS</div>
      <div class="brand-sub">Fraud Detection System</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">MAIN</div>
    <a href="dashboard.php"    class="nav-link <?= basename($_SERVER['PHP_SELF'])=='dashboard.php'?'active':''?>"><span class="nav-icon">◈</span> Dashboard</a>
    <a href="alerts.php"       class="nav-link <?= basename($_SERVER['PHP_SELF'])=='alerts.php'?'active':''?>"><span class="nav-icon">◉</span> Fraud Alerts
      <span class="nav-badge" id="badge-alerts">—</span></a>
    <a href="cases.php"        class="nav-link <?= basename($_SERVER['PHP_SELF'])=='cases.php'?'active':''?>"><span class="nav-icon">◧</span> Cases
      <span class="nav-badge" id="badge-cases">—</span></a>

    <div class="nav-section-label">BANKING</div>
    <a href="customers.php"    class="nav-link <?= basename($_SERVER['PHP_SELF'])=='customers.php'?'active':''?>"><span class="nav-icon">◫</span> Customers</a>
    <a href="accounts.php"     class="nav-link <?= basename($_SERVER['PHP_SELF'])=='accounts.php'?'active':''?>"><span class="nav-icon">◪</span> Accounts</a>
    <a href="transactions.php" class="nav-link <?= basename($_SERVER['PHP_SELF'])=='transactions.php'?'active':''?>"><span class="nav-icon">⬡</span> Transactions</a>

    <div class="nav-section-label">MANAGEMENT</div>
    <a href="blacklist.php"    class="nav-link <?= basename($_SERVER['PHP_SELF'])=='blacklist.php'?'active':''?>"><span class="nav-icon">✕</span> Blacklist</a>
    <?php if(isAdmin()): ?>
    <a href="investigators.php" class="nav-link <?= basename($_SERVER['PHP_SELF'])=='investigators.php'?'active':''?>"><span class="nav-icon">◈</span> Investigators</a>
    <a href="reports.php"      class="nav-link <?= basename($_SERVER['PHP_SELF'])=='reports.php'?'active':''?>"><span class="nav-icon">≡</span> Reports</a>
    <a href="audit.php"        class="nav-link <?= basename($_SERVER['PHP_SELF'])=='audit.php'?'active':''?>"><span class="nav-icon">∿</span> Audit Log</a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-user">
    <div class="user-avatar"><?= strtoupper(substr($userName,0,1)) ?></div>
    <div class="user-info">
      <div class="user-name"><?= htmlspecialchars($userName) ?></div>
      <div class="user-role"><?= htmlspecialchars($userRole) ?></div>
    </div>
    <a href="../actions/logout.php" class="logout-btn" title="Logout">⏻</a>
  </div>
</aside>

<!-- ── Main wrapper ────────────────────────────────────── -->
<main class="main-content">
  <header class="topbar">
    <button class="sidebar-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
    <div class="topbar-title"><?= htmlspecialchars($pageTitle ?? '') ?></div>
    <div class="topbar-right">
      <span class="topbar-time" id="clock"></span>
      <?php if(!empty($_GET['success'])): ?>
        <div class="flash flash-success"><?= clean($_GET['success']) ?></div>
      <?php elseif(!empty($_GET['error'])): ?>
        <div class="flash flash-error"><?= clean($_GET['error']) ?></div>
      <?php endif; ?>
    </div>
  </header>
  <div class="page-body">
