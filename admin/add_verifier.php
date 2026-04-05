<?php
session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if ($_SESSION['role'] !== 'ADMIN') {
    die("Access denied");
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    $phone = trim($_POST['phone_number']);
    $staff_code = trim($_POST['staff_code']);

    $stmt = $conn->prepare("SELECT staff_id FROM staff_users WHERE email = :email");
    $stmt->execute(['email' => $email]);

    if ($stmt->fetch()) {
        $error = "Email already exists";
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $conn->prepare("
            INSERT INTO staff_users (username, email, password_hash, role, status, phone_number, staff_code)
            VALUES (:username, :email, :password_hash, 'VERIFIER', 'ACTIVE', :phone, :staff_code)
        ")->execute(['username' => $username, 'email' => $email, 'password_hash' => $passwordHash, 'phone' => $phone, 'staff_code' => $staff_code]);
        $success = "Verifier added successfully";
    }
}

$stmt = $conn->query("SELECT staff_id, username, email, phone_number, staff_code, role, status FROM staff_users ORDER BY role, username");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Add Verifier</title>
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
        .container{max-width:900px;margin:24px auto;padding:0 20px;}
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0 0 18px;}

        .form-card{
            background:white;border-radius:10px;
            padding:24px;margin-bottom:20px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
        }
        .form-card h3{margin:0 0 18px;font-size:15px;color:#333;}
        .form-group{margin-bottom:16px;}
        .form-group label{display:block;font-size:13px;font-weight:600;color:#555;margin-bottom:5px;}
        .form-group input{
            width:100%;padding:9px 12px;
            border:1px solid #ddd;border-radius:6px;font-size:14px;
        }
        .form-group input:focus{outline:none;border-color:#1f2a44;}
        .btn-submit{
            padding:9px 24px;background:#1f2a44;color:white;
            border:none;border-radius:6px;font-size:14px;font-weight:600;cursor:pointer;
        }
        .btn-submit:hover{background:#162036;}

        .alert-success{background:#d4edda;color:#155724;border:1px solid #c3e6cb;border-radius:6px;padding:10px 14px;margin-bottom:16px;font-size:13px;}
        .alert-error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;border-radius:6px;padding:10px 14px;margin-bottom:16px;font-size:13px;}

        .table-card{
            background:white;border-radius:10px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            overflow:hidden;margin-bottom:16px;
        }
        .table-card h3{margin:0;padding:14px 18px;font-size:15px;color:#333;border-bottom:1px solid #f0f0f0;}
        .table-card table{width:100%;border-collapse:collapse;}
        .table-card th{
            background:#1f2a44;color:white;
            padding:11px 16px;text-align:left;font-size:13px;font-weight:600;
        }
        .table-card td{padding:10px 16px;border-bottom:1px solid #f0f0f0;font-size:13px;color:#333;}
        .table-card tr:last-child td{border-bottom:none;}
        .table-card tr:hover td{background:#f8f9fb;}

        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;}
        .badge-admin{background:#e8f0fe;color:#1f2a44;}
        .badge-verifier{background:#fff3cd;color:#856404;}
        .badge-active{background:#d4edda;color:#155724;}
        .badge-inactive{background:#f8d7da;color:#721c24;}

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

    <p class="page-title">➕ Add New Verifier</p>

    <!-- FORM -->
    <div class="form-card">
        <h3>Create Verifier Account</h3>

        <?php if ($error): ?>
            <div class="alert-error">✗ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert-success">✓ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" required placeholder="Enter username">
            </div>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" name="email" required placeholder="Enter email">
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" required minlength="6" placeholder="Min. 6 characters">
            </div>
            <div class="form-group">
                <label>Phone Number</label>
                <input type="text" name="phone_number" placeholder="Enter phone number">
            </div>
            <div class="form-group">
                <label>Staff Code</label>
                <input type="text" name="staff_code" placeholder="Enter staff code (e.g. EMP001)">
            </div>
            <button type="submit" class="btn-submit">Add Verifier</button>
        </form>
    </div>

    <!-- STAFF TABLE -->
    <div class="table-card">
        <h3>All Staff Users</h3>
        <table>
            <tr>
                <th>ID</th>
                <th>Staff Code</th>
                <th>Username</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Role</th>
                <th>Status</th>
            </tr>
            <?php foreach ($users as $user): ?>
            <tr>
                <td><?= htmlspecialchars($user['staff_id']) ?></td>
                <td><?= htmlspecialchars($user['staff_code'] ?? '—') ?></td>
                <td><strong><?= htmlspecialchars($user['username']) ?></strong></td>
                <td><?= htmlspecialchars($user['email']) ?></td>
                <td><?= htmlspecialchars($user['phone_number'] ?? '—') ?></td>
                <td>
                    <span class="badge <?= $user['role'] === 'ADMIN' ? 'badge-admin' : 'badge-verifier' ?>">
                        <?= htmlspecialchars($user['role']) ?>
                    </span>
                </td>
                <td>
                    <span class="badge <?= $user['status'] === 'ACTIVE' ? 'badge-active' : 'badge-inactive' ?>">
                        <?= htmlspecialchars($user['status']) ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <a href="manage_verifiers.php" class="back-link">← Back to Manage Verifiers</a>

</div>
</body>
</html>
