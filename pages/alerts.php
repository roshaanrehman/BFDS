<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Fraud Alerts';
$db = getDB();

$severity = trim($_GET['sev']    ?? '');
$status   = trim($_GET['status'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 20;
$offset   = ($page - 1) * $perPage;

$where  = '1=1';
$params = [];
if ($severity !== '') { $where .= ' AND fa.Severity = ?';     $params[] = $severity; }
if ($status   !== '') { $where .= ' AND fa.Alert_Status = ?'; $params[] = $status; }

$totalStmt = $db->prepare("SELECT COUNT(*) FROM FRAUD_ALERT fa WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT fa.*,
           c.Full_Name AS Customer, c.CNIC,
           a.Account_No,
           t.Amount, t.Trans_Type, t.Channel, t.Location, t.Trans_DateTime,
           fr.Rule_Name,
           i.Full_Name AS Investigator,
           (SELECT 1 FROM INVESTIGATION_CASE ic WHERE ic.Alert_ID=fa.Alert_ID LIMIT 1) AS HasCase
    FROM FRAUD_ALERT fa
    JOIN TRANSACTION  t  ON fa.Transaction_ID = t.Transaction_ID
    JOIN CUSTOMER     c  ON fa.Customer_ID    = c.Customer_ID
    JOIN ACCOUNT      a  ON fa.Account_ID     = a.Account_ID
    JOIN FRAUD_RULE   fr ON fa.Rule_ID        = fr.Rule_ID
    LEFT JOIN INVESTIGATOR i ON fa.Assigned_To = i.Investigator_ID
    WHERE $where
    ORDER BY fa.Alert_DateTime DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$alerts = $stmt->fetchAll();

$investigators = $db->query("SELECT Investigator_ID, Full_Name, Designation FROM INVESTIGATOR WHERE Status='Active' ORDER BY Full_Name")->fetchAll();

// ── POST handler ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $id     = cleanInt($_POST['alert_id']);
        $newSt  = clean($_POST['new_status'] ?? '');
        $note   = clean($_POST['note'] ?? '');
        $invId  = cleanInt($_POST['investigator_id'] ?? 0) ?: null;

        $validSt = ['Open','Under Review','Resolved','False Positive','Escalated'];
        if (!in_array($newSt, $validSt)) jsonResponse(['ok'=>false,'msg'=>'Invalid status.']);

        $upd = $db->prepare("UPDATE FRAUD_ALERT SET Alert_Status=?, Assigned_To=?, Resolution_Note=?,
            Resolved_At=IF(? IN ('Resolved','False Positive'), NOW(), NULL)
            WHERE Alert_ID=?");
        $upd->execute([$newSt, $invId, $note ?: null, $newSt, $id]);
        auditLog(currentUserId(),'UPDATE','FraudAlert',$id,"Status → $newSt");
        jsonResponse(['ok'=>true,'msg'=>"Alert updated to $newSt."]);
    }

    if ($action === 'create_case') {
        $alertId = cleanInt($_POST['alert_id']);
        $invId   = cleanInt($_POST['investigator_id']);
        $title   = clean($_POST['case_title'] ?? '');
        $priority= clean($_POST['priority'] ?? 'High');

        if (!$alertId || !$invId || !$title) jsonResponse(['ok'=>false,'msg'=>'Alert, investigator, and title are required.']);

        // Check no duplicate case
        $chk = $db->prepare("SELECT COUNT(*) FROM INVESTIGATION_CASE WHERE Alert_ID=?");
        $chk->execute([$alertId]);
        if ($chk->fetchColumn() > 0) jsonResponse(['ok'=>false,'msg'=>'A case already exists for this alert.']);

        $ins = $db->prepare("INSERT INTO INVESTIGATION_CASE
            (Alert_ID, Investigator_ID, Case_Title, Case_Status, Priority, Date_Opened)
            VALUES(?,?,?,'Open',?,CURDATE())");
        $ins->execute([$alertId,$invId,$title,$priority]);
        $caseId = $db->lastInsertId();

        // Also assign alert
        $db->prepare("UPDATE FRAUD_ALERT SET Alert_Status='Under Review', Assigned_To=? WHERE Alert_ID=?")->execute([$invId,$alertId]);
        auditLog(currentUserId(),'CREATE','InvCase',(int)$caseId,"Case created from Alert #$alertId");
        jsonResponse(['ok'=>true,'msg'=>'Investigation case created.','case_id'=>$caseId]);
    }
}

function sevBadge(string $s): string {
    $m=['Critical'=>'critical','High'=>'high','Medium'=>'medium','Low'=>'low'];
    return '<span class="badge badge-'.($m[$s]??'low').'">'.htmlspecialchars($s).'</span>';
}
function stBadge(string $s): string {
    $m=['Open'=>'open','Under Review'=>'review','Resolved'=>'resolved',
        'False Positive'=>'false','Escalated'=>'critical'];
    return '<span class="badge badge-'.($m[$s]??'closed').'">'.htmlspecialchars($s).'</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Fraud Alerts
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> records</span>
  </div>
</div>

<form method="GET" class="search-bar">
  <select name="sev">
    <option value="">All Severities</option>
    <?php foreach(['Critical','High','Medium','Low'] as $s): ?>
      <option value="<?=$s?>" <?=$severity===$s?'selected':''?>><?=$s?></option>
    <?php endforeach; ?>
  </select>
  <select name="status">
    <option value="">All Statuses</option>
    <?php foreach(['Open','Under Review','Resolved','False Positive','Escalated'] as $s): ?>
      <option value="<?=$s?>" <?=$status===$s?'selected':''?>><?=$s?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Filter</button>
  <?php if($severity||$status): ?><a href="alerts.php" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Date/Time</th><th>Customer</th><th>Account</th><th>Amount</th><th>Alert Type</th><th>Rule</th><th>Severity</th><th>Risk</th><th>Status</th><th>Investigator</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php if(empty($alerts)): ?>
      <tr><td colspan="12"><div class="empty-state"><div class="empty-icon">◉</div><p>No fraud alerts found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($alerts as $a): ?>
      <tr class="row-<?= strtolower($a['Severity']) ?>">
        <td style="font-family:var(--mono);font-size:11px;color:var(--accent)">#<?= $a['Alert_ID'] ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M y H:i', strtotime($a['Alert_DateTime'])) ?></td>
        <td>
          <div><?= htmlspecialchars($a['Customer']) ?></div>
          <div style="font-family:var(--mono);font-size:10px;color:var(--text3)"><?= htmlspecialchars($a['CNIC']) ?></div>
        </td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($a['Account_No']) ?></td>
        <td style="font-family:var(--mono);font-size:12px;font-weight:600;color:var(--amber)">PKR <?= number_format($a['Amount'],0) ?></td>
        <td style="font-size:12px;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($a['Alert_Type']) ?>"><?= htmlspecialchars($a['Alert_Type']) ?></td>
        <td style="font-size:11px;color:var(--text2)"><?= htmlspecialchars($a['Rule_Name']) ?></td>
        <td><?= sevBadge($a['Severity']) ?></td>
        <td>
          <div class="risk-bar" style="min-width:80px">
            <div class="risk-track"><div class="risk-fill" style="width:<?= $a['Risk_Score'] ?>%;background:<?= $a['Risk_Score']>=80?'var(--red)':($a['Risk_Score']>=50?'var(--amber)':'var(--green)') ?>"></div></div>
            <div class="risk-val" style="font-size:10px"><?= round($a['Risk_Score']) ?></div>
          </div>
        </td>
        <td><?= stBadge($a['Alert_Status']) ?></td>
        <td style="font-size:12px"><?= $a['Investigator'] ? htmlspecialchars($a['Investigator']) : '<span style="color:var(--text3)">Unassigned</span>' ?></td>
        <td>
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <button class="btn btn-ghost btn-xs" onclick='openUpdateModal(<?= json_encode($a) ?>)'>Update</button>
            <?php if(!$a['HasCase'] && $a['Alert_Status']!=='False Positive'): ?>
              <button class="btn btn-warning btn-xs" onclick='openCaseModal(<?= $a['Alert_ID'] ?>, "<?= addslashes($a['Alert_Type']) ?>")'>+ Case</button>
            <?php elseif($a['HasCase']): ?>
              <a href="cases.php?alert=<?= $a['Alert_ID'] ?>" class="btn btn-ghost btn-xs">Case →</a>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages > 1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php $qs=http_build_query(['sev'=>$severity,'status'=>$status]);
    for($i=1;$i<=$pages;$i++): ?>
      <a href="alerts.php?<?=$qs?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Update Status Modal -->
<div class="modal-overlay" id="updateModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <div class="modal-title">Update Alert #<span id="upd_id_lbl"></span></div>
      <button class="modal-close" onclick="closeModal('updateModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="updError" class="login-error" style="display:none"></div>
      <input type="hidden" id="upd_alert_id"/>
      <div class="form-grid">
        <div class="form-group">
          <label>New Status <span class="req">*</span></label>
          <select id="upd_status">
            <?php foreach(['Open','Under Review','Resolved','False Positive','Escalated'] as $s): ?>
              <option value="<?=$s?>"><?=$s?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Assign Investigator</label>
          <select id="upd_investigator">
            <option value="">— Keep Current —</option>
            <?php foreach($investigators as $inv): ?>
              <option value="<?=$inv['Investigator_ID']?>"><?= htmlspecialchars($inv['Full_Name']) ?> — <?= $inv['Designation'] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Resolution Note</label>
          <textarea id="upd_note" rows="3" placeholder="Optional note about this status update…"></textarea>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('updateModal')">Cancel</button>
      <button class="btn btn-primary" onclick="submitUpdate()">Save Update</button>
    </div>
  </div>
</div>

<!-- Create Case Modal -->
<div class="modal-overlay" id="caseModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <div class="modal-title">Open Investigation Case</div>
      <button class="modal-close" onclick="closeModal('caseModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="caseError" class="login-error" style="display:none"></div>
      <input type="hidden" id="case_alert_id"/>
      <div class="form-grid">
        <div class="form-group full">
          <label>Case Title <span class="req">*</span></label>
          <input type="text" id="case_title" maxlength="200"/>
        </div>
        <div class="form-group">
          <label>Assign Investigator <span class="req">*</span></label>
          <select id="case_investigator">
            <option value="">— Select —</option>
            <?php foreach($investigators as $inv): ?>
              <option value="<?=$inv['Investigator_ID']?>"><?= htmlspecialchars($inv['Full_Name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Priority</label>
          <select id="case_priority">
            <?php foreach(['Critical','High','Medium','Low'] as $p): ?>
              <option value="<?=$p?>" <?=$p==='High'?'selected':''?>><?=$p?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('caseModal')">Cancel</button>
      <button class="btn btn-warning" onclick="submitCase()">Open Case</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function openUpdateModal(a) {
  document.getElementById('upd_alert_id').value = a.Alert_ID;
  document.getElementById('upd_id_lbl').textContent = a.Alert_ID;
  document.getElementById('upd_status').value = a.Alert_Status;
  document.getElementById('upd_investigator').value = a.Assigned_To || '';
  document.getElementById('upd_note').value = a.Resolution_Note || '';
  document.getElementById('updError').style.display='none';
  openModal('updateModal');
}

function submitUpdate() {
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','update_status');
  fd.append('alert_id',        document.getElementById('upd_alert_id').value);
  fd.append('new_status',      document.getElementById('upd_status').value);
  fd.append('investigator_id', document.getElementById('upd_investigator').value);
  fd.append('note',            document.getElementById('upd_note').value);
  fetch('alerts.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { const e=document.getElementById('updError'); e.style.display='block'; e.textContent=d.msg; }
  });
}

function openCaseModal(alertId, alertType) {
  document.getElementById('case_alert_id').value = alertId;
  document.getElementById('case_title').value = 'Investigation: ' + alertType;
  document.getElementById('caseError').style.display='none';
  openModal('caseModal');
}

function submitCase() {
  const inv   = document.getElementById('case_investigator').value;
  const title = document.getElementById('case_title').value.trim();
  const err   = document.getElementById('caseError');
  if(!inv||!title) { err.style.display='block'; err.textContent='Title and investigator are required.'; return; }
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','create_case');
  fd.append('alert_id',       document.getElementById('case_alert_id').value);
  fd.append('investigator_id', inv);
  fd.append('case_title',      title);
  fd.append('priority',        document.getElementById('case_priority').value);
  fetch('alerts.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.href='cases.php';
    else { err.style.display='block'; err.textContent=d.msg; }
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
