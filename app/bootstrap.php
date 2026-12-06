<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message, $status);
    }
}

function setting(string $name, mixed $default = null): mixed
{
    static $config;
    if ($config === null) {
        $path = getenv('APP_LOCAL_CONFIG') ?: APP_ROOT . '/storage/local.php';
        $config = is_file($path) ? require $path : [];
    }
    $environment = getenv($name);
    return $environment === false ? ($config[$name] ?? $default) : $environment;
}

date_default_timezone_set((string) setting('APP_TIMEZONE', 'Europe/Moscow'));

function storage_dir(): string
{
    return rtrim((string) setting('APP_STORAGE_DIR', APP_ROOT . '/storage'), '/\\');
}

function secure_dir(string $path): void
{
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Не удалось создать служебный каталог.');
    }
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $sessionPath = storage_dir() . '/sessions';
    secure_dir($sessionPath);
    session_save_path($sessionPath);
    session_name('urbanpace_session');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'path' => rtrim((string) setting('APP_BASE_PATH', ''), '/') . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $connection;
    if ($connection === null) {
        $connection = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                setting('DB_HOST', '127.0.0.1'),
                (int) setting('DB_PORT', 3306),
                setting('DB_NAME', 'urbanpace')
            ),
            (string) setting('DB_USER', 'urbanpace'),
            (string) setting('DB_PASSWORD', ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]
        );
        $timezone = (new DateTimeImmutable())->format('P');
        $connection->exec('SET time_zone = ' . $connection->quote($timezone));
    }
    return $connection;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(mixed $value): string
{
    $amount = (float) $value;
    $decimals = (int) round($amount * 100) % 100 === 0 ? 0 : 2;
    return number_format($amount, $decimals, ',', "\u{00A0}") . "\u{00A0}₽";
}

function app_url(string $path = '/'): string
{
    return rtrim((string) setting('APP_BASE_PATH', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    $base = rtrim((string) setting('APP_BASE_PATH', ''), '/');
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    }
    header('Location: ' . app_url($path), true, 303);
    exit;
}

function csrf_token(): string
{
    return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    $submitted = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        throw new HttpError(419, 'Сессия формы истекла. Обновите страницу и повторите действие.');
    }
}

function current_user(): ?array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $query = db()->prepare('SELECT id, name, email, phone, role, active, created_at, updated_at FROM users WHERE id = ? AND active = 1');
    $query->execute([$userId]);
    $user = $query->fetch();
    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function require_user(array $roles = []): array
{
    $user = current_user();
    if ($user === null) {
        $returnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $_SESSION['return_to'] = str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//') ? $returnTo : '/';
        flash('warning', 'Войдите, чтобы продолжить.');
        redirect('/?page=login');
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        throw new HttpError(403, 'У этой учётной записи нет доступа к разделу.');
    }
    return $user;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

function next_number(string $kind): string
{
    if (!in_array($kind, ['ORD', 'REQ', 'PAY', 'MSG'], true)) {
        throw new InvalidArgumentException('Неизвестный тип номера.');
    }
    $connection = db();
    if (!$connection->inTransaction()) {
        throw new LogicException('Выделение номера требует транзакции.');
    }

    $year = (int) date('Y');
    $sequence = $connection->prepare('INSERT INTO number_sequences (kind, year, current_number) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE current_number = current_number + 1');
    $sequence->execute([$kind, $year]);
    $row = $connection->prepare('SELECT current_number FROM number_sequences WHERE kind = ? AND year = ?');
    $row->execute([$kind, $year]);
    $value = (int) $row->fetchColumn();
    if ($value > 999999) {
        throw new OverflowException('Исчерпан диапазон номеров на текущий год.');
    }
    return sprintf('%s-%04d-%06d', $kind, $year, $value);
}

function queue_notification(int $orderId, string $email, string $subject, string $body, ?string $kind = null): int
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Некорректный адрес уведомления.');
    }
    $connection = db();
    $ownTransaction = !$connection->inTransaction();
    if ($ownTransaction) {
        $connection->beginTransaction();
    }
    try {
        $number = next_number('MSG');
        $query = $connection->prepare('INSERT INTO notifications (number, order_id, email, subject, body, kind) VALUES (?, ?, ?, ?, ?, ?)');
        $query->execute([$number, $orderId, $email, $subject, $body, $kind]);
        $id = (int) $connection->lastInsertId();
        if ($ownTransaction) {
            $connection->commit();
        }
        return $id;
    } catch (Throwable $error) {
        if ($ownTransaction && $connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function dispatch_notifications(?int $orderId = null): int
{
    $sent = 0;
    $connection = db();
    if ($connection->inTransaction()) {
        return $sent;
    }

    // A private localhost mailbox for the project's test mail workflow.
    try {
        $pending = 'SELECT id, number, email, subject, body, created_at FROM notifications WHERE status = \'pending\'';
        $parameters = [];
        if ($orderId !== null) {
            $pending .= ' AND order_id = ?';
            $parameters[] = $orderId;
        }
        $pending .= ' ORDER BY id LIMIT 60';
        $queue = $connection->prepare($pending);
        $queue->execute($parameters);
        $finish = $connection->prepare('UPDATE notifications SET status = ?, sent_at = ? WHERE id = ? AND status = \'pending\'');
        foreach ($queue->fetchAll() as $row) {
            try {
                write_test_mail($row);
                $finish->execute(['sent', date('Y-m-d H:i:s'), $row['id']]);
                $sent += $finish->rowCount();
            } catch (Throwable $error) {
                error_log('UrbanPace test mail: ' . $error->getMessage());
                $finish->execute(['failed', null, $row['id']]);
            }
        }
    } catch (Throwable $error) {
        error_log('UrbanPace mail queue: ' . $error->getMessage());
    }
    return $sent;
}

function write_test_mail(array $row): void
{
    $number = $row['number'] ?: 'notification-' . (int) $row['id'];
    if (!preg_match('/\A[A-Za-z0-9-]+\z/', $number) || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Некорректные данные письма.');
    }

    $directory = storage_dir() . '/mail';
    secure_dir($directory);
    $path = $directory . '/' . $number . '.eml';
    if (is_file($path)) {
        return;
    }
    $temp = tempnam($directory, '.message-');
    if ($temp === false) {
        throw new RuntimeException('Не удалось создать письмо.');
    }
    $subject = mb_encode_mimeheader($row['subject'], 'UTF-8', 'B', "\r\n", strlen('Subject: '));
    $payload = implode("\r\n", [
        'From: UrbanPace <orders@urbanpace.test>',
        'To: ' . $row['email'],
        'Subject: ' . $subject,
        'Date: ' . (new DateTimeImmutable($row['created_at']))->format(DateTimeInterface::RFC2822),
        'Message-ID: <' . $number . '@urbanpace.test>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($row['body'])),
    ]);
    try {
        if (file_put_contents($temp, $payload) === false || (!@rename($temp, $path) && !is_file($path))) {
            throw new RuntimeException('Не удалось записать тестовое письмо.');
        }
    } finally {
        if (is_file($temp)) {
            @unlink($temp);
        }
    }
}
