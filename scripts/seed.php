<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

$pdo = db();
$presence = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$presence->execute(['buyer@urbanpace.test']);
if ($presence->fetchColumn()) {
    echo "UrbanPace demo data already exists.\n";
    exit;
}
if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() || (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()) {
    throw new RuntimeException('Demo data requires an empty UrbanPace database.');
}

require_once __DIR__ . '/upgrade-catalog-v2.php';
require_once __DIR__ . '/upgrade-catalog-v3.php';
require_once __DIR__ . '/upgrade-catalog-v5.php';
$catalog = require __DIR__ . '/catalog-base.php';

$pdo->beginTransaction();
try {
    $register = $pdo->prepare('INSERT INTO users (email, name, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $accounts = [
        ['buyer@urbanpace.test', 'Мария Крылова', '+7 (900) 123-45-67', 'UrbanPaceBuyer26!', 'buyer'],
        ['manager@urbanpace.test', 'Алексей Власов', '', 'UrbanPaceManager26!', 'order_manager'],
        ['content@urbanpace.test', 'Ольга Миронова', '', 'UrbanPaceContent26!', 'content_manager'],
        ['admin@urbanpace.test', 'Администратор UrbanPace', '', 'UrbanPaceAdmin26!', 'admin'],
    ];
    $accountIds = [];
    foreach ($accounts as [$email, $name, $phone, $password, $role]) {
        $register->execute([$email, $name, $phone, password_hash($password, PASSWORD_DEFAULT), $role]);
        $accountIds[$role] = (int) $pdo->lastInsertId();
    }

    $createCategory = $pdo->prepare('INSERT INTO categories (name, slug, audience) VALUES (?, ?, ?)');
    $categories = [
        ['Кроссовки', 'krossovki-m', 'men'], ['Ботинки', 'botinki-m', 'men'], ['Туфли и лоферы', 'lofery-m', 'men'],
        ['Кроссовки', 'krossovki-w', 'women'], ['Ботинки', 'botinki-w', 'women'], ['Лоферы и балетки', 'lofery-w', 'women'],
        ['Кроссовки', 'krossovki-k', 'kids'], ['Кеды и ботинки', 'botinki-k', 'kids'],
    ];
    $categoryIds = [];
    foreach ($categories as [$name, $slug, $audience]) {
        $createCategory->execute([$name, $slug, $audience]);
        $categoryIds[$slug] = (int) $pdo->lastInsertId();
    }

    $createProduct = $pdo->prepare('INSERT INTO products (category_id, model_code, name, slug, brand, description, materials, style, season, price, old_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $assignCode = $pdo->prepare('UPDATE products SET model_code = ? WHERE id = ?');
    $createImage = $pdo->prepare('INSERT INTO product_images (product_id, path, alt, sort_order) VALUES (?, ?, ?, ?)');
    $createVariant = $pdo->prepare('INSERT INTO product_variants (product_id, sku, color, color_code, color_hex, size, stock_qty) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $sampleProducts = [];
    foreach ($catalog as $index => [$name, $slug, $brand, $category, $color, $colorCode, $hex, $price, $oldPrice, $style, $season, $sizeFrom, $sizeTo, $materials, $description]) {
        $createProduct->execute([$categoryIds[$category], null, $name, $slug, $brand, $description, $materials, $style, $season, $price, $oldPrice]);
        $productId = (int) $pdo->lastInsertId();
        $model = sprintf('UP-%06d', $productId);
        $assignCode->execute([$model, $productId]);
        $imageStem = sprintf('/assets/img/product-%02d', $index + 1);
        $createImage->execute([$productId, $imageStem . '.webp', $name . ', цвет ' . mb_strtolower($color, 'UTF-8'), 0]);
        if (is_file(APP_ROOT . '/public' . $imageStem . '-detail.webp')) {
            $createImage->execute([$productId, $imageStem . '-detail.webp', $name . ', детали модели', 1]);
        }

        for ($size = $sizeFrom; $size <= $sizeTo; $size++) {
            $sku = sprintf('%s-%s-%04d', $model, $colorCode, $size * 10);
            $remaining = $size === $sizeTo && $index % 4 === 0 ? 0 : 2 + ($index + $size) % 5;
            $createVariant->execute([$productId, $sku, $color, $colorCode, $hex, $size, $remaining]);
            if ($size === intdiv($sizeFrom + $sizeTo, 2)) {
                $sampleProducts[$index] = [(int) $pdo->lastInsertId(), $productId, $name, $sku, $color, $size, $price];
            }
        }
    }

    $expansion = demo_catalog_upgrade_v2($pdo);
    $labelUpdate = demo_catalog_upgrade_v3($pdo);
    $sneakerUpdate = demo_catalog_upgrade_v5($pdo);
    $namesById = $expansion['renamed'] + $labelUpdate['renamed'];
    foreach ($sampleProducts as &$sample) {
        $sample[2] = $namesById[$sample[1]] ?? $sample[2];
    }
    unset($sample);

    $promo = $pdo->prepare('INSERT INTO promo_codes (code, discount_type, discount_value, min_subtotal, active) VALUES (?, ?, ?, ?, ?)');
    $promo->execute(['PACE10', 'percent', 10, 0, 1]);

    $order = $pdo->prepare('INSERT INTO orders (number, user_id, status, contact_name, contact_email, contact_phone, delivery_method, delivery_address, pickup_point, payment_method, payment_status, subtotal, delivery_fee, total, paid_total, checkout_key, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $item = $pdo->prepare('INSERT INTO order_items (order_id, variant_id, product_id, product_name, sku, color, size, unit_price, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
    $history = $pdo->prepare('INSERT INTO order_status_history (order_id, status, actor_id, note, created_at) VALUES (?, ?, ?, ?, ?)');
    $payment = $pdo->prepare('INSERT INTO payments (number, order_id, type, method, status, amount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $reserve = $pdo->prepare('UPDATE product_variants SET reserved_qty = reserved_qty + 1 WHERE id = ?');
    $demoOrders = [
        [0, 'S70', 'delivery', 'online', 'paid', 390, 9, ['S10', 'S20', 'S30', 'S40', 'S50', 'S61', 'S70']],
        [1, 'S30', 'delivery', 'online', 'paid', 0, 2, ['S10', 'S20', 'S30']],
        [3, 'S20', 'pickup', 'online', 'failed', 0, 1, ['S10', 'S20']],
    ];
    $historyNotes = [
        'S10' => 'Заказ оформлен', 'S20' => 'Ожидается онлайн-оплата без списания средств.', 'S30' => 'Заказ передан менеджеру',
        'S40' => 'Заказ подтверждён', 'S50' => 'Подготовка согласована с партнёром',
        'S61' => 'Заказ передан в доставку', 'S70' => 'Покупатель получил заказ',
    ];
    $completedOrder = null;
    foreach ($demoOrders as [$index, $status, $delivery, $method, $paymentStatus, $deliveryFee, $daysAgo, $states]) {
        [$variantId, $productId, $name, $sku, $color, $size, $price] = $sampleProducts[$index];
        $created = new DateTimeImmutable("today 12:00 -$daysAgo days");
        // Fixture dates near New Year must stay inside the year their IDs encode.
        if ($created->format('Y') !== date('Y')) {
            $created = new DateTimeImmutable('first day of january this year 00:00');
        }
        $total = $price + $deliveryFee;
        $paid = $paymentStatus === 'paid' ? $total : 0;
        $when = $created->format('Y-m-d H:i:s');
        $lastEvent = $created->modify('+' . (count($states) - 1) . ' minutes')->format('Y-m-d H:i:s');
        $order->execute([
            next_number('ORD'), $accountIds['buyer'], $status, $accounts[0][1], $accounts[0][0], $accounts[0][2],
            $delivery, $delivery === 'delivery' ? 'Москва, ул. Новая, 10' : null,
            $delivery === 'pickup' ? 'Москва, Ленинградское шоссе, 16А' : null,
            $method, $paymentStatus, $price, $deliveryFee, $total, $paid, 'demo-' . bin2hex(random_bytes(16)), $when, $lastEvent,
        ]);
        $orderId = (int) $pdo->lastInsertId();
        $item->execute([$orderId, $variantId, $productId, $name, $sku, $color, $size, $price]);
        foreach ($states as $position => $state) {
            $actorId = $position === 0 ? $accountIds['buyer'] : ($position > 2 ? $accountIds['order_manager'] : null);
            $history->execute([$orderId, $state, $actorId, $historyNotes[$state], $created->modify("+$position minutes")->format('Y-m-d H:i:s')]);
        }
        $payment->execute([next_number('PAY'), $orderId, 'payment', $method, $paid ? 'success' : 'failed', $total, $lastEvent]);
        if ($status === 'S70') {
            $completedOrder = $orderId;
        } else {
            $reserve->execute([$variantId]);
        }
    }

    if ($completedOrder !== null) {
        $review = $pdo->prepare('INSERT INTO reviews (user_id, product_id, order_id, rating, body, status) VALUES (?, ?, ?, ?, ?, ?)');
        $review->execute([$accountIds['buyer'], $sampleProducts[0][1], $completedOrder, 5, 'Взяла свой обычный размер. На длинной прогулке пятку не натёрли, серый цвет в жизни чуть теплее.', 'pending']);
    }

    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    throw $error;
}

echo 'UrbanPace demo data has been created (' . (count($catalog) + $expansion['added'] + $sneakerUpdate['added']) . " products).\n";
