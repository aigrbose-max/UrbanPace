<?php
declare(strict_types=1);

const COMMERCE_ACTIONS = [
    'register', 'login', 'logout', 'profile', 'favorite_toggle', 'cart_add', 'cart_update',
    'checkout', 'pay', 'pay_cancel', 'order_request', 'review',
];

function commerce_owns(string $action): bool
{
    return in_array($action, COMMERCE_ACTIONS, true);
}

function commerce_handle(string $action): never
{
    require_csrf();
    $orderId = commerce_post_int('order_id');
    $orderPage = '/?page=order&id=' . $orderId;
    $fallback = match ($action) {
        'login' => '/?page=login',
        'register' => '/?page=register',
        'profile' => '/?page=account',
        'checkout' => '/?page=checkout',
        'pay', 'pay_cancel', 'order_request', 'review' => $orderPage,
        'favorite_toggle' => '/?page=favorites',
        default => '/?page=cart',
    };

    try {
        switch ($action) {
            case 'register':
                commerce_register();
                flash('success', 'Учётная запись создана.');
                redirect(commerce_after_auth());
            case 'login':
                $user = commerce_login();
                redirect($user['role'] === 'buyer' ? commerce_after_auth() : '/?page=staff');
            case 'logout':
                unset($_SESSION['user_id'], $_SESSION['commerce_checkout_key'], $_SESSION['commerce_checkout_draft'], $_SESSION['_csrf'], $_SESSION['return_to']);
                session_regenerate_id(true);
                redirect('/');
            case 'profile':
                commerce_update_profile();
                flash('success', 'Контактные данные сохранены.');
                redirect('/?page=account');
            case 'favorite_toggle':
                $selected = commerce_toggle_favorite(commerce_post_int('product_id'));
                flash('success', $selected ? 'Модель добавлена в избранное.' : 'Модель удалена из избранного.');
                redirect(commerce_return_to('/?page=favorites'));
            case 'cart_add':
            case 'cart_update':
                $add = $action === 'cart_add';
                commerce_set_cart(commerce_post_int('variant_id'), commerce_post_int('quantity', $add ? 1 : -1), $add);
                flash('success', $add ? 'Пара добавлена в корзину.' : 'Корзина обновлена.');
                redirect(commerce_return_to('/?page=cart'));
            case 'checkout':
                $orderId = commerce_place_order();
                unset($_SESSION['commerce_checkout_draft']);
                flash('success', 'Заказ оформлен.');
                redirect('/?page=order&id=' . $orderId);
            case 'pay':
                $paid = commerce_pay($orderId, commerce_post('result'));
                flash($paid ? 'success' : 'error', $paid ? 'Результат оплаты сохранён. Деньги не списывались.' : 'Оплата отклонена. Можно повторить попытку.');
                redirect($orderPage);
            case 'pay_cancel':
                commerce_cancel_unpaid($orderId);
                flash('success', 'Заказ отменён, резерв снят.');
                redirect($orderPage);
            case 'order_request':
                commerce_request($orderId, commerce_post('kind'), commerce_post('reason'));
                flash('success', 'Обращение отправлено менеджеру.');
                redirect($orderPage);
            case 'review':
                commerce_submit_review($orderId, commerce_post_int('product_id'), commerce_post_int('rating'), commerce_post('body'));
                flash('success', 'Отзыв отправлен на проверку.');
                redirect($orderPage);
        }
        throw new HttpError(404, 'Действие не найдено.');
    } catch (DomainException $ex) {
        flash('error', $ex->getMessage());
        if ($action === 'checkout') {
            commerce_save_checkout_draft();
            redirect($fallback);
        }
        redirect(commerce_return_to($fallback));
    }
}

