<?php
declare(strict_types=1);

const SHOP_ORDER_STATE = [
    'S10' => 'Создан', 'S20' => 'Ожидает оплаты', 'S30' => 'На подтверждении',
    'S40' => 'Подтверждён', 'S50' => 'Готовится', 'S60' => 'Готов к самовывозу',
    'S61' => 'Передан в доставку', 'S70' => 'Выполнен', 'S80' => 'Отменён',
    'S90' => 'Возврат на рассмотрении', 'S95' => 'Возвращён',
];

function shop_date(string $date): string
{
    return (new DateTimeImmutable($date))->format('d.m.Y · H:i');
}

function shop_totals(array $data, bool $dynamic = false): void
{
    $labels = ['subtotal' => 'Товары', 'discount' => 'Промокод', 'delivery_fee' => 'Получение', 'total' => 'Итого'];
    ?>
    <dl class="totals">
        <?php foreach ($labels as $key => $label): ?>
            <div class="<?= $key === 'total' ? 'total-line' : '' ?>">
                <dt><?= e($label) ?></dt>
                <dd <?= $dynamic ? 'data-quote="' . e($key === 'delivery_fee' ? 'delivery' : $key) . '"' : '' ?>><?= $key === 'discount' && $data[$key] > 0 ? '−' : '' ?><?= e(money($data[$key])) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php
}

function shop_cart(): void
{
    $rows = commerce_cart();
    if (!$rows) {
        shop_empty('Корзина пуста', 'Выберите модель и подходящий размер в каталоге.', 'Смотреть каталог', shop_link('catalog'));
        return;
    }
    $available = !array_filter($rows, static fn ($row) => !$row['active'] || $row['available'] < $row['quantity']);
    ?>
    <section class="container page-section">
        <?php shop_head('Корзина', 'Каталог', shop_link('catalog')); ?>
        <div class="purchase-layout">
            <div class="line-items">
                <?php foreach ($rows as $row):
                    $productUrl = shop_link('product', ['slug' => $row['slug']]);
                    ?>
                    <article class="line-item">
                        <a class="line-photo" href="<?= e($productUrl) ?>"><img src="<?= e(shop_photo($row['image'])) ?>" alt="<?= e($row['name']) ?>" width="110" height="110"></a>
                        <div class="line-description">
                            <a class="card-title" href="<?= e($productUrl) ?>"><?= e($row['name']) ?></a>
                            <p class="muted">Размер <?= e(shop_size($row['size'])) ?> · <?= e($row['color']) ?></p>
                            <?php if (!$row['active'] || $row['available'] < $row['quantity']): ?><p class="form-error">Сейчас доступно <?= e($row['active'] ? $row['available'] : 0) ?>. Измените количество или удалите позицию.</p><?php endif; ?>
                            <div class="line-actions">
                                <?php if ($row['active'] && $row['available'] > 0): ?>
                                <form method="post" class="quantity-form">
                                    <?php shop_fields('cart_update', ['variant_id' => $row['variant_id']]); ?>
                                    <label class="sr-only" for="qt-<?= e($row['variant_id']) ?>">Количество <?= e($row['name']) ?></label>
                                    <input id="qt-<?= e($row['variant_id']) ?>" type="number" name="quantity" min="1" max="<?= min(99, (int) $row['available']) ?>" value="<?= e($row['quantity']) ?>" required>
                                    <button class="bare-link">Обновить</button>
                                </form>
                                <?php endif; ?>
                                <form method="post">
                                    <?php shop_fields('cart_update', ['variant_id' => $row['variant_id'], 'quantity' => 0]); ?>
                                    <button class="bare-link muted">Убрать</button>
                                </form>
                            </div>
                        </div>
                        <strong class="line-price"><?= e(money($row['line_total'])) ?></strong>
                    </article>
                <?php endforeach; ?>
            </div>
            <aside class="purchase-summary">
                <h2>Ваш заказ</h2>
                <div class="summary-line"><span>Товары</span><strong><?= e(money(commerce_quote($rows, 'pickup')['subtotal'])) ?></strong></div>
                <p class="muted">Стоимость доставки и скидка рассчитываются при оформлении.</p>
                <?php if ($available): ?><a class="btn" href="<?= e(shop_link('checkout')) ?>">К оформлению <?= shop_icon('arrow') ?></a>
                <?php else: ?><p class="form-error">Уточните количество товаров для оформления.</p><?php endif; ?>
            </aside>
        </div>
    </section>
    <?php
}

