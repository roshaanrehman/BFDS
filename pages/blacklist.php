<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Blacklist';
$db = getDB();

$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15; $offset = ($page-1)*$perPage;

$where = '1=1'; $params = [];
if ($search !== '') {
    $where .= ' AND (c.Full_Name LIKE ? OR c.CNIC LIKE ? OR c.Phone LIKE ?)';
    $s = "%$search%"; $params = [$s,$s,$s];
}

$totalStmt = $db->prepare("SELECT COUNT(*) FROM BLACKLIST bl JOIN CUSTOMER c ON bl.Customer_ID=c.Customer_ID WHERE $where AND bl.Is_Active=1");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total/$perPage);

$stmt = $db->prepare("
    SELECT bl.*, c.Full_Name, c.CNIC, c.Phone, c.Email, c.Risk_Level,
           u.Full_Name AS AddedByName,
           ic.Case_Title
    FROM BLACKLIST bl
    JOIN CUSTOMER c ON bl.Customer_ID=c.Customer_ID
    JOIN USERS    u ON bl.Added_By   =u.User_ID
    LEFT JOIN INVESTIGATION_CASE ic ON bl.Case_ID=ic.Case_ID
    WHERE $where AND bl.Is_Active=1
    ORDER BY bl.Date_Added DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params); $blacklist = $stmt->fetchAll();

// Active customers not already blacklisted (for add form)
$eligible = $db->query("
    SELECT c.Customer_ID, c.Full_Name, c.CNIC
    FROM CUSTOMER c
    WHERE c.Is_Active=1
      AND NOT EXISTS (SELECT 1 FROM BLACKLIST bl WHERE bl.Customer_ID=c.Customer_ID AND bl.Is_Active=1)
    ORDER BY c.Full_Name
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf(); requireAdmin();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $custId = cleanInt($_POST['customer_id']);
        $reason = clean($_POST['reason'] ?? '');
        if (!$custId || strlen($reason) < 10) jsonResponse(['ok'=>false,'msg'=>'Customer and reason (min 10 chars) are required.']);

        // Duplicate check
        $chk = $db->prepare("SELECT COUNT(*) FROM BLACKLIST WHERE Customer_ID=? AND Is_Active=1");
        $chk->execute([$custId]);
        if ($chk->fetchColumn()) jsonResponse(['ok'=>false,'msg'=>'Customer is already blacklisted.']);

        $ins = $db->prepare("INSERT INTO BLACKLIST (Customer_ID, Reason, Date_Added, Added_By) VALUES(?,?,CURDATE(),?)");
        $ins->execute([$custId, $reason, currentUserId()]);
        // Escalate risk
        $db->prepare("UPDATE CUSTOMER SET Risk_Level='Critical' WHERE Customer_ID=?")->execute([$custId]);
        auditLog(currentUserId(),'CREATE','Blacklist',(int)$db->lastInsertId(),"Customer $custId blacklisted");
        jsonResponse(['ok'=>true,'msg'=>'Customer added to blacklist and risk level set to Critical.']);
    }

    if ($action === 'remove') {
        $id     = cleanInt($_POST['blacklist_id']);
        $reason = clean($_POST['removal_reason'] ?? '');
        if (strlen($reason) < 5) jsonResponse(['ok'=>false,'msg'=>'Removal reason required (min 5 chars).']);
        $upd = $db->prepare("UPDATE BLACKLIST SET Is_Active=0, Date_Removed=CURDATE(), Removed_By=?, Removal_Reason=? WHERE Blacklist_ID=?");
        $upd->execute([currentUserId(), $reason, $id]);
        // Get customer id to reset risk
        $cid = $db->prepare("SELECT Customer_ID FROM BLACKLIST WHERE Blacklist_ID=?");
        $cid->execute([$id]);
        $cRow = $cid->fetchColumn();
        if ($cRow) $db->prepare("UPDATE CUSTOMER SET Risk_Level='Low' WHERE Customer_ID=?")->execute([$cRow]);
        auditLog(currentUserId(),'UPDATE','Blacklist',$id,"Removed from blacklist: $reason");
        jsonResponse(['ok'=>true,'msg'=>'Customer removed from blacklist.']);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Blacklisted Customers
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> active</span>
  </div>
  <?php if(isAdmin()): ?>
  <button class="btn btn-danger" onclick="openModal('addBlModal')">+ Add to Blacklist</button>
  <?php endif; ?>
</div>

<form method="GET" class="search-bar">
  <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search name, CNIC, phone…"/>
  <button type="submit" class="btn btn-primary">Search</button>
  <?php if($search): ?><a href="blacklist.php" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Customer</th><th>CNIC</th><th>Phone</th><th>Reason</th><th>Date Added</th><th>Added By</th><th>Related Case</th><?php if(isAdmin()): ?><th>Actions</th><?php endif; ?></tr>
    </thead>
    <tbody>
    <?php if(empty($blacklist)): ?>
      <tr><td colspan="9"><div class="empty-state"><div class="empty-icon">✕</div><p>No blacklisted customers.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($blacklist as $bl): ?>
      <tr class="row-critical">
        <td style="font-family:var(--mono);font-size:11px;color:var(--red)">#<?= $bl['Blacklist_ID'] ?></td>
        <td>
          <div style="font-weight:600"><?= htmlspecialchars($bl['Full_Name']) ?></div>
          <span class="badge badge-critical" style="font-size:9px">BLACKLISTED</span>
        </td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($bl['CNIC']) ?></td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($bl['Phone']) ?></td>
        <td style="font-size:12px;max-width:220px;word-break:break-word"><?= htmlspecialchars($bl['Reason']) ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($bl['Date_Added'])) ?></td>
        <td style="font-size:12px"><?= htmlspecialchars($bl['AddedByName']) ?></td>
        <td style="font-size:12px">
          <?= $bl['Case_Title'] ? '<span style="color:var(--accent)">'.htmlspecialchars($bl['Case_Title']).'</span>' : '<span style="color:var(--text3)">—</span>' ?>
        </td>
        <?php if(isAdmin()): ?>
        <td>
          <button class="btn btn-success btn-xs" onclick="openRemoveModal(<?= $bl['Blacklist_ID'] ?>, '<?= addslashes($bl['Full_Name']) ?>')">Remove</button>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages>1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php for($i=1;$i<=$pages;$i++): ?>
      <a href="blacklist.php?q=<?=urlencode($search)?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Add Blacklist Modal -->
