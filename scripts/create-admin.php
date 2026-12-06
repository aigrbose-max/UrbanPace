<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

$name = trim((string) ($argv[1] ?? ''));
$email = mb_strtolower(trim((string) ($argv[2] ?? '')), 'UTF-8');
$password = getenv('URBANPACE_INITIAL_PASSWORD') ?: '';

if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/create-admin.php 'Admin name' admin@example.test\n");
    exit(1);
}
if (strlen($password) < 14 || strlen($password) > 72 || preg_match('/[\x00-\x1F\x7F]/', $password)) {
    fwrite(STDERR, "URBANPACE_INITIAL_PASSWORD must contain 14–72 bytes with no control characters.\n");
    exit(1);
}

$connection = db();
$query = $connection->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
try {
    $query->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        fwrite(STDERR, "An account already uses this email. Review its permissions in the admin panel.\n");
        exit(1);
    }
    throw $error;
}
echo "UrbanPace administrator created. Clear URBANPACE_INITIAL_PASSWORD.\n";
