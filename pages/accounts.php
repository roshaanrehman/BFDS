<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Accounts';
$db = getDB();

$search = trim($_GET['q']      ?? '');
$status = trim($_GET['status'] ?? '');
$cid    = cleanInt($_GET['cid'] ?? 0);
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where  = '1=1';
$params = [];
if ($search !== '') {
    $where  .= ' AND (c.Full_Name LIKE ? OR a.Account_No LIKE ? OR c.CNIC LIKE ?)';
    $s = "%$search%";
    $params = array_merge($params, [$s,$s,$s]);
}
if ($status !== '') { $where .= ' AND a.Status = ?'; $params[] = $status; }
if ($cid > 0)       { $where .= ' AND a.Customer_ID = ?'; $params[] = $cid; }

$totalStmt = $db->prepare("SELECT COUNT(*) FROM ACCOUNT a JOIN CUSTOMER c ON a.Customer_ID=c.Customer_ID WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT a.*, c.Full_Name, c.CNIC, b.Branch_Name, b.City,
           (SELECT COUNT(*) FROM TRANSACTION t WHERE t.Account_ID=a.Account_ID AND t.Status='Success') AS TxnCount
    FROM ACCOUNT a
    JOIN CUSTOMER c ON a.Customer_ID = c.Customer_ID
    JOIN BRANCH   b ON a.Branch_ID   = b.Branch_ID
    WHERE $where
    ORDER BY a.Account_ID DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$accounts = $stmt->fetchAll();

// Branches and customers for form
$branches  = $db->query("SELECT Branch_ID, Branch_Name, City FROM BRANCH ORDER BY Branch_Name")->fetchAll();
$customers = $db->query("SELECT Customer_ID, Full_Name, CNIC FROM CUSTOMER WHERE Is_Active=1 ORDER BY Full_Name")->fetchAll();

// ── POST handlers ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        requireAdmin();
        $custId  = cleanInt($_POST['customer_id']);
        $brId    = cleanInt($_POST['branch_id']);
        $type    = clean($_POST['account_type'] ?? '');
        $dOpened = $_POST['date_opened'] ?? '';

        $errors = [];
        if (!$custId) $errors[] = 'Customer is required.';
        if (!$brId)   $errors[] = 'Branch is required.';
        if (!in_array($type, ['Savings','Current','Fixed','Business'])) $errors[] = 'Invalid account type.';
        if (!$dOpened || !strtotime($dOpened)) $errors[] = 'Valid date opened required.';

        if ($errors) jsonResponse(['ok'=>false,'errors'=>$errors]);

        $ins = $db->prepare("INSERT INTO ACCOUNT (Customer_ID,Branch_ID,Account_Type,Balance,Status,Date_Opened) VALUES(?,?,?,0.00,'Active',?)");
        $ins->execute([$custId,$brId,$type,$dOpened]);
        $id = $db->lastInsertId();
        auditLog(currentUserId(),'CREATE','Account',(int)$id,"Account opened for customer $custId");
        jsonResponse(['ok'=>true,'msg'=>'Account opened successfully.']);
    }

    if ($action === 'status') {
        requireAdmin();
        $id     = cleanInt($_POST['account_id']);
        $newSt  = clean($_POST['new_status'] ?? '');
        if (!in_array($newSt, ['Active','Frozen','Suspended','Closed'])) {
            jsonResponse(['ok'=>false,'msg'=>'Invalid status.']);
        }
        $stmt = $db->prepare("SELECT Status FROM ACCOUNT WHERE Account_ID=?");
        $stmt->execute([$id]);
        $old = $stmt->fetchColumn();
        $upd = $db->prepare("UPDATE ACCOUNT SET Status=? WHERE Account_ID=?");
        $upd->execute([$newSt,$id]);
        if ($newSt === 'Closed') {
            $db->prepare("UPDATE ACCOUNT SET Date_Closed=CURDATE() WHERE Account_ID=?")->execute([$id]);
        }
        auditLog(currentUserId(),'UPDATE','Account',$id,"Status changed from $old to $newSt");
        jsonResponse(['ok'=>true,'msg'=>"Account status updated to $newSt."]);
    }
}

