<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$db = getDB();
$alerts = (int)$db->query("SELECT COUNT(*) FROM FRAUD_ALERT WHERE Alert_Status='Open'")->fetchColumn();
$cases  = (int)$db->query("SELECT COUNT(*) FROM INVESTIGATION_CASE WHERE Case_Status NOT LIKE 'Closed%'")->fetchColumn();
header('Content-Type: application/json');
echo json_encode(['alerts'=>$alerts,'cases'=>$cases]);
