<?php

declare(strict_types=1);

function staffGet(string $key, string $default = ''): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : $default;
}

function staffDate(mixed $value, string $format = 'd.m.Y H:i'): string
{
    return $value ? date($format, strtotime((string) $value)) : '—';
}

function staffFormOpen(string $action, array $fields = [], string $class = '', bool $upload = false): void
{
    ?>
    <form method="post" action="<?= e(app_url('/')) ?>" class="<?= e($class) ?>" <?= $upload ? 'enctype="multipart/form-data"' : '' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= e($action) ?>">
      <?php foreach ($fields as $name => $value): ?>
      <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
      <?php endforeach;
}

function staffOptions(array $options, mixed $selected = null): void
{
    foreach ($options as $value => $option) {
        ?><option value="<?= e($value) ?>" <?= (string) $selected === (string) $value ? 'selected' : '' ?>><?= e($option) ?></option><?php
    }
}

function staffActive(mixed $value, string $label = 'Активно'): void
{
    ?><label class="staff-check"><input type="checkbox" name="active" value="1" <?= (bool) $value ? 'checked' : '' ?>> <?= e($label) ?></label><?php
}

function staffFilterOpen(string $tab): void
{
    ?>
    <form class="staff-filters" method="get" action="<?= e(app_url('/')) ?>">
      <input type="hidden" name="page" value="staff">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?php
}

function staffPagination(string $tab, int $page, bool $next, array $params): void
{
    if (!$next && $page === 1) {
        return;
    }
    ?>
    <nav class="staff-pagination" aria-label="Страницы списка">
      <?php if ($page > 1): ?><a href="<?= e(staffLink($tab, $params + ['p' => $page - 1])) ?>">← Назад</a><?php endif ?>
      <span>Страница <?= e($page) ?></span>
      <?php if ($next): ?><a href="<?= e(staffLink($tab, $params + ['p' => $page + 1])) ?>">Далее →</a><?php endif ?>
    </nav>
    <?php
}

function staffPageIndex(): int
{
    return min(10000, max(1, (int) staffGet('p')));
}

function staffEmpty(string $message): void
{
    ?><p class="staff-empty"><?= e($message) ?></p><?php
}

function staffOrderState(string $status): void
{
    $tone = match ($status) {
        'S70' => 'done', 'S80', 'S95' => 'closed', 'S20', 'S90' => 'wait', default => 'open',
    };
    ?><span class="staff-state staff-state--<?= e($tone) ?>"><?= e(STAFF_STATUSES[$status] ?? $status) ?></span><?php
}