function commerce_post(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function commerce_post_int(string $key, int $default = 0): int
{
    $entry = $_POST[$key] ?? null;
    return is_string($entry) && preg_match('/^\d{1,15}$/D', $entry) ? (int) $entry : $default;
}

function commerce_after_auth(): string
{
    $fallback = $_SESSION['return_to'] ?? '/?page=account';
    unset($_SESSION['return_to']);
    return commerce_return_to('/?page=account', $fallback);
}

function commerce_return_to(string $fallback, string $sessionTarget = ''): string
{
    $value = commerce_post('return_to') ?: $sessionTarget;
    $path = parse_url($value, PHP_URL_PATH);
    $base = parse_url(app_url('/'), PHP_URL_PATH);
    if (strlen($value) > 1500 || !str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, '\\')
        || preg_match('/[\x00-\x20\x7f]/', $value) || ($path !== '/' && $path !== $base)
        || parse_url($value, PHP_URL_HOST) !== null) {
        return $fallback;
    }
    parse_str((string) parse_url($value, PHP_URL_QUERY), $query);
    if (!in_array($query['page'] ?? 'home', ['home', 'catalog', 'product', 'favorites', 'cart', 'checkout', 'account', 'orders', 'order'], true)) {
        return $fallback;
    }
    return '/' . ($query === [] ? '' : '?' . http_build_query($query));
}

function commerce_fetch(string $sql, array $params = []): array
{
    $query = db()->prepare($sql);
    $query->execute($params);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function commerce_execute(string $sql, array $params = []): int
{
    $query = db()->prepare($sql);
    $query->execute($params);
    return $query->rowCount();
}

function commerce_transaction(callable $callback): mixed
{
    $connection = db();
    $connection->beginTransaction();
    try {
        $result = $callback();
        $connection->commit();
        return $result;
    } catch (Throwable $ex) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        if ($ex instanceof PDOException && in_array($ex->errorInfo[1] ?? 0, [1205, 1213], true)) {
            throw new DomainException('Данные только что обновились. Повторите действие.');
        }
        throw $ex;
    }
}

function commerce_email(string $email): string
{
    $email = strtolower($email);
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Проверьте адрес электронной почты.');
    }
    return $email;
}

function commerce_name(string $name): string
{
    if (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match('/[\x00-\x1f]/', $name)) {
        throw new DomainException('Введите имя длиной от 2 до 100 символов.');
    }
    return $name;
}

function commerce_phone(string $phone, bool $required = false): string
{
    if ($phone === '' && !$required) {
        return $phone;
    }
    $digits = preg_replace('/\D+/', '', $phone);
    if (!preg_match('/^\+?[\d ().-]+$/D', $phone) || strlen($digits) < 10 || strlen($digits) > 15 || strlen($phone) > 32) {
        throw new DomainException('Введите телефон для связи с кодом города или страны.');
    }
    return $phone;
}

function commerce_register(): void
{
    $name = commerce_name(commerce_post('name'));
    $email = commerce_email(commerce_post('email'));
    $phone = commerce_phone(commerce_post('phone'));
    $password = $_POST['password'] ?? '';
    if (!is_string($password) || mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Пароль должен содержать от 8 символов и занимать не более 72 байт.');
    }
    try {
        commerce_execute('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)',
            [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), 'buyer']);
    } catch (PDOException $ex) {
        if (($ex->errorInfo[1] ?? null) === 1062) {
            throw new DomainException('Учётная запись с этой почтой уже зарегистрирована.');
        }
        throw $ex;
    }

    commerce_open_session((int) db()->lastInsertId(), 'buyer');
}

function commerce_login(): array
{
    $email = commerce_email(commerce_post('email'));
    $password = $_POST['password'] ?? '';
    $attempts = $_SESSION['commerce_login_attempts'] ?? ['until' => 0, 'count' => 0];
    if ($attempts['until'] < time()) {
        $attempts = ['until' => time() + 120, 'count' => 0];
    }
    if ($attempts['count'] >= 8) {
        throw new DomainException('Слишком много попыток. Подождите две минуты и войдите снова.');
    }

    $user = commerce_fetch('SELECT * FROM users WHERE email = ? LIMIT 1', [$email])[0] ?? null;
    $hash = $user['password_hash'] ?? '$2y$10$O5IsmMZg9eUKHFOODU1X7um1vY3GGNeOqr.MMuvFwxh105SnPE3si';
    $valid = is_string($password) && strlen($password) <= 72 && password_verify($password, $hash);
    if (!$valid || !$user || !$user['active']) {
        $attempts['count']++;
        $_SESSION['commerce_login_attempts'] = $attempts;
        throw new DomainException('Проверьте почту и пароль.');
    }

    unset($_SESSION['commerce_login_attempts']);
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        commerce_execute('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?',
            [password_hash($password, PASSWORD_DEFAULT), $user['id'], $hash]);
    }
    commerce_open_session((int) $user['id'], $user['role']);
    return $user;
}

