<?php
declare(strict_types=1);

if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/sitemap.xml') {
    require dirname(__DIR__) . '/public/index.php';
    return true;
}

return false;
