<?php
session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if (($_SESSION['role'] ?? '') !== 'ADMIN') {
    die("Access denied");
}

$search   = $_GET['search'] ?? '';
$decision = $_GET['decision'] ?? '';

$sql = "
    SELECT
        l.log_id, l.reg_seq, r.app_name, r.cat_applied,
        s.username, s.role, l.final_decision, l.remarks, l.verified_at
    FROM staff_verification_log l
    JOIN staff_users s ON s.staff_id = l.staff_id
    LEFT JOIN registration r ON r.reg_seq = l.reg_seq
    WHERE 1=1
";

$params = [];

if (!empty($search)) {
    $sql .= " AND (r.app_name ILIKE :search OR l.reg_seq::TEXT ILIKE :search OR s.username ILIKE :search)";
    $params['search'] = '%' . $search . '%';
}

if (!empty($decision)) {
    $sql .= " AND l.final_decision = :decision";
    $params['decision'] = $decision;
}

$sql .= " ORDER BY l.verified_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Audit Log</title>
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
        .container{max-width:1100px;margin:24px auto;padding:0 20px;}
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0 0 18px;}

        .filter-card{
            background:white;border-radius:10px;
            padding:14px 18px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            display:flex;gap:10px;flex-wrap:wrap;align-items:center;
        }
        .filter-card input[type="text"]{
            flex:1;min-width:200px;padding:8px 12px;
            border:1px solid #ddd;border-radius:6px;font-size:13px;
        }
        .filter-card input:focus{outline:none;border-color:#1f2a44;}
        .filter-card select{
            padding:8px 12px;border:1px solid #ddd;
            border-radius:6px;font-size:13px;
        }
        .filter-card select:focus{outline:none;border-color:#1f2a44;}
        .btn-filter{
            padding:8px 18px;background:#1f2a44;color:white;
            border:none;border-radius:6px;font-size:13px;cursor:pointer;
        }
        .btn-filter:hover{background:#162036;}
        .btn-clear{
            padding:8px 14px;background:#f0f2f8;color:#555;
            border:1px solid #ddd;border-radius:6px;font-size:13px;
            text-decoration:none;
        }
        .btn-clear:hover{background:#e2e6ea;}

        .results-count{font-size:13px;color:#888;margin-bottom:10px;}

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
        .table-card td{padding:10px 16px;border-bottom:1px solid #f0f0f0;font-size:13px;color:#333;}
        .table-card tr:last-child td{border-bottom:none;}
        .table-card tr:hover td{background:#f8f9fb;}
        .empty-row td{text-align:center;color:#999;padding:30px;}

        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;}
        .badge-APPROVED{background:#d4edda;color:#155724;}
        .badge-REJECTED{background:#f8d7da;color:#721c24;}
        .badge-VERIFIED{background:#cce5ff;color:#004085;}
        .badge-IN_PROGRESS{background:#fff3cd;color:#856404;}
        .badge-PENDING{background:#e2e3e5;color:#383d41;}

        .role-badge{
            display:inline-block;padding:2px 8px;
            border-radius:10px;font-size:11px;font-weight:600;
            background:#e8f0fe;color:#1f2a44;
        }
        .remarks-cell{max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#666;}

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

    <p class="page-title">🗂️ Audit Log</p>

    <!-- FILTER -->
    <form method="get" class="filter-card">
        <input type="text" name="search" placeholder="Search by name, ID or verifier"
               value="<?= htmlspecialchars($search) ?>">
        <select name="decision">
            <option value="">All Actions</option>
            <option value="VERIFIED"    <?= $decision === 'VERIFIED'    ? 'selected' : '' ?>>Verified</option>
            <option value="IN_PROGRESS" <?= $decision === 'IN_PROGRESS' ? 'selected' : '' ?>>In Progress</option>
            <option value="APPROVED"    <?= $decision === 'APPROVED'    ? 'selected' : '' ?>>Approved</option>
            <option value="REJECTED"    <?= $decision === 'REJECTED'    ? 'selected' : '' ?>>Rejected</option>
        </select>
        <button type="submit" class="btn-filter">Filter</button>
        <a href="audit_log.php" class="btn-clear">✕ Clear</a>
    </form>

    <p class="results-count"><?= count($logs) ?> record(s) found</p>

    <!-- TABLE -->
    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th>Date & Time</th>
                    <th>Application ID</th>
                    <th>Applicant Name</th>
                    <th>Action By</th>
                    <th>Role</th>
                    <th>Action</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($logs)): ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= date('d M Y, h:i A', strtotime($log['verified_at'])) ?></td>
                        <td><strong><?= htmlspecialchars($log['reg_seq']) ?></strong></td>
                        <td><?= htmlspecialchars($log['app_name'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($log['username']) ?></td>
                        <td><span class="role-badge"><?= htmlspecialchars($log['role']) ?></span></td>
                        <td>
                            <span class="badge badge-<?= $log['final_decision'] ?>">
                                <?= htmlspecialchars($log['final_decision']) ?>
                            </span>
                        </td>
                        <td class="remarks-cell" title="<?= htmlspecialchars($log['remarks'] ?? '') ?>">
                            <?= htmlspecialchars($log['remarks'] ?? '—') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr class="empty-row"><td colspan="7">No logs found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <a href="../dashboard/dashboard.php" class="back-link">← Back to Dashboard</a>

</div>
</body>
</html>
