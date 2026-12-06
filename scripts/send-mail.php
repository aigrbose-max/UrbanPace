<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

if (in_array('--retry-failed', $argv, true)) {
    db()->exec("UPDATE notifications SET status = 'pending' WHERE status = 'failed'");
}
echo 'Delivered to the local test mailbox: ' . dispatch_notifications() . "\n";
