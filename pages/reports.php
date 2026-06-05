<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
$pageTitle = 'Reports';
$db = getDB();

$report = trim($_GET['r'] ?? 'fraud_summary');
$from   = $_GET['from'] ?? date('Y-m-01');
$to     = $_GET['to']   ?? date('Y-m-d');

// Clamp dates
if (strtotime($from) > strtotime($to)) $from = $to;

$data = [];
$title = '';

switch ($report) {
    case 'fraud_summary':
        $title = 'Fraud Alert Summary';
        $data = $db->prepare("
            SELECT fa.Severity,
                   COUNT(*) AS Total_Alerts,
                   SUM(CASE WHEN fa.Alert_Status='Open' THEN 1 ELSE 0 END) AS Open,
                   SUM(CASE WHEN fa.Alert_Status='Under Review' THEN 1 ELSE 0 END) AS Under_Review,
                   SUM(CASE WHEN fa.Alert_Status='Resolved' THEN 1 ELSE 0 END) AS Resolved,
                   SUM(CASE WHEN fa.Alert_Status='False Positive' THEN 1 ELSE 0 END) AS False_Positive,
                   SUM(CASE WHEN fa.Alert_Status='Escalated' THEN 1 ELSE 0 END) AS Escalated,
                   ROUND(AVG(fa.Risk_Score),2) AS Avg_Risk_Score,
                   SUM(t.Amount) AS Total_Amount_Flagged
            FROM FRAUD_ALERT fa
            JOIN TRANSACTION t ON fa.Transaction_ID=t.Transaction_ID
            WHERE DATE(fa.Alert_DateTime) BETWEEN ? AND ?
            GROUP BY fa.Severity
            ORDER BY FIELD(fa.Severity,'Critical','High','Medium','Low')
        ")->execute([$from,$to]) ? null : null;
        $stmt = $db->prepare("
            SELECT fa.Severity,
                   COUNT(*) AS Total_Alerts,
                   SUM(CASE WHEN fa.Alert_Status='Open' THEN 1 ELSE 0 END) AS Open,
                   SUM(CASE WHEN fa.Alert_Status='Under Review' THEN 1 ELSE 0 END) AS Under_Review,
                   SUM(CASE WHEN fa.Alert_Status='Resolved' THEN 1 ELSE 0 END) AS Resolved,
                   SUM(CASE WHEN fa.Alert_Status='False Positive' THEN 1 ELSE 0 END) AS False_Positive,
                   SUM(CASE WHEN fa.Alert_Status='Escalated' THEN 1 ELSE 0 END) AS Escalated,
                   ROUND(AVG(fa.Risk_Score),2) AS Avg_Risk_Score,
                   COALESCE(SUM(t.Amount),0) AS Total_Amount_Flagged
            FROM FRAUD_ALERT fa
            JOIN TRANSACTION t ON fa.Transaction_ID=t.Transaction_ID
            WHERE DATE(fa.Alert_DateTime) BETWEEN ? AND ?
            GROUP BY fa.Severity
            ORDER BY FIELD(fa.Severity,'Critical','High','Medium','Low')
        ");
        $stmt->execute([$from,$to]);
        $data = $stmt->fetchAll();
        break;

    case 'txn_volume':
        $title = 'Transaction Volume Report';
        $stmt = $db->prepare("
            SELECT DATE(t.Trans_DateTime) AS Txn_Date,
                   t.Trans_Type,
                   COUNT(*) AS Count,
                   COALESCE(SUM(t.Amount),0) AS Total_Volume,
                   COALESCE(AVG(t.Amount),0) AS Avg_Amount,
                   MAX(t.Amount) AS Max_Amount
            FROM TRANSACTION t
            WHERE DATE(t.Trans_DateTime) BETWEEN ? AND ? AND t.Status='Success'
            GROUP BY DATE(t.Trans_DateTime), t.Trans_Type
            ORDER BY Txn_Date DESC, t.Trans_Type
        ");
        $stmt->execute([$from,$to]);
        $data = $stmt->fetchAll();
        break;

    case 'high_risk':
        $title = 'High Risk Customer Report';
        $stmt = $db->prepare("
            SELECT c.Customer_ID, c.Full_Name, c.CNIC, c.Phone, c.Risk_Level,
                   COUNT(DISTINCT fa.Alert_ID) AS Total_Alerts,
                   COUNT(DISTINCT ic.Case_ID) AS Total_Cases,
                   COALESCE(MAX(fa.Risk_Score),0) AS Max_Risk_Score,
                   COALESCE(SUM(t.Amount),0) AS Total_Flagged_Amount,
                   MIN(fa.Alert_DateTime) AS First_Alert,
                   MAX(fa.Alert_DateTime) AS Latest_Alert,
                   (SELECT 1 FROM BLACKLIST bl WHERE bl.Customer_ID=c.Customer_ID AND bl.Is_Active=1) AS Is_Blacklisted
            FROM CUSTOMER c
            JOIN FRAUD_ALERT fa ON c.Customer_ID=fa.Customer_ID
            JOIN TRANSACTION  t  ON fa.Transaction_ID=t.Transaction_ID
            LEFT JOIN INVESTIGATION_CASE ic ON fa.Alert_ID=ic.Alert_ID
            WHERE c.Risk_Level IN ('High','Critical')
              AND DATE(fa.Alert_DateTime) BETWEEN ? AND ?
            GROUP BY c.Customer_ID, c.Full_Name, c.CNIC, c.Phone, c.Risk_Level
            ORDER BY Max_Risk_Score DESC, Total_Alerts DESC
        ");
        $stmt->execute([$from,$to]);
        $data = $stmt->fetchAll();
        break;

    case 'investigator_perf':
        $title = 'Investigator Performance Report';
        $stmt = $db->query("
            SELECT i.Full_Name AS Investigator, i.Designation, i.Department,
                   i.Cases_Handled AS Total_Cases,
                   SUM(CASE WHEN ic.Case_Status='In Progress' THEN 1 ELSE 0 END) AS In_Progress,
                   SUM(CASE WHEN ic.Case_Status='Closed - Fraud Confirmed' THEN 1 ELSE 0 END) AS Confirmed_Fraud,
                   SUM(CASE WHEN ic.Case_Status='Closed - False Positive' THEN 1 ELSE 0 END) AS False_Positive,
                   SUM(CASE WHEN ic.Case_Status='Escalated' THEN 1 ELSE 0 END) AS Escalated,
                   ROUND(AVG(DATEDIFF(COALESCE(ic.Date_Closed,CURDATE()),ic.Date_Opened)),1) AS Avg_Resolution_Days,
                   SUM(CASE WHEN ic.Case_Status NOT LIKE 'Closed%' THEN 1 ELSE 0 END) AS Open_Cases
            FROM INVESTIGATOR i
            LEFT JOIN INVESTIGATION_CASE ic ON i.Investigator_ID=ic.Investigator_ID
            WHERE i.Status='Active'
            GROUP BY i.Investigator_ID, i.Full_Name, i.Designation, i.Department, i.Cases_Handled
            ORDER BY i.Cases_Handled DESC
        ");
        $data = $stmt->fetchAll();
        break;

    case 'monthly_summary':
        $title = 'Monthly Transaction & Fraud Summary';
        $stmt = $db->query("
            SELECT DATE_FORMAT(t.Trans_DateTime,'%Y-%m') AS Month,
                   COUNT(t.Transaction_ID)               AS Total_Txns,
                   COALESCE(SUM(t.Amount),0)             AS Total_Volume,
                   SUM(CASE WHEN t.Trans_Type='Deposit' THEN 1 ELSE 0 END)     AS Deposits,
                   SUM(CASE WHEN t.Trans_Type='Withdrawal' THEN 1 ELSE 0 END)  AS Withdrawals,
                   SUM(CASE WHEN t.Trans_Type='Transfer' THEN 1 ELSE 0 END)    AS Transfers,
                   (SELECT COUNT(*) FROM FRAUD_ALERT fa2
                    WHERE DATE_FORMAT(fa2.Alert_DateTime,'%Y-%m')=DATE_FORMAT(t.Trans_DateTime,'%Y-%m')) AS Fraud_Alerts,
                   (SELECT COUNT(*) FROM BLACKLIST bl
                    WHERE DATE_FORMAT(bl.Date_Added,'%Y-%m')=DATE_FORMAT(t.Trans_DateTime,'%Y-%m'))     AS Blacklisted
            FROM TRANSACTION t
            WHERE t.Status='Success'
            GROUP BY DATE_FORMAT(t.Trans_DateTime,'%Y-%m')
            ORDER BY Month DESC
            LIMIT 24
        ");
        $data = $stmt->fetchAll();
        break;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Reports</div>
</div>

<!-- Report selector + date range -->
<form method="GET" class="search-bar" style="margin-bottom:20px">
  <select name="r" style="min-width:220px">
    <?php
    $reports = [
      'fraud_summary'   => 'Fraud Alert Summary',
      'txn_volume'      => 'Transaction Volume',
      'high_risk'       => 'High Risk Customers',
      'investigator_perf'=> 'Investigator Performance',
      'monthly_summary' => 'Monthly Summary',
    ];
    foreach($reports as $k=>$v): ?>
      <option value="<?=$k?>" <?=$report===$k?'selected':''?>><?=$v?></option>
    <?php endforeach; ?>
  </select>
  <?php if(!in_array($report,['investigator_perf','monthly_summary'])): ?>
  <div style="display:flex;align-items:center;gap:6px">
    <label style="color:var(--text2);font-size:11px;text-transform:uppercase;letter-spacing:1px">From</label>
    <input type="date" name="from" value="<?= htmlspecialchars($from) ?>" style="width:145px"/>
  </div>
  <div style="display:flex;align-items:center;gap:6px">
    <label style="color:var(--text2);font-size:11px;text-transform:uppercase;letter-spacing:1px">To</label>
    <input type="date" name="to" value="<?= htmlspecialchars($to) ?>" style="width:145px"/>
  </div>
  <?php endif; ?>
  <button type="submit" class="btn btn-primary">Generate</button>
</form>

<div class="card">
  <div class="card-header">
    <div class="card-title"><?= htmlspecialchars($title) ?>
      <?php if(!in_array($report,['investigator_perf','monthly_summary'])): ?>
        <span style="font-weight:300;color:var(--text2);font-size:11px;margin-left:8px"><?= date('d M Y',strtotime($from)) ?> — <?= date('d M Y',strtotime($to)) ?></span>
      <?php endif; ?>
    </div>
    <span style="font-size:11px;color:var(--text3);font-family:var(--mono)"><?= count($data) ?> rows</span>
  </div>

  <div class="table-wrap">
  <?php if(empty($data)): ?>
    <div class="empty-state"><div class="empty-icon">≡</div><p>No data found for this period.</p></div>
  <?php elseif($report === 'fraud_summary'): ?>
    <table><thead><tr><th>Severity</th><th>Total Alerts</th><th>Open</th><th>Under Review</th><th>Resolved</th><th>False Positive</th><th>Escalated</th><th>Avg Risk Score</th><th>Total Amount Flagged (PKR)</th></tr></thead>
    <tbody>
    <?php foreach($data as $r):
      $sc=['Critical'=>'critical','High'=>'high','Medium'=>'medium','Low'=>'low'][$r['Severity']]??'low'; ?>
    <tr><td><span class="badge badge-<?=$sc?>"><?= $r['Severity'] ?></span></td>
    <td style="font-family:var(--mono);font-weight:600"><?= $r['Total_Alerts'] ?></td>
    <td style="color:var(--red);font-family:var(--mono)"><?= $r['Open'] ?></td>
    <td style="color:var(--amber);font-family:var(--mono)"><?= $r['Under_Review'] ?></td>
    <td style="color:var(--green);font-family:var(--mono)"><?= $r['Resolved'] ?></td>
    <td style="color:var(--purple);font-family:var(--mono)"><?= $r['False_Positive'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Escalated'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Avg_Risk_Score'] ?></td>
    <td style="font-family:var(--mono);color:var(--amber)"><?= number_format($r['Total_Amount_Flagged'],2) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>

  <?php elseif($report === 'txn_volume'): ?>
    <table><thead><tr><th>Date</th><th>Type</th><th>Count</th><th>Total Volume (PKR)</th><th>Avg Amount (PKR)</th><th>Max Amount (PKR)</th></tr></thead>
    <tbody>
    <?php foreach($data as $r):
      $tc=['Deposit'=>'resolved','Withdrawal'=>'high','Transfer'=>'review'][$r['Trans_Type']]??'medium'; ?>
    <tr><td style="font-family:var(--mono);font-size:12px"><?= date('d M Y',strtotime($r['Txn_Date'])) ?></td>
    <td><span class="badge badge-<?=$tc?>"><?= $r['Trans_Type'] ?></span></td>
    <td style="font-family:var(--mono)"><?= $r['Count'] ?></td>
    <td style="font-family:var(--mono);color:var(--green)"><?= number_format($r['Total_Volume'],2) ?></td>
    <td style="font-family:var(--mono)"><?= number_format($r['Avg_Amount'],2) ?></td>
    <td style="font-family:var(--mono)"><?= number_format($r['Max_Amount'],2) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>

  <?php elseif($report === 'high_risk'): ?>
    <table><thead><tr><th>ID</th><th>Customer</th><th>CNIC</th><th>Risk Level</th><th>Alerts</th><th>Cases</th><th>Max Risk Score</th><th>Amount Flagged (PKR)</th><th>First Alert</th><th>Blacklisted</th></tr></thead>
    <tbody>
    <?php foreach($data as $r): ?>
    <tr class="row-<?= strtolower($r['Risk_Level']) ?>">
    <td style="font-family:var(--mono);font-size:11px"><?= $r['Customer_ID'] ?></td>
    <td style="font-weight:500"><?= htmlspecialchars($r['Full_Name']) ?></td>
    <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($r['CNIC']) ?></td>
    <td><span class="badge badge-<?= strtolower($r['Risk_Level']) ?>"><?= $r['Risk_Level'] ?></span></td>
    <td style="font-family:var(--mono);color:var(--red)"><?= $r['Total_Alerts'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Total_Cases'] ?></td>
    <td>
      <div class="risk-bar">
        <div class="risk-track"><div class="risk-fill" style="width:<?=$r['Max_Risk_Score']?>%;background:<?=$r['Max_Risk_Score']>=80?'var(--red)':'var(--amber)'?>"></div></div>
        <div class="risk-val" style="font-size:10px"><?= round($r['Max_Risk_Score']) ?></div>
      </div>
    </td>
    <td style="font-family:var(--mono);color:var(--amber)"><?= number_format($r['Total_Flagged_Amount'],2) ?></td>
    <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($r['First_Alert'])) ?></td>
    <td><?= $r['Is_Blacklisted']?'<span class="badge badge-critical">YES</span>':'<span style="color:var(--text3)">No</span>' ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table>

  <?php elseif($report === 'investigator_perf'): ?>
    <table><thead><tr><th>Investigator</th><th>Designation</th><th>Department</th><th>Total Cases</th><th>In Progress</th><th>Confirmed Fraud</th><th>False Positive</th><th>Escalated</th><th>Open</th><th>Avg Resolution (Days)</th></tr></thead>
    <tbody>
    <?php foreach($data as $r): ?>
    <tr>
    <td style="font-weight:500"><?= htmlspecialchars($r['Investigator']) ?></td>
    <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($r['Designation']) ?></td>
    <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($r['Department']) ?></td>
    <td style="font-family:var(--mono);font-weight:600"><?= $r['Total_Cases'] ?></td>
    <td style="font-family:var(--mono);color:var(--amber)"><?= $r['In_Progress'] ?></td>
    <td style="font-family:var(--mono);color:var(--red)"><?= $r['Confirmed_Fraud'] ?></td>
    <td style="font-family:var(--mono);color:var(--purple)"><?= $r['False_Positive'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Escalated'] ?></td>
    <td style="font-family:var(--mono);color:var(--red)"><?= $r['Open_Cases'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Avg_Resolution_Days'] ?? '—' ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table>

  <?php elseif($report === 'monthly_summary'): ?>
    <table><thead><tr><th>Month</th><th>Total Txns</th><th>Volume (PKR)</th><th>Deposits</th><th>Withdrawals</th><th>Transfers</th><th>Fraud Alerts</th><th>Blacklisted</th></tr></thead>
    <tbody>
    <?php foreach($data as $r): ?>
    <tr>
    <td style="font-family:var(--mono);font-weight:600"><?= $r['Month'] ?></td>
    <td style="font-family:var(--mono)"><?= number_format($r['Total_Txns']) ?></td>
    <td style="font-family:var(--mono);color:var(--green)"><?= number_format($r['Total_Volume'],2) ?></td>
    <td style="font-family:var(--mono)"><?= $r['Deposits'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Withdrawals'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Transfers'] ?></td>
    <td style="font-family:var(--mono);color:<?=$r['Fraud_Alerts']>0?'var(--red)':'var(--text2)'?>"><?= $r['Fraud_Alerts'] ?></td>
    <td style="font-family:var(--mono)"><?= $r['Blacklisted'] ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
