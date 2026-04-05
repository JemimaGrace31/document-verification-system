<?php

if (!function_exists('findDocument')) {
    function findDocument(array $allDocuments, array $variations) {
        foreach ($variations as $key) {
            if (array_key_exists($key, $allDocuments)) {
                return $allDocuments[$key] ?: null;
            }
        }
        return null;
    }
}

if (!function_exists('findAcademicDocument')) {
    function findAcademicDocument(array $allDocuments, array $variations) {
        return findDocument($allDocuments, $variations);
    }
}
