<?php
session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/db_os.php';

if (($_SESSION['role'] ?? '') !== 'ADMIN') {
    die("Access denied");
}

$stmt = $conn->query("
    SELECT
        c.cat_name, c.cat_code,
        COUNT(r.reg_seq) as total,
        SUM(CASE WHEN av.admin_decision = 'APPROVED' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN av.admin_decision = 'REJECTED' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN av.verification_status = 'VERIFIED' AND av.admin_decision IS NULL THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN av.verification_status = 'IN_PROGRESS' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN av.verification_status = 'PENDING' OR av.verification_status IS NULL THEN 1 ELSE 0 END) as pending
    FROM applicant_category c
    LEFT JOIN registration r ON r.cat_applied = c.cat_code
    LEFT JOIN application_verification av ON av.reg_seq = r.reg_seq
    WHERE c.cat_code != 104
    GROUP BY c.cat_code, c.cat_name
    ORDER BY c.cat_code
");
$nriSummary = $stmt->fetchAll(PDO::FETCH_ASSOC);

$osTotal = $osConn->query("SELECT COUNT(*) FROM registration")->fetchColumn();
$stmt = $conn->query("
    SELECT
        SUM(CASE WHEN av.admin_decision = 'APPROVED' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN av.admin_decision = 'REJECTED' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN av.verification_status = 'VERIFIED' AND av.admin_decision IS NULL THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN av.verification_status = 'IN_PROGRESS' THEN 1 ELSE 0 END) as in_progress
    FROM registration r
    JOIN application_verification av ON av.reg_seq = r.reg_seq
    WHERE r.cat_applied = 106
");
$osStats = $stmt->fetch(PDO::FETCH_ASSOC);
$osPending = $osTotal - ($osStats['approved'] + $osStats['rejected'] + $osStats['verified'] + $osStats['in_progress']);

// Overall totals
$grandTotal = array_sum(array_column($nriSummary, 'total')) + $osTotal;
$grandApproved = array_sum(array_column($nriSummary, 'approved')) + ($osStats['approved'] ?? 0);
$grandPending = array_sum(array_column($nriSummary, 'pending')) + max(0, $osPending);
$grandRejected = array_sum(array_column($nriSummary, 'rejected')) + ($osStats['rejected'] ?? 0);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verification Report</title>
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
        .btn-back{
            padding:7px 16px;background:rgba(255,255,255,0.15);
            color:white;border:1px solid rgba(255,255,255,0.3);
            border-radius:6px;text-decoration:none;font-size:13px;
        }
        .btn-back:hover{background:rgba(255,255,255,0.25);}
        .btn-logout{
            padding:7px 16px;background:rgba(255,255,255,0.15);
            color:white;border:1px solid rgba(255,255,255,0.3);
            border-radius:6px;text-decoration:none;font-size:13px;
        }
        .btn-logout:hover{background:rgba(255,255,255,0.25);}
        .container{max-width:1050px;margin:24px auto;padding:0 20px;}
        .page-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;}
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0;}
        .generated{font-size:12px;color:#888;}

        /* Stat cards */
        .stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px;}
        .stat-card{
            background:white;border-radius:10px;
            padding:16px 18px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            border-top:4px solid #ddd;
        }
        .stat-card.total{border-top-color:#1f2a44;}
        .stat-card.approved{border-top-color:#28a745;}
        .stat-card.pending{border-top-color:#ffc107;}
        .stat-card.rejected{border-top-color:#dc3545;}
        .stat-card .num{font-size:28px;font-weight:700;color:#333;margin:0 0 4px;}
        .stat-card .label{font-size:12px;color:#888;}

        /* Table */
        .table-card{
            background:white;border-radius:10px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            overflow:hidden;margin-bottom:16px;
        }
        .table-card table{width:100%;border-collapse:collapse;}
        .table-card th{
            background:#1f2a44;color:white;
            padding:12px 16px;text-align:left;font-size:13px;font-weight:600;
        }
        .table-card td{padding:11px 16px;border-bottom:1px solid #f0f0f0;font-size:13px;color:#333;}
        .table-card tr:last-child td{border-bottom:none;}
        .table-card tr:hover td{background:#f8f9fb;}
        .table-card tfoot td{background:#f8f9fb;font-weight:700;border-top:2px solid #e0e0e0;}

        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;}
        .badge-approved{background:#d4edda;color:#155724;}
        .badge-rejected{background:#f8d7da;color:#721c24;}
        .badge-verified{background:#cce5ff;color:#004085;}
        .badge-progress{background:#fff3cd;color:#856404;}
        .badge-pending{background:#e2e3e5;color:#383d41;}

        .back-link{display:inline-block;margin-top:4px;font-size:13px;color:#1f2a44;text-decoration:none;}
        .back-link:hover{text-decoration:underline;}
    </style>
</head>
<body>

<header>
    <h2>🎓 UG Document Verification</h2>
    <div class="header-right">
        <a href="../dashboard/dashboard.php" class="btn-back">← Dashboard</a>
        <span>👤 <?= htmlspecialchars($_SESSION['username']) ?></span>
        <a href="../auth/logout.php" class="btn-logout">Logout</a>
    </div>
</header>

<div class="container">

    <div class="page-header">
        <p class="page-title">📊 Verification Report</p>
        <span class="generated">Generated: <?= date('d M Y, h:i A') ?></span>
    </div>

    <!-- STAT CARDS -->
    <div class="stat-grid">
        <div class="stat-card total">
            <p class="num"><?= $grandTotal ?></p>
            <p class="label">Total Applications</p>
        </div>
        <div class="stat-card approved">
            <p class="num"><?= $grandApproved ?></p>
            <p class="label">Approved</p>
        </div>
        <div class="stat-card pending">
            <p class="num"><?= $grandPending ?></p>
            <p class="label">Pending</p>
        </div>
        <div class="stat-card rejected">
            <p class="num"><?= $grandRejected ?></p>
            <p class="label">Rejected</p>
        </div>
    </div>

    <!-- TABLE -->
    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Total</th>
                    <th>Pending</th>
                    <th>In Progress</th>
                    <th>Verified</th>
                    <th>Approved</th>
                    <th>Rejected</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($nriSummary as $row): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['cat_name']) ?></strong></td>
                    <td><strong><?= $row['total'] ?></strong></td>
                    <td><span class="badge badge-pending"><?= $row['pending'] ?></span></td>
                    <td><span class="badge badge-progress"><?= $row['in_progress'] ?></span></td>
                    <td><span class="badge badge-verified"><?= $row['verified'] ?></span></td>
                    <td><span class="badge badge-approved"><?= $row['approved'] ?></span></td>
                    <td><span class="badge badge-rejected"><?= $row['rejected'] ?></span></td>
                </tr>
                <?php endforeach; ?>
                <tr>
                    <td><strong>Other State (OS)</strong></td>
                    <td><strong><?= $osTotal ?></strong></td>
                    <td><span class="badge badge-pending"><?= max(0, $osPending) ?></span></td>
                    <td><span class="badge badge-progress"><?= $osStats['in_progress'] ?? 0 ?></span></td>
                    <td><span class="badge badge-verified"><?= $osStats['verified'] ?? 0 ?></span></td>
                    <td><span class="badge badge-approved"><?= $osStats['approved'] ?? 0 ?></span></td>
                    <td><span class="badge badge-rejected"><?= $osStats['rejected'] ?? 0 ?></span></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td>Grand Total</td>
                    <td><?= $grandTotal ?></td>
                    <td><?= $grandPending ?></td>
                    <td>—</td>
                    <td>—</td>
                    <td><?= $grandApproved ?></td>
                    <td><?= $grandRejected ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <a href="../dashboard/dashboard.php" class="back-link">← Back to Dashboard</a>

</div>
</body>
</html>