function accStatusBadge(string $s): string {
    $map=['Active'=>'active','Frozen'=>'frozen','Suspended'=>'suspended','Closed'=>'closed-acc'];
    return '<span class="badge badge-'.($map[$s]??'closed-acc').'">'.htmlspecialchars($s).'</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">
    Bank Accounts
    <?php if($cid): ?>
      <span style="color:var(--accent);font-size:11px;margin-left:8px">— Customer #<?=$cid?></span>
    <?php endif; ?>
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> total</span>
  </div>
  <?php if(isAdmin()): ?>
  <button class="btn btn-primary" onclick="openModal('addAccModal')">+ Open Account</button>
  <?php endif; ?>
</div>

<form method="GET" class="search-bar">
  <?php if($cid): ?><input type="hidden" name="cid" value="<?=$cid?>"/><?php endif; ?>
  <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search account no, customer name, CNIC…"/>
  <select name="status">
    <option value="">All Statuses</option>
    <?php foreach(['Active','Frozen','Suspended','Closed'] as $s): ?>
      <option value="<?=$s?>" <?= $status===$s?'selected':''?>><?=$s?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Search</button>
  <?php if($search||$status): ?><a href="accounts.php<?= $cid?"?cid=$cid":'' ?>" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>Account No</th><th>Customer</th><th>Type</th><th>Balance (PKR)</th><th>Branch</th><th>Status</th><th>Opened</th><th>Txns</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php if(empty($accounts)): ?>
      <tr><td colspan="9"><div class="empty-state"><div class="empty-icon">◪</div><p>No accounts found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($accounts as $a): ?>
      <tr>
        <td style="font-family:var(--mono);font-size:12px;color:var(--accent)"><?= htmlspecialchars($a['Account_No']) ?></td>
        <td>
          <div><?= htmlspecialchars($a['Full_Name']) ?></div>
          <div style="font-family:var(--mono);font-size:10px;color:var(--text3)"><?= htmlspecialchars($a['CNIC']) ?></div>
        </td>
        <td><span class="badge badge-medium"><?= $a['Account_Type'] ?></span></td>
        <td style="font-family:var(--mono);font-size:13px;font-weight:600;color:<?= $a['Balance']<10000?'var(--red)':'var(--green)' ?>">
          <?= number_format($a['Balance'],2) ?>
        </td>
        <td>
          <div style="font-size:12px"><?= htmlspecialchars($a['Branch_Name']) ?></div>
          <div style="font-size:10px;color:var(--text3)"><?= htmlspecialchars($a['City']) ?></div>
        </td>
        <td><?= accStatusBadge($a['Status']) ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($a['Date_Opened'])) ?></td>
        <td style="text-align:center;font-family:var(--mono);font-size:12px"><?= $a['TxnCount'] ?></td>
        <td>
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <a href="transactions.php?aid=<?= $a['Account_ID'] ?>" class="btn btn-ghost btn-xs">Txns</a>
            <?php if(isAdmin() && $a['Status'] !== 'Closed'): ?>
            <button class="btn btn-xs <?= $a['Status']==='Active'?'btn-warning':'btn-success' ?>"
              onclick="changeStatus(<?= $a['Account_ID'] ?>, '<?= $a['Status']==='Active'?'Frozen':'Active' ?>')">
              <?= $a['Status']==='Active'?'Freeze':'Activate' ?>
            </button>
            <button class="btn btn-danger btn-xs" onclick="changeStatus(<?= $a['Account_ID'] ?>,'Closed')">Close</button>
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
    <?php $qs = http_build_query(['q'=>$search,'status'=>$status,'cid'=>$cid]);
    for($i=1;$i<=$pages;$i++): ?>
      <a href="accounts.php?<?=$qs?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Open Account Modal -->
<div class="modal-overlay" id="addAccModal">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Open New Account</div>
      <button class="modal-close" onclick="closeModal('addAccModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="accError" class="login-error" style="display:none"></div>
      <div class="form-grid">
        <div class="form-group full">
          <label>Customer <span class="req">*</span></label>
          <select id="a_customer">
            <option value="">— Select Customer —</option>
            <?php foreach($customers as $c): ?>
              <option value="<?=$c['Customer_ID']?>" <?= $cid==$c['Customer_ID']?'selected':'' ?>>
                <?= htmlspecialchars($c['Full_Name']) ?> (<?= $c['CNIC'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Branch <span class="req">*</span></label>
          <select id="a_branch">
            <option value="">— Select Branch —</option>
            <?php foreach($branches as $b): ?>
              <option value="<?=$b['Branch_ID']?>"><?= htmlspecialchars($b['Branch_Name']) ?> — <?= $b['City'] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Account Type <span class="req">*</span></label>
          <select id="a_type">
            <?php foreach(['Savings','Current','Fixed','Business'] as $t): ?>
              <option value="<?=$t?>"><?=$t?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Date Opened <span class="req">*</span></label>
          <input type="date" id="a_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"/>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addAccModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveAccount()">Open Account</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function changeStatus(id, newSt) {
  const msgs = { Frozen: 'Freeze', Closed: 'permanently close', Active: 'reactivate', Suspended: 'suspend' };
  if(!confirm('Are you sure you want to ' + (msgs[newSt]||newSt) + ' this account?')) return;
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','status');
  fd.append('account_id', id); fd.append('new_status', newSt);
  fetch('accounts.php', {method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload(); else alert(d.msg||'Error');
  });
}

function saveAccount() {
  const cust = document.getElementById('a_customer').value;
  const br   = document.getElementById('a_branch').value;
  const type = document.getElementById('a_type').value;
  const dt   = document.getElementById('a_date').value;
  const err  = document.getElementById('accError');

  if(!cust||!br||!type||!dt) {
    err.style.display='block'; err.textContent='All fields are required.'; return;
  }
  err.style.display = 'none';

  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','add');
  fd.append('customer_id', cust); fd.append('branch_id', br);
  fd.append('account_type', type); fd.append('date_opened', dt);
  fetch('accounts.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { err.style.display='block'; err.textContent=(d.errors||[d.msg||'Error']).join(' '); }
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
