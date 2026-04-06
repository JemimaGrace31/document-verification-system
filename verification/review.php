<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once __DIR__ . '/../auth/check_login.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/db_os.php';
require_once __DIR__ . '/../rules/nri_rules.php';
require_once __DIR__ . '/../rules/ciwgc_rules.php';
require_once __DIR__ . '/../rules/foreign_rules.php';
require_once __DIR__ . '/../rules/academic_rules.php';
require_once __DIR__ . '/../rules/os_rules.php';

function ensureApplicantInNri($conn, $osConn, $reg_seq) {
    // Check if already in NRI DB
    $check = $conn->prepare("SELECT 1 FROM registration WHERE reg_seq = :seq");
    $check->execute(['seq' => $reg_seq]);
    if ($check->fetch()) return true;

    // Fetch from OS DB
    $stmt = $osConn->prepare("SELECT reg_seq, app_name, gender, dob, primary_email, primary_telno FROM registration WHERE reg_seq = :seq");
    $stmt->execute(['seq' => $reg_seq]);
    $osApp = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$osApp) return false;

    // Insert into NRI DB
    $conn->prepare("
        INSERT INTO registration (reg_seq, app_name, cat_applied, gender, dob, primary_email, primary_telno, password, nationality, country)
        VALUES (:reg_seq, :app_name, 106, :gender, :dob, :email, :telno, 'OS_IMPORT', 1, 'INDIA')
        ON CONFLICT (reg_seq) DO NOTHING
    ")->execute([
        'reg_seq'  => $osApp['reg_seq'],
        'app_name' => $osApp['app_name'],
        'gender'   => $osApp['gender'],
        'dob'      => $osApp['dob'],
        'email'    => $osApp['primary_email'],
        'telno'    => $osApp['primary_telno'],
    ]);

    // Insert into application_verification
    $conn->prepare("
        INSERT INTO application_verification (reg_seq, verification_status)
        VALUES (:reg_seq, 'PENDING')
        ON CONFLICT (reg_seq) DO NOTHING
    ")->execute(['reg_seq' => $osApp['reg_seq']]);

    return true;
}


if (!isset($_GET['reg_seq'])) {
    die("Invalid navigation: missing reg_seq");
}

$reg_seq = (int) $_GET['reg_seq'];

$selectedDocId = isset($_GET['document_id']) ? (int)$_GET['document_id'] : null;

// Get current user role and ID
$userRole = $_SESSION['role'] ?? 'VERIFIER';
$userId = $_SESSION['staff_id'] ?? null;

