<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
$pageTitle = 'Investigators';
$db = getDB();

$page = max(1,(int)($_GET['page']??1)); $perPage=15; $offset=($page-1)*$perPage;
$total = (int)$db->query("SELECT COUNT(*) FROM INVESTIGATOR")->fetchColumn();
$pages = (int)ceil($total/$perPage);

$investigators = $db->query("
    SELECT i.*, u.Username, u.Email AS UserEmail, u.Last_Login, u.Is_Active AS UserActive,
           (SELECT COUNT(*) FROM INVESTIGATION_CASE ic WHERE ic.Investigator_ID=i.Investigator_ID AND ic.Case_Status NOT LIKE 'Closed%') AS ActiveCases
    FROM INVESTIGATOR i JOIN USERS u ON i.User_ID=u.User_ID
    ORDER BY i.Status, i.Cases_Handled DESC
    LIMIT $perPage OFFSET $offset
")->fetchAll();

// For add: users with Investigator role not yet linked
$availableUsers = $db->query("
    SELECT u.User_ID, u.Full_Name, u.Username FROM USERS u
    WHERE u.Role='Investigator' AND u.Is_Active=1
      AND NOT EXISTS (SELECT 1 FROM INVESTIGATOR i WHERE i.User_ID=u.User_ID)
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf(); requireAdmin();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $userId  = cleanInt($_POST['user_id']);
        $name    = clean($_POST['full_name']    ?? '');
        $desig   = clean($_POST['designation']  ?? '');
        $email   = trim($_POST['email']         ?? '');
        $phone   = preg_replace('/\D/','',$_POST['phone']??'');
        $dept    = clean($_POST['department']   ?? 'Fraud & Risk');
        $dj      = $_POST['date_joined'] ?? '';

        $errors = [];
        if(!$userId) $errors[]='User account required.';
        if(strlen($name)<3) $errors[]='Full name required.';
        if(!$desig) $errors[]='Designation required.';
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]='Valid email required.';
        if(!preg_match('/^\d{10,13}$/',$phone)) $errors[]='Phone must be 10–13 digits.';
        if(!$dj) $errors[]='Date joined required.';
        if($errors) jsonResponse(['ok'=>false,'errors'=>$errors]);

        $ins = $db->prepare("INSERT INTO INVESTIGATOR (User_ID,Full_Name,Designation,Email,Phone,Department,Date_Joined,Status) VALUES(?,?,?,?,?,?,?,'Active')");
        $ins->execute([$userId,$name,$desig,$email,$phone,$dept,$dj]);
        auditLog(currentUserId(),'CREATE','Investigator',(int)$db->lastInsertId(),"Investigator $name created");
        jsonResponse(['ok'=>true,'msg'=>'Investigator added.']);
    }

    if ($action === 'toggle') {
        $id    = cleanInt($_POST['inv_id']);
        $newSt = clean($_POST['new_status']??'');
        if(!in_array($newSt,['Active','Inactive','On Leave'])) jsonResponse(['ok'=>false,'msg'=>'Invalid status.']);
        $db->prepare("UPDATE INVESTIGATOR SET Status=? WHERE Investigator_ID=?")->execute([$newSt,$id]);
        jsonResponse(['ok'=>true,'msg'=>"Status updated to $newSt."]);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Fraud Investigators
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= $total ?> total</span>
  </div>
  <button class="btn btn-primary" onclick="openModal('addInvModal')">+ Add Investigator</button>
</div>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Name</th><th>Designation</th><th>Department</th><th>Email</th><th>Phone</th><th>Status</th><th>Joined</th><th>Total Cases</th><th>Active Cases</th><th>Last Login</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach($investigators as $inv): ?>
    <tr>
      <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= $inv['Investigator_ID'] ?></td>
      <td>
        <div style="font-weight:500"><?= htmlspecialchars($inv['Full_Name']) ?></div>
        <div style="font-family:var(--mono);font-size:10px;color:var(--text3)">@<?= htmlspecialchars($inv['Username']) ?></div>
      </td>
      <td style="font-size:12px"><?= htmlspecialchars($inv['Designation']) ?></td>
      <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($inv['Department']) ?></td>
      <td style="font-size:12px"><?= htmlspecialchars($inv['Email']) ?></td>
      <td style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($inv['Phone']) ?></td>
      <td>
        <?php
        $sc = $inv['Status']==='Active'?'active':($inv['Status']==='Inactive'?'closed-acc':'review');
        echo '<span class="badge badge-'.$sc.'">'.htmlspecialchars($inv['Status']).'</span>';
        ?>
      </td>
      <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($inv['Date_Joined'])) ?></td>
      <td style="text-align:center;font-family:var(--mono);font-weight:600"><?= $inv['Cases_Handled'] ?></td>
      <td style="text-align:center">
        <?php if($inv['ActiveCases']>0): ?>
          <span class="badge badge-open"><?= $inv['ActiveCases'] ?></span>
        <?php else: ?><span style="color:var(--text3)">0</span><?php endif; ?>
      </td>
      <td style="font-family:var(--mono);font-size:10px;color:var(--text3)"><?= $inv['Last_Login'] ? date('d M y H:i',strtotime($inv['Last_Login'])) : 'Never' ?></td>
      <td>
        <?php if($inv['Status']==='Active'): ?>
          <button class="btn btn-warning btn-xs" onclick="toggleStatus(<?=$inv['Investigator_ID']?>,'Inactive')">Deactivate</button>
        <?php else: ?>
          <button class="btn btn-success btn-xs" onclick="toggleStatus(<?=$inv['Investigator_ID']?>,'Active')">Activate</button>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages>1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php for($i=1;$i<=$pages;$i++): ?>
      <a href="investigators.php?page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Add Investigator Modal -->
