<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Dashboard';
$db = getDB();

// ── Stats ─────────────────────────────────────────────────
$stats = $db->query("SELECT * FROM vw_dashboard_summary")->fetch();

// Monthly volume (last 6 months) for chart
$monthly = $db->query("
    SELECT DATE_FORMAT(Trans_DateTime,'%b %Y') AS lbl,
           COUNT(*) AS cnt, COALESCE(SUM(Amount),0) AS vol
    FROM TRANSACTION
    WHERE Trans_DateTime >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(Trans_DateTime,'%Y-%m')
    ORDER BY MIN(Trans_DateTime)
")->fetchAll();

// Alert severity distribution for doughnut
$sev = $db->query("
    SELECT Severity, COUNT(*) AS cnt
    FROM FRAUD_ALERT
    GROUP BY Severity
    ORDER BY FIELD(Severity,'Critical','High','Medium','Low')
")->fetchAll();

// Recent 8 alerts
$recentAlerts = $db->query("
    SELECT fa.Alert_ID, fa.Alert_DateTime, fa.Alert_Type,
           fa.Severity, fa.Alert_Status, fa.Risk_Score,
           c.Full_Name AS Customer, t.Amount
    FROM FRAUD_ALERT fa
    JOIN CUSTOMER c ON fa.Customer_ID = c.Customer_ID
    JOIN TRANSACTION t ON fa.Transaction_ID = t.Transaction_ID
    ORDER BY fa.Alert_DateTime DESC LIMIT 8
")->fetchAll();

// Recent 5 transactions
$recentTxns = $db->query("
    SELECT t.Transaction_ID, t.Reference_No, t.Amount,
           t.Trans_Type, t.Channel, t.Trans_DateTime, t.Status,
           c.Full_Name AS Customer
    FROM TRANSACTION t
    JOIN ACCOUNT a ON t.Account_ID = a.Account_ID
    JOIN CUSTOMER c ON a.Customer_ID = c.Customer_ID
    ORDER BY t.Trans_DateTime DESC LIMIT 5
")->fetchAll();

// Chart JSON
$chartLabels  = json_encode(array_column($monthly, 'lbl'));
$chartCounts  = json_encode(array_column($monthly, 'cnt'));
$chartVolumes = json_encode(array_column($monthly, 'vol'));

$sevLabels = json_encode(array_column($sev, 'Severity'));
$sevCounts = json_encode(array_column($sev, 'cnt'));

require_once __DIR__ . '/../includes/header.php';

function severityBadge(string $s): string {
    $map = ['Critical'=>'critical','High'=>'high','Medium'=>'medium','Low'=>'low'];
    return '<span class="badge badge-'.($map[$s]??'low').'">'.$s.'</span>';
}
function statusBadge(string $s): string {
    $map = ['Open'=>'open','Under Review'=>'review','Resolved'=>'resolved',
            'False Positive'=>'false','Escalated'=>'critical'];
    $k = $map[$s] ?? 'closed';
    return '<span class="badge badge-'.$k.'">'.$s.'</span>';
}
function txnTypeBadge(string $t): string {
    $map = ['Deposit'=>'resolved','Withdrawal'=>'high','Transfer'=>'review'];
    return '<span class="badge badge-'.($map[$t]??'medium').'">'.$t.'</span>';
}
?>

<!-- ── Stat cards ──────────────────────────────────────── -->
<div class="stat-grid">
  <div class="stat-card blue">
    <div class="stat-label">Customers</div>
    <div class="stat-value"><?= number_format($stats['Total_Customers']) ?></div>
    <div class="stat-sub">Registered</div>
    <div class="stat-icon">◫</div>
  </div>
  <div class="stat-card green">
    <div class="stat-label">Active Accounts</div>
    <div class="stat-value"><?= number_format($stats['Active_Accounts']) ?></div>
    <div class="stat-sub">Operational</div>
    <div class="stat-icon">◪</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-label">Today Txns</div>
    <div class="stat-value"><?= number_format($stats['Today_Transactions']) ?></div>
    <div class="stat-sub">PKR <?= number_format($stats['Today_Volume'],0) ?></div>
    <div class="stat-icon">⬡</div>
  </div>
  <div class="stat-card red">
    <div class="stat-label">Open Alerts</div>
    <div class="stat-value"><?= number_format($stats['Open_Alerts']) ?></div>
    <div class="stat-sub"><?= $stats['Under_Review_Alerts'] ?> under review</div>
    <div class="stat-icon">◉</div>
  </div>
  <div class="stat-card amber">
    <div class="stat-label">Open Cases</div>
    <div class="stat-value"><?= number_format($stats['Open_Cases']) ?></div>
    <div class="stat-sub">Active investigations</div>
    <div class="stat-icon">◧</div>
  </div>
  <div class="stat-card red">
    <div class="stat-label">Blacklisted</div>
    <div class="stat-value"><?= number_format($stats['Blacklisted_Customers']) ?></div>
    <div class="stat-sub"><?= $stats['High_Risk_Customers'] ?> high-risk customers</div>
    <div class="stat-icon">✕</div>
  </div>
</div>

<!-- ── Charts row ─────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:24px">
  <div class="card">
    <div class="card-header">
      <div class="card-title">Transaction Volume — Last 6 Months</div>
    </div>
    <div class="chart-container">
      <canvas id="chartMonthly"></canvas>
    </div>
  </div>
  <div class="card">
    <div class="card-header">
      <div class="card-title">Alerts by Severity</div>
    </div>
    <div class="chart-container" style="height:200px;display:flex;align-items:center;justify-content:center">
      <canvas id="chartSeverity" style="max-height:200px"></canvas>
    </div>
  </div>
</div>

<!-- ── Recent alerts ──────────────────────────────────── -->
<div class="card" style="margin-bottom:20px">
  <div class="card-header">
    <div class="card-title">Recent Fraud Alerts</div>
    <a href="alerts.php" class="btn btn-ghost btn-sm">View All →</a>
  </div>
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Date/Time</th><th>Customer</th><th>Amount</th><th>Alert Type</th><th>Severity</th><th>Status</th><th>Risk</th></tr>
    </thead>
    <tbody>
    <?php foreach($recentAlerts as $a): ?>
      <tr class="row-<?= strtolower($a['Severity']) ?>">
        <td><a href="alerts.php?id=<?= $a['Alert_ID'] ?>" style="font-family:var(--mono);font-size:11px;color:var(--accent)">#<?= $a['Alert_ID'] ?></a></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M y H:i', strtotime($a['Alert_DateTime'])) ?></td>
        <td><?= htmlspecialchars($a['Customer']) ?></td>
        <td style="font-family:var(--mono);font-size:12px;color:var(--amber)">PKR <?= number_format($a['Amount'],0) ?></td>
        <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($a['Alert_Type']) ?></td>
        <td><?= severityBadge($a['Severity']) ?></td>
        <td><?= statusBadge($a['Alert_Status']) ?></td>
        <td>
          <div class="risk-bar">
            <div class="risk-track"><div class="risk-fill" style="width:<?= $a['Risk_Score'] ?>%;background:<?= $a['Risk_Score']>=80?'var(--red)':($a['Risk_Score']>=50?'var(--amber)':'var(--green)') ?>"></div></div>
            <div class="risk-val"><?= round($a['Risk_Score']) ?></div>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<!-- ── Recent transactions ────────────────────────────── -->
<div class="card">
  <div class="card-header">
    <div class="card-title">Recent Transactions</div>
    <a href="transactions.php" class="btn btn-ghost btn-sm">View All →</a>
  </div>
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>Ref No</th><th>Customer</th><th>Amount</th><th>Type</th><th>Channel</th><th>Date/Time</th><th>Status</th></tr>
    </thead>
    <tbody>
    <?php foreach($recentTxns as $t): ?>
      <tr>
        <td style="font-family:var(--mono);font-size:11px;color:var(--accent)"><?= htmlspecialchars($t['Reference_No']) ?></td>
        <td><?= htmlspecialchars($t['Customer']) ?></td>
        <td style="font-family:var(--mono);font-size:12px;color:var(--text)">PKR <?= number_format($t['Amount'],0) ?></td>
        <td><?= txnTypeBadge($t['Trans_Type']) ?></td>
        <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($t['Channel']) ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M y H:i', strtotime($t['Trans_DateTime'])) ?></td>
        <td><span class="badge badge-<?= $t['Status']==='Success'?'resolved':($t['Status']==='Failed'?'open':'closed') ?>"><?= $t['Status'] ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<!-- Chart.js via CDN -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
Chart.defaults.color = '#7a9ab8';
Chart.defaults.borderColor = '#1a2e4a';
Chart.defaults.font.family = "'IBM Plex Mono', monospace";
Chart.defaults.font.size = 11;

// Monthly bar+line chart
const mCtx = document.getElementById('chartMonthly').getContext('2d');
new Chart(mCtx, {
  type: 'bar',
  data: {
    labels: <?= $chartLabels ?>,
    datasets: [{
      label: 'Transaction Count',
      data: <?= $chartCounts ?>,
      backgroundColor: 'rgba(0,200,255,0.2)',
      borderColor: '#00c8ff',
      borderWidth: 1,
      borderRadius: 4,
      yAxisID: 'y'
    }, {
      label: 'Volume (PKR)',
      data: <?= $chartVolumes ?>,
      type: 'line',
      borderColor: '#ffb300',
      backgroundColor: 'rgba(255,179,0,0.08)',
      pointBackgroundColor: '#ffb300',
      tension: 0.4,
      fill: true,
      yAxisID: 'y1'
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { labels: { boxWidth: 12 } } },
    scales: {
      y:  { position: 'left',  grid: { color: '#1a2e4a' }, ticks: { color: '#7a9ab8' } },
      y1: { position: 'right', grid: { display: false },  ticks: { color: '#ffb300',
            callback: v => 'PKR ' + (v>=1000000 ? (v/1000000).toFixed(1)+'M' : (v/1000).toFixed(0)+'K') } }
    }
  }
});

// Severity doughnut
const sCtx = document.getElementById('chartSeverity').getContext('2d');
new Chart(sCtx, {
  type: 'doughnut',
  data: {
    labels: <?= $sevLabels ?>,
    datasets: [{
      data: <?= $sevCounts ?>,
      backgroundColor: ['#ff3d5a','#ffb300','#00c8ff','#00e676'],
      borderColor: '#0c1525',
      borderWidth: 3
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: {
      legend: { position: 'bottom', labels: { padding: 14, boxWidth: 10 } }
    },
    cutout: '65%'
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
