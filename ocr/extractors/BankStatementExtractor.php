<?php

class BankStatementExtractor
{
    public static function extract(string $text): array
    {
        $fields = [
            'document_detected' => true,
            'account_type' => 'UNKNOWN',
            'bank_name' => null,
            'statement_months' => null,
            'is_nri_account' => false
        ];

        $text = strtoupper($text);

        // Detect NRE / NRO / FCNR
      
        if (preg_match('/\bNRE\b/', $text)) {
            $fields['account_type'] = 'NRE';
            $fields['is_nri_account'] = true;
        } 
        elseif (preg_match('/\bNRO\b/', $text)) {
            $fields['account_type'] = 'NRO';
            $fields['is_nri_account'] = true;
        } 
        elseif (preg_match('/\bFCNR\b/', $text)) {
            $fields['account_type'] = 'FCNR';
            $fields['is_nri_account'] = true;
        }
        elseif (preg_match('/POSB|DBS|ESAVINGS|SAVINGS\s*ACCOUNT|GENERAL\s*SAVINGS/', $text)) {
            $fields['account_type'] = 'SAVINGS';
            $fields['is_nri_account'] = false;
        }
        elseif (preg_match('/\bBDT\b/', $text)) {
            $fields['account_type'] = 'SAVINGS';
            $fields['is_nri_account'] = false;
        }

        // Detect Foreign Currency
        if (preg_match('/\bBDT\b/', $text)) {
            $fields['currency'] = 'BDT';
        } elseif (preg_match('/\bAED\b|\bUSD\b|\bEUR\b|\bGBP\b|\bSGD\b|S\$/', $text, $currencyMatch)) {
            $fields['currency'] = preg_match('/S\$|\bSGD\b/', $text) ? 'SGD' : $currencyMatch[0];
        }

        // Detect bank name
        if (preg_match('/POSB|DBS BANK/', $text, $m)) {
            $fields['bank_name'] = trim($m[0]);
        } elseif (preg_match('/CIBL|CITY BANK|DUTCH BANGLA|BRAC BANK|ISLAMI BANK|SONALI BANK|JANATA BANK/', $text, $m)) {
            $fields['bank_name'] = trim($m[0]);
        } elseif (preg_match('/CANARA BANK|STATE BANK OF INDIA|HDFC BANK|ICICI BANK|AXIS BANK|PUNJAB NATIONAL BANK|ABU DHABI BANK|FIRST ABU DHABI/', $text, $m)) {
            $fields['bank_name'] = trim($m[0]);
        }

        // Extract account number
        if (preg_match('/ACCOUNT\s*(?:NO|NUMBER)?[:\s]*([\d\-]{6,20})/', $text, $m)) {
            $fields['account_number'] = trim($m[1]);
        }

        // Extract statement period
        if (preg_match('/(?:FROM\s*DATE|STATEMENT\s*FROM)[:\s]*(\d{2}[\-\/](?:\d{2}|[A-Z]{3})[\-\/]\d{4})\s*(?:TO|TILL)\s*(?:DATE)?[:\s]*(\d{2}[\-\/](?:\d{2}|[A-Z]{3})[\-\/]\d{4})/', $text, $m)) {
            $start = strtotime(str_replace('-', ' ', $m[1]));
            $end   = strtotime(str_replace('-', ' ', $m[2]));
            if ($start && $end) {
                $months = round(($end - $start) / (30 * 24 * 60 * 60));
                $fields['statement_months'] = max(1, $months);
            }
        } elseif (preg_match('/(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})\s*(?:TO|-)\s*(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})/', $text, $m)) {
            $startDate = strtotime(str_replace('/', '-', $m[1]));
            $endDate = strtotime(str_replace('/', '-', $m[2]));
            if ($startDate && $endDate) {
                $months = round(($endDate - $startDate) / (30 * 24 * 60 * 60));
                $fields['statement_months'] = max(1, $months);
            }
        } elseif (preg_match('/(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC))\s*[-–]\s*(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC))/', $text, $m)) {
            $fields['statement_period'] = trim($m[1]) . ' - ' . trim($m[2]);
            $fields['statement_months'] = 3;
        }

        return $fields;
    }
}