function shop_checkout(array $user): void
{
    $rows = commerce_cart();
    if (!$rows) {
        redirect('/?page=cart');
    }
    $draft = function_exists('commerce_checkout_draft') ? commerce_checkout_draft() : [];
    $method = ($draft['delivery_method'] ?? '') === 'pickup' ? 'pickup' : 'delivery';
    $payment = ($draft['payment_method'] ?? '') === 'on_receipt' ? 'on_receipt' : 'online';
    $promo = mb_substr((string) ($draft['promo_code'] ?? shop_param('promo_code')), 0, 32);
    $quote = commerce_quote($rows, $method, $promo);
    ?>
    <section class="container page-section">
        <?php shop_head('Оформление заказа', 'Корзина', shop_link('cart')); ?>
        <form method="post" class="purchase-layout checkout-form" data-checkout>
            <?php shop_fields('checkout', ['checkout_key' => commerce_checkout_key()]); ?>
            <div class="checkout-main">
                <fieldset class="checkout-step">
                    <legend>Контактные данные</legend>
                    <label class="field">Имя и фамилия<input name="contact_name" value="<?= e($draft['contact_name'] ?? $user['name']) ?>" required maxlength="100" autocomplete="name"></label>
                    <div class="field-pair">
                        <label class="field">Электронная почта<input type="email" name="contact_email" value="<?= e($draft['contact_email'] ?? $user['email']) ?>" required maxlength="190" autocomplete="email"></label>
                        <label class="field">Телефон<input type="tel" name="contact_phone" value="<?= e($draft['contact_phone'] ?? $user['phone']) ?>" required maxlength="32" autocomplete="tel"></label>
                    </div>
                </fieldset>
                <fieldset class="checkout-step">
                    <legend>Способ получения</legend>
                    <div class="choice-row">
                        <label class="choice"><input type="radio" name="delivery_method" value="delivery" <?= $method === 'delivery' ? 'checked' : '' ?>><span><strong>Доставка</strong><small>Курьером по вашему адресу</small></span></label>
                        <label class="choice"><input type="radio" name="delivery_method" value="pickup" <?= $method === 'pickup' ? 'checked' : '' ?>><span><strong>Самовывоз</strong><small>Бесплатно в пункте партнёра</small></span></label>
                    </div>
                    <label class="field receipt-field" data-method="delivery">Адрес доставки<input name="delivery_address" value="<?= e($draft['delivery_address'] ?? '') ?>" maxlength="250" minlength="8" autocomplete="street-address" placeholder="Город, улица, дом и квартира"></label>
                    <label class="field receipt-field" data-method="pickup">Партнёрский пункт<select name="pickup_point"><option value="">Выберите пункт</option><?php shop_options(commerce_pickup_points(), $draft['pickup_point'] ?? ''); ?></select></label>
                </fieldset>
                <fieldset class="checkout-step">
                    <legend>Способ оплаты</legend>
                    <div class="choice-row">
                        <label class="choice"><input type="radio" name="payment_method" value="online" <?= $payment === 'online' ? 'checked' : '' ?>><span><strong>Онлайн</strong><small>Без списания средств</small></span></label>
                        <label class="choice"><input type="radio" name="payment_method" value="on_receipt" <?= $payment === 'on_receipt' ? 'checked' : '' ?>><span><strong>При получении</strong><small>Расчёт при доставке или выдаче</small></span></label>
                    </div>
                </fieldset>
            </div>
            <aside class="purchase-summary">
                <h2>Ваш заказ</h2>
                <?php foreach ($rows as $row): ?><div class="mini-order-row"><span><?= e($row['name']) ?> × <?= e($row['quantity']) ?><small><?= e(shop_size($row['size'])) ?> · <?= e($row['color']) ?></small></span><strong><?= e(money($row['line_total'])) ?></strong></div><?php endforeach; ?>
                <label class="field promo-field">Промокод
                    <span class="promo-input"><input type="text" name="promo_code" value="<?= e($promo) ?>" maxlength="32" placeholder="Введите код"><button type="button" class="btn btn-outline" data-promo>Применить</button></span>
                </label>
                <p class="<?= $quote['promo_error'] ? 'form-error' : 'muted' ?> promo-message" data-promo-message aria-live="polite"><?= e($quote['promo_error'] ?? '') ?></p>
                <?php shop_totals($quote, true); ?>
                <button class="btn checkout-submit">Оформить заказ <?= shop_icon('arrow') ?></button>
            </aside>
        </form>
    </section>
    <?php
}