function commerce_open_session(int $id, string $role): void
{
    if ($role === 'buyer') {
        $cartChanged = commerce_transaction(function () use ($id) {
            $adjusted = false;
            commerce_fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$id]);
            $existing = array_column(commerce_fetch('SELECT variant_id, quantity FROM cart_items WHERE user_id = ?', [$id]), 'quantity', 'variant_id');
            foreach ($_SESSION['commerce_cart'] ?? [] as $variantId => $quantity) {
                $variant = commerce_variant((int) $variantId);
                if (!$variant || !$variant['active'] || (!isset($existing[$variantId]) && count($existing) >= 60)) {
                    $adjusted = true;
                    continue;
                }
                $saved = (int) ($existing[$variantId] ?? 0);
                $combined = min(99, (int) $variant['available'], $quantity + $saved);
                $adjusted = $adjusted || $combined < $quantity + $saved;
                if ($combined > $saved) {
                    commerce_save_cart_quantity($id, (int) $variantId, $combined);
                    $existing[$variantId] = $combined;
                }
            }
            foreach (array_keys($_SESSION['commerce_favorites'] ?? []) as $productId) {
                commerce_execute('INSERT IGNORE INTO favorites (user_id, product_id) SELECT ?, id FROM products WHERE id = ? AND active = 1', [$id, $productId]);
            }
            return $adjusted;
        });
        unset($_SESSION['commerce_cart'], $_SESSION['commerce_favorites']);
        if ($cartChanged) {
            flash('warning', 'Часть позиций изменилась при объединении корзин. Проверьте количество перед заказом.');
        }
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    unset($_SESSION['commerce_checkout_key'], $_SESSION['commerce_checkout_draft'], $_SESSION['_csrf']);
}

function commerce_update_profile(): void
{
    $user = require_user(['buyer']);
    $name = commerce_name(commerce_post('name'));
    $email = commerce_email(commerce_post('email'));
    $phone = commerce_phone(commerce_post('phone'));
    try {
        commerce_execute('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?', [$name, $email, $phone, $user['id']]);
    } catch (PDOException $ex) {
        if (($ex->errorInfo[1] ?? null) === 1062) {
            throw new DomainException('Эта почта уже используется в другом аккаунте.');
        }
        throw $ex;
    }
}

function commerce_favorite_ids(): array
{
    $user = current_user();
    if (!$user) {
        return array_map('intval', array_keys($_SESSION['commerce_favorites'] ?? []));
    }
    return array_map('intval', array_column(commerce_fetch('SELECT product_id FROM favorites WHERE user_id = ?', [$user['id']]), 'product_id'));
}

function commerce_toggle_favorite(int $productId): bool
{
    $user = current_user();
    if ($user) {
        return commerce_transaction(function () use ($user, $productId) {
            commerce_fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$user['id']]);
            if (commerce_execute('DELETE FROM favorites WHERE user_id = ? AND product_id = ?', [$user['id'], $productId])) {
                return false;
            }
            $inserted = commerce_execute('INSERT INTO favorites (user_id, product_id)
                SELECT ?, p.id FROM products p JOIN categories c ON c.id = p.category_id
                WHERE p.id = ? AND p.active = 1 AND c.active = 1', [$user['id'], $productId]);
            if (!$inserted) {
                throw new DomainException('Модель больше не представлена в каталоге.');
            }
            return true;
        });
    }
    if (isset($_SESSION['commerce_favorites'][$productId])) {
        unset($_SESSION['commerce_favorites'][$productId]);
        return false;
    }
    if (!commerce_fetch('SELECT p.id FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.active = 1 AND c.active = 1', [$productId])) {
        throw new DomainException('Модель больше не представлена в каталоге.');
    }
    $_SESSION['commerce_favorites'][$productId] = true;
    return true;
}

function commerce_variant_selection(): string
{
    return 'SELECT v.id AS variant_id, v.product_id, v.sku, v.size, v.color, v.color_hex, v.stock_qty, v.reserved_qty,
        GREATEST(0, v.stock_qty - v.reserved_qty) AS available, p.price AS unit_price, p.old_price,
        p.name, p.slug, p.brand, (v.active AND p.active AND c.active) AS active,
        (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort_order, id LIMIT 1) AS image
        FROM product_variants v JOIN products p ON p.id = v.product_id JOIN categories c ON c.id = p.category_id';
}