//FETCH APPLICANT & VERIFICATION STATUS
$stmt = $conn->prepare("
    SELECT app_name, cat_applied
    FROM registration
    WHERE reg_seq = :seq
");
$stmt->execute(['seq' => $reg_seq]);
$applicant = $stmt->fetch(PDO::FETCH_ASSOC);

// If not in NRI DB, try OS DB and auto-insert
if (!$applicant) {
    $ok = ensureApplicantInNri($conn, $osConn, $reg_seq);
    if (!$ok) die("Application not found");

    $stmt = $conn->prepare("SELECT app_name, cat_applied FROM registration WHERE reg_seq = :seq");
    $stmt->execute(['seq' => $reg_seq]);
    $applicant = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$applicant) {
    die("Application not found");
}

// 🔥 STEP 3: Fetch verification (ALWAYS from NRI DB)
$stmt = $conn->prepare("
    SELECT verification_status, assigned_verifier, verifier_decision, admin_decision
    FROM application_verification
    WHERE reg_seq = :seq
");
$stmt->execute(['seq' => $reg_seq]);
$verification = $stmt->fetch(PDO::FETCH_ASSOC);

// If not exists → create
if (!$verification) {
    $stmt = $conn->prepare("
        INSERT INTO application_verification (reg_seq)
        VALUES (:seq)
        ON CONFLICT (reg_seq) DO NOTHING
    ");
    $stmt->execute(['seq' => $reg_seq]);

    $verification = [
        'verification_status' => 'PENDING',
        'assigned_verifier' => null,
        'verifier_decision' => null,
        'admin_decision' => null
    ];
}

// Merge both
$applicant = array_merge($applicant, $verification);

//ACCESS CONTROL: Verifiers can only see their assigned categories

if ($userRole !== 'ADMIN') {
    $stmt = $conn->prepare("
        SELECT 1 FROM category_verifier 
        WHERE cat_code = :cat AND staff_id = :staff
    ");
    $stmt->execute(['cat' => $applicant['cat_applied'], 'staff' => $userId]);
    
    if (!$stmt->fetch()) {
        die("Access denied: You are not assigned to this category");
    }
}

//FETCH ALL DOCUMENTS

$stmt = $conn->prepare("
    SELECT 
        d.document_id,
        d.document_type,
        d.file_path,
        o.extracted_fields
    FROM uploaded_documents d
    LEFT JOIN ocr_extracted_data o 
        ON o.document_id = d.document_id
    WHERE d.reg_seq = :seq
    ORDER BY d.document_type
");
$stmt->execute(['seq' => $reg_seq]);
$allDocs = $stmt->fetchAll(PDO::FETCH_ASSOC);

//GROUP DOCUMENTS FOR RULE ENGINE

$allDocuments = [];

foreach ($allDocs as $doc) {
    $fields = json_decode($doc['extracted_fields'] ?? '{}', true) ?? [];

    // Map uploaded document type to rule engine key
    $mappedType = ($doc['document_type'] === 'TENTH_MARKSHEET') ? '10TH MARKSHEET' :
                  (($doc['document_type'] === 'HSC_MARKSHEET') ? '12TH MARKSHEET' : $doc['document_type']);

    // Always register the document exists under its uploaded slot
    $allDocuments[$mappedType] = [];

    if (empty($fields) || (isset($fields['note']) && $fields['note'] === 'No data extracted')) {
        continue;
    }

    foreach ($fields as $ocrKey => $value) {
        if (!is_array($value)) continue;

        // Keep as array of documents [{...}] — do NOT unwrap
        $data = (isset($value[0]) && is_array($value[0])) ? $value : [$value];

        if ($ocrKey === 'MARKSHEET') {
            $allDocuments[$mappedType] = $data;
            // Strip PCM marks from 10th marksheet — only needed from 12th
            if ($mappedType === '10TH MARKSHEET') {
                foreach ($allDocuments[$mappedType] as &$entry) {
                    unset($entry['pcm_marks'], $entry['pcm_total'], $entry['pcm_percentage']);
                }
                unset($entry);
            }
        } else {
            $allDocuments[$ocrKey] = $data;
            $allDocuments[$mappedType] = $data;
            // If OCI/PIO card uploaded in VISA slot, also register under its detected key
            if (in_array($ocrKey, ['OCI CARD', 'PIO CARD']) && $mappedType === 'VISA') {
                $allDocuments[$ocrKey] = $data;
            }
        }
    }
}

//RUN RULE ENGINE

$flags = [];

if ((int)$applicant['cat_applied'] === 102) {
    $flags = runNriRules($allDocuments);
}
if ((int)$applicant['cat_applied'] === 101) {
    $flags = runCiwgcRules($allDocuments);
}
if ((int)$applicant['cat_applied'] === 103 || (int)$applicant['cat_applied'] === 105) {
    $flags = runForeignRules($allDocuments);
}
if ((int)$applicant['cat_applied'] === 106) {
    $flags = runOsRules($allDocuments);
}

$academicFlags = runAcademicRules($allDocuments);
$allFlags = array_merge($flags, $academicFlags);

/* STORE FLAGS IN DATABASE */

foreach ($allFlags as $flag) {

    $severity = ($flag['type'] === 'CRITICAL') ? 'HIGH' : 'MEDIUM';

    $stmt = $conn->prepare("
        INSERT INTO verification_flags (reg_seq, flag_type, severity, description)
        SELECT :seq, 'RULE_ENGINE', :severity, :desc
        WHERE NOT EXISTS (
            SELECT 1 FROM verification_flags
            WHERE reg_seq = :seq
            AND description = :desc
        )
    ");

    $stmt->execute([
        'seq' => $reg_seq,
        'severity' => $severity,
        'desc' => $flag['message']
    ]);
}

/* FETCH FLAGS FROM DATABASE */
$stmt = $conn->prepare("
SELECT *
FROM verification_flags
WHERE reg_seq = :seq
ORDER BY severity DESC, verifier_status ASC
");

$stmt->execute(['seq'=>$reg_seq]);
$dbFlags = $stmt->fetchAll(PDO::FETCH_ASSOC);


//FETCH SELECTED DOCUMENT

$selectedDoc = null;

if ($selectedDocId) {
    $stmt = $conn->prepare("
        SELECT d.document_type, d.file_path, o.extracted_fields
        FROM uploaded_documents d
        LEFT JOIN ocr_extracted_data o 
            ON o.document_id = d.document_id
        WHERE d.document_id = :id
    ");
    $stmt->execute(['id' => $selectedDocId]);
    $selectedDoc = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Application Verification</title>
    <link rel="stylesheet" href="/ug_doc_verification/assets/css/style.css">
    <style>
        *{box-sizing:border-box;}
        html,body{height:100%;margin:0;padding:0;font-family:Arial,sans-serif;background:#f4f6fb;overflow:hidden;}
        #page-wrap{display:flex;flex-direction:column;height:100vh;padding:10px;gap:8px;}

        .header-section{background:white;padding:14px 20px;border-radius:10px;box-shadow:0 2px 10px rgba(0,0,0,0.08);flex-shrink:0;}
        .header-section h2{margin:0 0 6px;font-size:18px;color:#333;}
        .header-section p{margin:3px 0;font-size:13px;color:#555;}

        .main-layout{display:grid;grid-template-columns:190px 390px 1fr;gap:10px;flex:1;min-height:0;}

        .left-sidebar{overflow-y:auto;height:100%;}
        .doc-list{background:white;border-radius:8px;padding:10px;box-shadow:0 2px 8px rgba(0,0,0,0.08);}
        .doc-list h3{margin:0 0 8px;font-size:13px;}
        .doc-list a{display:block;padding:7px 9px;margin-bottom:3px;text-decoration:none;border-radius:5px;color:#333;font-size:12px;}
        .doc-list a:hover{background:#eef3ff;}
        .doc-list a.active{background:#007bff;color:white;}

        .middle-panel{display:flex;flex-direction:column;gap:8px;overflow-y:auto;height:100%;}
        .ocr-section,.flags-section,.decision-form{background:white;border-radius:8px;padding:10px;box-shadow:0 2px 8px rgba(0,0,0,0.08);flex-shrink:0;}
        .ocr-section h4,.flags-section h4{margin:0 0 6px;font-size:13px;}
        .ocr-section pre{background:#1e1e1e;color:#00ff9d;padding:8px;border-radius:5px;font-size:11px;max-height:180px;overflow:auto;margin:0;}
        .flag-item{padding:7px;margin:5px 0;border-radius:5px;background:#f8f9fa;font-size:12px;}
        .flag-resolved{background:#f0fff4;border-left:3px solid #28a745;opacity:0.75;}
        .decision-form{border-left:4px solid #007bff;}
        .decision-form h3{margin:0 0 6px;font-size:13px;}
        .decision-form button{background:#007bff;color:white;padding:6px 16px;border:none;border-radius:5px;font-size:12px;cursor:pointer;}
        .decision-form button:hover{background:#0056b3;}
        .decision-form textarea{width:100%;font-size:12px;}

        .right-viewer{height:100%;}
        .viewer-box{background:white;border-radius:8px;padding:10px;box-shadow:0 2px 8px rgba(0,0,0,0.08);display:flex;flex-direction:column;height:100%;}
        .viewer-box h4{margin:0 0 6px;font-size:13px;flex-shrink:0;}
        .viewer-box iframe{flex:1;width:100%;border:none;min-height:0;}
        .viewer-box img{flex:1;width:100%;object-fit:contain;min-height:0;}
    </style>
</head>
<body>
<div id="page-wrap">

<!-- HEADER -->
<div class="header-section">
    <div style="display:flex;justify-content:space-between;align-items:center;">
        <div>
            <h2>Application Verification</h2>
            <p><strong>Applicant:</strong> <?= htmlspecialchars($applicant['app_name']) ?></p>
            <p><strong>Category:</strong> <?= htmlspecialchars($applicant['cat_applied']) ?></p>
            <p><strong>Application ID:</strong> <?= $reg_seq ?></p>
        </div>
        <a href="../applications/list.php?search=<?= $reg_seq ?>&category=<?= $applicant['cat_applied'] ?>"
           style="padding:10px 20px;background:#6c757d;color:white;text-decoration:none;border-radius:5px;font-size:13px;">
            ← Back to Applicants List
        </a>
    </div>
</div>

<!-- MAIN LAYOUT -->
<div class="main-layout">

    <!-- LEFT: DOCUMENT LIST -->
    <div class="left-sidebar">
        <div class="doc-list">
            <h3>📄 Documents</h3>
            <?php foreach ($allDocs as $doc): ?>
                <a href="review.php?reg_seq=<?= $reg_seq ?>&document_id=<?= $doc['document_id'] ?>"
                   class="<?= ($selectedDocId == $doc['document_id']) ? 'active' : '' ?>">
                    <?= htmlspecialchars($doc['document_type']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- MIDDLE: OCR + FLAGS + DECISION -->
    <div class="middle-panel">

        <!-- OCR DATA -->
        <div class="ocr-section">
            <h4>📝 OCR Extracted Data</h4>
            <?php $ocr = json_decode($selectedDoc['extracted_fields'] ?? '{}', true) ?? []; ?>
            <?php if (!empty($ocr)): ?>
                <pre><?= htmlspecialchars(json_encode($ocr, JSON_PRETTY_PRINT)) ?></pre>
            <?php else: ?>
                <p style="color:#dc3545;margin:0;">⚠️ OCR data not available</p>
            <?php endif; ?>
        </div>

        <!-- VALIDATION REPORT -->
        <div class="flags-section">
            <h4>Validation Report</h4>
            <?php if (empty($dbFlags)): ?>
                <p style="color:green;font-weight:bold;margin:0;">✓ All validation checks passed</p>
            <?php else: ?>
                <?php foreach ($dbFlags as $flag): ?>
                <?php $resolved = $flag['verifier_status'] === 'RESOLVED'; ?>
                <div class="flag-item <?= $resolved ? 'flag-resolved' : '' ?>" id="flag-<?= $flag['flag_id'] ?>">
                    <strong>
                        <?= $flag['severity'] === 'HIGH' ? '🔴' : '⚠️' ?>
                        <?= htmlspecialchars($flag['description']) ?>
                        <?php if ($resolved): ?>
                            <span style="font-size:11px;color:#28a745;margin-left:6px;">✓ Resolved</span>
                        <?php endif; ?>
                    </strong>
                    <?php if ($flag['verifier_remark']): ?>
                        <div style="font-size:11px;color:#666;margin-top:3px;">📝 <?= htmlspecialchars($flag['verifier_remark']) ?></div>
                    <?php endif; ?>
                    <div style="margin-top:5px;display:flex;gap:5px;flex-wrap:wrap;">
                        <select id="status-<?= $flag['flag_id'] ?>" style="font-size:12px;">
                            <option value="OPEN" <?= $flag['verifier_status'] === 'OPEN' ? 'selected' : '' ?>>Open</option>
                            <option value="RESOLVED" <?= $flag['verifier_status'] === 'RESOLVED' ? 'selected' : '' ?>>Resolved</option>
                        </select>
                        <input type="text" id="remark-<?= $flag['flag_id'] ?>" placeholder="Remark" value="<?= htmlspecialchars($flag['verifier_remark'] ?? '') ?>" style="flex:1;font-size:12px;">
                        <button onclick="updateFlag(<?= $flag['flag_id'] ?>)" style="font-size:12px;padding:3px 10px;background:#007bff;color:white;border:none;border-radius:4px;cursor:pointer;">Update</button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- DECISION FORM -->
        <div class="decision-form">
            <?php if ($userRole === 'ADMIN'): ?>
                <h3>Admin Decision</h3>
                <?php if ($applicant['verification_status'] === 'VERIFIED'): ?>
                    <p style="color:green;margin:0 0 6px;">✓ Verified by staff</p>
                <?php endif; ?>
                <form method="post" action="submit_decision.php">
                    <input type="hidden" name="reg_seq" value="<?= $reg_seq ?>">
                    <input type="hidden" name="action" value="admin_decision">
                    <label><input type="radio" name="decision" value="APPROVED" required> <strong>Approve</strong></label>&nbsp;&nbsp;
                    <label><input type="radio" name="decision" value="RECLARIFICATION"> <strong>Re-clarification</strong></label><br><br>
                    <textarea name="remarks" rows="2" placeholder="Remarks (required for re-clarification, optional for approval)"></textarea><br><br>
                    <button type="submit" style="background:#28a745;">Submit Decision</button>
                </form>
            <?php else: ?>
                <h3>Verifier Action</h3>
                <?php if ($applicant['verification_status'] === 'VERIFIED'): ?>
                    <p style="color:green;font-weight:bold;margin:0;">✓ Marked as VERIFIED</p>
                <?php else: ?>
                    <form method="post" action="submit_decision.php">
                        <input type="hidden" name="reg_seq" value="<?= $reg_seq ?>">
                        <input type="hidden" name="action" value="mark_verified">
                        <button type="submit">✓ Mark as Verified</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    </div>

    <!-- RIGHT: DOCUMENT VIEWER -->
    <div class="right-viewer">
        <?php if ($selectedDoc): ?>
            <div class="viewer-box">
                <h4><?= htmlspecialchars($selectedDoc['document_type']) ?></h4>
                <?php if (preg_match('/\.pdf$/i', $selectedDoc['file_path'])): ?>
                    <iframe src="/ug_doc_verification/<?= htmlspecialchars($selectedDoc['file_path']) ?>"></iframe>
                <?php else: ?>
                    <img src="/ug_doc_verification/<?= htmlspecialchars($selectedDoc['file_path']) ?>">
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="viewer-box">
                <p style="text-align:center;color:#6c757d;padding:50px;">← Select a document from the list</p>
            </div>
        <?php endif; ?>
    </div>

</div><!-- end main-layout -->
</div><!-- end page-wrap -->

<script>
async function updateFlag(flagId) {
    const status = document.getElementById('status-' + flagId).value;
    const remark = document.getElementById('remark-' + flagId).value;
    const item   = document.getElementById('flag-' + flagId);

    const res  = await fetch('update_flag.php', {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: `flag_id=${flagId}&status=${encodeURIComponent(status)}&remark=${encodeURIComponent(remark)}`
    });
    const data = await res.json();

    if (data.ok) {
        if (status === 'RESOLVED') {
            item.classList.add('flag-resolved');
            const badge = item.querySelector('.resolved-badge');
            if (!badge) {
                item.querySelector('strong').insertAdjacentHTML('beforeend', ' <span class="resolved-badge" style="font-size:11px;color:#28a745;margin-left:6px;">✓ Resolved</span>');
            }
        } else {
            item.classList.remove('flag-resolved');
            const badge = item.querySelector('.resolved-badge');
            if (badge) badge.remove();
        }
    }
}
</script>
</body>
</html>
