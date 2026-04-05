<?php
require_once __DIR__ . '/rule_helpers.php';

function runAcademicRules(array $allDocuments): array
{
    $flags = [];

    // Mandatory Documents 
    $mandatoryDocs = [
        '10th Marksheet' => ['TENTH_MARKSHEET', 'SSLC', 'SSLC_MARKSHEET', '10TH MARKSHEET', '10TH_MARKSHEET'],
        '12th Marksheet' => ['HSC_MARKSHEET', 'HSC', '12TH MARKSHEET', '12TH_MARKSHEET', 'TWELFTH_MARKSHEET']
    ];

    foreach ($mandatoryDocs as $label => $variations) {
        if (!findAcademicDocument($allDocuments, $variations)) {
            $flags[] = [
                'type' => 'CRITICAL',
                'message' => "$label is mandatory"
            ];
        }
    }

    $hscDoc = findAcademicDocument($allDocuments, ['HSC_MARKSHEET', 'HSC', '12TH MARKSHEET', '12TH_MARKSHEET', 'TWELFTH_MARKSHEET']);
    $tenthDoc = findAcademicDocument($allDocuments, ['TENTH_MARKSHEET', 'SSLC', 'SSLC_MARKSHEET', '10TH MARKSHEET', '10TH_MARKSHEET']);

    // Qualifying Exam Passed
    if ($hscDoc && !empty($hscDoc['result'])) {
        if (strtoupper($hscDoc['result']) !== 'PASS') {
            $flags[] = [
                'type' => 'CRITICAL',
                'message' => 'Candidate has not passed the qualifying examination'
            ];
        }
    }

    // PCM Marks
    if ($hscDoc && !empty($hscDoc['pcm_marks'])) {
        if (!empty($hscDoc['pcm_percentage'])) {
            $pcmPct = $hscDoc['pcm_percentage'];
            if ($pcmPct < 45) {
                $flags[] = [
                    'type' => 'CRITICAL',
                    'message' => "PCM percentage is {$pcmPct}% (Minimum required: 45%)"
                ];
            }
        }
    }

    return $flags;
}