function shop_auth(bool $register): void
{
    $user = current_user();
    if ($user) {
        redirect($user['role'] === 'buyer' ? '/?page=account' : '/?page=staff');
    }
    ?>
    <section class="container page-section auth-layout">
        <div class="auth-photo"><img src="<?= e(shop_asset('img/campaign.webp')) ?>" alt="" width="1500" height="939"></div>
        <div class="auth-content">
            <?php shop_head($register ? 'Регистрация' : 'Вход'); ?>
            <p><?= $register ? 'Создайте аккаунт для оформления и отслеживания заказов.' : 'Войдите, чтобы оформить заказ и посмотреть историю покупок.' ?></p>
            <form method="post" class="stack-form">
                <?php shop_fields($register ? 'register' : 'login'); ?>
                <?php if ($register): ?><label class="field">Имя<input name="name" autocomplete="name" required maxlength="100"></label><?php endif; ?>
                <label class="field">Электронная почта<input type="email" name="email" autocomplete="email" required maxlength="190"></label>
                <?php if ($register): ?><label class="field">Телефон <small>необязательно</small><input type="tel" name="phone" autocomplete="tel" maxlength="32"></label><?php endif; ?>
                <label class="field">Пароль<input type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" <?= $register ? 'minlength="8"' : '' ?> maxlength="72" required><?php if ($register): ?><small>Не менее 8 символов.</small><?php endif; ?></label>
                <button class="btn"><?= $register ? 'Создать аккаунт' : 'Войти' ?> <?= shop_icon('arrow') ?></button>
            </form>
            <p><?= $register ? 'Уже есть аккаунт?' : 'Впервые в UrbanPace?' ?> <a class="bare-link" href="<?= e(shop_link($register ? 'login' : 'register')) ?>"><?= $register ? 'Войти' : 'Зарегистрироваться' ?></a></p>
        </div>
    </section>
    <?php
}

function shop_account(array $user): void
{
    $orders = commerce_orders();
    ?>
    <section class="container page-section">
        <div class="page-heading-row">
            <?php shop_head('Личный кабинет'); ?>
            <form method="post"><?php shop_fields('logout'); ?><button class="btn btn-outline">Выйти</button></form>
        </div>
        <div class="purchase-layout">
            <section class="account-orders">
                <h2>Мои заказы</h2>
                <?php if (!$orders): ?><p class="muted">Здесь появятся ваши заказы и их статусы.</p><a class="text-link" href="<?= e(shop_link('catalog')) ?>">Открыть каталог <?= shop_icon('arrow') ?></a><?php endif; ?>
                <?php foreach ($orders as $order): ?>
                    <a class="order-record" href="<?= e(shop_link('order', ['id' => $order['id']])) ?>">
                        <span><strong><?= e($order['number']) ?></strong><small><?= e(shop_date($order['created_at'])) ?></small></span>
                        <span><strong><?= e(money($order['total'])) ?></strong><small><?= e(SHOP_ORDER_STATE[$order['status']]) ?></small></span>
                        <?= shop_icon('arrow') ?>
                    </a>
                <?php endforeach; ?>
            </section>
            <aside class="purchase-summary">
                <h2>Контакты</h2>
                <form method="post" class="stack-form">
                    <?php shop_fields('profile'); ?>
                    <label class="field">Имя<input name="name" autocomplete="name" required maxlength="100" value="<?= e($user['name']) ?>"></label>
                    <label class="field">Электронная почта<input name="email" autocomplete="email" type="email" required maxlength="190" value="<?= e($user['email']) ?>"></label>
                    <label class="field">Телефон<input name="phone" autocomplete="tel" type="tel" maxlength="32" value="<?= e($user['phone']) ?>"></label>
                    <button class="btn btn-dark">Сохранить</button>
                </form>
            </aside>
        </div>
    </section>
    <?php
}

