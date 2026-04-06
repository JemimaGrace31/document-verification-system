<?php
session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/db_os.php';

$userRole = $_SESSION['role'] ?? 'VERIFIER';
$userId = $_SESSION['staff_id'] ?? null;

$stmt = $conn->prepare("SELECT cat_code FROM category_verifier WHERE staff_id = :id");
$stmt->execute(['id' => $userId]);
$assignedCategories = $stmt->fetchAll(PDO::FETCH_COLUMN);

$isOsVerifier = in_array(106, $assignedCategories);

$search   = $_GET['search'] ?? '';
$category = isset($_GET['category']) ? (int)$_GET['category'] : 0;

$catStmt = $conn->query("SELECT cat_code, cat_name FROM applicant_category ORDER BY cat_name");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

if ($userRole === 'ADMIN') {
    $sql = "
        SELECT r.reg_seq, r.app_name, c.cat_name, r.cat_applied,
               av.verification_status, av.admin_decision,
               COUNT(d.document_id) as doc_count, COUNT(o.ocr_id) as ocr_count
        FROM registration r
        JOIN applicant_category c ON r.cat_applied = c.cat_code
        LEFT JOIN application_verification av ON av.reg_seq = r.reg_seq
        LEFT JOIN uploaded_documents d ON d.reg_seq = r.reg_seq
        LEFT JOIN ocr_extracted_data o ON o.document_id = d.document_id
        WHERE (r.reg_seq::TEXT ILIKE :search OR r.app_name ILIKE :search)
    ";
    $params = ['search' => '%' . $search . '%'];
    if ($category && $category !== 106) {
        $sql .= " AND c.cat_code = :category";
        $params['category'] = $category;
    }
    $sql .= " GROUP BY r.reg_seq, r.app_name, c.cat_name, r.cat_applied, av.verification_status, av.admin_decision";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $nriApps = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($category) && $category != 106) {
        $osApps = [];
    } else {
        $stmt = $osConn->prepare("
            SELECT r.reg_seq, r.app_name, 'OS' AS cat_name, 106 AS cat_applied,
                   NULL AS verification_status, NULL AS admin_decision, 0 AS doc_count, 0 AS ocr_count
            FROM registration r
            WHERE (r.reg_seq::TEXT ILIKE :search OR r.app_name ILIKE :search)
        ");
        $stmt->execute(['search' => '%' . $search . '%']);
        $osApps = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $applications = array_merge($nriApps, $osApps);
    if ($category) {
        $applications = array_filter($applications, function($app) use ($category) {
            return (int)$app['cat_applied'] === (int)$category;
        });
    }
    usort($applications, function($a, $b) { return $b['reg_seq'] <=> $a['reg_seq']; });

} elseif ($isOsVerifier) {
    if (!empty($category) && $category != 106) {
        $applications = [];
    } else {
        $stmt = $osConn->prepare("
            SELECT r.reg_seq, r.app_name, 'OS' AS cat_name, 106 AS cat_applied,
                   NULL AS verification_status, NULL AS admin_decision, 0 AS doc_count, 0 AS ocr_count
            FROM registration r
            WHERE (r.reg_seq::TEXT ILIKE :search OR r.app_name ILIKE :search)
        ");
        $stmt->execute(['search' => '%' . $search . '%']);
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    $sql = "
        SELECT r.reg_seq, r.app_name, c.cat_name, r.cat_applied,
               av.verification_status, av.admin_decision,
               COUNT(d.document_id) as doc_count, COUNT(o.ocr_id) as ocr_count
        FROM registration r
        JOIN applicant_category c ON r.cat_applied = c.cat_code
        LEFT JOIN application_verification av ON av.reg_seq = r.reg_seq
        LEFT JOIN uploaded_documents d ON d.reg_seq = r.reg_seq
        LEFT JOIN ocr_extracted_data o ON o.document_id = d.document_id
        WHERE (r.reg_seq::TEXT ILIKE :search OR r.app_name ILIKE :search)
    ";
    $params = ['search' => '%' . $search . '%'];
    if (!empty($category)) {
        $sql .= " AND c.cat_code = :category";
        $params['category'] = $category;
    }
    if ($userRole !== 'ADMIN') {
        $sql .= " AND EXISTS (SELECT 1 FROM category_verifier cv WHERE cv.cat_code = r.cat_applied AND cv.staff_id = :staff_id)";
        $params['staff_id'] = $userId;
    }
    $sql .= " GROUP BY r.reg_seq, r.app_name, c.cat_name, r.cat_applied, av.verification_status, av.admin_decision ORDER BY r.reg_seq DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Applications List</title>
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

        /* Search bar */
        .search-bar{
            background:white;border-radius:10px;
            padding:14px 18px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            display:flex;gap:10px;align-items:center;
        }
        .search-bar input{
            flex:1;padding:9px 12px;
            border:1px solid #ddd;border-radius:6px;
            font-size:14px;
        }
        .search-bar input:focus{outline:none;border-color:#1f2a44;}
        .btn-search{
            padding:9px 20px;background:#1f2a44;color:white;
            border:none;border-radius:6px;font-size:14px;cursor:pointer;
        }
        .btn-search:hover{background:#162036;}

        /* Category pills */
        .filter-bar{
            background:white;border-radius:10px;
            padding:12px 18px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            display:flex;flex-wrap:wrap;gap:8px;align-items:center;
        }
        .filter-bar strong{font-size:13px;color:#555;margin-right:4px;}
        .cat-pill{
            padding:5px 14px;border-radius:20px;
            border:1px solid #ddd;background:white;
            font-size:13px;color:#333;cursor:pointer;
            text-decoration:none;transition:all 0.15s;
        }
        .cat-pill:hover{background:#f0f2f8;border-color:#1f2a44;}
        .cat-pill.active{background:#1f2a44;color:white;border-color:#1f2a44;}
        .cat-pill.clear{background:#f0f2f8;color:#555;border-color:#ddd;}

        /* Table */
        .table-card{
            background:white;border-radius:10px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            overflow:hidden;
        }
        .table-card table{width:100%;border-collapse:collapse;}
        .table-card th{
            background:#1f2a44;color:white;
            padding:12px 16px;text-align:left;font-size:13px;font-weight:600;
        }
        .table-card td{padding:11px 16px;border-bottom:1px solid #f0f0f0;font-size:13px;color:#333;}
        .table-card tr:last-child td{border-bottom:none;}
        .table-card tr:hover td{background:#f8f9fb;}
        .empty-row td{text-align:center;color:#999;padding:30px;}

        /* Badges */
        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;}
        .badge-approved{background:#d4edda;color:#155724;}
        .badge-rejected{background:#f8d7da;color:#721c24;}
        .badge-verified{background:#cce5ff;color:#004085;}
        .badge-warning{background:#fff3cd;color:#856404;}
        .badge-pending{background:#e2e3e5;color:#383d41;}

        /* Action buttons */
        .btn-review{
            padding:5px 14px;background:#1f2a44;color:white;
            border-radius:5px;text-decoration:none;font-size:12px;
        }
        .btn-review:hover{background:#162036;}
        .btn-docs{
            padding:5px 14px;background:#6c757d;color:white;
            border-radius:5px;text-decoration:none;font-size:12px;
        }
        .btn-docs:hover{background:#545b62;}

        .back-link{display:inline-block;margin-top:16px;font-size:13px;color:#1f2a44;text-decoration:none;}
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

    <p class="page-title">📋 Applications</p>

    <!-- SEARCH -->
    <form method="get" class="search-bar">
        <input type="text" name="search" placeholder="Search by Application ID or Name"
               value="<?= htmlspecialchars($search) ?>">
        <?php if ($category): ?>
            <input type="hidden" name="category" value="<?= $category ?>">
        <?php endif; ?>
        <button type="submit" class="btn-search">Search</button>
    </form>

    <!-- CATEGORY FILTER -->
    <form method="get" class="filter-bar">
        <strong>Category:</strong>
        <?php foreach ($categories as $cat): ?>
            <?php if ($cat['cat_code'] == 104) continue; ?>
            <a href="?category=<?= $cat['cat_code'] ?>&search=<?= urlencode($search) ?>"
               class="cat-pill <?= ($category == $cat['cat_code']) ? 'active' : '' ?>">
                <?= htmlspecialchars($cat['cat_name']) ?>
            </a>
        <?php endforeach; ?>
        <a href="list.php" class="cat-pill clear">✕ Clear</a>
    </form>

    <!-- TABLE -->
    <div class="table-card">
        <table>
            <tr>
                <th>Application ID</th>
                <th>Applicant Name</th>
                <th>Category</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            <?php if (!empty($applications)): ?>
                <?php foreach ($applications as $app): ?>
                <?php
                    $status = 'PENDING';
                    if ($app['admin_decision'] === 'APPROVED') $status = 'APPROVED';
                    elseif ($app['admin_decision'] === 'RECLARIFICATION') $status = 'RECLARIFICATION';
                    elseif ($app['verification_status'] === 'VERIFIED') $status = 'VERIFIED';
                    elseif ($app['verification_status'] === 'IN_PROGRESS') $status = 'IN_PROGRESS';
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($app['reg_seq']) ?></strong></td>
                    <td><?= htmlspecialchars($app['app_name']) ?></td>
                    <td><?= htmlspecialchars($app['cat_name']) ?></td>
                    <td>
                        <?php if ($status === 'APPROVED'): ?>
                            <span class="badge badge-approved">APPROVED</span>
                        <?php elseif ($status === 'RECLARIFICATION'): ?>
                            <span class="badge badge-warning">RE-CLARIFICATION</span>
                        <?php elseif ($status === 'VERIFIED'): ?>
                            <span class="badge badge-verified">VERIFIED</span>
                        <?php elseif ($status === 'IN_PROGRESS'): ?>
                            <span class="badge badge-warning">IN PROGRESS</span>
                        <?php else: ?>
                            <span class="badge badge-pending">PENDING</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($app['doc_count'] > 0 && $app['ocr_count'] == $app['doc_count']): ?>
                            <a href="../verification/review.php?reg_seq=<?= $app['reg_seq'] ?>" class="btn-review">Review</a>
                        <?php else: ?>
                            <a href="../documents/list.php?reg_seq=<?= $app['reg_seq'] ?>" class="btn-docs">View</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr class="empty-row"><td colspan="5">No applications found</td></tr>
            <?php endif; ?>
        </table>
    </div>

    <a href="../dashboard/dashboard.php" class="back-link">← Back to Dashboard</a>

</div>
</body>
</html>