function commerce_variant(int $variantId): ?array
{
    return commerce_fetch(commerce_variant_selection() . ' WHERE v.id = ?', [$variantId])[0] ?? null;
}

function commerce_cart_quantities(?array $user): array
{
    if (!$user || $user['role'] !== 'buyer') {
        return $_SESSION['commerce_cart'] ?? [];
    }
    return array_column(commerce_fetch('SELECT variant_id, quantity FROM cart_items WHERE user_id = ?', [$user['id']]), 'quantity', 'variant_id');
}

function commerce_cart_for(?array $user, bool $lock = false): array
{
    $quantities = commerce_cart_quantities($user);
    if (!$quantities) {
        return [];
    }
    $ids = array_keys($quantities);
    $slots = implode(',', array_fill(0, count($ids), '?'));
    $rows = commerce_fetch(commerce_variant_selection() . " WHERE v.id IN ($slots) ORDER BY v.id" . ($lock ? ' FOR UPDATE' : ''), $ids);
    foreach ($rows as &$row) {
        $row['quantity'] = (int) $quantities[$row['variant_id']];
        $row['line_total'] = commerce_to_cents($row['unit_price']) * $row['quantity'] / 100;
    }
    unset($row);
    return $rows;
}

function commerce_cart(): array
{
    return commerce_cart_for(current_user());
}

function commerce_cart_count(): int
{
    return (int) array_sum(commerce_cart_quantities(current_user()));
}

function commerce_save_cart_quantity(int $userId, int $variantId, int $quantity): void
{
    if ($quantity === 0) {
        commerce_execute('DELETE FROM cart_items WHERE user_id = ? AND variant_id = ?', [$userId, $variantId]);
        return;
    }
    commerce_execute('INSERT INTO cart_items (user_id, variant_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = ?',
        [$userId, $variantId, $quantity, $quantity]);
}

function commerce_check_quantity(?array $variant, int $quantity): void
{
    if ($quantity < 0 || $quantity > 99) {
        throw new DomainException('Укажите количество от 1 до 99.');
    }
    if ($quantity === 0) {
        return;
    }
    if (!$variant || !$variant['active']) {
        throw new DomainException('Этот вариант обуви больше не продаётся.');
    }
    if ((int) $variant['available'] < $quantity) {
        $size = rtrim(rtrim((string) $variant['size'], '0'), '.');
        if (!str_contains((string) $variant['size'], '.')) {
            $size = (string) $variant['size'];
        }
        throw new DomainException($variant['name'] . ', размер ' . $size . ' — доступно пар: ' . $variant['available'] . '. Измените количество или выберите другой вариант.');
    }
}

function commerce_set_cart(int $variantId, int $quantity, bool $add): void
{
    if ($variantId <= 0 || ($add && $quantity <= 0) || $quantity < 0 || $quantity > 99) {
        throw new DomainException('Выберите вариант и укажите количество.');
    }
    $user = current_user();
    if ($user && $user['role'] === 'buyer') {
        commerce_transaction(function () use ($user, $variantId, $quantity, $add) {
            commerce_fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$user['id']]);
            $cart = commerce_cart_quantities($user);
            $next = $quantity + ($add ? (int) ($cart[$variantId] ?? 0) : 0);
            if (!isset($cart[$variantId]) && count($cart) >= 60) {
                throw new DomainException('В одном заказе можно оформить до 60 вариантов обуви.');
            }
            commerce_check_quantity(commerce_variant($variantId), $next);
            commerce_save_cart_quantity((int) $user['id'], $variantId, $next);
        });
        return;
    }

    $cart = $_SESSION['commerce_cart'] ?? [];
    $next = $quantity + ($add ? (int) ($cart[$variantId] ?? 0) : 0);
    if (!isset($cart[$variantId]) && count($cart) >= 60) {
        throw new DomainException('В одном заказе можно оформить до 60 вариантов обуви.');
    }
    commerce_check_quantity(commerce_variant($variantId), $next);
    if ($next === 0) {
        unset($_SESSION['commerce_cart'][$variantId]);
    } else {
        $_SESSION['commerce_cart'][$variantId] = $next;
    }
}

function commerce_to_cents(string|float|int $amount): int
{
    return (int) round((float) $amount * 100);
}

function commerce_pickup_points(): array
{
    return [
        'center' => 'Москва, ул. Большая Тульская, 13',
        'north' => 'Москва, Ленинградское шоссе, 16А',
    ];
}

