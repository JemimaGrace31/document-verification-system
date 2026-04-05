<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request");
}

// FIRST define reg_seq
$reg_seq = (int) $_POST['reg_seq'];

// Ensure verification record exists (ONLY ONCE)
$stmt = $conn->prepare("
    INSERT INTO application_verification (reg_seq)
    VALUES (:seq)
    ON CONFLICT (reg_seq) DO NOTHING
");
$stmt->execute(['seq' => $reg_seq]);

$userId = $_SESSION['staff_id'] ?? 0;
$action = $_POST['action'] ?? '';

if ($action === 'mark_verified') {

    $stmt = $conn->prepare("
        UPDATE application_verification
        SET verification_status = 'VERIFIED', verifier_decision = 'VERIFIED', assigned_verifier = :staff
        WHERE reg_seq = :seq
    ");
    $stmt->execute(['seq' => $reg_seq, 'staff' => $userId]);

    $conn->prepare("
        INSERT INTO staff_verification_log (staff_id, reg_seq, final_decision, remarks)
        VALUES (:staff, :seq, 'VERIFIED', 'Marked as Verified')
    ")->execute(['staff' => $userId, 'seq' => $reg_seq]);

    header("Location: ../documents/list.php?reg_seq=$reg_seq&msg=verified");
    exit;

} elseif ($action === 'mark_in_progress') {

    $stmt = $conn->prepare("
        UPDATE application_verification
        SET verification_status = 'IN_PROGRESS', verifier_decision = 'IN_PROGRESS', assigned_verifier = :staff
        WHERE reg_seq = :seq
    ");
    $stmt->execute(['seq' => $reg_seq, 'staff' => $userId]);

    $conn->prepare("
        INSERT INTO staff_verification_log (staff_id, reg_seq, final_decision, remarks)
        VALUES (:staff, :seq, 'IN_PROGRESS', 'Marked as In Progress')
    ")->execute(['staff' => $userId, 'seq' => $reg_seq]);

    header("Location: ../documents/list.php?reg_seq=$reg_seq&msg=in_progress");
    exit;

} elseif ($action === 'admin_decision') {

    $decision = $_POST['decision'] ?? '';
    $remarks = trim($_POST['remarks'] ?? '');

    if ($decision === 'RECLARIFICATION' && empty($remarks)) {
        die("Remarks are mandatory for re-clarification");
    }

    $stmt = $conn->prepare("
        UPDATE application_verification
        SET admin_decision = :status, admin_remark = :remarks
        WHERE reg_seq = :seq
    ");
    $stmt->execute(['status' => $decision, 'remarks' => $remarks, 'seq' => $reg_seq]);

    $conn->prepare("
        INSERT INTO staff_verification_log (staff_id, reg_seq, final_decision, remarks)
        VALUES (:staff, :seq, :decision, :remarks)
    ")->execute(['staff' => $userId, 'seq' => $reg_seq, 'decision' => $decision, 'remarks' => $remarks]);

    header("Location: ../documents/list.php?reg_seq=$reg_seq&msg=decision_submitted");
    exit;

} else {
    die("Invalid action");
}