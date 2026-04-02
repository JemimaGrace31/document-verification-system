<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if (!isset($_GET['reg_seq'])) {
    die("Application ID not provided");
}

$reg_seq = (int) $_GET['reg_seq'];

$stmt = $conn->prepare("SELECT reg_seq, app_name, cat_applied FROM registration WHERE reg_seq = :reg_seq");
$stmt->execute(['reg_seq' => $reg_seq]);
$app = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$app) {
    die("Application not found");
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Application Details</title>
    <link rel="stylesheet" href="/ug_doc_verification/assets/css/style.css">
    <style>
        *{box-sizing:border-box;}
        body{margin:0;font-family:'Segoe UI',Arial,sans-serif;background:#f0f2f8;}
        header{
            background:#1f2a44;color:white;
            padding:14px 28px;
            display:flex;justify-content:space-between;align-items:center;
        }
        header h2{margin:0;font-size:18px;}
        .header-right{display:flex;align-items:center;gap:12px;font-size:13px;}
        .header-right span{opacity:0.8;}
        .btn-logout{
            padding:7px 16px;background:rgba(255,255,255,0.15);
            color:white;border:1px solid rgba(255,255,255,0.3);
            border-radius:6px;text-decoration:none;font-size:13px;
        }
        .btn-logout:hover{background:rgba(255,255,255,0.25);}
        .container{max-width:700px;margin:24px auto;padding:0 20px;}
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0 0 18px;}

        .info-card{
            background:white;border-radius:10px;
            padding:22px 24px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
        }
        .info-card h3{margin:0 0 14px;font-size:15px;color:#333;border-bottom:1px solid #f0f0f0;padding-bottom:10px;}
        .info-row{display:flex;padding:8px 0;border-bottom:1px solid #f8f8f8;font-size:13px;}
        .info-row:last-child{border-bottom:none;}
        .info-row .key{width:160px;color:#888;flex-shrink:0;}
        .info-row .val{color:#333;font-weight:600;}

        .actions-card{
            background:white;border-radius:10px;
            padding:20px 24px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
        }
        .actions-card h3{margin:0 0 14px;font-size:15px;color:#333;}
        .btn-action{
            display:inline-flex;align-items:center;gap:8px;
            padding:10px 20px;background:#1f2a44;color:white;
            border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;
        }
        .btn-action:hover{background:#162036;}

        .back-link{display:inline-block;margin-top:4px;font-size:13px;color:#1f2a44;text-decoration:none;}
        .back-link:hover{text-decoration:underline;}
    </style>
</head>
<body>

<header>
    <h2>🎓 UG Document Verification</h2>
    <div class="header-right">
        <span>👤 <?= htmlspecialchars($_SESSION['username']) ?></span>
        <a href="../auth/logout.php" class="btn-logout">Logout</a>
    </div>
</header>

<div class="container">

    <p class="page-title">📄 Application Details</p>

    <div class="info-card">
        <h3>Applicant Information</h3>
        <div class="info-row">
            <span class="key">Application ID</span>
            <span class="val"><?= htmlspecialchars($app['reg_seq']) ?></span>
        </div>
        <div class="info-row">
            <span class="key">Applicant Name</span>
            <span class="val"><?= htmlspecialchars($app['app_name']) ?></span>
        </div>
        <div class="info-row">
            <span class="key">Category</span>
            <span class="val"><?= htmlspecialchars($app['cat_applied']) ?></span>
        </div>
    </div>

    <div class="actions-card">
        <h3>Actions</h3>
        <a href="../documents/list.php?reg_seq=<?= $app['reg_seq'] ?>" class="btn-action">
            📁 View Uploaded Documents
        </a>
    </div>

    <a href="list.php" class="back-link">← Back to Applications List</a>

</div>
</body>
</html>
