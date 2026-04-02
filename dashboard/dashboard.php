<?php
session_start();
require_once "../auth/check_login.php";
?>
<!DOCTYPE html>
<html>
<head>
    <title>Staff Dashboard</title>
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
            transition:background 0.2s;
        }
        .btn-logout:hover{background:rgba(255,255,255,0.25);}
        .container{max-width:960px;margin:30px auto;padding:0 20px;}
        .welcome-card{
            background:white;border-radius:10px;
            padding:20px 24px;margin-bottom:24px;
            box-shadow:0 2px 10px rgba(0,0,0,0.07);
            display:flex;align-items:center;gap:16px;
        }
        .avatar{
            width:48px;height:48px;border-radius:50%;
            background:#1f2a44;color:white;
            display:flex;align-items:center;justify-content:center;
            font-size:20px;font-weight:700;flex-shrink:0;
        }
        .welcome-card h3{margin:0 0 4px;font-size:16px;color:#333;}
        .welcome-card p{margin:0;font-size:13px;color:#777;}
        .role-badge{
            display:inline-block;padding:2px 10px;
            border-radius:12px;font-size:12px;font-weight:600;
            background:#e8f0fe;color:#1f2a44;margin-left:6px;
        }
        .cards-grid{
            display:grid;
            grid-template-columns:repeat(auto-fill,minmax(210px,1fr));
            gap:16px;
        }
        .action-card{
            background:white;border-radius:10px;
            padding:22px 20px;
            box-shadow:0 2px 10px rgba(0,0,0,0.07);
            text-decoration:none;color:#333;
            display:flex;flex-direction:column;align-items:flex-start;gap:10px;
            border-left:4px solid #1f2a44;
            transition:transform 0.15s,box-shadow 0.15s;
        }
        .action-card:hover{transform:translateY(-2px);box-shadow:0 6px 18px rgba(0,0,0,0.1);}
        .action-card .icon{font-size:26px;}
        .action-card .label{font-size:14px;font-weight:600;color:#1f2a44;}
        .action-card .desc{font-size:12px;color:#888;margin:0;}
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

    <div class="welcome-card">
        <div class="avatar"><?= strtoupper(substr($_SESSION['username'], 0, 1)) ?></div>
        <div>
            <h3>Welcome back, <?= htmlspecialchars($_SESSION['username']) ?>!
                <span class="role-badge"><?= htmlspecialchars($_SESSION['role']) ?></span>
            </h3>
            <p>Select an action below to get started.</p>
        </div>
    </div>

    <div class="cards-grid">

        <a href="../applications/list.php" class="action-card">
            <span class="icon">📋</span>
            <span class="label">View Applications</span>
            <p class="desc">Browse and review applicant submissions</p>
        </a>

        <?php if ($_SESSION['role'] === 'ADMIN'): ?>

        <a href="../admin/manage_verifiers.php" class="action-card">
            <span class="icon">👥</span>
            <span class="label">Manage Verifiers</span>
            <p class="desc">Assign verifiers to categories</p>
        </a>

        <a href="../admin/report.php" class="action-card">
            <span class="icon">📊</span>
            <span class="label">Verification Report</span>
            <p class="desc">Category-wise status summary</p>
        </a>

        <a href="../admin/audit_log.php" class="action-card">
            <span class="icon">🗂️</span>
            <span class="label">Audit Log</span>
            <p class="desc">View all staff actions and decisions</p>
        </a>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
