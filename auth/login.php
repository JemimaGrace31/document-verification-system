<?php
session_start();
require_once "../config/db.php";   

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $stmt = $conn->prepare(
        "SELECT staff_id, username, password_hash, role, status
         FROM staff_users
         WHERE email = :email AND status = 'ACTIVE'"
    );
    $stmt->execute(['email' => $email]);
    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($staff && password_verify($password, $staff['password_hash'])) {
        $_SESSION['staff_id'] = $staff['staff_id'];
        $_SESSION['username'] = $staff['username'];
        $_SESSION['role'] = $staff['role'];

        header("Location: ../dashboard/dashboard.php");
        exit;
    } else {
        $error = "Invalid email or password";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Staff Login</title>
    <link rel="stylesheet" href="/ug_doc_verification/assets/css/style.css">
    <style>
        *{box-sizing:border-box;}
        html,body{height:100%;margin:0;padding:0;font-family:'Segoe UI',Arial,sans-serif;background:#f0f2f8;}
        .login-wrapper{min-height:100vh;display:flex;align-items:center;justify-content:center;}
        .login-box{
            background:white;
            border-radius:12px;
            box-shadow:0 8px 30px rgba(0,0,0,0.12);
            width:100%;
            max-width:420px;
            overflow:hidden;
        }
        .login-header{
            background:#1f2a44;
            color:white;
            padding:28px 30px;
            text-align:center;
        }
        .login-header h1{margin:0 0 4px;font-size:20px;font-weight:700;}
        .login-header p{margin:0;font-size:13px;opacity:0.75;}
        .login-body{padding:30px;}
        .login-body h3{margin:0 0 20px;font-size:16px;color:#333;text-align:center;}
        .form-group{margin-bottom:18px;}
        .form-group label{display:block;font-size:13px;font-weight:600;color:#555;margin-bottom:6px;}
        .form-group input{
            width:100%;padding:10px 12px;
            border:1px solid #ddd;border-radius:6px;
            font-size:14px;transition:border-color 0.2s;
        }
        .form-group input:focus{outline:none;border-color:#1f2a44;}
        .btn-login{
            width:100%;padding:11px;
            background:#1f2a44;color:white;
            border:none;border-radius:6px;
            font-size:15px;font-weight:600;
            cursor:pointer;transition:background 0.2s;
        }
        .btn-login:hover{background:#162036;}
        .error-msg{
            background:#f8d7da;color:#721c24;
            border:1px solid #f5c6cb;
            border-radius:6px;padding:10px 12px;
            font-size:13px;margin-bottom:16px;text-align:center;
        }
    </style>
</head>
<body>
<div class="login-wrapper">
    <div class="login-box">
        <div class="login-header">
            <h1>🎓 UG Document Verification</h1>
            <p>Staff Portal</p>
        </div>
        <div class="login-body">
            <h3>Sign in to your account</h3>
            <?php if ($error): ?>
                <div class="error-msg">✗ <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="Enter your email" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter your password" required>
                </div>
                <button type="submit" class="btn-login">Login</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