function staffOrdersView(): void
{
    $id = (int) staffGet('order');
    if ($id > 0) {
        staffOrderDetail($id);
        return;
    }
    $query = mb_substr(staffGet('q'), 0, 120);
    $status = staffGet('status');
    $requests = staffGet('requests') === '1';
    $conditions = ['1=1'];
    $args = [];
    if ($query !== '') {
        $conditions[] = '(o.number LIKE ? OR o.contact_email LIKE ? OR o.contact_name LIKE ? OR o.contact_phone LIKE ?)';
        $args = array_fill(0, 4, '%' . $query . '%');
    }
    if (isset(STAFF_STATUSES[$status])) {
        $conditions[] = 'o.status=?';
        $args[] = $status;
    }
    if ($requests) {
        $conditions[] = "EXISTS (SELECT 1 FROM order_requests r WHERE r.order_id=o.id AND r.status='pending')";
    }
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $result = staffQuery("SELECT o.*, (SELECT COUNT(*) FROM order_requests r WHERE r.order_id=o.id AND r.status='pending') pending
        FROM orders o WHERE " . implode(' AND ', $conditions) . " ORDER BY o.created_at DESC,o.id DESC LIMIT 26 OFFSET {$offset}", $args)->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Заказы</h2></div>
    <?php staffFilterOpen('orders') ?>
      <label>Поиск<input name="q" value="<?= e($query) ?>" placeholder="Номер, имя, почта или телефон" maxlength="120"></label>
      <label>Статус<select name="status"><?php staffOptions(['' => 'Все статусы'] + STAFF_STATUSES, $status) ?></select></label>
      <label class="staff-check"><input type="checkbox" name="requests" value="1" <?= $requests ? 'checked' : '' ?>> Есть обращения</label>
      <button class="staff-button">Найти</button>
    </form>
    <?php if (!$result): staffEmpty('Заказы по выбранным условиям не найдены.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table">
      <thead><tr><th>Номер и дата</th><th>Покупатель</th><th>Получение</th><th>Оплата</th><th>Статус</th><th class="staff-right">Сумма</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($result, 0, 25) as $row): ?>
        <tr>
          <td><a class="staff-primary-link" href="<?= e(staffLink('orders', ['order' => $row['id']])) ?>"><?= e($row['number']) ?></a><small><?= e(staffDate($row['created_at'])) ?></small></td>
          <td><?= e($row['contact_name']) ?><small><?= e($row['contact_email']) ?></small></td>
          <td><?= e($row['delivery_method'] === 'pickup' ? 'Самовывоз' : 'Доставка') ?></td>
          <td><?= e(STAFF_PAYMENT_STATES[$row['payment_status']] ?? $row['payment_status']) ?></td>
          <td><?php staffOrderState($row['status']) ?><?php if ($row['pending']): ?><small>Есть обращение</small><?php endif ?></td>
          <td class="staff-right"><?= e(money($row['total'])) ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
    <?php staffPagination('orders', $page, count($result) > 25, ['q' => $query, 'status' => $status, 'requests' => $requests ? '1' : '']);
}

function staffOrderDetail(int $id): void
{
    $order = staffFind('SELECT * FROM orders WHERE id=?', [$id], 'Заказ не найден.');
    $items = staffQuery('SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$id])->fetchAll();
    $requests = staffQuery('SELECT * FROM order_requests WHERE order_id=? ORDER BY id DESC', [$id])->fetchAll();
    $history = staffQuery('SELECT h.*,u.name actor FROM order_status_history h LEFT JOIN users u ON u.id=h.actor_id WHERE h.order_id=? ORDER BY h.id DESC', [$id])->fetchAll();
    $payments = staffQuery('SELECT * FROM payments WHERE order_id=? ORDER BY id DESC', [$id])->fetchAll();
    $notifications = staffQuery('SELECT * FROM notifications WHERE order_id=? ORDER BY id DESC', [$id])->fetchAll();
    ?>
    <a class="staff-back staff-local-back" href="<?= e(staffLink('orders')) ?>">← Все заказы</a>
    <div class="staff-section-title"><div><h2><?= e($order['number']) ?></h2><small><?= e(staffDate($order['created_at'])) ?></small></div><?php staffOrderState($order['status']) ?></div>
    <dl class="staff-meta">
      <div><dt>Покупатель</dt><dd><?= e($order['contact_name']) ?><br><a href="mailto:<?= e($order['contact_email']) ?>"><?= e($order['contact_email']) ?></a><br><?= e($order['contact_phone']) ?></dd></div>
      <div><dt><?= $order['delivery_method'] === 'pickup' ? 'Партнёрский самовывоз' : 'Доставка' ?></dt><dd><?= e(($order['delivery_method'] === 'pickup' ? $order['pickup_point'] : $order['delivery_address']) ?: '—') ?></dd>
      <?php if ($order['fulfillment_partner']): ?><dd>Исполнитель · <?= e($order['fulfillment_partner']) ?></dd><?php endif ?>
      <?php if ($order['tracking_number']): ?><dd>Номер отправления · <?= e($order['tracking_number']) ?></dd><?php endif ?></div>
      <div><dt><?= $order['payment_method'] === 'online' ? 'Онлайн-оплата без списания' : 'Оплата при получении' ?></dt><dd><?= e(STAFF_PAYMENT_STATES[$order['payment_status']] ?? $order['payment_status']) ?></dd>
      <?php if (staffMoneyCents($order['paid_total'])): ?><dd>Получено <?= e(money($order['paid_total'])) ?></dd><?php endif ?>
      <?php if (staffMoneyCents($order['refunded_total'])): ?><dd>Возвращено <?= e(money($order['refunded_total'])) ?></dd><?php endif ?></div>
    </dl>
    <div class="staff-order-layout">
      <section>
        <h3>Состав заказа</h3>
        <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Модель</th><th>Размер и цвет</th><th>Количество</th><th class="staff-right">Цена за пару</th></tr></thead><tbody>
          <?php foreach ($items as $item): ?>
          <tr><td><?= e($item['product_name']) ?><small><?= e($item['sku']) ?></small></td><td><?= e(staffSize($item['size'])) ?> · <?= e($item['color']) ?></td><td><?= e($item['quantity']) ?></td><td class="staff-right"><?= e(money($item['unit_price'])) ?></td></tr>
          <?php endforeach ?>
        </tbody></table></div>
        <dl class="staff-totals"><div><dt>Товары</dt><dd><?= e(money($order['subtotal'])) ?></dd></div><div><dt>Скидка</dt><dd>−<?= e(money($order['discount'])) ?></dd></div>
          <div><dt>Получение</dt><dd><?= e(money($order['delivery_fee'])) ?></dd></div><div><dt>Итого</dt><dd><?= e(money($order['total'])) ?></dd></div></dl>
      </section>
      <section class="staff-actions-panel">
        <h3>Обработка заказа</h3>
        <?php staffOrderForms($order, $requests) ?>
      </section>
    </div>
    <?php if ($requests): ?>
    <section class="staff-block"><h3>Обращения покупателя</h3>
      <?php foreach ($requests as $request): ?>
      <article class="staff-request">
        <div class="staff-section-title"><h4><?= e($request['type'] === 'return' ? 'Возврат' : 'Отмена') ?> · <?= e($request['number'] ?: '#' . $request['id']) ?></h4><small><?= e(staffDate($request['created_at'])) ?></small></div>
        <p><?= e($request['reason']) ?></p>
        <?php if ($request['status'] === 'pending'): ?>
          <?php staffFormOpen('staff_request', ['request_id' => $request['id'], 'order_id' => $id], 'staff-request-form') ?>
            <label>Решение<textarea name="reason" required maxlength="500" rows="2" placeholder="Причина и результат рассмотрения"></textarea></label>
            <?php if ($request['type'] === 'return'): ?><p class="staff-hint">Подтвердите после приёмки у партнёра. Система восстановит остатки и учтёт возврат оплаченной суммы.</p><?php endif ?>
            <div class="staff-form-buttons"><button class="staff-button" name="decision" value="approve"><?= $request['type'] === 'return' ? 'Подтвердить возврат' : 'Подтвердить отмену' ?></button>
            <button class="staff-button staff-button--line" name="decision" value="reject">Отклонить</button></div>
          </form>
        <?php else: ?>
          <p class="staff-hint"><?= $request['status'] === 'approved' ? 'Одобрено' : 'Отклонено' ?> · <?= e(staffDate($request['updated_at'])) ?></p><p><?= e($request['resolution'] ?: '') ?></p>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </section>
    <?php endif ?>
    <section class="staff-block staff-audit">
      <div><h3>История заказа</h3>
        <ol class="staff-history">
        <?php foreach ($history as $row): ?><li><small><?= e(staffDate($row['created_at'])) ?> · <?= e($row['actor'] ?: 'UrbanPace') ?></small><strong><?= e(STAFF_STATUSES[$row['status']] ?? $row['status']) ?></strong><p><?= e(commerce_history_note($row['note'])) ?></p></li><?php endforeach ?>
        </ol>
      </div>
      <div><h3>Платежи</h3>
        <?php if (!$payments): ?><p class="staff-hint">Платёжных операций пока нет.</p><?php endif ?>
        <ul class="staff-operation-list"><?php foreach ($payments as $row): ?>
          <li><strong><?= $row['type'] === 'refund' ? 'Возврат' : 'Оплата' ?> · <?= e(money($row['amount'])) ?></strong><small><?= e(staffDate($row['created_at'])) ?> · <?= e($row['number'] ?: '#' . $row['id']) ?> · <?= $row['status'] === 'success' ? 'Учтён' : 'Отказ' ?></small></li>
        <?php endforeach ?></ul>
        <h3>Уведомления</h3>
        <?php if (!$notifications): ?><p class="staff-hint">Уведомлений пока нет.</p><?php endif ?>
        <ul class="staff-operation-list"><?php foreach ($notifications as $row): ?>
          <li><strong><?= e($row['subject']) ?></strong><small><?= e(staffDate($row['created_at'])) ?> · <?= e($row['number'] ?: '#' . $row['id']) ?> · <?= e(['pending'=>'В очереди','sent'=>'Отправлено','failed'=>'Ошибка'][$row['status']] ?? $row['status']) ?></small></li>
        <?php endforeach ?></ul>
      </div>
    </section>
    <?php
}

function staffOrderForms(array $order, array $requests): void
{
    $id = $order['id'];
    $status = $order['status'];
    $pendingCancel = array_filter($requests, static fn(array $request): bool => $request['status'] === 'pending' && $request['type'] === 'cancel');
    $step = match ($status) {
        'S30' => 'confirm', 'S40' => 'prepare', 'S50' => 'ready', 'S60','S61' => 'complete', default => null,
    };
    if ($pendingCancel) {
        ?><p class="staff-hint">Откройте обращение покупателя ниже и укажите решение.</p><?php
    } elseif ($step) {
        $title = match ($step) {
            'confirm' => 'Подтвердить заказ', 'prepare' => 'Начать подготовку',
            'ready' => $order['delivery_method'] === 'pickup' ? 'Готов к самовывозу' : 'Передать в доставку',
            'complete' => 'Отметить получение',
        };
        staffFormOpen('staff_order', ['order_id' => $id, 'step' => $step], 'staff-stack');
        if ($step === 'prepare'): ?>
          <label>Внешний исполнитель<input name="partner" required maxlength="160" placeholder="Название партнёра"></label>
        <?php elseif ($step === 'ready' && $order['delivery_method'] === 'delivery'): ?>
          <label>Номер отправления<input name="tracking" maxlength="80" placeholder="Если его предоставил партнёр"></label>
        <?php elseif ($step === 'complete' && $order['payment_method'] === 'on_receipt' && staffMoneyCents($order['paid_total']) < staffMoneyCents($order['total'])): ?>
          <label class="staff-check"><input type="checkbox" name="paid_received" value="1" required> Получено <?= e(money($order['total'])) ?></label>
        <?php endif ?>
        <label>Комментарий<textarea name="note" maxlength="500" rows="2" placeholder="При необходимости"></textarea></label>
        <button class="staff-button"><?= e($title) ?></button>
        </form>
        <?php
    } elseif ($status === 'S20') {
        ?><p class="staff-hint">Покупатель может завершить оплату на странице заказа.</p><?php
    } elseif ($status === 'S90') {
        ?><p class="staff-hint">Завершите рассмотрение возврата в обращениях ниже.</p><?php
    } else {
        ?><p class="staff-hint">Заказ <?= e(mb_strtolower(STAFF_STATUSES[$status])) ?>.</p><?php
    }
    if ($status === 'S30'): ?>
    <details class="staff-disclosure"><summary>Запросить уточнение</summary>
      <?php staffFormOpen('staff_order', ['order_id' => $id, 'step' => 'clarify'], 'staff-stack') ?>
        <label>Сообщение покупателю<textarea name="note" maxlength="500" required rows="3"></textarea></label><button class="staff-button staff-button--line">Отправить</button>
      </form>
    </details>
    <?php endif ?>
    <?php if ($status === 'S50' && !$pendingCancel): ?>
    <details class="staff-disclosure"><summary>Повторить подготовку</summary>
      <?php staffFormOpen('staff_order', ['order_id' => $id, 'step' => 'reprepare'], 'staff-stack') ?>
        <label>Причина повтора<textarea name="note" required maxlength="500" rows="3"></textarea></label><button class="staff-button staff-button--line">Записать результат проверки</button>
      </form>
    </details>
    <?php endif ?>
    <?php if (!$pendingCancel && in_array($status, ['S20','S30','S40','S50','S60','S61'], true)): ?>
    <details class="staff-disclosure"><summary>Отменить заказ</summary>
      <?php staffFormOpen('staff_order', ['order_id' => $id, 'step' => 'cancel'], 'staff-stack') ?>
        <label>Причина<textarea name="note" maxlength="500" required rows="3"></textarea></label><button class="staff-button staff-button--danger">Подтвердить отмену</button>
      </form>
    </details>
    <?php endif;
}

function staffStockView(): void
{
    $query = mb_substr(staffGet('q'), 0, 120);
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $term = '%' . $query . '%';
    $variants = staffQuery("SELECT v.*,p.name product,p.active model_active FROM product_variants v JOIN products p ON p.id=v.product_id
        WHERE v.sku LIKE ? OR p.name LIKE ? ORDER BY v.updated_at DESC,v.id DESC LIMIT 26 OFFSET {$offset}", [$term,$term])->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Остатки у партнёров</h2></div>
    <?php staffFilterOpen('stock') ?>
      <label>Поиск<input name="q" value="<?= e($query) ?>" placeholder="Артикул варианта или модель" maxlength="120"></label><button class="staff-button">Найти</button>
    </form>
    <?php if (!$variants): staffEmpty('Размерные варианты не найдены.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Вариант</th><th>Размер и цвет</th><th>Резерв</th><th>Свободно</th><th>Количество у партнёра</th><th>Уточнено</th></tr></thead><tbody>
      <?php foreach (array_slice($variants, 0, 25) as $row): ?>
      <tr><td><?= e($row['product']) ?><small><?= e($row['sku']) ?><?= !$row['model_active'] || !$row['active'] ? ' · Скрыт' : '' ?></small></td>
        <td><?= e(staffSize($row['size'])) ?> · <?= e($row['color']) ?></td><td><?= e($row['reserved_qty']) ?></td><td><?= e($row['stock_qty'] - $row['reserved_qty']) ?></td>
        <td><?php staffFormOpen('staff_update_stock', ['variant_id' => $row['id'], 'p' => $page, 'q' => $query], 'staff-inline') ?>
          <input type="number" aria-label="Количество у партнёра <?= e($row['sku']) ?>" name="stock_qty" min="<?= e($row['reserved_qty']) ?>" max="999999" required value="<?= e($row['stock_qty']) ?>">
          <button class="staff-button staff-button--line staff-button--small">Обновить</button></form></td><td><?= e(staffDate($row['updated_at'])) ?></td></tr>
      <?php endforeach ?>
    </tbody></table></div>
    <?php staffPagination('stock', $page, count($variants) > 25, ['q' => $query]);
}

function staffSize(mixed $number): string
{
    return rtrim(rtrim(number_format((float) $number, 1, ',', ''), '0'), ',');
}

function staffCatalogView(): void
{
    $selected = staffGet('product');
    if ($selected === 'new' || (int) $selected > 0) {
        staffProductDetail((int) $selected);
        return;
    }
    $query = mb_substr(staffGet('q'), 0, 120);
    $term = '%' . $query . '%';
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $products = staffQuery("SELECT p.*,c.name category,c.audience,c.active category_active,
        (SELECT path FROM product_images i WHERE i.product_id=p.id ORDER BY i.sort_order,i.id LIMIT 1) image,
        (SELECT SUM(stock_qty-reserved_qty) FROM product_variants v WHERE v.product_id=p.id AND v.active=1) available
        FROM products p JOIN categories c ON c.id=p.category_id
        WHERE p.name LIKE ? OR p.model_code LIKE ? OR p.brand LIKE ? ORDER BY p.id DESC LIMIT 26 OFFSET {$offset}", [$term,$term,$term])->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Каталог</h2><a class="staff-button" href="<?= e(staffLink('catalog', ['product' => 'new'])) ?>">Добавить товар</a></div>
    <?php staffFilterOpen('catalog') ?>
      <label>Поиск<input name="q" value="<?= e($query) ?>" placeholder="Модель, код или бренд" maxlength="120"></label><button class="staff-button staff-button--line">Найти</button>
    </form>
    <?php if (!$products): staffEmpty('Товары не найдены.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Модель</th><th>Категория</th><th>На витрине</th><th>Свободно, пар</th><th class="staff-right">Цена</th></tr></thead><tbody>
      <?php foreach (array_slice($products, 0, 25) as $product): ?>
      <tr><td><div class="staff-product-cell">
        <?php if ($product['image']): ?><img src="<?= e(app_url($product['image'])) ?>" alt="" loading="lazy"><?php endif ?>
        <div><a class="staff-primary-link" href="<?= e(staffLink('catalog', ['product' => $product['id']])) ?>"><?= e($product['name']) ?></a><small><?= e($product['model_code'] ?: sprintf('UP-%06d', $product['id'])) ?> · <?= e($product['brand']) ?></small></div>
      </div></td><td><?= e($product['category']) ?><small><?= e(STAFF_AUDIENCES[$product['audience']]) ?></small></td><td><?= $product['active'] && $product['category_active'] ? 'Да' : 'Скрыт' ?></td>
      <td><?= e($product['available'] ?? 0) ?></td><td class="staff-right"><?= e(money($product['price'])) ?></td></tr>
      <?php endforeach ?>
    </tbody></table></div>
    <?php staffPagination('catalog', $page, count($products) > 25, ['q' => $query]);
}

function staffProductDetail(int $id): void
{
    $product = $id ? staffFind('SELECT * FROM products WHERE id=?', [$id], 'Товар не найден.') : [];
    $categories = staffQuery('SELECT id,name,audience,active FROM categories ORDER BY audience,name')->fetchAll();
    $labels = [];
    foreach ($categories as $category) {
        $labels[$category['id']] = STAFF_AUDIENCES[$category['audience']] . ' · ' . $category['name'] . (!$category['active'] ? ' (скрыта)' : '');
    }
    ?>
    <a class="staff-back staff-local-back" href="<?= e(staffLink('catalog')) ?>">← В каталог</a>
    <div class="staff-section-title"><div><h2><?= e($product['name'] ?? 'Новый товар') ?></h2><?php if ($id): ?><small><?= e($product['model_code']) ?></small><?php endif ?></div>
      <?php if ($id && $product['active']): ?><a class="staff-back" href="<?= e(app_url('/?' . http_build_query(['page' => 'product', 'slug' => $product['slug']]))) ?>">На витрине ↗</a><?php endif ?>
    </div>
    <?php if (!$labels): ?>
    <p class="staff-empty">Сначала <a href="<?= e(staffLink('categories')) ?>">добавьте категорию</a>.</p>
    <?php return; endif ?>
    <?php staffFormOpen('staff_product', ['product_id' => $id], 'staff-edit staff-grid-form') ?>
      <label>Название<input name="name" value="<?= e($product['name'] ?? '') ?>" maxlength="160" required></label>
      <label>Бренд<input name="brand" value="<?= e($product['brand'] ?? '') ?>" maxlength="100" required></label>
      <label>Категория<select name="category_id" required><?php staffOptions($labels,$product['category_id'] ?? null) ?></select></label>
      <label>Адрес карточки<input name="slug" value="<?= e($product['slug'] ?? '') ?>" maxlength="120" placeholder="Создаётся автоматически" pattern="[a-z0-9]+(?:-[a-z0-9]+)*"></label>
      <label>Стиль<select name="style" required><?php staffOptions(STAFF_STYLES,$product['style'] ?? '10') ?></select></label>
      <label>Сезон<select name="season" required><?php staffOptions(STAFF_SEASONS,$product['season'] ?? '04') ?></select></label>
      <label>Цена, ₽<input name="price" type="number" min="1" max="10000000" step="0.01" value="<?= e($product['price'] ?? '') ?>" required></label>
      <label>Цена до скидки, ₽<input name="old_price" type="number" min="1" max="10000000" step="0.01" value="<?= e($product['old_price'] ?? '') ?>"></label>
      <label class="staff-field-wide">Материалы<textarea name="materials" maxlength="500" rows="2" required><?= e($product['materials'] ?? '') ?></textarea></label>
      <label class="staff-field-wide">Описание<textarea name="description" maxlength="6000" rows="4" required><?= e($product['description'] ?? '') ?></textarea></label>
      <div class="staff-field-wide staff-form-buttons"><?php staffActive($product['active'] ?? false, 'Показывать на витрине') ?><button class="staff-button">Сохранить карточку</button></div>
    </form>
    <?php if (!$id) { return; } ?>
    <section class="staff-block"><h3>Фотографии</h3><?php staffImagesView($id) ?></section>
    <section class="staff-block"><h3>Размеры и цвета</h3><?php staffVariantsView($id) ?></section>
    <?php
}

function staffImagesView(int $id): void
{
    $images = staffQuery('SELECT * FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$id])->fetchAll();
    if ($images): ?>
    <ul class="staff-gallery">
      <?php foreach ($images as $index => $image): ?>
      <li><img src="<?= e(app_url($image['path'])) ?>" alt="<?= e($image['alt']) ?>" loading="lazy">
        <?php if ($index === 0): ?><small>Обложка</small><?php endif ?>
        <div class="staff-form-buttons">
        <?php if ($index > 0): ?>
        <?php staffFormOpen('staff_cover_image', ['product_id' => $id, 'image_id' => $image['id']]) ?><button class="staff-button staff-button--line staff-button--small">На обложку</button></form>
        <?php endif ?>
        <?php staffFormOpen('staff_remove_image', ['product_id' => $id, 'image_id' => $image['id']]) ?><button class="staff-button staff-button--line staff-button--small">Убрать</button></form>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
    <?php else: ?><p class="staff-hint">У товара пока нет фотографий.</p><?php endif ?>
    <?php staffFormOpen('staff_image', ['product_id' => $id], 'staff-filters', true) ?>
      <label>Фотографии товара<input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" required><small>До 6 фото за раз, JPEG, PNG или WebP.</small></label>
      <label>Подпись<input name="alt" placeholder="По умолчанию название товара" maxlength="250"></label><button class="staff-button">Загрузить</button>
    </form>
    <?php
}

function staffVariantsView(int $id): void
{
    $variants = staffQuery('SELECT * FROM product_variants WHERE product_id=? ORDER BY color,size', [$id])->fetchAll();
    if ($variants): ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Артикул</th><th>Цвет</th><th>Размер</th><th>Резерв</th><th>Свободно</th><th>Остаток и видимость</th></tr></thead><tbody>
      <?php foreach ($variants as $variant): ?>
      <tr><td><?= e($variant['sku']) ?></td><td><?= e($variant['color']) ?></td><td><?= e(staffSize($variant['size'])) ?></td><td><?= e($variant['reserved_qty']) ?></td><td><?= e($variant['stock_qty'] - $variant['reserved_qty']) ?></td><td>
        <?php staffFormOpen('staff_variant', ['variant_id' => $variant['id'], 'product_id' => $id], 'staff-inline') ?>
          <input type="number" aria-label="Остаток <?= e($variant['sku']) ?>" name="stock_qty" value="<?= e($variant['stock_qty']) ?>" min="<?= e($variant['reserved_qty']) ?>" max="999999" required>
          <?php staffActive($variant['active'], 'На витрине') ?><button class="staff-button staff-button--line staff-button--small">Сохранить</button>
        </form></td></tr>
      <?php endforeach ?>
    </tbody></table></div>
    <?php else: ?><p class="staff-hint">Добавьте размерный вариант, чтобы открыть покупку товара.</p><?php endif ?>
    <?php staffFormOpen('staff_variant', ['variant_id' => 0, 'product_id' => $id], 'staff-filters staff-edit') ?>
      <label>Цвет<select name="color_code" required><?php staffOptions(array_map(static fn(array $color): string => $color[0], STAFF_COLORS)) ?></select></label>
      <label>Размер<input name="size" type="number" min="15" max="55" step="0.1" required></label>
      <label>На руках у партнёра<input name="stock_qty" type="number" min="0" max="999999" required></label>
      <?php staffActive(true, 'На витрине') ?><button class="staff-button">Добавить вариант</button>
    </form>
    <?php
}

function staffCategoriesView(): void
{
    $id = (int) staffGet('category');
    $current = $id > 0 ? staffFind('SELECT * FROM categories WHERE id=?', [$id], 'Категория не найдена.') : [];
    $categories = staffQuery('SELECT c.*,(SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) product_count FROM categories c ORDER BY audience,name')->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Категории</h2><?php if ($id): ?><a class="staff-back" href="<?= e(staffLink('categories')) ?>">Добавить новую</a><?php endif ?></div>
    <?php staffFormOpen('staff_category', ['category_id' => $id], 'staff-filters staff-edit') ?>
      <label>Название<input name="name" value="<?= e($current['name'] ?? '') ?>" maxlength="100" required></label>
      <label>Адрес<input name="slug" value="<?= e($current['slug'] ?? '') ?>" maxlength="100" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" placeholder="krossovki-m" required></label>
      <label>Группа<select name="audience" required><?php staffOptions(STAFF_AUDIENCES, $current['audience'] ?? null) ?></select></label>
      <?php staffActive($current['active'] ?? true, 'На витрине') ?><button class="staff-button"><?= $id ? 'Сохранить' : 'Добавить категорию' ?></button>
    </form>
    <?php if (!$categories): staffEmpty('Категорий пока нет.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Категория</th><th>Адрес</th><th>Группа</th><th>Товары</th><th>На витрине</th></tr></thead><tbody>
      <?php foreach ($categories as $row): ?><tr>
      <td><a class="staff-primary-link" href="<?= e(staffLink('categories', ['category' => $row['id']])) ?>"><?= e($row['name']) ?></a></td><td><?= e($row['slug']) ?></td><td><?= e(STAFF_AUDIENCES[$row['audience']]) ?></td><td><?= e($row['product_count']) ?></td><td><?= $row['active'] ? 'Да' : 'Скрыта' ?></td>
      </tr><?php endforeach ?>
    </tbody></table></div>
    <?php
}

function staffReviewsView(): void
{
    $states = ['pending' => 'На проверке', 'published' => 'Опубликован', 'rejected' => 'Отклонён'];
    $filter = staffGet('state', 'pending');
    $filter = isset($states[$filter]) ? $filter : '';
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $where = $filter ? 'WHERE r.status=?' : '';
    $reviews = staffQuery("SELECT r.*,u.name author,p.name product,o.number order_number FROM reviews r JOIN users u ON u.id=r.user_id
        JOIN products p ON p.id=r.product_id JOIN orders o ON o.id=r.order_id {$where}
        ORDER BY r.created_at DESC,r.id DESC LIMIT 26 OFFSET {$offset}", $filter ? [$filter] : [])->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Отзывы</h2></div>
    <?php staffFilterOpen('reviews') ?><label>Статус<select name="state"><?php staffOptions(['' => 'Все отзывы'] + $states,$filter) ?></select></label><button class="staff-button">Показать</button></form>
    <?php if (!$reviews): staffEmpty('В этом разделе пока нет отзывов.'); return; endif ?>
    <div class="staff-review-list">
    <?php foreach (array_slice($reviews, 0, 25) as $row): ?>
      <article class="staff-request">
        <div class="staff-section-title"><div><h3><?= e($row['product']) ?></h3><small><?= e($row['author']) ?> · <?= e($row['order_number']) ?> · <?= e(staffDate($row['created_at'])) ?></small></div><strong><?= e($row['rating']) ?> / 5 <small><?= e($states[$row['status']]) ?></small></strong></div>
        <p><?= e($row['body']) ?></p>
        <?php if ($row['moderation_note']): ?><p class="staff-hint">Решение модератора · <?= e($row['moderation_note']) ?></p><?php endif ?>
        <?php staffFormOpen('staff_review', ['review_id' => $row['id']], 'staff-filters') ?>
          <label>Комментарий модератора<input name="note" value="<?= e($row['moderation_note']) ?>" maxlength="500" placeholder="Для отклонения укажите причину"></label>
          <?php if ($row['status'] !== 'published'): ?><button class="staff-button" name="decision" value="published">Опубликовать</button><?php endif ?>
          <?php if ($row['status'] !== 'rejected'): ?><button class="staff-button staff-button--line" name="decision" value="rejected">Отклонить</button><?php endif ?>
        </form>
      </article>
    <?php endforeach ?>
    </div>
    <?php staffPagination('reviews', $page, count($reviews) > 25, ['state' => $filter]);
}

function staffUsersView(array $actor): void
{
    $query = mb_substr(staffGet('q'), 0, 120);
    $role = staffGet('role');
    $term = '%' . $query . '%';
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $args = [$term,$term,$term];
    $condition = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    if (isset(STAFF_ROLES[$role])) {
        $condition .= ' AND role=?';
        $args[] = $role;
    }
    $users = staffQuery("SELECT id,name,email,phone,role,active,created_at FROM users WHERE {$condition} ORDER BY id DESC LIMIT 26 OFFSET {$offset}", $args)->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Пользователи</h2></div>
    <?php staffFilterOpen('users') ?>
      <label>Поиск<input name="q" value="<?= e($query) ?>" placeholder="Имя, почта или телефон" maxlength="120"></label>
      <label>Роль<select name="role"><?php staffOptions(['' => 'Все роли'] + STAFF_ROLES,$role) ?></select></label><button class="staff-button">Найти</button>
    </form>
    <?php if (!$users): staffEmpty('Пользователи не найдены.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Учётная запись</th><th>Телефон</th><th>Регистрация</th><th>Доступ</th></tr></thead><tbody>
      <?php foreach (array_slice($users, 0, 25) as $row): ?>
      <tr><td><?= e($row['name']) ?><small><?= e($row['email']) ?></small></td><td><?= e($row['phone'] ?: '—') ?></td><td><?= e(staffDate($row['created_at'], 'd.m.Y')) ?></td><td>
      <?php if ((int) $row['id'] === (int) $actor['id']): ?><?= e(STAFF_ROLES[$row['role']]) ?><small>Ваша учётная запись</small>
      <?php else: staffFormOpen('staff_user', ['user_id' => $row['id']], 'staff-inline') ?>
        <select name="role" aria-label="Роль <?= e($row['name']) ?>"><?php staffOptions(STAFF_ROLES,$row['role']) ?></select>
        <?php staffActive($row['active'], 'Вход разрешён') ?><button class="staff-button staff-button--line staff-button--small">Сохранить</button>
        </form>
      <?php endif ?>
      </td></tr>
      <?php endforeach ?>
    </tbody></table></div>
    <?php staffPagination('users', $page, count($users) > 25, ['q' => $query, 'role' => $role]);
}

function staffPromosView(): void
{
    $id = (int) staffGet('promo');
    $promo = $id > 0 ? staffFind('SELECT * FROM promo_codes WHERE id=?', [$id], 'Промокод не найден.') : [];
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $promos = staffQuery("SELECT * FROM promo_codes ORDER BY id DESC LIMIT 26 OFFSET {$offset}")->fetchAll();
    ?>
    <div class="staff-section-title"><h2>Промокоды</h2><?php if ($id): ?><a class="staff-back" href="<?= e(staffLink('promos')) ?>">Добавить новый</a><?php endif ?></div>
    <?php staffFormOpen('staff_promo', ['promo_id' => $id], 'staff-edit staff-grid-form') ?>
      <label>Код<input name="code" value="<?= e($promo['code'] ?? '') ?>" required maxlength="25" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{2,24}" placeholder="PACE10"></label>
      <label>Тип скидки<select name="discount_type"><?php staffOptions(['percent'=>'Процент от суммы товаров','fixed'=>'Фиксированная сумма в ₽'],$promo['discount_type'] ?? null) ?></select></label>
      <label>Значение скидки<input type="number" name="discount_value" min="0.01" max="10000000" step="0.01" value="<?= e($promo['discount_value'] ?? '') ?>" required></label>
      <label>Минимальная сумма товаров, ₽<input type="number" name="min_subtotal" min="0" max="10000000" step="0.01" value="<?= e($promo['min_subtotal'] ?? 0) ?>"></label>
      <label>Действует с<input name="starts_at" type="datetime-local" value="<?= empty($promo['starts_at']) ? '' : e(staffDate($promo['starts_at'], 'Y-m-d\TH:i')) ?>"></label>
      <label>Действует до<input name="ends_at" type="datetime-local" value="<?= empty($promo['ends_at']) ? '' : e(staffDate($promo['ends_at'], 'Y-m-d\TH:i')) ?>"></label>
      <div class="staff-field-wide staff-form-buttons"><?php staffActive($promo['active'] ?? true, 'Разрешить применение') ?><button class="staff-button"><?= $id ? 'Сохранить' : 'Создать промокод' ?></button></div>
    </form>
    <?php if (!$promos): staffEmpty('Промокодов пока нет.'); return; endif ?>
    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Код</th><th>Скидка</th><th>Минимум</th><th>Действие</th><th>Статус</th></tr></thead><tbody>
    <?php foreach (array_slice($promos, 0, 25) as $row): ?>
      <tr><td><a class="staff-primary-link" href="<?= e(staffLink('promos', ['promo' => $row['id']])) ?>"><?= e($row['code']) ?></a></td>
      <td><?= e($row['discount_type'] === 'percent' ? rtrim(rtrim(str_replace('.', ',', (string) $row['discount_value']), '0'), ',') . ' %' : money($row['discount_value'])) ?></td><td><?= e(money($row['min_subtotal'])) ?></td>
      <td><?= $row['starts_at'] ? 'С ' . e(staffDate($row['starts_at'])) : 'Сразу' ?><small><?= $row['ends_at'] ? 'До ' . e(staffDate($row['ends_at'])) : 'Без срока' ?></small></td><td><?= $row['active'] ? 'Включён' : 'Выключен' ?></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php staffPagination('promos', $page, count($promos) > 25, []);
}

function staffReportDate(string $value, DateTimeImmutable $default): DateTimeImmutable
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $parsed && $parsed->format('Y-m-d') === $value && (int) $parsed->format('Y') >= 2000 ? $parsed : $default;
}

function staffReportsView(): void
{
    $today = new DateTimeImmutable('today');
    $from = staffReportDate(staffGet('from'), $today->modify('-29 days'));
    $to = staffReportDate(staffGet('to'), $today);
    $inventoryQuery = mb_substr(staffGet('q'), 0, 120);
    ?>
    <div class="staff-section-title"><h2>Отчёты</h2></div>
    <?php staffFilterOpen('reports') ?>
      <label>С<input name="from" type="date" min="2000-01-01" value="<?= e($from->format('Y-m-d')) ?>"></label>
      <label>По<input name="to" type="date" min="2000-01-01" value="<?= e($to->format('Y-m-d')) ?>"></label>
      <label>Остатки по модели или артикулу<input name="q" maxlength="120" value="<?= e($inventoryQuery) ?>" placeholder="Название или UP-…"></label>
      <button class="staff-button">Сформировать</button>
    </form>
    <?php if ($from > $to): staffEmpty('Дата окончания периода должна быть не раньше даты начала.'); return; endif;
    $period = [$from->format('Y-m-d'), $to->modify('+1 day')->format('Y-m-d')];
    $rows = staffQuery('SELECT status, COUNT(*) quantity, SUM(total) total FROM orders WHERE created_at>=? AND created_at<? GROUP BY status', $period)->fetchAll();
    $entries = array_column($rows, null, 'status');
    $sales = staffQuery("SELECT type,COUNT(*) quantity,SUM(amount) total FROM payments WHERE status='success' AND created_at>=? AND created_at<? GROUP BY type", $period)->fetchAll();
    $payment = array_column($sales, null, 'type');
    $received = staffMoneyCents($payment['payment']['total'] ?? 0);
    $refunded = staffMoneyCents($payment['refund']['total'] ?? 0);
    $periodOrders = array_sum(array_column($rows, 'quantity'));
    $term = '%' . $inventoryQuery . '%';
    $page = staffPageIndex();
    $offset = 25 * ($page - 1);
    $variants = staffQuery("SELECT v.sku,v.size,v.color,v.stock_qty,v.reserved_qty,p.name FROM product_variants v JOIN products p ON p.id=v.product_id
        JOIN categories c ON c.id=p.category_id WHERE p.active=1 AND c.active=1 AND v.active=1 AND (v.sku LIKE ? OR p.name LIKE ?)
        ORDER BY v.stock_qty-v.reserved_qty ASC,v.id LIMIT 26 OFFSET {$offset}", [$term,$term])->fetchAll();
    ?>
    <div class="staff-metrics">
      <div><small>Новые заказы</small><strong><?= e($periodOrders) ?></strong></div>
      <div><small>Получено по платежам</small><strong><?= e(money(staffCentsValue($received))) ?></strong></div>
      <div><small>Возвращено средств</small><strong><?= e(money(staffCentsValue($refunded))) ?></strong></div>
      <div><small>Платежи за вычетом возвратов</small><strong><?= e(money(staffCentsValue($received - $refunded))) ?></strong></div>
    </div>
    <section class="staff-block"><h3>Статусы заказов</h3><p class="staff-hint">Текущие статусы заказов, созданных в выбранном периоде. Платежи учитываются по дате операции.</p>
      <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Статус</th><th>Заказы</th><th class="staff-right">Сумма заказов</th></tr></thead><tbody>
        <?php foreach (STAFF_STATUSES as $status => $label): ?><tr><td><?php staffOrderState($status) ?></td><td><?= e($entries[$status]['quantity'] ?? 0) ?></td><td class="staff-right"><?= e(money($entries[$status]['total'] ?? 0)) ?></td></tr><?php endforeach ?>
      </tbody></table></div>
    </section>
    <section class="staff-block"><h3>Доступное количество</h3><p class="staff-hint">Текущие остатки активных моделей и размеров, от меньшего к большему.</p>
      <?php if (!$variants): staffEmpty('Варианты по этому запросу не найдены.'); else: ?>
      <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Вариант</th><th>Размер и цвет</th><th>У партнёра</th><th>Резерв</th><th>Свободно</th></tr></thead><tbody>
        <?php foreach (array_slice($variants,0,25) as $row): ?><tr><td><?= e($row['name']) ?><small><?= e($row['sku']) ?></small></td><td><?= e(staffSize($row['size'])) ?> · <?= e($row['color']) ?></td><td><?= e($row['stock_qty']) ?></td><td><?= e($row['reserved_qty']) ?></td><td><?= e($row['stock_qty'] - $row['reserved_qty']) ?></td></tr><?php endforeach ?>
      </tbody></table></div>
      <?php staffPagination('reports',$page,count($variants) > 25,['from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d'),'q'=>$inventoryQuery]); endif ?>
    </section>
    <?php
}
