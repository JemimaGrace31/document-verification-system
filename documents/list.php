<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/db_os.php';

if (!isset($_GET['reg_seq'])) {
    die("Application ID missing");
}

$reg_seq = (int) $_GET['reg_seq'];

$appStmt = $conn->prepare("SELECT reg_seq, app_name, cat_applied FROM registration WHERE reg_seq = :reg_seq");
$appStmt->execute(['reg_seq' => $reg_seq]);
$app = $appStmt->fetch(PDO::FETCH_ASSOC);

if (!$app) {
    $osStmt = $osConn->prepare("SELECT reg_seq, app_name, gender, dob, primary_email, primary_telno FROM registration WHERE reg_seq = :reg_seq");
    $osStmt->execute(['reg_seq' => $reg_seq]);
    $osApp = $osStmt->fetch(PDO::FETCH_ASSOC);

    if (!$osApp) die("Application not found");

    $conn->prepare("
        INSERT INTO registration (reg_seq, app_name, cat_applied, gender, dob, primary_email, primary_telno, password, nationality, country)
        VALUES (:reg_seq, :app_name, 106, :gender, :dob, :email, :telno, 'OS_IMPORT', :nationality, 'INDIA')
        ON CONFLICT (reg_seq) DO NOTHING
    ")->execute([
        'reg_seq' => $osApp['reg_seq'], 'app_name' => $osApp['app_name'],
        'gender' => $osApp['gender'], 'dob' => $osApp['dob'],
        'email' => $osApp['primary_email'], 'telno' => $osApp['primary_telno'], 'nationality' => 1,
    ]);

    $conn->prepare("
        INSERT INTO application_verification (reg_seq, verification_status)
        VALUES (:reg_seq, 'PENDING') ON CONFLICT (reg_seq) DO NOTHING
    ")->execute(['reg_seq' => $osApp['reg_seq']]);

    $app = ['reg_seq' => $osApp['reg_seq'], 'app_name' => $osApp['app_name'], 'cat_applied' => 106];
}

