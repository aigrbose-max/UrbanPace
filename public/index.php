<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/commerce.php';
require dirname(__DIR__) . '/app/staff.php';
require dirname(__DIR__) . '/app/storefront.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");

$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'home';
$contentLevel = ob_get_level();
try {
    if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === app_url('/sitemap.xml')) {
        shop_sitemap();
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'quote') {
            require_user(['buyer']);
            header('Content-Type: application/json; charset=utf-8');
            $delivery = ($_POST['delivery_method'] ?? '') === 'pickup' ? 'pickup' : 'delivery';
            $promo = is_string($_POST['promo_code'] ?? null) ? mb_substr($_POST['promo_code'], 0, 40) : '';
            $quote = commerce_quote(commerce_cart(), $delivery, $promo);
            echo json_encode([
                'subtotal' => money($quote['subtotal']), 'discount' => money($quote['discount']),
                'delivery' => money($quote['delivery_fee']), 'total' => money($quote['total']),
                'message' => $quote['promo_error'] ?? ($promo !== '' ? 'Промокод применён.' : ''),
                'valid' => empty($quote['promo_error']),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (commerce_owns($action)) {
            commerce_handle($action);
        } elseif (str_starts_with($action, 'staff_')) {
            staffAction($action);
        } else {
            throw new HttpError(400, 'Неизвестное действие.');
        }
        redirect('/?page=' . rawurlencode($page));
    }

    $account = current_user();
    if (in_array($page, ['checkout', 'order'], true)) {
        $account = require_user(['buyer']);
    } elseif ($page === 'account') {
        $account = require_user();
        if ($account['role'] !== 'buyer') {
            redirect('/?page=staff');
        }
    } elseif ($page === 'staff') {
        $account = require_user(['order_manager', 'content_manager', 'admin']);
    }
    $titles = [
        'home' => 'Обувь для города', 'catalog' => 'Каталог обуви', 'product' => 'Карточка товара',
        'favorites' => 'Избранное', 'cart' => 'Корзина', 'checkout' => 'Оформление заказа',
        'login' => 'Вход', 'register' => 'Регистрация', 'account' => 'Личный кабинет',
        'order' => 'Заказ', 'staff' => 'Управление магазином', 'delivery' => 'Доставка и возврат',
    ];
    if (!isset($titles[$page])) {
        throw new HttpError(404, 'Такой страницы нет.');
    }

    ob_start();
    $details = match ($page) {
        'home' => shop_home(),
        'catalog' => shop_catalog(),
        'product' => shop_product(shop_param('slug')),
        'favorites' => shop_favorites(),
        'cart' => shop_cart(),
        'checkout' => shop_checkout($account),
        'login', 'register' => shop_auth($page === 'register'),
        'account' => shop_account($account),
        'order' => shop_order((int) shop_param('id')),
        'staff' => staffPage(),
        'delivery' => shop_delivery(),
    };
    $body = ob_get_clean();
    shop_shell($page, $titles[$page], $body, $account, $details);
} catch (Throwable $error) {
    while (ob_get_level() > $contentLevel) {
        ob_end_clean();
    }
    $status = $error instanceof HttpError ? $error->status : 500;
    $message = $error instanceof HttpError ? $error->getMessage() : 'Не удалось выполнить запрос. Попробуйте ещё раз.';
    if ($status >= 500) {
        error_log('UrbanPace: ' . $error);
    }
    http_response_code($status);
    ob_start();
    shop_empty($status === 404 ? 'Страница не найдена' : 'Не удалось продолжить', $message, 'В каталог', shop_link('catalog'));
    $body = ob_get_clean();
    shop_shell('error', 'UrbanPace', $body, null);
}
