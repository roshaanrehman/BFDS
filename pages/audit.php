<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
$pageTitle = 'Audit Log';
$db = getDB();

$module = trim($_GET['mod'] ?? '');
$page   = max(1,(int)($_GET['page']??1)); $perPage=25; $offset=($page-1)*$perPage;

$where = '1=1'; $params = [];
if($module !== '') { $where .= ' AND al.Module = ?'; $params[] = $module; }

$total = (int)$db->prepare("SELECT COUNT(*) FROM AUDIT_LOG al WHERE $where")->execute($params) ? $db->prepare("SELECT COUNT(*) FROM AUDIT_LOG al WHERE $where")->execute($params) && false : 0;
$cntStmt = $db->prepare("SELECT COUNT(*) FROM AUDIT_LOG al WHERE $where");
$cntStmt->execute($params);
$total = (int)$cntStmt->fetchColumn();
$pages = (int)ceil($total/$perPage);

$stmt = $db->prepare("
    SELECT al.*, u.Full_Name AS UserName, u.Role AS UserRole
    FROM AUDIT_LOG al
    LEFT JOIN USERS u ON al.User_ID=u.User_ID
    WHERE $where
    ORDER BY al.Created_At DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $db->query("SELECT DISTINCT Module FROM AUDIT_LOG ORDER BY Module")->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="section-header">
  <div class="section-title">Audit Log
    <span style="font-weight:300;color:var(--text2);font-size:12px;margin-left:8px"><?= number_format($total) ?> entries</span>
  </div>
</div>

<form method="GET" class="search-bar">
  <select name="mod">
    <option value="">All Modules</option>
    <?php foreach($modules as $m): ?>
      <option value="<?=$m?>" <?=$module===$m?'selected':''?>><?=$m?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-primary">Filter</button>
  <?php if($module): ?><a href="audit.php" class="btn btn-ghost">Clear</a><?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
  <table>
    <thead>
      <tr><th>#</th><th>Date/Time</th><th>User</th><th>Role</th><th>Action</th><th>Module</th><th>Record</th><th>Detail</th><th>IP Address</th></tr>
    </thead>
    <tbody>
    <?php if(empty($logs)): ?>
      <tr><td colspan="9"><div class="empty-state"><div class="empty-icon">∿</div><p>No audit entries found.</p></div></td></tr>
    <?php else: ?>
      <?php foreach($logs as $l):
        $actColor = ['CREATE'=>'var(--green)','UPDATE'=>'var(--amber)','DELETE'=>'var(--red)','LOGIN'=>'var(--accent)','LOGOUT'=>'var(--text2)'][$l['Action']]??'var(--text2)';
      ?>
      <tr>
        <td style="font-family:var(--mono);font-size:10px;color:var(--text3)"><?= $l['Log_ID'] ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text2);white-space:nowrap"><?= date('d M y H:i:s',strtotime($l['Created_At'])) ?></td>
        <td style="font-size:12px"><?= htmlspecialchars($l['UserName'] ?? 'System') ?></td>
        <td>
          <?php if($l['UserRole']): ?>
            <span class="badge badge-<?=$l['UserRole']==='Admin'?'admin':'inv'?>"><?= $l['UserRole'] ?></span>
          <?php else: ?><span style="color:var(--text3)">—</span><?php endif; ?>
        </td>
        <td><span style="font-family:var(--mono);font-size:11px;font-weight:600;color:<?=$actColor?>"><?= htmlspecialchars($l['Action']) ?></span></td>
        <td style="font-size:12px;color:var(--text2)"><?= htmlspecialchars($l['Module']) ?></td>
        <td style="font-family:var(--mono);font-size:11px"><?= $l['Record_ID'] ?? '—' ?></td>
        <td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($l['New_Value']??'') ?>"><?= htmlspecialchars($l['New_Value'] ?? '—') ?></td>
        <td style="font-family:var(--mono);font-size:11px;color:var(--text3)"><?= htmlspecialchars($l['IP_Address']??'—') ?></td>
      </tr>
      <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if($pages>1): ?>
  <div class="pagination" style="padding:12px 0 4px">
    <?php for($i=1;$i<=$pages;$i++): ?>
      <a href="audit.php?mod=<?=urlencode($module)?>&page=<?=$i?>" class="page-btn <?=$i===$page?'active':''?>"><?=$i?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
