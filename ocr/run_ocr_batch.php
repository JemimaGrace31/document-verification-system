<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(300);

session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';

if (!isset($_GET['reg_seq'])) {
    die("Application ID missing");
}

$reg_seq = (int) $_GET['reg_seq'];

$stmt = $conn->prepare("
    SELECT d.document_id, d.document_type
    FROM uploaded_documents d
    LEFT JOIN ocr_extracted_data o ON o.document_id = d.document_id
    WHERE d.reg_seq = :seq AND o.ocr_id IS NULL
");
$stmt->execute(['seq' => $reg_seq]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($documents)) {
    header("Location: ../verification/review.php?document_id=1&reg_seq=$reg_seq");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Processing Documents</title>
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
        .container{max-width:620px;margin:40px auto;padding:0 20px;}
        .process-card{
            background:white;border-radius:10px;
            padding:28px;
            box-shadow:0 2px 10px rgba(0,0,0,0.08);
        }
        .process-card h3{margin:0 0 6px;font-size:17px;color:#1f2a44;}
        .process-card p{margin:0 0 20px;font-size:13px;color:#888;}

        /* Progress bar */
        .progress-wrap{background:#f0f2f8;border-radius:20px;height:10px;margin-bottom:20px;overflow:hidden;}
        .progress-bar{height:100%;width:0%;background:#1f2a44;border-radius:20px;transition:width 0.4s ease;}

        .progress-item{
            padding:10px 14px;margin:8px 0;
            border-radius:8px;background:#f8f9fa;
            border-left:4px solid #dee2e6;
            font-size:13px;color:#555;
            display:flex;align-items:center;gap:10px;
            transition:all 0.3s;
        }
        .progress-item.processing{background:#fff8e1;border-left-color:#ffc107;color:#856404;}
        .progress-item.success{background:#f0fff4;border-left-color:#28a745;color:#155724;}
        .progress-item.error{background:#fff5f5;border-left-color:#dc3545;color:#721c24;}
        .progress-item .icon{font-size:16px;flex-shrink:0;}

        .complete-box{
            display:none;margin-top:20px;
            background:#f0fff4;border:1px solid #c3e6cb;
            border-radius:8px;padding:14px 18px;
            text-align:center;
        }
        .complete-box p{margin:0;font-size:14px;color:#155724;font-weight:600;}
        .complete-box span{font-size:12px;color:#888;}
    </style>
</head>
<body>

<header>
    <h2>🎓 UG Document Verification</h2>
</header>

<div class="container">
    <div class="process-card">
        <h3>⚙️ Processing Documents</h3>
        <p>Please wait while OCR is running on all documents for Application #<?= $reg_seq ?>...</p>

        <div class="progress-wrap">
            <div class="progress-bar" id="progress-bar"></div>
        </div>

        <div id="progress">
            <?php foreach ($documents as $doc): ?>
                <div class="progress-item" id="doc-<?= $doc['document_id'] ?>">
                    <span class="icon">⏳</span>
                    <?= htmlspecialchars($doc['document_type']) ?> — Waiting...
                </div>
            <?php endforeach; ?>
        </div>

        <div class="complete-box" id="complete">
            <p>✓ All documents processed!</p>
            <span>Redirecting to verification...</span>
        </div>
    </div>
</div>

<script>
const documents = <?= json_encode($documents) ?>;
const regSeq = <?= $reg_seq ?>;
let currentIndex = 0;

function updateProgressBar() {
    const pct = Math.round((currentIndex / documents.length) * 100);
    document.getElementById('progress-bar').style.width = pct + '%';
}

async function processNext() {
    if (currentIndex >= documents.length) {
        document.getElementById('progress-bar').style.width = '100%';
        document.getElementById('complete').style.display = 'block';
        setTimeout(() => {
            window.location.href = '../verification/review.php?reg_seq=' + regSeq;
        }, 2000);
        return;
    }

    const doc = documents[currentIndex];
    const element = document.getElementById('doc-' + doc.document_id);

    element.className = 'progress-item processing';
    element.innerHTML = '<span class="icon">⏳</span>' + doc.document_type + ' — Processing...';

    try {
        await fetch('run_ocr.php?document_id=' + doc.document_id + '&batch=1');
        element.className = 'progress-item success';
        element.innerHTML = '<span class="icon">✓</span>' + doc.document_type + ' — Complete';
    } catch (error) {
        element.className = 'progress-item error';
        element.innerHTML = '<span class="icon">✗</span>' + doc.document_type + ' — Failed';
    }

    currentIndex++;
    updateProgressBar();
    processNext();
}

processNext();
</script>

</body>
</html>
