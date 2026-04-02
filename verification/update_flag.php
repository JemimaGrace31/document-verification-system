<?php
require_once __DIR__.'/../config/db.php';

header('Content-Type: application/json');

$flag_id = $_POST['flag_id'] ?? null;
$status  = $_POST['status']  ?? null;
$remark  = $_POST['remark']  ?? '';

if (!$flag_id || !$status) {
    echo json_encode(['ok' => false, 'error' => 'Missing fields']);
    exit;
}

$stmt = $conn->prepare("
    UPDATE verification_flags
    SET verifier_status = :status, verifier_remark = :remark
    WHERE flag_id = :id
");
$stmt->execute(['status' => $status, 'remark' => $remark, 'id' => $flag_id]);

echo json_encode(['ok' => true, 'status' => $status]);
exit;