$docStmt = $conn->prepare("
    SELECT d.document_id, d.document_type, d.file_path, d.upload_status, d.ocr_status, d.verification_status, o.ocr_id
    FROM uploaded_documents d
    LEFT JOIN ocr_extracted_data o ON o.document_id = d.document_id
    WHERE d.reg_seq = :reg_seq
");
$docStmt->execute(['reg_seq' => $reg_seq]);
$documents = $docStmt->fetchAll(PDO::FETCH_ASSOC);

$needOcr = false;
foreach ($documents as $doc) {
    if (empty($doc['ocr_id'])) { $needOcr = true; break; }
}

$firstDocId = null;
foreach ($documents as $doc) {
    if (!empty($doc['ocr_id'])) { $firstDocId = $doc['document_id']; break; }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Uploaded Documents</title>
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
        .container{max-width:1000px;margin:24px auto;padding:0 20px;}
        .page-title{font-size:20px;font-weight:700;color:#1f2a44;margin:0 0 18px;}

        .info-card{
            background:white;border-radius:10px;
            padding:16px 20px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;
        }
        .info-card .details p{margin:3px 0;font-size:13px;color:#555;}
        .info-card .details p strong{color:#333;}

        .action-banner{
            background:white;border-radius:10px;
            padding:16px 20px;margin-bottom:16px;
            box-shadow:0 2px 8px rgba(0,0,0,0.07);
            display:flex;align-items:center;gap:14px;
        }
        .btn-ocr{
            padding:10px 22px;background:#28a745;color:white;
            border-radius:6px;text-decoration:none;font-size:14px;font-weight:600;
        }
        .btn-ocr:hover{background:#218838;}
        .btn-proceed{
            padding:10px 22px;background:#007bff;color:white;
            border-radius:6px;text-decoration:none;font-size:14px;font-weight:600;
        }
        .btn-proceed:hover{background:#0056b3;}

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
        .empty-row td{text-align:center;color:#999;padding:30px;}

        .badge{padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600;}
        .badge-success{background:#d4edda;color:#155724;}
        .badge-pending{background:#fff3cd;color:#856404;}
        .badge-info{background:#cce5ff;color:#004085;}

        .btn-view{
            padding:5px 12px;background:#6c757d;color:white;
            border-radius:5px;text-decoration:none;font-size:12px;margin-right:4px;
        }
        .btn-view:hover{background:#545b62;}
        .btn-ocr-view{
            padding:5px 12px;background:#1f2a44;color:white;
            border-radius:5px;text-decoration:none;font-size:12px;
        }
        .btn-ocr-view:hover{background:#162036;}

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

    <p class="page-title">📁 Uploaded Documents</p>

    <!-- APPLICANT INFO -->
    <div class="info-card">
        <div class="details">
            <p><strong>Application ID:</strong> <?= htmlspecialchars($app['reg_seq']) ?></p>
            <p><strong>Applicant Name:</strong> <?= htmlspecialchars($app['app_name']) ?></p>
            <p><strong>Category:</strong> <?= htmlspecialchars($app['cat_applied']) ?></p>
        </div>
        <a href="../applications/list.php" class="back-link">← Back to Applications</a>
    </div>

    <!-- ACTION BANNER -->
    <?php if ($needOcr): ?>
        <div class="action-banner">
            <span style="font-size:22px;">⚙️</span>
            <div>
                <strong style="font-size:14px;">OCR Processing Required</strong>
                <p style="margin:2px 0 0;font-size:12px;color:#666;">Some documents have not been processed yet.</p>
            </div>
            <a href="../ocr/run_ocr_batch.php?reg_seq=<?= $reg_seq ?>" class="btn-ocr" style="margin-left:auto;">
                ▶ Run OCR on All Documents
            </a>
        </div>
    <?php elseif ($firstDocId): ?>
        <div class="action-banner">
            <span style="font-size:22px;">✅</span>
            <div>
                <strong style="font-size:14px;">All Documents Processed</strong>
                <p style="margin:2px 0 0;font-size:12px;color:#666;">Ready to proceed to verification.</p>
            </div>
            <a href="../verification/review.php?reg_seq=<?= $reg_seq ?>" class="btn-proceed" style="margin-left:auto;">
                → Proceed to Verification
            </a>
        </div>
    <?php endif; ?>

    <!-- DOCUMENTS TABLE -->
    <div class="table-card">
        <table>
            <tr>
                <th>Document Type</th>
                <th>File</th>
                <th>Upload Status</th>
                <th>OCR Status</th>
                <th>Actions</th>
            </tr>
            <?php if (!empty($documents)): ?>
                <?php foreach ($documents as $doc): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($doc['document_type']) ?></strong></td>
                    <td>
                        <a href="/ug_doc_verification/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank"
                           style="color:#007bff;font-size:12px;">
                            <?= htmlspecialchars(basename($doc['file_path'])) ?>
                        </a>
                    </td>
                    <td>
                        <span class="badge badge-success"><?= htmlspecialchars($doc['upload_status']) ?></span>
                    </td>
                    <td>
                        <?php $ocrStatus = $doc['ocr_status'] ?? 'PENDING'; ?>
                        <span class="badge <?= $ocrStatus === 'DONE' ? 'badge-info' : 'badge-pending' ?>">
                            <?= htmlspecialchars($ocrStatus) ?>
                        </span>
                    </td>
                    <td>
                        <a href="/ug_doc_verification/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="btn-view">
                            View
                        </a>
                        <?php if (!empty($doc['ocr_id'])): ?>
                            <a href="../ocr/view.php?document_id=<?= $doc['document_id'] ?>&reg_seq=<?= $reg_seq ?>" class="btn-ocr-view">
                                OCR Data
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr class="empty-row"><td colspan="5">No documents uploaded</td></tr>
            <?php endif; ?>
        </table>
    </div>

    <a href="../applications/list.php" class="back-link">← Back to Applications</a>

</div>
</body>
</html>