<div class="modal-overlay" id="addBlModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-header">
      <div class="modal-title">Add Customer to Blacklist</div>
      <button class="modal-close" onclick="closeModal('addBlModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="blError" class="login-error" style="display:none"></div>
      <div class="form-grid">
        <div class="form-group full">
          <label>Customer <span class="req">*</span></label>
          <select id="bl_customer">
            <option value="">— Select Customer —</option>
            <?php foreach($eligible as $c): ?>
              <option value="<?=$c['Customer_ID']?>"><?= htmlspecialchars($c['Full_Name']) ?> (<?= $c['CNIC'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Reason <span class="req">*</span></label>
          <textarea id="bl_reason" rows="4" placeholder="Detailed reason for blacklisting (min 10 characters)…"></textarea>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addBlModal')">Cancel</button>
      <button class="btn btn-danger" onclick="submitBlacklist()">Add to Blacklist</button>
    </div>
  </div>
</div>

<!-- Remove Modal -->
<div class="modal-overlay" id="removeBlModal">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <div class="modal-title">Remove from Blacklist</div>
      <button class="modal-close" onclick="closeModal('removeBlModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="remError" class="login-error" style="display:none"></div>
      <p style="color:var(--text2);font-size:13px;margin-bottom:14px">Remove <strong id="rem_name" style="color:var(--text)"></strong> from the blacklist?</p>
      <input type="hidden" id="rem_id"/>
      <div class="form-group">
        <label>Removal Reason <span class="req">*</span></label>
        <textarea id="rem_reason" rows="3" placeholder="Why is this customer being removed?"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('removeBlModal')">Cancel</button>
      <button class="btn btn-success" onclick="submitRemove()">Confirm Remove</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function submitBlacklist() {
  const cust   = document.getElementById('bl_customer').value;
  const reason = document.getElementById('bl_reason').value.trim();
  const err    = document.getElementById('blError');
  if(!cust || reason.length < 10) { err.style.display='block'; err.textContent='Customer and reason (min 10 chars) required.'; return; }
  err.style.display = 'none';
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','add');
  fd.append('customer_id', cust); fd.append('reason', reason);
  fetch('blacklist.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { err.style.display='block'; err.textContent=d.msg; }
  });
}

function openRemoveModal(id, name) {
  document.getElementById('rem_id').value = id;
  document.getElementById('rem_name').textContent = name;
  document.getElementById('rem_reason').value = '';
  document.getElementById('remError').style.display='none';
  openModal('removeBlModal');
}

function submitRemove() {
  const reason = document.getElementById('rem_reason').value.trim();
  const err    = document.getElementById('remError');
  if(reason.length < 5) { err.style.display='block'; err.textContent='Removal reason required.'; return; }
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','remove');
  fd.append('blacklist_id', document.getElementById('rem_id').value);
  fd.append('removal_reason', reason);
  fetch('blacklist.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { err.style.display='block'; err.textContent=d.msg; }
  });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