function commerce_quote(array $rows, string $method = 'delivery', string $promo = '', bool $lock = false): array
{
    $subtotal = 0;
    foreach ($rows as $row) {
        $subtotal += commerce_to_cents($row['unit_price']) * $row['quantity'];
    }

    $code = strtoupper(trim($promo));
    $promotion = null;
    $error = null;
    $discount = 0;
    if ($code !== '') {
        if (preg_match('/^[A-Z0-9_-]{1,32}$/D', $code)) {
            $promotion = commerce_fetch('SELECT * FROM promo_codes WHERE code = ? AND active = 1
                AND (starts_at IS NULL OR starts_at <= CURRENT_TIMESTAMP)
                AND (ends_at IS NULL OR ends_at >= CURRENT_TIMESTAMP)' . ($lock ? ' FOR UPDATE' : ''), [$code])[0] ?? null;
        }
        if (!$promotion) {
            $error = 'Промокод не найден или срок его действия истёк.';
        } elseif ($subtotal < commerce_to_cents($promotion['min_subtotal'])) {
            $error = 'Промокод действует при сумме от ' . money($promotion['min_subtotal']) . '.';
            $promotion = null;
        } else {
            $discount = $promotion['discount_type'] === 'percent'
                ? (int) round($subtotal * (float) $promotion['discount_value'] / 100)
                : commerce_to_cents($promotion['discount_value']);
            $discount = min($subtotal, max(0, $discount));
        }
    }

    $discounted = $subtotal - $discount;
    $deliveryFee = ($subtotal !== 0 && $method === 'delivery' && $discounted < 700000) ? 39000 : 0;
    return [
        'subtotal' => $subtotal / 100,
        'discount' => $discount / 100,
        'delivery_fee' => $deliveryFee / 100,
        'total' => ($discounted + $deliveryFee) / 100,
        'promo_id' => $promotion['id'] ?? null,
        'promo_error' => $error,
    ];
}

function commerce_checkout_key(): string
{
    return $_SESSION['commerce_checkout_key'] ??= bin2hex(random_bytes(32));
}

function commerce_checkout_draft(): array
{
    $draft = $_SESSION['commerce_checkout_draft'] ?? [];
    unset($_SESSION['commerce_checkout_draft']);
    return $draft;
}

function commerce_save_checkout_draft(): void
{
    $limits = ['contact_name' => 100, 'contact_email' => 190, 'contact_phone' => 32, 'delivery_method' => 8,
        'delivery_address' => 250, 'pickup_point' => 20, 'payment_method' => 10, 'promo_code' => 40];
    $draft = [];
    foreach ($limits as $field => $limit) {
        $value = commerce_post($field);
        if (mb_check_encoding($value, 'UTF-8')) {
            $draft[$field] = mb_substr($value, 0, $limit, 'UTF-8');
        }
    }
    $_SESSION['commerce_checkout_draft'] = $draft;
}

function commerce_place_order(): int
{
    $user = require_user(['buyer']);
    $key = commerce_post('checkout_key');
    if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
        throw new DomainException('Откройте оформление заказа заново и повторите попытку.');
    }

    $id = commerce_transaction(function () use ($user, $key) {
        $userId = (int) $user['id'];
        commerce_fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
        $existing = commerce_fetch('SELECT id FROM orders WHERE user_id = ? AND checkout_key = ?', [$userId, $key])[0] ?? null;
        if ($existing) {
            return (int) $existing['id'];
        }
        if (!hash_equals(commerce_checkout_key(), $key)) {
            throw new DomainException('Форма устарела. Проверьте корзину и снова оформите заказ.');
        }

        $name = commerce_name(commerce_post('contact_name'));
        $email = commerce_email(commerce_post('contact_email'));
        $phone = commerce_phone(commerce_post('contact_phone'), true);
        $delivery = commerce_post('delivery_method');
        $payment = commerce_post('payment_method');
        if (!in_array($delivery, ['delivery', 'pickup'], true) || !in_array($payment, ['online', 'on_receipt'], true)) {
            throw new DomainException('Выберите способ получения и оплаты.');
        }
        $address = null;
        $pickup = null;
        if ($delivery === 'delivery') {
            $address = commerce_post('delivery_address');
            if (!mb_check_encoding($address, 'UTF-8') || mb_strlen($address) < 8 || mb_strlen($address) > 250 || preg_match('/[\x00-\x1f]/', $address)) {
                throw new DomainException('Введите полный адрес доставки.');
            }
        } else {
            $point = commerce_post('pickup_point');
            $pickup = commerce_pickup_points()[$point] ?? null;
            if ($pickup === null) {
                throw new DomainException('Выберите партнёрский пункт самовывоза.');
            }
        }

        $items = commerce_cart_for($user, true);
        if (!$items) {
            throw new DomainException('В корзине нет товаров.');
        }
        foreach ($items as $item) {
            commerce_check_quantity($item, $item['quantity']);
        }
        $quote = commerce_quote($items, $delivery, commerce_post('promo_code'), true);
        if (max($quote['total'], $quote['subtotal']) > 9999999999.99) {
            throw new DomainException('Сумма заказа слишком велика. Оформите позиции несколькими заказами.');
        }
        // An invalid code leaves prices unchanged. The buyer reviews the revised total before committing.
        if ($quote['promo_error']) {
            throw new DomainException($quote['promo_error'] . ' Уберите промокод или введите другой.');
        }

        // The test gateway has no role in a fully discounted order.
        $freeOrder = commerce_to_cents($quote['total']) === 0;
        $status = $payment === 'online' && !$freeOrder ? 'S20' : 'S30';
        $paymentStatus = $freeOrder ? 'paid' : ($payment === 'online' ? 'awaiting' : 'unpaid');
        $number = next_number('ORD');
        commerce_execute('INSERT INTO orders (number, user_id, status, contact_name, contact_email, contact_phone,
            delivery_method, delivery_address, pickup_point, payment_method, payment_status, promo_id, subtotal, discount,
            delivery_fee, total, checkout_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$number, $userId, $status, $name, $email, $phone, $delivery, $address, $pickup, $payment, $paymentStatus,
                $quote['promo_id'], $quote['subtotal'], $quote['discount'], $quote['delivery_fee'], $quote['total'], $key]);
        $orderId = (int) db()->lastInsertId();

        foreach ($items as $item) {
            $updated = commerce_execute('UPDATE product_variants SET reserved_qty = reserved_qty + ?
                WHERE id = ? AND active = 1 AND stock_qty >= reserved_qty + ?',
                [$item['quantity'], $item['variant_id'], $item['quantity']]);
            if (!$updated) {
                throw new DomainException('Остатки изменились. Проверьте количество в корзине.');
            }
            commerce_execute('INSERT INTO order_items (order_id, variant_id, product_id, product_name, sku, color, size, unit_price, quantity)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$orderId, $item['variant_id'], $item['product_id'], $item['name'], $item['sku'], $item['color'], $item['size'],
                    $item['unit_price'], $item['quantity']]);
        }

        commerce_history($orderId, 'S10', $userId, 'Заказ сохранён, товар зарезервирован.');
        $note = match (true) {
            $freeOrder => 'Заказ без суммы к оплате передан менеджеру.',
            $payment === 'online' => 'Выбрана онлайн-оплата без списания средств.',
            default => 'Выбрана оплата при получении. Заказ передан менеджеру.',
        };
        commerce_history($orderId, $status, $userId, $note);
        commerce_execute('DELETE FROM cart_items WHERE user_id = ?', [$userId]);
        return $orderId;
    });

    if (($_SESSION['commerce_checkout_key'] ?? null) === $key) {
        unset($_SESSION['commerce_checkout_key']);
    }
    return $id;
}