function shop_order(int $id): void
{
    $order = commerce_order($id);
    $items = commerce_order_items($id);
    $history = commerce_order_history($id);
    $requests = commerce_order_requests($id);
    $reviewed = commerce_reviewed_products();
    $status = $order['status'];
    $pending = (bool) array_filter($requests, static fn ($request) => $request['status'] === 'pending');
    $requestType = match (true) {
        $pending => '',
        $status === 'S70' => 'return',
        in_array($status, ['S30','S40','S50','S60','S61'], true) => 'cancel',
        default => '',
    };
    $paymentLabels = ['unpaid' => 'К оплате при получении', 'awaiting' => 'Ожидает оплаты', 'failed' => 'Оплата отклонена', 'paid' => 'Оплачено', 'refunded' => 'Средства возвращены', 'partially_refunded' => 'Средства возвращены частично'];
    ?>
    <section class="container page-section">
        <?php shop_head('Заказ ' . $order['number'], 'Мои заказы', shop_link('account')); ?>
        <div class="order-top"><span class="order-status"><?= e(SHOP_ORDER_STATE[$status]) ?></span><span class="muted"><?= e(shop_date($order['created_at'])) ?></span></div>
        <?php if ($status === 'S20'): ?>
        <section class="test-payment">
            <div><h2>Онлайн-оплата</h2><p>Выберите результат операции. Деньги не списываются.</p></div>
            <div class="payment-actions">
                <form method="post"><?php shop_fields('pay', ['order_id' => $id]); ?><button class="btn" name="result" value="success">Успешная оплата</button><button class="btn btn-outline" name="result" value="failed">Отказ оплаты</button></form>
                <form method="post"><?php shop_fields('pay_cancel', ['order_id' => $id]); ?><button class="bare-link" data-confirm="Отменить заказ и снять резерв?">Отменить заказ</button></form>
            </div>
        </section>
        <?php endif; ?>
        <div class="purchase-layout">
            <div>
                <h2>Состав заказа</h2>
                <div class="line-items">
                <?php foreach ($items as $item): ?>
                    <article class="line-item">
                        <a class="line-photo" href="<?= e(shop_link('product', ['slug' => $item['slug']])) ?>"><img src="<?= e(shop_photo($item['image'])) ?>" alt="<?= e($item['product_name']) ?>" width="110" height="110"></a>
                        <div class="line-description">
                            <strong><?= e($item['product_name']) ?></strong>
                            <p class="muted">Размер <?= e(shop_size($item['size'])) ?> · <?= e($item['color']) ?> · <?= e($item['quantity']) ?> шт.</p>
                            <?php if ($status === 'S70' && !in_array((int) $item['product_id'], $reviewed, true)): ?>
                            <details class="row-details">
                                <summary>Оставить отзыв</summary>
                                <form method="post" class="stack-form">
                                    <?php shop_fields('review', ['order_id' => $id, 'product_id' => $item['product_id']]); ?>
                                    <label class="field">Оценка<select name="rating" required><?php shop_options([5 => '5 — Отлично', 4 => '4 — Хорошо', 3 => '3 — Нормально', 2 => '2 — Плохо', 1 => '1 — Очень плохо'], '5'); ?></select></label>
                                    <label class="field">Ваш отзыв<textarea name="body" required minlength="10" maxlength="1200" rows="3"></textarea></label>
                                    <button class="btn btn-dark">Отправить отзыв</button>
                                </form>
                            </details>
                            <?php endif; ?>
                        </div>
                        <strong class="line-price"><?= e(money($item['unit_price'] * $item['quantity'])) ?></strong>
                    </article>
                <?php endforeach; ?>
                </div>
                <section class="order-timeline">
                    <h2>История заказа</h2>
                    <ol>
                    <?php foreach (array_reverse($history) as $change): ?>
                        <li><strong><?= e(SHOP_ORDER_STATE[$change['status']]) ?></strong><time><?= e(shop_date($change['created_at'])) ?></time><p><?= e(commerce_history_note($change['note'])) ?></p></li>
                    <?php endforeach; ?>
                    </ol>
                </section>
                <?php if ($requests || $requestType): ?>
                <section class="order-requests">
                    <h2>Отмена и возврат</h2>
                    <?php foreach ($requests as $request): ?>
                        <article class="request-record"><strong><?= $request['type'] === 'return' ? 'Запрос на возврат' : 'Запрос на отмену' ?> · <?= e(['pending' => 'На рассмотрении', 'approved' => 'Одобрен', 'rejected' => 'Отклонён'][$request['status']]) ?></strong><p><?= e($request['reason']) ?></p><?php if ($request['resolution']): ?><p><?= e($request['resolution']) ?></p><?php endif; ?></article>
                    <?php endforeach; ?>
                    <?php if ($requestType): ?>
                    <form method="post" class="stack-form">
                        <?php shop_fields('order_request', ['order_id' => $id, 'kind' => $requestType]); ?>
                        <label class="field"><?= $requestType === 'return' ? 'Причина возврата' : 'Причина отмены' ?><textarea name="reason" required minlength="5" maxlength="1000" rows="3"></textarea></label>
                        <button class="btn btn-outline"><?= $requestType === 'return' ? 'Запросить возврат' : 'Запросить отмену' ?></button>
                    </form>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
            <aside class="purchase-summary">
                <h2>Получение и оплата</h2>
                <dl class="order-facts">
                    <dt><?= $order['delivery_method'] === 'delivery' ? 'Доставка курьером' : 'Партнёрский самовывоз' ?></dt>
                    <dd><?= e($order['delivery_address'] ?: $order['pickup_point']) ?></dd>
                    <dt>Получатель</dt><dd><?= e($order['contact_name']) ?><br><?= e($order['contact_email']) ?><br><?= e($order['contact_phone']) ?></dd>
                    <dt><?= $order['payment_method'] === 'online' ? 'Онлайн-оплата' : 'Оплата при получении' ?></dt>
                    <dd><?= e($paymentLabels[$order['payment_status']]) ?><?php if ($order['payment_method'] === 'online'): ?><br><span class="muted">Без списания средств</span><?php endif; ?></dd>
                    <?php if ($order['refunded_total'] > 0): ?><dt>Сумма возврата</dt><dd><?= e(money($order['refunded_total'])) ?></dd><?php endif; ?>
                </dl>
                <?php shop_totals($order); ?>
            </aside>
        </div>
    </section>
    <?php
}

function shop_delivery(): void
{
    ?>
    <section class="container page-section">
        <?php shop_head('Доставка и возврат', 'Главная', shop_link()); ?>
        <div class="information-page">
            <section id="courier"><h2>Доставка курьером</h2><p>Укажите адрес при оформлении заказа. Доставка стоит 390 ₽ и бесплатна при сумме покупки от 7 000 ₽ после скидок. Менеджер согласует получение после подтверждения заказа.</p></section>
            <section id="pickup"><h2>Партнёрский самовывоз</h2><p>Выдача бесплатная. Выберите пункт при оформлении и дождитесь уведомления о готовности.</p><ul><?php foreach (commerce_pickup_points() as $point): ?><li><?= e($point) ?></li><?php endforeach; ?></ul></section>
            <section id="returns"><h2>Отмена или возврат</h2><p>Откройте заказ в личном кабинете, укажите причину и отправьте запрос менеджеру. Там же появится решение и новый статус заказа.</p><a class="text-link" href="<?= e(shop_link('account')) ?>">Мои заказы <?= shop_icon('arrow') ?></a></section>
        </div>
    </section>
    <?php
}
