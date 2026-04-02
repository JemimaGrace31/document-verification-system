<?php

function runOsRules(array $allDocuments): array
{
    $flags = [];

    // Mandatory Documents
    $mandatoryDocs = [
        'SCHOOL TC'            => 'TC / Migration certificate',
        'NATIVITY_CERTIFICATE' => 'Nativity / Aadhaar card'
    ];

    foreach ($mandatoryDocs as $docType => $label) {
        if (!isset($allDocuments[$docType]) && !isset($allDocuments['SCHOOL_TC'])) {
            $flags[] = [
                'type'    => 'CRITICAL',
                'message' => "Missing mandatory document: $label"
            ];
        }
    }

    // Nativity / Aadhaar - State must NOT be Tamil Nadu
    $natDoc = $allDocuments['NATIVITY_CERTIFICATE'] ?? $allDocuments['nativity_certificate'] ?? null;
    if ($natDoc) {
        $cert = isset($natDoc[0]) ? $natDoc[0] : $natDoc;
        if (!empty($cert['state'])) {
            $state = strtoupper($cert['state']);
            if (strpos($state, 'TAMIL NADU') !== false || strpos($state, 'TAMILNADU') !== false) {
                $flags[] = [
                    'type'    => 'CRITICAL',
                    'message' => 'Candidate must not be a native of Tamil Nadu (OS category)'
                ];
            }
        } else {
            $flags[] = [
                'type'    => 'WARNING',
                'message' => 'State could not be extracted from Nativity/Aadhaar - manual verification required'
            ];
        }
    }

    return $flags;
}
