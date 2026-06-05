<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Customers';
$db = getDB();

// ── Pagination & search ───────────────────────────────────
$search  = trim($_GET['q']   ?? '');
$risk    = trim($_GET['risk'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where  = '1=1';
$params = [];
if ($search !== '') {
    $where  .= ' AND (Full_Name LIKE ? OR CNIC LIKE ? OR Email LIKE ? OR Phone LIKE ?)';
    $s       = "%$search%";
    $params  = array_merge($params, [$s,$s,$s,$s]);
}
if ($risk !== '') {
    $where  .= ' AND Risk_Level = ?';
    $params[] = $risk;
}

$totalStmt = $db->prepare("SELECT COUNT(*) FROM CUSTOMER WHERE $where AND Is_Active=1");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT c.*, 
           (SELECT COUNT(*) FROM ACCOUNT a WHERE a.Customer_ID=c.Customer_ID) AS Accounts,
           (SELECT COUNT(*) FROM FRAUD_ALERT fa WHERE fa.Customer_ID=c.Customer_ID AND fa.Alert_Status NOT IN ('Resolved','False Positive')) AS OpenAlerts,
           (SELECT 1 FROM BLACKLIST bl WHERE bl.Customer_ID=c.Customer_ID AND bl.Is_Active=1) AS IsBlacklisted
    FROM CUSTOMER c
    WHERE $where AND c.Is_Active=1
    ORDER BY c.Customer_ID DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$customers = $stmt->fetchAll();

// ── Handle POST actions (AJAX) ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        // Validate
        $name    = clean($_POST['full_name']   ?? '');
        $cnic    = preg_replace('/\D/','',$_POST['cnic'] ?? '');
        $phone   = preg_replace('/\D/','',$_POST['phone'] ?? '');
        $email   = strtolower(trim($_POST['email']   ?? ''));
        $address = clean($_POST['address']   ?? '');
        $dj      = $_POST['date_joined'] ?? '';
        $risk    = $_POST['risk_level']  ?? 'Low';

        $errors = [];
        if (!$name || strlen($name) < 3) $errors[] = 'Full name is required (min 3 chars).';
        if (!preg_match('/^\d{13}$/', $cnic)) $errors[] = 'CNIC must be exactly 13 digits.';
        if (!preg_match('/^\d{10,13}$/', $phone)) $errors[] = 'Phone must be 10–13 digits.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
        if (!$address) $errors[] = 'Address is required.';
        if (!$dj || !strtotime($dj)) $errors[] = 'Valid date joined is required.';
        if (!in_array($risk, ['Low','Medium','High','Critical'])) $errors[] = 'Invalid risk level.';

        if ($errors) {
            jsonResponse(['ok'=>false,'errors'=>$errors]);
        }

        if ($action === 'add') {
            // Check duplicates
            $dup = $db->prepare("SELECT COUNT(*) FROM CUSTOMER WHERE CNIC=? OR Email=?");
            $dup->execute([$cnic, $email]);
            if ($dup->fetchColumn() > 0) {
                jsonResponse(['ok'=>false,'errors'=>['CNIC or Email already exists.']]);
            }
            $ins = $db->prepare("INSERT INTO CUSTOMER (Full_Name,CNIC,Phone,Email,Address,Date_Joined,Risk_Level) VALUES(?,?,?,?,?,?,?)");
            $ins->execute([$name,$cnic,$phone,$email,$address,$dj,$risk]);
            $id = $db->lastInsertId();
            auditLog(currentUserId(),'CREATE','Customer',(int)$id,"Customer $name created");
            jsonResponse(['ok'=>true,'msg'=>'Customer registered successfully.','id'=>$id]);
        } else {
            $id = cleanInt($_POST['customer_id']);
            // Check duplicates excluding self
            $dup = $db->prepare("SELECT COUNT(*) FROM CUSTOMER WHERE (CNIC=? OR Email=?) AND Customer_ID != ?");
            $dup->execute([$cnic,$email,$id]);
            if ($dup->fetchColumn() > 0) {
                jsonResponse(['ok'=>false,'errors'=>['CNIC or Email already exists.']]);
            }
            $upd = $db->prepare("UPDATE CUSTOMER SET Full_Name=?,CNIC=?,Phone=?,Email=?,Address=?,Date_Joined=?,Risk_Level=? WHERE Customer_ID=?");
            $upd->execute([$name,$cnic,$phone,$email,$address,$dj,$risk,$id]);
            auditLog(currentUserId(),'UPDATE','Customer',$id,"Customer updated");
            jsonResponse(['ok'=>true,'msg'=>'Customer updated successfully.']);
        }
    }

    if ($action === 'delete') {
        requireAdmin();
        $id = cleanInt($_POST['customer_id']);
        $upd = $db->prepare("UPDATE CUSTOMER SET Is_Active=0 WHERE Customer_ID=?");
        $upd->execute([$id]);
        auditLog(currentUserId(),'DELETE','Customer',$id,"Customer soft-deleted");
        jsonResponse(['ok'=>true,'msg'=>'Customer removed.']);
    }

    if ($action === 'get') {
        $id   = cleanInt($_POST['customer_id']);
        $stmt = $db->prepare("SELECT * FROM CUSTOMER WHERE Customer_ID=?");
        $stmt->execute([$id]);
        $c = $stmt->fetch();
        jsonResponse($c ?: ['error'=>'Not found']);
    }
}

