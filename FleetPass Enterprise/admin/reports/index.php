<?php
$projectRoot = __DIR__;
while (!is_file($projectRoot . DIRECTORY_SEPARATOR . 'database.sql')) {
    $parent = dirname($projectRoot);
    if ($parent === $projectRoot) {
        http_response_code(500);
        exit('Folder proyek FleetPass tidak ditemukan.');
    }
    $projectRoot = $parent;
}
require $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'page.php';