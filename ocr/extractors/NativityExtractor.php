<?php

class NativityExtractor
{
    public static function extract(string $text): array
    {
        $fields = ['document_detected' => true];
        $text = strtoupper($text);
        $text = preg_replace('/\s+/', ' ', $text);

        // Detect if Aadhaar or Nativity Certificate
        if (preg_match('/UNIQUE IDENTIFICATION AUTHORITY|AADHAAR|YOUR AADHAAR/', $text)) {
            $fields['document_type'] = 'AADHAAR';
        } else {
            $fields['document_type'] = 'NATIVITY_CERTIFICATE';
        }

        // Extract State
        if (preg_match('/STATE\s*[:\-]?\s*([A-Z][A-Z\s]{3,40})(?:,|\s*PIN|\s*BELONGS|$)/', $text, $m)) {
            $fields['state'] = trim($m[1]);
        } elseif (preg_match('/OF\s+THE\s+STATE\s+([A-Z][A-Z\s]{3,40})(?:\.|,|$)/', $text, $m)) {
            $fields['state'] = trim($m[1]);
        }

        return $fields;
    }
}