function commerce_orders(): array
{
    $user = require_user(['buyer']);
    return commerce_fetch('SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS item_count
        FROM orders o WHERE o.user_id = ? ORDER BY o.id DESC', [$user['id']]);
}

function commerce_owned_order(int $id, int $userId, bool $lock = false): array
{
    $order = commerce_fetch('SELECT * FROM orders WHERE id = ? AND user_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $userId])[0] ?? null;
    if (!$order) {
        throw new HttpError(404, 'Заказ не найден.');
    }
    return $order;
}

function commerce_order(int $id): array
{
    $user = require_user(['buyer']);
    return commerce_owned_order($id, (int) $user['id']);
}

function commerce_order_items(int $id): array
{
    commerce_order($id);
    return commerce_fetch('SELECT oi.*, p.slug, (SELECT path FROM product_images WHERE product_id = p.id
        ORDER BY sort_order, id LIMIT 1) AS image FROM order_items oi JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = ? ORDER BY oi.id', [$id]);
}

function commerce_order_history(int $id): array
{
    commerce_order($id);
    return commerce_fetch('SELECT status, note, created_at FROM order_status_history WHERE order_id = ? ORDER BY id', [$id]);
}

function commerce_order_requests(int $id): array
{
    commerce_order($id);
    return commerce_fetch('SELECT * FROM order_requests WHERE order_id = ? ORDER BY id DESC', [$id]);
}

function commerce_order_payments(int $id): array
{
    commerce_order($id);
    return commerce_fetch('SELECT number, type, method, status, amount, created_at FROM payments WHERE order_id = ? ORDER BY id DESC', [$id]);
}

function commerce_history(int $orderId, string $status, int $actorId, string $note): void
{
    commerce_execute('INSERT INTO order_status_history (order_id, status, actor_id, note) VALUES (?, ?, ?, ?)',
        [$orderId, $status, $actorId, $note]);
}

function commerce_history_note(string $note): string
{
    return match ($note) {
        'Ожидается тестовая оплата' => 'Ожидается онлайн-оплата без списания средств.',
        'Выбрана тестовая онлайн-оплата.' => 'Выбрана онлайн-оплата без списания средств.',
        'Тестовая оплата прошла. Заказ передан менеджеру.' => 'Результат оплаты сохранён. Заказ передан менеджеру.',
        'Тестовая оплата отклонена. Можно повторить попытку.' => 'Оплата отклонена. Можно повторить попытку.',
        default => $note,
    };
}

function commerce_pay(int $id, string $result): bool
{
    $user = require_user(['buyer']);
    if (!in_array($result, ['success', 'failed'], true)) {
        throw new DomainException('Выберите результат оплаты.');
    }
    return commerce_transaction(function () use ($id, $result, $user) {
        $userId = (int) $user['id'];
        $order = commerce_owned_order($id, $userId, true);
        if ($order['payment_method'] !== 'online') {
            throw new DomainException('Для заказа выбрана оплата при получении.');
        }
        if ($order['payment_status'] === 'paid') {
            return true;
        }
        if ($order['status'] !== 'S20' || !in_array($order['payment_status'], ['awaiting', 'failed'], true)) {
            throw new DomainException('Оплата для этого заказа сейчас недоступна.');
        }
        if (commerce_fetch("SELECT id FROM order_requests WHERE order_id = ? AND type = 'cancel' AND status = 'pending' LIMIT 1", [$id])) {
            throw new DomainException('По заказу рассматривают отмену. Оплата временно недоступна.');
        }

        commerce_execute('INSERT INTO payments (number, order_id, type, method, status, amount) VALUES (?, ?, ?, ?, ?, ?)',
            [next_number('PAY'), $id, 'payment', 'online', $result, $order['total']]);
        if ($result === 'success') {
            commerce_execute('UPDATE orders SET status = ?, payment_status = ?, paid_total = total WHERE id = ?', ['S30', 'paid', $id]);
            commerce_history($id, 'S30', $userId, 'Результат оплаты сохранён. Заказ передан менеджеру.');
            return true;
        }
        commerce_execute('UPDATE orders SET payment_status = ? WHERE id = ?', ['failed', $id]);
        commerce_history($id, 'S20', $userId, 'Оплата отклонена. Можно повторить попытку.');
        return false;
    });
}

function commerce_cancel_unpaid(int $id): void
{
    $user = require_user(['buyer']);
    $order = commerce_transaction(function () use ($user, $id) {
        $userId = (int) $user['id'];
        $order = commerce_owned_order($id, $userId, true);
        if ($order['status'] === 'S80') {
            return null;
        }
        if ($order['status'] !== 'S20' || $order['payment_method'] !== 'online' || (float) $order['paid_total'] > 0) {
            throw new DomainException('Для отмены этого заказа отправьте обращение менеджеру.');
        }
        $items = commerce_fetch('SELECT variant_id, quantity FROM order_items WHERE order_id = ? ORDER BY variant_id', [$id]);
        foreach ($items as $item) {
            if (!commerce_execute('UPDATE product_variants SET reserved_qty = reserved_qty - ? WHERE id = ? AND reserved_qty >= ?',
                [$item['quantity'], $item['variant_id'], $item['quantity']])) {
                throw new DomainException('Не удалось снять резерв. Свяжитесь с менеджером через раздел заказа.');
            }
        }
        commerce_execute('UPDATE orders SET status = ?, payment_status = ? WHERE id = ?', ['S80', 'unpaid', $id]);
        commerce_execute('UPDATE order_requests SET status = ?, resolution = ? WHERE order_id = ? AND type = ? AND status = ?',
            ['approved', 'Покупатель отменил неоплаченный заказ.', $id, 'cancel', 'pending']);
        commerce_history($id, 'S80', $userId, 'Покупатель отменил неоплаченный заказ. Резерв снят.');
        return $order;
    });
    if ($order) {
        try {
            queue_notification($id, $order['contact_email'], 'Отмена заказа ' . $order['number'],
                'Заказ ' . $order['number'] . ' отменён. Пары снова доступны для заказа.', 'cancelled');
            dispatch_notifications();
        } catch (Throwable $ex) {
            error_log('UrbanPace order cancellation notification could not be queued: ' . $ex->getMessage());
        }
    }
}

function commerce_request(int $id, string $kind, string $reason): void
{
    $user = require_user(['buyer']);
    if (!in_array($kind, ['cancel', 'return'], true) || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
        throw new DomainException('Укажите причину обращения длиной от 5 до 1000 символов.');
    }

    commerce_transaction(function () use ($id, $kind, $reason, $user) {
        $userId = (int) $user['id'];
        $order = commerce_owned_order($id, $userId, true);
        if (commerce_fetch('SELECT id FROM order_requests WHERE order_id = ? AND status = ? LIMIT 1', [$id, 'pending'])) {
            throw new DomainException('У заказа уже есть обращение на рассмотрении.');
        }
        if ($kind === 'return' && $order['status'] !== 'S70') {
            throw new DomainException('Запросить возврат можно после получения заказа.');
        }
        if ($kind === 'cancel' && !in_array($order['status'], ['S10', 'S20', 'S30', 'S40', 'S50', 'S60', 'S61'], true)) {
            throw new DomainException('Отмена на этом этапе недоступна.');
        }

        $number = next_number('REQ');
        commerce_execute('INSERT INTO order_requests (number, order_id, user_id, type, reason, status) VALUES (?, ?, ?, ?, ?, ?)',
            [$number, $id, $userId, $kind, $reason, 'pending']);
        if ($kind === 'return') {
            commerce_execute('UPDATE orders SET status = ? WHERE id = ?', ['S90', $id]);
            commerce_history($id, 'S90', $userId, 'Покупатель отправил запрос на возврат ' . $number . '.');
        } else {
            commerce_history($id, $order['status'], $userId, 'Покупатель отправил запрос на отмену ' . $number . '.');
        }
    });
}

function commerce_reviewed_products(): array
{
    $user = require_user(['buyer']);
    return array_map('intval', array_column(commerce_fetch('SELECT product_id FROM reviews WHERE user_id = ?', [$user['id']]), 'product_id'));
}

function commerce_submit_review(int $orderId, int $productId, int $rating, string $body): void
{
    $user = require_user(['buyer']);
    if ($rating < 1 || $rating > 5 || !mb_check_encoding($body, 'UTF-8') || mb_strlen($body) < 10 || mb_strlen($body) > 1500) {
        throw new DomainException('Поставьте оценку от 1 до 5 и напишите отзыв длиной от 10 до 1500 символов.');
    }
    commerce_transaction(function () use ($orderId, $productId, $rating, $body, $user) {
        $order = commerce_owned_order($orderId, (int) $user['id'], true);
        if (!in_array($order['status'], ['S70', 'S90'], true)
            || !commerce_fetch('SELECT id FROM order_items WHERE order_id = ? AND product_id = ? LIMIT 1', [$orderId, $productId])) {
            throw new DomainException('Оставить отзыв можно о товаре из полученного заказа.');
        }
        try {
            commerce_execute('INSERT INTO reviews (user_id, product_id, order_id, rating, body, status) VALUES (?, ?, ?, ?, ?, ?)',
                [$user['id'], $productId, $orderId, $rating, $body, 'pending']);
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? null) === 1062) {
                throw new DomainException('Вы уже отправляли отзыв на эту модель.');
            }
            throw $ex;
        }
    });
}
