<?php
/**
 * includes/path_helper.php
 * Dynamically works out the site's web root so redirect paths never
 * hardcode a folder name like "/vehicle-for-you/" — the project can be
 * installed in any folder (or web root) on any host and this still works.
 */

if (!function_exists('getWebRoot')) {
    function getWebRoot(): string
    {
        $projectRoot  = dirname(__DIR__); // filesystem path to the project's root folder
        $documentRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        $webRoot      = str_replace('\\', '/', $projectRoot);

        if ($documentRoot !== '' && str_starts_with($webRoot, $documentRoot)) {
            return substr($webRoot, strlen($documentRoot));
        }

        return '';
    }
}