// ── Badge helpers ─────────────────────────────────────────
function riskBadge(string $r): string {
    $map=['Critical'=>'critical','High'=>'high','Medium'=>'medium','Low'=>'low'];
    return '<span class="badge badge-'.($map[$r]??'low').'">'.$r.'</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Registered Customers
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> total</span>
  </div>
  <?php if(isAdmin()): ?>
  <button class="btn btn-primary" onclick="openAddModal()">+ Add Customer</button>
  <?php endif; ?>
</div>

<!-- Search bar -->
<form method="GET" class="search-bar">
  <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search by name, CNIC, email, phone…"/>
  <select name="risk">
    <option value="">All Risk Levels</option>
    <?php foreach(['Low','Medium','High','Critical'] as $r): ?>
      <option value="<?=$r?>" <?= $risk===$r?'selected':''?>><?=$r?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Search</button>
  <?php if($search||$risk): ?><a href="customers.php" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Full Name</th>
        <th>CNIC</th>
        <th>Phone</th>
        <th>Email</th>
        <th>Risk</th>
        <th>Accounts</th>
        <th>Open Alerts</th>
        <th>Joined</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if(empty($customers)): ?>
      <tr><td colspan="10"><div class="empty-state"><div class="empty-icon">◫</div><p>No customers found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($customers as $c): ?>
      <tr class="<?= $c['IsBlacklisted']?'row-critical':($c['Risk_Level']==='High'?'row-high':'') ?>">
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= $c['Customer_ID'] ?></td>
        <td>
          <div style="font-weight:500"><?= htmlspecialchars($c['Full_Name']) ?></div>
          <?php if($c['IsBlacklisted']): ?><span class="badge badge-critical" style="font-size:9px">BLACKLISTED</span><?php endif; ?>
        </td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($c['CNIC']) ?></td>
        <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($c['Phone']) ?></td>
        <td style="font-size:12px"><?= htmlspecialchars($c['Email']) ?></td>
        <td><?= riskBadge($c['Risk_Level']) ?></td>
        <td style="text-align:center;font-family:var(--mono)"><?= $c['Accounts'] ?></td>
        <td style="text-align:center">
          <?php if($c['OpenAlerts'] > 0): ?>
            <span class="badge badge-open"><?= $c['OpenAlerts'] ?> open</span>
          <?php else: ?>
            <span style="color:var(--text3);font-size:11px">none</span>
          <?php endif; ?>
        </td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($c['Date_Joined'])) ?></td>
        <td>
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <a href="accounts.php?cid=<?= $c['Customer_ID'] ?>" class="btn btn-ghost btn-xs">Accounts</a>
            <?php if(isAdmin()): ?>
            <button class="btn btn-ghost btn-xs" onclick='editCustomer(<?= json_encode($c) ?>)'>Edit</button>
            <button class="btn btn-danger btn-xs" onclick="deleteCustomer(<?= $c['Customer_ID'] ?>, '<?= addslashes($c['Full_Name']) ?>')">Del</button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>

  <!-- Pagination -->
  <?php if($pages > 1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php
    $qs = http_build_query(['q'=>$search,'risk'=>$risk]);
    for($i=1;$i<=$pages;$i++):
    ?>
      <a href="customers.php?<?=$qs?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ── Add/Edit Modal ─────────────────────────────────── -->
<div class="modal-overlay" id="customerModal">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title" id="modalTitle">Add New Customer</div>
      <button class="modal-close" onclick="closeModal('customerModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="modalError" class="login-error" style="display:none"></div>
      <input type="hidden" id="f_id"/>
      <input type="hidden" id="f_action" value="add"/>
      <div class="form-grid">
        <div class="form-group">
          <label>Full Name <span class="req">*</span></label>
          <input type="text" id="f_name" placeholder="Muhammad Ali Khan" maxlength="100"/>
          <div class="field-error" id="e_name"></div>
        </div>
        <div class="form-group">
          <label>CNIC <span class="req">*</span></label>
          <input type="text" id="f_cnic" placeholder="4210112345671" maxlength="13"/>
          <div class="field-error" id="e_cnic">Exactly 13 digits, no dashes.</div>
        </div>
        <div class="form-group">
          <label>Phone <span class="req">*</span></label>
          <input type="text" id="f_phone" placeholder="03001234567" maxlength="13"/>
          <div class="field-error" id="e_phone">10–13 digits only.</div>
        </div>
        <div class="form-group">
          <label>Email <span class="req">*</span></label>
          <input type="email" id="f_email" placeholder="user@gmail.com" maxlength="150"/>
          <div class="field-error" id="e_email">Valid email required.</div>
        </div>
        <div class="form-group">
          <label>Date Joined <span class="req">*</span></label>
          <input type="date" id="f_date" max="<?= date('Y-m-d') ?>"/>
        </div>
        <div class="form-group">
          <label>Risk Level</label>
          <select id="f_risk">
            <option value="Low">Low</option>
            <option value="Medium">Medium</option>
            <option value="High">High</option>
            <option value="Critical">Critical</option>
          </select>
        </div>
        <div class="form-group full">
          <label>Address <span class="req">*</span></label>
          <textarea id="f_address" placeholder="House No., Street, Area, City" rows="2" maxlength="250"></textarea>
          <div class="field-error" id="e_address">Address is required.</div>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('customerModal')">Cancel</button>
      <button class="btn btn-primary" id="saveBtn" onclick="saveCustomer()">Save Customer</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function openAddModal() {
  document.getElementById('modalTitle').textContent = 'Add New Customer';
  document.getElementById('f_action').value = 'add';
  ['id','name','cnic','phone','email','date','address'].forEach(f => {
    const el = document.getElementById('f_'+f);
    if(el) el.value = '';
  });
  document.getElementById('f_risk').value = 'Low';
  document.getElementById('modalError').style.display = 'none';
  openModal('customerModal');
}

function editCustomer(c) {
  document.getElementById('modalTitle').textContent = 'Edit Customer';
  document.getElementById('f_action').value = 'edit';
  document.getElementById('f_id').value    = c.Customer_ID;
  document.getElementById('f_name').value  = c.Full_Name;
  document.getElementById('f_cnic').value  = c.CNIC;
  document.getElementById('f_phone').value = c.Phone;
  document.getElementById('f_email').value = c.Email;
  document.getElementById('f_date').value  = c.Date_Joined;
  document.getElementById('f_risk').value  = c.Risk_Level;
  document.getElementById('f_address').value = c.Address;
  document.getElementById('modalError').style.display = 'none';
  openModal('customerModal');
}

function saveCustomer() {
  const name    = document.getElementById('f_name').value.trim();
  const cnic    = document.getElementById('f_cnic').value.replace(/\D/g,'');
  const phone   = document.getElementById('f_phone').value.replace(/\D/g,'');
  const email   = document.getElementById('f_email').value.trim();
  const address = document.getElementById('f_address').value.trim();
  const date    = document.getElementById('f_date').value;
  let ok = true;

  const setErr = (id, msg, show) => {
    const el = document.getElementById('e_'+id);
    if(el) { el.textContent = msg || el.textContent; el.classList.toggle('visible', show); }
    const inp = document.getElementById('f_'+id);
    if(inp) inp.classList.toggle('error', show);
    if(show) ok = false;
  };

  setErr('name',    'Full name required (min 3 chars).', name.length < 3);
  setErr('cnic',    'CNIC must be exactly 13 digits.',   !/^\d{13}$/.test(cnic));
  setErr('phone',   'Phone must be 10–13 digits.',       !/^\d{10,13}$/.test(phone));
  setErr('email',   'Valid email required.',             !/\S+@\S+\.\S+/.test(email));
  setErr('address', 'Address is required.',              address.length < 3);

  if(!ok) return;

  const btn = document.getElementById('saveBtn');
  btn.disabled = true; btn.textContent = 'Saving…';

  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('action',      document.getElementById('f_action').value);
  fd.append('customer_id', document.getElementById('f_id').value);
  fd.append('full_name',   name);
  fd.append('cnic',        cnic);
  fd.append('phone',       phone);
  fd.append('email',       email);
  fd.append('address',     address);
  fd.append('date_joined', date);
  fd.append('risk_level',  document.getElementById('f_risk').value);

  fetch('customers.php', { method:'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false; btn.textContent = 'Save Customer';
      if(d.ok) { location.reload(); }
      else {
        const e = document.getElementById('modalError');
        e.style.display = 'block';
        e.textContent = d.errors ? d.errors.join(' ') : (d.msg || 'An error occurred.');
      }
    });
}

function deleteCustomer(id, name) {
  if(!confirm('Delete customer "' + name + '"?\nThis is a soft delete.')) return;
  const fd = new FormData();
  fd.append('csrf_token', CSRF);
  fd.append('action',      'delete');
  fd.append('customer_id', id);
  fetch('customers.php', { method:'POST', body: fd })
    .then(r => r.json())
    .then(d => { if(d.ok) location.reload(); else alert(d.msg||'Error'); });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
