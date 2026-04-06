<?php
session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if ($_SESSION['role'] !== 'ADMIN') {
    die("Access denied");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $catCode = $_POST['cat_code'];
    $staffId = $_POST['staff_id'];

    $stmt = $conn->prepare("
        INSERT INTO category_verifier (cat_code, staff_id)
        VALUES (:cat, :staff)
        ON CONFLICT (cat_code)
        DO UPDATE SET staff_id = :staff
    ");
    $stmt->execute(['cat' => $catCode, 'staff' => $staffId]);

    header("Location: manage_verifiers.php?success=1");
    exit;
}

$stmt = $conn->query("
    SELECT c.cat_code, c.cat_name, cv.staff_id, s.username
    FROM applicant_category c
    LEFT JOIN category_verifier cv ON cv.cat_code = c.cat_code
    LEFT JOIN staff_users s ON s.staff_id = cv.staff_id
    ORDER BY c.cat_code
");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->query("
    SELECT staff_id, username, email, phone_number, staff_code
    FROM staff_users
    WHERE role = 'VERIFIER' AND status = 'ACTIVE'
    ORDER BY username
");
$verifiers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Verifiers</title>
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
        .container{max-width:1000px;margin:24px auto;padding:0 20px;}
        .page-header{
            display:flex;justify-content:space-between;align-items:center;
            margin-bottom:18px;
        }
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0;}
        .btn-add{
            padding:8px 18px;background:#1f2a44;color:white;
            border-radius:6px;text-decoration:none;font-size:13px;font-weight:600;
        }
        .btn-add:hover{background:#162036;}

        .success-msg{
            background:#d4edda;color:#155724;
            border:1px solid #c3e6cb;border-radius:8px;
            padding:10px 16px;margin-bottom:16px;font-size:13px;
        }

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
        .table-card td{padding:12px 16px;border-bottom:1px solid #f0f0f0;font-size:13px;color:#333;vertical-align:middle;}
        .table-card tr:last-child td{border-bottom:none;}
        .table-card tr:hover td{background:#f8f9fb;}

        .not-assigned{color:#999;font-style:italic;}
        .verifier-name{font-weight:600;color:#1f2a44;}

        .assign-form{display:flex;gap:8px;align-items:center;}
        .assign-form select{
            padding:7px 10px;border:1px solid #ddd;
            border-radius:6px;font-size:13px;min-width:200px;
        }
        .assign-form select:focus{outline:none;border-color:#1f2a44;}
        .btn-assign{
            padding:7px 16px;background:#007bff;color:white;
            border:none;border-radius:6px;font-size:13px;cursor:pointer;
        }
        .btn-assign:hover{background:#0056b3;}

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
        <p class="page-title">👥 Manage Verifiers</p>
        <a href="add_verifier.php" class="btn-add">+ Add New Verifier</a>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="success-msg">✓ Assignment updated successfully</div>
    <?php endif; ?>

    <div class="table-card">
        <table>
            <tr>
                <th>Category</th>
                <th>Current Verifier</th>
                <th>Assign / Reassign</th>
            </tr>
            <?php foreach ($categories as $cat): ?>
            <tr>
                <td><strong><?= htmlspecialchars($cat['cat_name']) ?></strong></td>
                <td>
                    <?php if ($cat['username']): ?>
                        <span class="verifier-name">👤 <?= htmlspecialchars($cat['username']) ?></span>
                    <?php else: ?>
                        <span class="not-assigned">Not assigned</span>
                    <?php endif; ?>
                </td>
                <td>
                    <form method="post" class="assign-form">
                        <input type="hidden" name="cat_code" value="<?= $cat['cat_code'] ?>">
                        <select name="staff_id" required>
                            <option value="">-- Select Verifier --</option>
                            <?php foreach ($verifiers as $v): ?>
                                <option value="<?= $v['staff_id'] ?>"
                                    <?= ($v['staff_id'] == $cat['staff_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($v['username']) ?>
                                    <?php if ($v['staff_code']): ?>(<?= htmlspecialchars($v['staff_code']) ?>)<?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-assign">Assign</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <a href="../dashboard/dashboard.php" class="back-link">← Back to Dashboard</a>

</div>
</body>
</html>
