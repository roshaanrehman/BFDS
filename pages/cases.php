<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pageTitle = 'Investigation Cases';
$db = getDB();

$status   = trim($_GET['status'] ?? '');
$priority = trim($_GET['pri']    ?? '');
$alertId  = cleanInt($_GET['alert'] ?? 0);
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 15;
$offset   = ($page - 1) * $perPage;

$where  = '1=1';
$params = [];
if ($status   !== '') { $where .= ' AND ic.Case_Status LIKE ?'; $params[] = "%$status%"; }
if ($priority !== '') { $where .= ' AND ic.Priority = ?';        $params[] = $priority; }
if ($alertId > 0)     { $where .= ' AND ic.Alert_ID = ?';       $params[] = $alertId; }

$totalStmt = $db->prepare("SELECT COUNT(*) FROM INVESTIGATION_CASE ic WHERE $where");
$totalStmt->execute($params);
$total = (int)$totalStmt->fetchColumn();
$pages = (int)ceil($total / $perPage);

$stmt = $db->prepare("
    SELECT ic.*,
           i.Full_Name AS Investigator, i.Designation,
           fa.Alert_Type, fa.Severity AS Alert_Severity, fa.Risk_Score,
           c.Full_Name AS Customer, c.Customer_ID,
           t.Amount, t.Trans_DateTime,
           (SELECT COUNT(*) FROM CASE_NOTE cn WHERE cn.Case_ID=ic.Case_ID) AS NoteCount
    FROM INVESTIGATION_CASE ic
    JOIN INVESTIGATOR i ON ic.Investigator_ID = i.Investigator_ID
    JOIN FRAUD_ALERT  fa ON ic.Alert_ID        = fa.Alert_ID
    JOIN CUSTOMER     c  ON fa.Customer_ID     = c.Customer_ID
    JOIN TRANSACTION  t  ON fa.Transaction_ID  = t.Transaction_ID
    WHERE $where
    ORDER BY FIELD(ic.Priority,'Critical','High','Medium','Low'), ic.Date_Opened DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$cases = $stmt->fetchAll();

$investigators = $db->query("SELECT Investigator_ID, Full_Name FROM INVESTIGATOR WHERE Status='Active' ORDER BY Full_Name")->fetchAll();

// ── POST handler ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_case') {
        $id      = cleanInt($_POST['case_id']);
        $newSt   = clean($_POST['case_status'] ?? '');
        $invId   = cleanInt($_POST['investigator_id']);
        $pri     = clean($_POST['priority'] ?? '');
        $summary = clean($_POST['summary'] ?? '');
        $evidence= clean($_POST['evidence'] ?? '');
        $resol   = clean($_POST['resolution'] ?? '');

        $validSt = ['Open','In Progress','Escalated','Closed - Fraud Confirmed','Closed - False Positive'];
        if(!in_array($newSt,$validSt)) jsonResponse(['ok'=>false,'msg'=>'Invalid status.']);

        $dateClosedExpr = in_array($newSt,['Closed - Fraud Confirmed','Closed - False Positive']) ? 'CURDATE()' : 'NULL';

        $upd = $db->prepare("UPDATE INVESTIGATION_CASE
            SET Case_Status=?, Investigator_ID=?, Priority=?, Summary=?, Evidence=?, Resolution=?,
                Date_Closed=IF(Case_Status LIKE 'Closed%', COALESCE(Date_Closed, CURDATE()), NULL),
                Updated_At=NOW()
            WHERE Case_ID=?");
        $upd->execute([$newSt,$invId,$pri,$summary,$evidence,$resol,$id]);
        if (in_array($newSt,['Closed - Fraud Confirmed','Closed - False Positive'])) {
            $db->prepare("UPDATE INVESTIGATION_CASE SET Date_Closed=CURDATE() WHERE Case_ID=? AND Date_Closed IS NULL")->execute([$id]);
        }
        auditLog(currentUserId(),'UPDATE','InvCase',$id,"Status → $newSt");
        jsonResponse(['ok'=>true,'msg'=>'Case updated.']);
    }

    if ($action === 'add_note') {
        $caseId = cleanInt($_POST['case_id']);
        $note   = clean($_POST['note_text'] ?? '');
        if(!$note) jsonResponse(['ok'=>false,'msg'=>'Note text is required.']);
        $ins = $db->prepare("INSERT INTO CASE_NOTE (Case_ID, Added_By, Note_Text) VALUES(?,?,?)");
        $ins->execute([$caseId, currentUserId(), $note]);
        auditLog(currentUserId(),'CREATE','CaseNote',(int)$db->lastInsertId(),"Note added to case $caseId");
        jsonResponse(['ok'=>true,'msg'=>'Note added.','note'=>$note,'by'=>currentUserName(),'at'=>date('d M Y H:i')]);
    }

    if ($action === 'get_notes') {
        $caseId = cleanInt($_POST['case_id']);
        $notes  = $db->prepare("
            SELECT cn.Note_Text, cn.Created_At, u.Full_Name AS Added_By
            FROM CASE_NOTE cn JOIN USERS u ON cn.Added_By=u.User_ID
            WHERE cn.Case_ID=?
            ORDER BY cn.Created_At DESC
        ");
        $notes->execute([$caseId]);
        jsonResponse(['ok'=>true,'notes'=>$notes->fetchAll()]);
    }
}

function casePriBadge(string $p): string {
    $m=['Critical'=>'critical','High'=>'high','Medium'=>'medium','Low'=>'low'];
    return '<span class="badge badge-'.($m[$p]??'medium').'">'.htmlspecialchars($p).'</span>';
}
function caseStBadge(string $s): string {
    if(str_contains($s,'Fraud'))   return '<span class="badge badge-critical">'.htmlspecialchars($s).'</span>';
    if(str_contains($s,'False'))   return '<span class="badge badge-false">'.htmlspecialchars($s).'</span>';
    if($s==='Closed')              return '<span class="badge badge-closed">'.htmlspecialchars($s).'</span>';
    if($s==='Escalated')           return '<span class="badge badge-critical">'.htmlspecialchars($s).'</span>';
    if($s==='In Progress')         return '<span class="badge badge-review">'.htmlspecialchars($s).'</span>';
    return '<span class="badge badge-open">'.htmlspecialchars($s).'</span>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Investigation Cases
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> total</span>
  </div>
</div>

<form method="GET" class="search-bar">
  <select name="status">
    <option value="">All Statuses</option>
    <?php foreach(['Open','In Progress','Escalated','Closed'] as $s): ?>
      <option value="<?=$s?>" <?= str_contains($status,$s)?'selected':''?>><?=$s?></option>
    <?php endforeach; ?>
  </select>
  <select name="pri">
    <option value="">All Priorities</option>
    <?php foreach(['Critical','High','Medium','Low'] as $p): ?>
      <option value="<?=$p?>" <?= $priority===$p?'selected':''?>><?=$p?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Filter</button>
  <?php if($status||$priority): ?><a href="cases.php" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Case Title</th><th>Investigator</th><th>Customer</th><th>Amount</th><th>Priority</th><th>Status</th><th>Opened</th><th>Notes</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php if(empty($cases)): ?>
      <tr><td colspan="10"><div class="empty-state"><div class="empty-icon">◧</div><p>No cases found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($cases as $c): ?>
      <tr>
        <td style="font-family:var(--mono);font-size:11px;color:var(--accent)">#<?=$c['Case_ID']?></td>
        <td style="max-width:200px">
          <div style="font-size:12px;font-weight:500"><?= htmlspecialchars($c['Case_Title']) ?></div>
          <div style="font-size:10px;color:var(--text3)"><?= htmlspecialchars($c['Alert_Type']) ?></div>
        </td>
        <td>
          <div style="font-size:12px"><?= htmlspecialchars($c['Investigator']) ?></div>
          <div style="font-size:10px;color:var(--text3)"><?= htmlspecialchars($c['Designation']) ?></div>
        </td>
        <td style="font-size:12px"><?= htmlspecialchars($c['Customer']) ?></td>
        <td style="font-family:var(--mono);font-size:12px;color:var(--amber)">PKR <?= number_format($c['Amount'],0) ?></td>
        <td><?= casePriBadge($c['Priority']) ?></td>
        <td><?= caseStBadge($c['Case_Status']) ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2)"><?= date('d M Y',strtotime($c['Date_Opened'])) ?></td>
        <td style="text-align:center">
          <button class="btn btn-ghost btn-xs" onclick="loadNotes(<?=$c['Case_ID']?>)">
            <?= $c['NoteCount'] ?> note<?= $c['NoteCount']==1?'':'s' ?>
          </button>
        </td>
        <td>
          <div style="display:flex;gap:4px;flex-wrap:wrap">
            <button class="btn btn-ghost btn-xs" onclick='openEditModal(<?= json_encode($c) ?>)'>Edit</button>
            <button class="btn btn-warning btn-xs" onclick="openNoteModal(<?=$c['Case_ID']?>)">+ Note</button>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages>1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php $qs=http_build_query(['status'=>$status,'pri'=>$priority]);
    for($i=1;$i<=$pages;$i++): ?>
      <a href="cases.php?<?=$qs?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Edit Case Modal -->
<div class="modal-overlay" id="editCaseModal">
  <div class="modal" style="max-width:580px">
    <div class="modal-header">
      <div class="modal-title">Update Case #<span id="ec_id_lbl"></span></div>
      <button class="modal-close" onclick="closeModal('editCaseModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="ecError" class="login-error" style="display:none"></div>
      <input type="hidden" id="ec_id"/>
      <div class="form-grid">
        <div class="form-group">
          <label>Status <span class="req">*</span></label>
          <select id="ec_status">
            <?php foreach(['Open','In Progress','Escalated','Closed - Fraud Confirmed','Closed - False Positive'] as $s): ?>
              <option value="<?=$s?>"><?=$s?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Priority</label>
          <select id="ec_priority">
            <?php foreach(['Critical','High','Medium','Low'] as $p): ?>
              <option value="<?=$p?>"><?=$p?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Assign Investigator <span class="req">*</span></label>
          <select id="ec_investigator">
            <?php foreach($investigators as $inv): ?>
              <option value="<?=$inv['Investigator_ID']?>"><?= htmlspecialchars($inv['Full_Name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group full">
          <label>Summary</label>
          <textarea id="ec_summary" rows="3" placeholder="Case summary…"></textarea>
        </div>
        <div class="form-group full">
          <label>Evidence</label>
          <textarea id="ec_evidence" rows="2" placeholder="Evidence collected…"></textarea>
        </div>
        <div class="form-group full">
          <label>Resolution</label>
          <textarea id="ec_resolution" rows="2" placeholder="Resolution details (required when closing)…"></textarea>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('editCaseModal')">Cancel</button>
      <button class="btn btn-primary" onclick="submitCase()">Save Changes</button>
    </div>
  </div>
</div>

<!-- Notes Modal -->
<div class="modal-overlay" id="notesModal">
  <div class="modal" style="max-width:500px">
    <div class="modal-header">
      <div class="modal-title">Case Notes — #<span id="notes_case_id_lbl"></span></div>
      <button class="modal-close" onclick="closeModal('notesModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="notesContainer" style="min-height:60px;max-height:300px;overflow-y:auto;margin-bottom:14px">
        <div style="color:var(--text3);font-size:12px">Loading…</div>
      </div>
    </div>
  </div>
</div>

<!-- Add Note Modal -->
<div class="modal-overlay" id="addNoteModal">
  <div class="modal" style="max-width:460px">
    <div class="modal-header">
      <div class="modal-title">Add Note to Case #<span id="note_case_id_lbl"></span></div>
      <button class="modal-close" onclick="closeModal('addNoteModal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="noteError" class="login-error" style="display:none"></div>
      <input type="hidden" id="note_case_id"/>
      <div class="form-group">
        <label>Note <span class="req">*</span></label>
        <textarea id="note_text" rows="4" placeholder="Enter investigation note…"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addNoteModal')">Cancel</button>
      <button class="btn btn-primary" onclick="submitNote()">Add Note</button>
    </div>
  </div>
</div>

<script>
const CSRF = '<?= csrfToken() ?>';

function openEditModal(c) {
  document.getElementById('ec_id').value         = c.Case_ID;
  document.getElementById('ec_id_lbl').textContent= c.Case_ID;
  document.getElementById('ec_status').value     = c.Case_Status;
  document.getElementById('ec_priority').value   = c.Priority;
  document.getElementById('ec_investigator').value= c.Investigator_ID;
  document.getElementById('ec_summary').value    = c.Summary||'';
  document.getElementById('ec_evidence').value   = c.Evidence||'';
  document.getElementById('ec_resolution').value = c.Resolution||'';
  document.getElementById('ecError').style.display='none';
  openModal('editCaseModal');
}

function submitCase() {
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','update_case');
  fd.append('case_id',       document.getElementById('ec_id').value);
  fd.append('case_status',   document.getElementById('ec_status').value);
  fd.append('priority',      document.getElementById('ec_priority').value);
  fd.append('investigator_id',document.getElementById('ec_investigator').value);
  fd.append('summary',       document.getElementById('ec_summary').value);
  fd.append('evidence',      document.getElementById('ec_evidence').value);
  fd.append('resolution',    document.getElementById('ec_resolution').value);
  fetch('cases.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) location.reload();
    else { const e=document.getElementById('ecError'); e.style.display='block'; e.textContent=d.msg; }
  });
}

function openNoteModal(caseId) {
  document.getElementById('note_case_id').value   = caseId;
  document.getElementById('note_case_id_lbl').textContent = caseId;
  document.getElementById('note_text').value      = '';
  document.getElementById('noteError').style.display='none';
  openModal('addNoteModal');
}

function submitNote() {
  const note = document.getElementById('note_text').value.trim();
  const err  = document.getElementById('noteError');
  if(!note) { err.style.display='block'; err.textContent='Note is required.'; return; }
  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','add_note');
  fd.append('case_id',   document.getElementById('note_case_id').value);
  fd.append('note_text', note);
  fetch('cases.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(d.ok) { closeModal('addNoteModal'); location.reload(); }
    else { err.style.display='block'; err.textContent=d.msg; }
  });
}

function loadNotes(caseId) {
  document.getElementById('notes_case_id_lbl').textContent = caseId;
  const container = document.getElementById('notesContainer');
  container.innerHTML = '<div style="color:var(--text3);font-size:12px">Loading…</div>';
  openModal('notesModal');

  const fd = new FormData();
  fd.append('csrf_token', CSRF); fd.append('action','get_notes'); fd.append('case_id', caseId);
  fetch('cases.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    if(!d.ok || !d.notes.length) {
      container.innerHTML = '<div style="color:var(--text3);font-size:12px;text-align:center;padding:20px">No notes yet.</div>';
      return;
    }
    container.innerHTML = d.notes.map(n => `
      <div style="border-bottom:1px solid var(--border);padding:10px 0">
        <div style="display:flex;justify-content:space-between;margin-bottom:4px">
          <span style="font-size:11px;font-weight:600;color:var(--accent)">${n.Added_By}</span>
          <span style="font-family:var(--mono);font-size:10px;color:var(--text3)">${n.Created_At}</span>
        </div>
        <div style="font-size:12px;color:var(--text)">${n.Note_Text}</div>
      </div>`).join('');
  });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