<div class="modal-overlay" id="addInvModal">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Add New Investigator</div>
      <button class="modal-close" onclick="closeModal('addInvModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="invError" class="login-error" style="display:none"></div>
      <div class="form-grid">
        <div class="form-group full">
          <label>User Account <span class="req">*</span></label>
          <select id="i_user">
            <option value="">— Select Investigator User —</option>
            <?php foreach($availableUsers as $u): ?>
              <option value="<?=$u['User_ID']?>"><?= htmlspecialchars($u['Full_Name']) ?> (@<?= $u['Username'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label>Full Name <span class="req">*</span></label><input type="text" id="i_name" maxlength="100"/></div>
        <div class="form-group"><label>Designation <span class="req">*</span></label><input type="text" id="i_desig" placeholder="e.g. Senior Fraud Analyst"/></div>
        <div class="form-group"><label>Email <span class="req">*</span></label><input type="email" id="i_email"/></div>
        <div class="form-group"><label>Phone <span class="req">*</span></label><input type="text" id="i_phone" placeholder="03001234567"/></div>
        <div class="form-group"><label>Department</label><input type="text" id="i_dept" value="Fraud &amp; Risk"/></div>
        <div class="form-group"><label>Date Joined <span class="req">*</span></label><input type="date" id="i_dj" max="<?=date('Y-m-d')?>"/></div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addInvModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveInvestigator()">Save</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';
function saveInvestigator() {
  const err = document.getElementById('invError');
  const fd  = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','add');
  fd.append('user_id',     document.getElementById('i_user').value);
  fd.append('full_name',   document.getElementById('i_name').value.trim());
  fd.append('designation', document.getElementById('i_desig').value.trim());
  fd.append('email',       document.getElementById('i_email').value.trim());
  fd.append('phone',       document.getElementById('i_phone').value);
  fd.append('department',  document.getElementById('i_dept').value.trim());
  fd.append('date_joined', document.getElementById('i_dj').value);
  fetch('investigators.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { err.style.display='block'; err.textContent=(d.errors||[d.msg]).join(' '); }
  });
}
function toggleStatus(id, st) {
  if(!confirm('Change status to '+st+'?')) return;
  const fd = new FormData();
  fd.append('csrf_token',CSRF); fd.append('action','toggle');
  fd.append('inv_id',id); fd.append('new_status',st);
  fetch('investigators.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload(); else alert(d.msg);
  });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
