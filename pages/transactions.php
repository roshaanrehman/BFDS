<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Transactions';
$db = getDB();

$search  = trim($_GET['q']    ?? '');
$type    = trim($_GET['type'] ?? '');
$channel = trim($_GET['ch']   ?? '');
$aid     = cleanInt($_GET['aid'] ?? 0);
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

$where  = '1=1';
$params = [];
if ($search !== '') {
    $where  .= ' AND (c.Full_Name LIKE ? OR t.Reference_No LIKE ? OR a.Account_No LIKE ?)';
    $s = "%$search%";
    $params = array_merge($params, [$s,$s,$s]);
}
if ($type !== '')    { $where .= ' AND t.Trans_Type = ?';  $params[] = $type; }
if ($channel !== '') { $where .= ' AND t.Channel = ?';     $params[] = $channel; }
if ($aid > 0)        { $where .= ' AND t.Account_ID = ?';  $params[] = $aid; }

$totalStmt = $db->prepare("SELECT COUNT(*) FROM TRANSACTION t
  JOIN ACCOUNT a ON t.Account_ID=a.Account_ID
  JOIN CUSTOMER c ON a.Customer_ID=c.Customer_ID
  WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT t.*, a.Account_No, c.Full_Name AS Customer, c.CNIC,
           b.Branch_Name,
           (SELECT COUNT(*) FROM FRAUD_ALERT fa WHERE fa.Transaction_ID=t.Transaction_ID) AS AlertCount
    FROM TRANSACTION t
    JOIN ACCOUNT  a ON t.Account_ID   = a.Account_ID
    JOIN CUSTOMER c ON a.Customer_ID  = c.Customer_ID
    JOIN BRANCH   b ON a.Branch_ID    = b.Branch_ID
    WHERE $where
    ORDER BY t.Trans_DateTime DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Active accounts for the "New Transaction" form
$activeAccounts = $db->query("
    SELECT a.Account_ID, a.Account_No, a.Account_Type, a.Balance,
           c.Full_Name, c.Customer_ID
    FROM ACCOUNT a JOIN CUSTOMER c ON a.Customer_ID=c.Customer_ID
    WHERE a.Status='Active'
    ORDER BY c.Full_Name
")->fetchAll();

// ── POST handler ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'transact') {
        $accId    = cleanInt($_POST['account_id']);
        $toAccId  = cleanInt($_POST['to_account_id'] ?? 0) ?: null;
        $amount   = cleanDecimal($_POST['amount']);
        $txnType  = clean($_POST['trans_type'] ?? '');
        $txnCh    = clean($_POST['channel'] ?? '');
        $location = clean($_POST['location'] ?? '');
        $remarks  = clean($_POST['remarks'] ?? '');

        $errors = [];
        if (!$accId) $errors[] = 'Account is required.';
        if ($amount <= 0) $errors[] = 'Amount must be greater than 0.';
        if ($amount > 9999999.99) $errors[] = 'Amount exceeds maximum allowed limit.';
        if (!in_array($txnType, ['Deposit','Withdrawal','Transfer'])) $errors[] = 'Invalid transaction type.';
        if (!in_array($txnCh, ['ATM','Online','Branch','Mobile'])) $errors[] = 'Invalid channel.';
        if ($txnType === 'Transfer' && !$toAccId) $errors[] = 'Destination account required for transfers.';
        if ($txnType === 'Transfer' && $toAccId === $accId) $errors[] = 'Cannot transfer to the same account.';

        if ($errors) jsonResponse(['ok'=>false,'errors'=>$errors]);

        // Check balance for withdrawals/transfers
        $balStmt = $db->prepare("SELECT Balance, Status FROM ACCOUNT WHERE Account_ID=?");
        $balStmt->execute([$accId]);
        $accRow = $balStmt->fetch();

        if (!$accRow) jsonResponse(['ok'=>false,'msg'=>'Account not found.']);
        if ($accRow['Status'] !== 'Active') jsonResponse(['ok'=>false,'msg'=>'Account is '.$accRow['Status'].'. Transactions not allowed.']);
        if (in_array($txnType,['Withdrawal','Transfer']) && $accRow['Balance'] < $amount) {
            jsonResponse(['ok'=>false,'msg'=>'Insufficient balance. Available: PKR '.number_format($accRow['Balance'],2)]);
        }

        $balBefore = $accRow['Balance'];
        $balAfter  = $txnType === 'Deposit' ? $balBefore + $amount : $balBefore - $amount;

        // Generate reference_no manually (trigger also does this but let's be safe)
        $seq   = $db->query("SELECT COUNT(*)+1 FROM TRANSACTION")->fetchColumn();
        $refNo = 'TXN'.date('Ymd').str_pad($seq, 6, '0', STR_PAD_LEFT);

        try {
            $db->beginTransaction();
            $ins = $db->prepare("
                INSERT INTO TRANSACTION
                  (Account_ID,To_Account_ID,Amount,Balance_Before,Balance_After,
                   Trans_Type,Channel,Location,Trans_DateTime,Status,Reference_No,Remarks)
                VALUES (?,?,?,?,?, ?,?,?,NOW(),'Success',?,?)
            ");
            $ins->execute([$accId,$toAccId,$amount,$balBefore,$balAfter,$txnType,$txnCh,$location,$refNo,$remarks]);
            $txnId = (int)$db->lastInsertId();

            // Update balance (trigger covers this but double-ensure)
            $db->prepare("UPDATE ACCOUNT SET Balance=? WHERE Account_ID=?")->execute([$balAfter,$accId]);
            if ($txnType==='Transfer' && $toAccId) {
                $db->prepare("UPDATE ACCOUNT SET Balance=Balance+? WHERE Account_ID=?")->execute([$amount,$toAccId]);
            }
            $db->commit();

            // Run fraud detection
            $alertsFired = 0;
            try {
                $spStmt = $db->prepare("CALL sp_run_fraud_detection(?, @fired)");
                $spStmt->execute([$txnId]);
                $alertsFired = (int)$db->query("SELECT @fired")->fetchColumn();
            } catch(Exception $e) { /* fraud detection failure should not block transaction */ }

            auditLog(currentUserId(),'CREATE','Transaction',$txnId,"Transaction $refNo — $txnType PKR $amount");
            jsonResponse(['ok'=>true,'msg'=>"Transaction successful. Ref: $refNo",'ref'=>$refNo,'alerts'=>$alertsFired]);

        } catch(Exception $e) {
            $db->rollBack();
            jsonResponse(['ok'=>false,'msg'=>'Transaction failed: '.$e->getMessage()]);
        }
    }
}

function txnBadge(string $t): string {
    $map=['Deposit'=>'resolved','Withdrawal'=>'high','Transfer'=>'review'];
    return '<span class="badge badge-'.($map[$t]??'medium').'">'.$t.'</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">
    Transaction History
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> records</span>
  </div>
  <button class="btn btn-primary" onclick="openModal('txnModal')">+ New Transaction</button>
</div>

<form method="GET" class="search-bar">
  <?php if($aid): ?><input type="hidden" name="aid" value="<?=$aid?>"/><?php endif; ?>
  <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Ref no, customer name, account no…"/>
  <select name="type">
    <option value="">All Types</option>
    <?php foreach(['Deposit','Withdrawal','Transfer'] as $t): ?>
      <option value="<?=$t?>" <?= $type===$t?'selected':''?>><?=$t?></option>
    <?php endforeach; ?>
  </select>
  <select name="ch">
    <option value="">All Channels</option>
    <?php foreach(['ATM','Online','Branch','Mobile'] as $ch): ?>
      <option value="<?=$ch?>" <?= $channel===$ch?'selected':''?>><?=$ch?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Search</button>
  <?php if($search||$type||$channel): ?><a href="transactions.php<?=$aid?"?aid=$aid":''?>" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>Ref No</th><th>Customer</th><th>Account</th><th>Amount</th><th>Type</th><th>Channel</th><th>Location</th><th>Date/Time</th><th>Balance After</th><th>Status</th><th>Alerts</th></tr>
    </thead>
    <tbody>
    <?php if(empty($transactions)): ?>
      <tr><td colspan="11"><div class="empty-state"><div class="empty-icon">⬡</div><p>No transactions found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($transactions as $t): ?>
      <tr <?= $t['AlertCount']>0?'class="row-high"':'' ?>>
        <td style="font-family:var(--mono);font-size:11px;color:var(--accent)"><?= htmlspecialchars($t['Reference_No']) ?></td>
        <td>
          <div><?= htmlspecialchars($t['Customer']) ?></div>
          <div style="font-family:var(--mono);font-size:10px;color:var(--text3)"><?= htmlspecialchars($t['CNIC']) ?></div>
        </td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($t['Account_No']) ?></td>
        <td style="font-family:var(--mono);font-size:13px;font-weight:600;color:<?= $t['Trans_Type']==='Deposit'?'var(--green)':'var(--red)' ?>">
          <?= $t['Trans_Type']==='Deposit'?'+':'-' ?> <?= number_format($t['Amount'],2) ?>
        </td>
        <td><?= txnBadge($t['Trans_Type']) ?></td>
        <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($t['Channel']) ?></td>
        <td style="font-size:11px;color:var(--text2);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($t['Location']) ?>"><?= htmlspecialchars($t['Location']??'—') ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M y H:i', strtotime($t['Trans_DateTime'])) ?></td>
        <td style="font-family:var(--mono);font-size:12px"><?= number_format($t['Balance_After'],2) ?></td>
        <td><span class="badge badge-<?= $t['Status']==='Success'?'resolved':($t['Status']==='Failed'?'open':'closed') ?>"><?= $t['Status'] ?></span></td>
        <td style="text-align:center">
          <?php if($t['AlertCount']>0): ?>
            <span class="badge badge-open"><?= $t['AlertCount'] ?> ⚑</span>
          <?php else: ?><span style="color:var(--text3)">—</span><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages > 1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php $qs=http_build_query(['q'=>$search,'type'=>$type,'ch'=>$channel,'aid'=>$aid]);
    for($i=1;$i<=$pages;$i++): ?>
      <a href="transactions.php?<?=$qs?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ── New Transaction Modal ────────────────────────────── -->
<div class="modal-overlay" id="txnModal">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <div class="modal-title">Process New Transaction</div>
      <button class="modal-close" onclick="closeModal('txnModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="txnError"   class="login-error" style="display:none"></div>
      <div id="txnSuccess" class="flash flash-success" style="display:none"></div>
          <div class="form-grid">
        <div class="form-group full">
          <label>From Account <span class="req">*</span></label>
          <select id="t_account" onchange="updateBalance()">
            <option value="">— Select Account —</option>
            <?php foreach($activeAccounts as $a): ?>
              <option value="<?=$a['Account_ID']?>" data-bal="<?=$a['Balance']?>"
                <?= $aid==$a['Account_ID']?'selected':'' ?>>
                <?= htmlspecialchars($a['Account_No']) ?> — <?= htmlspecialchars($a['Full_Name']) ?>
                (PKR <?= number_format($a['Balance'],2) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="grid-column:span 1">
          <label>Available Balance</label>
          <input type="text" id="t_balance_display" readonly value="—" style="color:var(--green);font-family:var(--mono)"/>
        </div>
        <div class="form-group">
          <label>Transaction Type <span class="req">*</span></label>
          <select id="t_type" onchange="toggleTransfer()">
            <option value="Deposit">Deposit</option>
            <option value="Withdrawal">Withdrawal</option>
            <option value="Transfer">Transfer</option>
          </select>
        </div>
        <div class="form-group" id="t_to_group" style="display:none;grid-column:1/-1">
          <label>To Account (Transfer) <span class="req">*</span></label>
          <select id="t_to_account">
            <option value="">— Select Destination Account —</option>
            <?php foreach($activeAccounts as $a): ?>
              <option value="<?=$a['Account_ID']?>"><?= htmlspecialchars($a['Account_No']) ?> — <?= htmlspecialchars($a['Full_Name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Amount (PKR) <span class="req">*</span></label>
          <input type="number" id="t_amount" placeholder="0.00" min="1" max="9999999" step="0.01"/>
          <div class="field-error" id="e_amount">Valid positive amount required.</div>
        </div>
        <div class="form-group">
          <label>Channel <span class="req">*</span></label>
          <select id="t_channel">
            <?php foreach(['Branch','ATM','Online','Mobile'] as $ch): ?>
              <option value="<?=$ch?>"><?=$ch?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Location</label>
          <input type="text" id="t_location" placeholder="e.g. HBL Gulberg Branch, Lahore" maxlength="200"/>
        </div>
        <div class="form-group full">
          <label>Remarks</label>
          <input type="text" id="t_remarks" placeholder="Optional description" maxlength="300"/>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('txnModal')">Cancel</button>
      <button class="btn btn-primary" id="txnBtn" onclick="processTransaction()">⬡ Process Transaction</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function updateBalance() {
  const sel = document.getElementById('t_account');
  const opt = sel.options[sel.selectedIndex];
  const bal = opt.dataset.bal;
  document.getElementById('t_balance_display').value = bal ? 'PKR ' + parseFloat(bal).toLocaleString('en-PK', {minimumFractionDigits:2}) : '—';
}

function toggleTransfer() {
  const isTransfer = document.getElementById('t_type').value === 'Transfer';
  document.getElementById('t_to_group').style.display = isTransfer ? 'flex' : 'none';
}

function processTransaction() {
  const accId  = document.getElementById('t_account').value;
  const amount = parseFloat(document.getElementById('t_amount').value);
  const type   = document.getElementById('t_type').value;
  const toAcc  = document.getElementById('t_to_account').value;
const err = document.getElementById('txnError');
const suc = document.getElementById('txnSuccess');
console.log('err=', err);
console.log('suc=', suc);

if(err) err.style.display = 'none';
if(suc) suc.style.display = 'none';

  if(!accId)               { err.style.display='block'; err.textContent='Please select an account.'; return; }
  if(!amount || amount<=0) { err.style.display='block'; err.textContent='Enter a valid positive amount.'; return; }
  if(type==='Transfer' && !toAcc) { err.style.display='block'; err.textContent='Destination account is required for transfers.'; return; }
  if(type==='Transfer' && toAcc==accId) { err.style.display='block'; err.textContent='Cannot transfer to the same account.'; return; }

  const btn = document.getElementById('txnBtn');
  btn.disabled=true; btn.textContent='Processing…';

  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('action',       'transact');
  fd.append('account_id',   accId);
  fd.append('to_account_id', toAcc||'');
  fd.append('amount',       amount.toFixed(2));
  fd.append('trans_type',   type);
  fd.append('channel',      document.getElementById('t_channel').value);
  fd.append('location',     document.getElementById('t_location').value);
  fd.append('remarks',      document.getElementById('t_remarks').value);

  fetch('transactions.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    btn.disabled=false; btn.textContent='⬡ Process Transaction';
    if(d.ok) {
    let msg = d.msg;
    if(d.alerts > 0) msg += ` ${d.alerts} fraud alert(s) generated!`;

    alert(msg);
    location.reload();
} else {
      err.style.display='block';
      err.textContent = d.errors ? d.errors.join(' ') : (d.msg||'Transaction failed.');
    }
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
