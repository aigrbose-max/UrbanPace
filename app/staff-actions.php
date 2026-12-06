<?php

declare(strict_types=1);

function staffAction(string $action): void
{
    $user = staffUser();
    require_csrf();
    $tab = match ($action) {
        'staff_order', 'staff_request' => 'orders',
        'staff_update_stock' => 'stock',
        'staff_product', 'staff_variant', 'staff_image', 'staff_remove_image', 'staff_cover_image' => 'catalog',
        'staff_category' => 'categories', 'staff_review' => 'reviews',
        'staff_user' => 'users', 'staff_promo' => 'promos',
        default => throw new HttpError(404, 'Действие не найдено.'),
    };
    if (!in_array($tab, staffTabs($user['role']), true)) {
        throw new HttpError(403, 'Это действие недоступно вашей роли.');
    }

    $params = match ($tab) {
        'orders' => ['order' => (int) staffInput('order_id')],
        'catalog' => ['product' => (int) staffInput('product_id')],
        'stock' => ['q' => mb_substr(staffInput('q'), 0, 120), 'p' => max(1, (int) staffInput('p'))],
        default => [],
    };
    $destination = staffLink($tab, array_filter($params));
    try {
        $message = match ($action) {
            'staff_order' => staffSaveOrder($user), 'staff_request' => staffResolveRequest($user),
            'staff_update_stock' => staffUpdateStock(),
            'staff_product' => staffSaveProduct($destination), 'staff_variant' => staffSaveVariant(),
            'staff_image' => staffSaveImages(), 'staff_remove_image' => staffRemoveImage(),
            'staff_cover_image' => staffCoverImage(),
            'staff_category' => staffSaveCategory(), 'staff_review' => staffModerateReview($user),
            'staff_user' => staffSaveUser($user), 'staff_promo' => staffSavePromo(),
        };
        flash('success', $message);
    } catch (PDOException $error) {
        if ((string) $error->getCode() !== '23000') {
            throw $error;
        }
        flash('error', 'Такая запись уже существует или связана с другими данными. Проверьте значения.');
    } catch (HttpError $error) {
        if (!in_array($error->status, [409, 422], true)) {
            throw $error;
        }
        flash('error', $error->getMessage());
    }
    redirect($destination);
}

function staffInput(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function staffText(string $key, string $label, int $max, bool $required = true): string
{
    $value = staffInput($key);
    if (($required && $value === '') || mb_strlen($value) > $max) {
        throw new HttpError(422, "Проверьте поле «{$label}» (до {$max} символов).");
    }
    return $value;
}

function staffInt(string $key, string $label, int $min = 1, int $max = 99999999): int
{
    $value = filter_var(staffInput($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        throw new HttpError(422, "Проверьте поле «{$label}». Ожидается целое число от {$min} до {$max}.");
    }
    return $value;
}

function staffChoice(string $key, string $label, array $choices): string
{
    $value = staffInput($key);
    if (!in_array($value, $choices, true)) {
        throw new HttpError(422, "Укажите допустимое значение в поле «{$label}».");
    }
    return $value;
}

function staffDecimal(string $key, string $label, float $min, float $max, int $digits = 2, bool $optional = false): ?string
{
    $value = str_replace(',', '.', staffInput($key));
    if ($optional && $value === '') {
        return null;
    }
    if (!preg_match('/^\d{1,8}(?:\.\d{1,' . $digits . '})?$/D', $value) || (float) $value < $min || (float) $value > $max) {
        throw new HttpError(422, "Укажите корректное число в поле «{$label}».");
    }
    return $value;
}

function staffHistory(int $id, string $status, int $actor, string $note): void
{
    staffQuery('INSERT INTO order_status_history (order_id,status,actor_id,note) VALUES (?,?,?,?)', [$id, $status, $actor, $note]);
}

function staffNotify(array $order, string $kind, string $subject, string $body): void
{
    queue_notification((int) $order['id'], $order['contact_email'], $subject,
        $order['contact_name'] . ", добрый день!\n\nЗаказ " . $order['number'] . ". " . $body . "\n\nUrbanPace", $kind);
}

function staffMoneyCents(mixed $decimal): int
{
    return (int) round((float) $decimal * 100);
}

function staffCentsValue(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

function staffRecordPayment(array $order, string $type, int $cents): void
{
    staffQuery('INSERT INTO payments (number,order_id,type,method,status,amount) VALUES (?,?,?,?,\'success\',?)',
        [next_number('PAY'), $order['id'], $type, $order['payment_method'], staffCentsValue($cents)]);
}

function staffRefund(array $order): int
{
    $captured = staffMoneyCents($order['paid_total']);
    $refunded = staffMoneyCents($order['refunded_total']);
    $remaining = max(0, $captured - $refunded);
    if ($remaining > 0) {
        staffRecordPayment($order, 'refund', $remaining);
        staffQuery("UPDATE orders SET refunded_total=?, payment_status='refunded' WHERE id=?", [staffCentsValue($captured), $order['id']]);
    }
    return $remaining;
}

function staffChangeStock(int $orderId, string $operation): void
{
    $items = staffQuery('SELECT variant_id, SUM(quantity) quantity FROM order_items WHERE order_id=? GROUP BY variant_id ORDER BY variant_id', [$orderId])->fetchAll();
    if (!$items) {
        throw new HttpError(409, 'У заказа нет товарных позиций.');
    }
    foreach ($items as $row) {
        $variant = $row['variant_id'];
        $qty = (int) $row['quantity'];
        $update = match ($operation) {
            'consume' => staffQuery('UPDATE product_variants SET stock_qty=stock_qty-?, reserved_qty=reserved_qty-? WHERE id=? AND reserved_qty>=? AND stock_qty>=?', [$qty, $qty, $variant, $qty, $qty]),
            'release' => staffQuery('UPDATE product_variants SET reserved_qty=reserved_qty-? WHERE id=? AND reserved_qty>=?', [$qty, $variant, $qty]),
            'restock' => staffQuery('UPDATE product_variants SET stock_qty=stock_qty+? WHERE id=?', [$qty, $variant]),
        };
        if ($update->rowCount() !== 1) {
            throw new HttpError(409, 'Остаток или резерв изменился. Обновите данные заказа.');
        }
    }
}

function staffCancelOrder(array $order, int $actor, string $reason): void
{
    if (!in_array($order['status'], ['S10','S20','S30','S40','S50','S60','S61'], true)) {
        throw new HttpError(409, 'Отмена недоступна в текущем статусе.');
    }
    staffChangeStock((int) $order['id'], 'release');
    $refunded = staffRefund($order);
    staffQuery("UPDATE orders SET status='S80', manager_note=? WHERE id=?", [$reason, $order['id']]);
    staffQuery("UPDATE order_requests SET status='approved', resolution=?,handled_by=? WHERE order_id=? AND type='cancel' AND status='pending'", [$reason, $actor, $order['id']]);
    $settlement = $refunded > 0 ? ' Возвращено ' . money(staffCentsValue($refunded)) . '.' : '';
    staffHistory((int) $order['id'], 'S80', $actor, $reason . $settlement);
    staffNotify($order, 'cancelled', 'Заказ отменён', 'Заказ отменён. ' . $reason . $settlement);
}

function staffSaveOrder(array $user): string
{
    $id = staffInt('order_id', 'Заказ');
    $actor = (int) $user['id'];
    $step = staffChoice('step', 'Действие', ['confirm','clarify','prepare','reprepare','ready','complete','cancel']);

    staffTransaction(function () use ($id, $actor, $step): void {
        $order = staffFind('SELECT * FROM orders WHERE id=? FOR UPDATE', [$id], 'Заказ не найден.');
        if ($step === 'cancel') {
            staffCancelOrder($order, $actor, staffText('note', 'Причина отмены', 500));
            return;
        }
        $expected = match ($step) {
            'confirm', 'clarify' => 'S30', 'prepare' => 'S40', 'ready', 'reprepare' => 'S50',
            'complete' => $order['delivery_method'] === 'pickup' ? 'S60' : 'S61',
        };
        if ($order['status'] !== $expected) {
            throw new HttpError(409, 'Статус заказа уже изменился.');
        }
        $pending = staffQuery("SELECT id FROM order_requests WHERE order_id=? AND status='pending' AND type='cancel' LIMIT 1 FOR UPDATE", [$id])->fetchColumn();
        if ($pending && $step !== 'clarify') {
            throw new HttpError(409, 'Сначала рассмотрите запрос покупателя на отмену.');
        }

        $note = staffText('note', 'Комментарий', 500, in_array($step, ['clarify','reprepare'], true));
        $status = match ($step) {
            'confirm' => 'S40', 'clarify' => 'S30', 'prepare', 'reprepare' => 'S50',
            'ready' => $order['delivery_method'] === 'pickup' ? 'S60' : 'S61', 'complete' => 'S70',
        };
        $partner = $step === 'prepare' ? staffText('partner', 'Исполнитель', 160) : $order['fulfillment_partner'];
        $tracking = $step === 'ready' ? staffText('tracking', 'Номер отправления', 80, false) : $order['tracking_number'];

        if ($step === 'complete') {
            $total = staffMoneyCents($order['total']);
            if ($order['payment_method'] === 'on_receipt' && $order['payment_status'] !== 'paid') {
                $balance = max(0, $total - staffMoneyCents($order['paid_total']));
                if ($balance > 0 && staffInput('paid_received') !== '1') {
                    throw new HttpError(422, 'Подтвердите, что оплата получена.');
                }
                if ($balance > 0) {
                    staffRecordPayment($order, 'payment', $balance);
                }
                staffQuery("UPDATE orders SET paid_total=total,payment_status='paid' WHERE id=?", [$id]);
            }
            if ($order['payment_method'] === 'online' && staffMoneyCents($order['paid_total']) < $total) {
                throw new HttpError(409, 'Онлайн-оплата заказа не подтверждена.');
            }
            staffChangeStock($id, 'consume');
        }

        staffQuery('UPDATE orders SET status=?, manager_note=?, fulfillment_partner=?, tracking_number=? WHERE id=?',
            [$status, $note !== '' ? $note : $order['manager_note'], $partner, $tracking, $id]);
        $explanation = match ($step) {
            'confirm' => 'Менеджер подтвердил заказ.', 'clarify' => 'Запрошено уточнение.',
            'prepare' => 'Подготовка согласована с исполнителем ' . $partner . '.',
            'reprepare' => 'Заказ направлен на повторную подготовку.',
            'ready' => $status === 'S60' ? 'Заказ готов к выдаче в партнёрском пункте.' : 'Заказ передан службе доставки.',
            'complete' => 'Получение подтверждено' . ($order['payment_method'] === 'on_receipt' ? ', оплата учтена.' : '.'),
        };
        staffHistory($id, $status, $actor, trim($explanation . ' ' . $note));
        if (!in_array($step, ['prepare','reprepare'], true)) {
            $subject = $step === 'clarify' ? 'Уточнение по заказу' : STAFF_STATUSES[$status];
            $body = $explanation;
            if ($step === 'clarify') {
                $body .= ' ' . $note;
            } elseif ($step === 'ready') {
                $location = $status === 'S60' ? $order['pickup_point'] : $order['delivery_address'];
                if ($location) {
                    $body .= "\n\n" . ($status === 'S60' ? 'Пункт самовывоза: ' : 'Адрес доставки: ') . $location;
                }
                if ($tracking !== '') {
                    $body .= "\nНомер отправления " . $tracking . '.';
                }
            }
            staffNotify($order, $step, $subject, $body);
        }
    });
    dispatch_notifications($id);
    return $step === 'clarify' ? 'Уточнение сохранено. Статус письма указан в заказе.' : 'Изменения заказа сохранены.';
}

function staffResolveRequest(array $user): string
{
    $id = staffInt('order_id', 'Заказ');
    $requestId = staffInt('request_id', 'Обращение');
    $decision = staffChoice('decision', 'Решение', ['approve','reject']);
    $reason = staffText('reason', 'Решение по обращению', 500);
    $actor = (int) $user['id'];

    staffTransaction(function () use ($id, $requestId, $decision, $reason, $actor): void {
        $order = staffFind('SELECT * FROM orders WHERE id=? FOR UPDATE', [$id], 'Заказ не найден.');
        $request = staffFind('SELECT * FROM order_requests WHERE id=? AND order_id=? FOR UPDATE', [$requestId, $id], 'Обращение не найдено.');
        if ($request['status'] !== 'pending') {
            throw new HttpError(409, 'Обращение уже рассмотрено.');
        }
        $isReturn = $request['type'] === 'return';
        if ($isReturn && $order['status'] !== 'S90') {
            throw new HttpError(409, 'Статус заказа изменился.');
        }
        if ($decision === 'approve' && !$isReturn) {
            staffCancelOrder($order, $actor, $reason);
            return;
        }
        $status = $order['status'];
        $resolution = $reason;
        if ($decision === 'approve') {
            $status = 'S95';
            staffChangeStock($id, 'restock');
            $refund = staffRefund($order);
            $resolution .= $refund > 0 ? ' Возвращено ' . money(staffCentsValue($refund)) . '.' : '';
        } elseif ($isReturn) {
            $status = 'S70';
        }
        staffQuery('UPDATE orders SET status=?,manager_note=? WHERE id=?', [$status, $reason, $id]);
        staffQuery('UPDATE order_requests SET status=?,resolution=?,handled_by=? WHERE id=?',
            [$decision === 'approve' ? 'approved' : 'rejected', $resolution, $actor, $requestId]);
        $label = $decision === 'approve' ? 'Возврат выполнен.' : ($isReturn ? 'В возврате отказано.' : 'В отмене отказано.');
        staffHistory($id, $status, $actor, $label . ' ' . $resolution);
        staffNotify($order, 'request', 'Решение по обращению', $label . ' ' . $resolution);
    });
    dispatch_notifications($id);
    return 'Решение по обращению сохранено.';
}

function staffSlug(string $value): string
{
    if ($value !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value)) {
        throw new HttpError(422, 'Адрес должен состоять из строчных латинских букв, цифр и дефисов.');
    }
    return $value;
}

function staffSaveProduct(string &$destination): string
{
    $id = staffInt('product_id', 'Карточка товара', 0);
    $category = staffInt('category_id', 'Категория');
    $name = staffText('name', 'Название', 160);
    $slug = staffSlug(staffText('slug', 'Адрес', 120, false));
    $brand = staffText('brand', 'Бренд', 100);
    $description = staffText('description', 'Описание', 6000);
    $materials = staffText('materials', 'Материалы', 500);
    $style = staffChoice('style', 'Стиль', ['10','20','30']);
    $season = staffChoice('season', 'Сезон', ['01','02','03','04']);
    $price = staffDecimal('price', 'Цена', 1, 10000000);
    $oldPrice = staffDecimal('old_price', 'Цена до скидки', 1, 10000000, 2, true);
    $active = (int) (staffInput('active') === '1');
    if ($oldPrice !== null && staffMoneyCents($oldPrice) <= staffMoneyCents($price)) {
        throw new HttpError(422, 'Цена до скидки должна быть выше текущей цены.');
    }
    staffFind('SELECT id FROM categories WHERE id=?', [$category], 'Категория не найдена.');
    staffTransaction(function () use (&$id, $category, $name, $slug, $brand, $description, $materials, $style, $season, $price, $oldPrice, $active): void {
        if ($id > 0) {
            $existing = staffFind('SELECT id,slug FROM products WHERE id=? FOR UPDATE', [$id], 'Товар не найден.');
            staffQuery('UPDATE products SET category_id=?,name=?,slug=?,brand=?,description=?,materials=?,style=?,season=?,price=?,old_price=?,active=? WHERE id=?',
                [$category,$name,$slug ?: $existing['slug'],$brand,$description,$materials,$style,$season,$price,$oldPrice,$active,$id]);
            return;
        }
        $draftSlug = $slug ?: 'draft-' . bin2hex(random_bytes(8));
        staffQuery('INSERT INTO products (category_id,name,slug,brand,description,materials,style,season,price,old_price,active) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$category,$name,$draftSlug,$brand,$description,$materials,$style,$season,$price,$oldPrice,$active]);
        $id = (int) db()->lastInsertId();
        $suffix = str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        staffQuery('UPDATE products SET model_code=?,slug=? WHERE id=?', ['UP-' . $suffix, $slug ?: 'model-' . $suffix, $id]);
    });
    $destination = staffLink('catalog', ['product' => $id]);
    return 'Карточка товара сохранена.';
}

function staffSaveVariant(): string
{
    $productId = staffInt('product_id', 'Товар');
    $variantId = staffInt('variant_id', 'Вариант', 0);
    $stock = staffInt('stock_qty', 'Наличие', 0, 999999);
    $active = (int) (staffInput('active') === '1');
    staffTransaction(function () use ($productId,$variantId,$stock,$active): void {
        if ($variantId) {
            $variant = staffFind('SELECT id,reserved_qty FROM product_variants WHERE id=? AND product_id=? FOR UPDATE',
                [$variantId,$productId], 'Вариант не найден.');
            if ($stock < (int) $variant['reserved_qty']) {
                throw new HttpError(409, 'Новое количество меньше действующего резерва.');
            }
            staffQuery('UPDATE product_variants SET stock_qty=?,active=? WHERE id=?', [$stock,$active,$variantId]);
            return;
        }
        $product = staffFind('SELECT id,model_code FROM products WHERE id=?', [$productId], 'Товар не найден.');
        $code = staffChoice('color_code', 'Цвет', array_keys(STAFF_COLORS));
        $size = staffDecimal('size', 'Размер', 15, 55, 1);
        [$color, $hex] = STAFF_COLORS[$code];
        $model = $product['model_code'] ?: sprintf('UP-%06d', $productId);
        $sku = $model . '-' . $code . '-' . sprintf('%04d', (int) round((float) $size * 10));
        staffQuery('INSERT INTO product_variants (product_id,sku,color_code,color,color_hex,size,stock_qty,active) VALUES (?,?,?,?,?,?,?,?)',
            [$productId,$sku,$code,$color,$hex,$size,$stock,$active]);
    });
    return 'Вариант сохранён.';
}

function staffUpdateStock(): string
{
    $id = staffInt('variant_id', 'Вариант');
    $stock = staffInt('stock_qty', 'Наличие', 0, 999999);
    staffTransaction(function () use ($id, $stock): void {
        $variant = staffFind('SELECT reserved_qty FROM product_variants WHERE id=? FOR UPDATE', [$id], 'Вариант не найден.');
        if ($stock < (int) $variant['reserved_qty']) {
            throw new HttpError(409, 'Новое количество меньше действующего резерва.');
        }
        staffQuery('UPDATE product_variants SET stock_qty=?,updated_at=NOW() WHERE id=?', [$stock, $id]);
    });
    return 'Остаток партнёра сохранён.';
}

function staffSaveImages(): string
{
    $productId = staffInt('product_id', 'Товар');
    $product = staffFind('SELECT id,name FROM products WHERE id=?', [$productId], 'Товар не найден.');
    $alt = staffText('alt', 'Подпись', 250, false) ?: $product['name'];
    $images = $_FILES['images'] ?? [];
    $errors = $images['error'] ?? [];
    if (!is_array($errors) || !$errors || count($errors) > 6) {
        throw new HttpError(422, 'Выберите от одной до шести фотографий.');
    }
    $validated = [];
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    foreach ($errors as $index => $error) {
        $temp = $images['tmp_name'][$index] ?? '';
        if ($error !== UPLOAD_ERR_OK || !is_string($temp) || !is_uploaded_file($temp) || filesize($temp) > 4 * 1024 * 1024) {
            throw new HttpError(422, 'Не удалось принять фотографию. Максимальный размер файла — 4 МБ.');
        }
        $size = @getimagesize($temp);
        if (!$size || !isset($allowed[$size[2]]) || $size[0] > 6000 || $size[1] > 6000) {
            throw new HttpError(422, 'Загрузите JPEG, PNG или WebP до 6000 пикселей по каждой стороне.');
        }
        $validated[] = [$temp, $allowed[$size[2]]];
    }

    $dir = dirname(__DIR__) . '/public/assets/uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new HttpError(422, 'Хранилище фотографий недоступно.');
    }
    $moved = [];
    try {
        staffTransaction(function () use ($productId, $alt, $validated, $dir, &$moved): void {
            staffFind('SELECT id FROM products WHERE id=? FOR UPDATE', [$productId], 'Товар не найден.');
            $count = (int) staffQuery('SELECT COUNT(*) FROM product_images WHERE product_id=?', [$productId])->fetchColumn();
            if ($count + count($validated) > 30) {
                throw new HttpError(422, 'В карточке помещается до 30 фотографий. Уберите лишние снимки и повторите загрузку.');
            }
            $sort = 1 + (int) staffQuery('SELECT COALESCE(MAX(sort_order),0) FROM product_images WHERE product_id=?', [$productId])->fetchColumn();
            foreach ($validated as [$temp, $extension]) {
                $name = bin2hex(random_bytes(16)) . '.' . $extension;
                $path = $dir . '/' . $name;
                if (!move_uploaded_file($temp, $path)) {
                    throw new HttpError(422, 'Не удалось сохранить фотографию.');
                }
                $moved[] = $path;
                staffQuery('INSERT INTO product_images (product_id,path,alt,sort_order) VALUES (?,?,?,?)',
                    [$productId, '/assets/uploads/' . $name, $alt, $sort++]);
            }
        });
    } catch (Throwable $error) {
        foreach ($moved as $path) {
            @unlink($path);
        }
        throw $error;
    }
    return 'Фотографии добавлены.';
}

function staffRemoveImage(): string
{
    $product = staffInt('product_id', 'Товар');
    $image = staffInt('image_id', 'Фотография');
    $path = null;
    staffTransaction(function () use ($product,$image,&$path): void {
        staffFind('SELECT id FROM products WHERE id=? FOR UPDATE', [$product], 'Товар не найден.');
        $record = staffFind('SELECT path FROM product_images WHERE id=? AND product_id=?', [$image,$product], 'Фотография не найдена.');
        $path = $record['path'];
        staffQuery('DELETE FROM product_images WHERE id=? AND product_id=?', [$image,$product]);
    });
    if (preg_match('~^/assets/uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', (string) $path)) {
        @unlink(dirname(__DIR__) . '/public' . $path);
    }
    return 'Фотография убрана из карточки.';
}

function staffCoverImage(): string
{
    $product = staffInt('product_id', 'Товар');
    $image = staffInt('image_id', 'Фотография');
    staffTransaction(function () use ($product,$image): void {
        staffFind('SELECT id FROM products WHERE id=? FOR UPDATE', [$product], 'Товар не найден.');
        staffFind('SELECT id FROM product_images WHERE id=? AND product_id=?', [$image,$product], 'Фотография не найдена.');
        $ids = staffQuery('SELECT id FROM product_images WHERE product_id=? ORDER BY (id=?) DESC,sort_order,id', [$product,$image])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $index => $id) {
            staffQuery('UPDATE product_images SET sort_order=? WHERE id=?', [$index,$id]);
        }
    });
    return 'Обложка карточки обновлена.';
}

function staffSaveCategory(): string
{
    $id = staffInt('category_id', 'Категория', 0);
    $name = staffText('name', 'Название категории', 100);
    $slug = staffSlug(staffText('slug', 'Адрес', 100));
    $audience = staffChoice('audience', 'Группа', array_keys(STAFF_AUDIENCES));
    $active = (int) (staffInput('active') === '1');
    if ($id) {
        staffFind('SELECT id FROM categories WHERE id=?', [$id], 'Категория не найдена.');
        staffQuery('UPDATE categories SET name=?,slug=?,audience=?,active=? WHERE id=?', [$name,$slug,$audience,$active,$id]);
    } else {
        staffQuery('INSERT INTO categories (name,slug,audience,active) VALUES (?,?,?,?)', [$name,$slug,$audience,$active]);
    }
    return 'Категория сохранена.';
}

function staffModerateReview(array $user): string
{
    $id = staffInt('review_id', 'Отзыв');
    $status = staffChoice('decision', 'Решение', ['published','rejected']);
    $note = staffText('note', 'Причина отклонения', 500, $status === 'rejected');
    if (staffQuery('UPDATE reviews SET status=?,moderation_note=?,moderated_by=?,moderated_at=NOW() WHERE id=? AND status<>?',
        [$status,$note,$user['id'],$id,$status])->rowCount() !== 1) {
        throw new HttpError(409, 'Этот отзыв уже имеет выбранный статус или был удалён.');
    }
    return $status === 'published' ? 'Отзыв опубликован.' : 'Отзыв отклонён.';
}

function staffSaveUser(array $actor): string
{
    $id = staffInt('user_id', 'Учётная запись');
    $role = staffChoice('role', 'Роль', array_keys(STAFF_ROLES));
    $active = (int) (staffInput('active') === '1');
    if ($id === (int) $actor['id'] && ($role !== 'admin' || !$active)) {
        throw new HttpError(409, 'Назначьте другого администратора, чтобы изменить права своей учётной записи через неё.');
    }
    staffTransaction(function () use ($id,$role,$active,$actor): void {
        $admins = staffQuery("SELECT id FROM users WHERE role='admin' AND active=1 ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array((int) $actor['id'], array_map('intval', $admins), true)) {
            throw new HttpError(403, 'Права администратора изменились.');
        }
        staffFind('SELECT id FROM users WHERE id=? FOR UPDATE', [$id], 'Учётная запись не найдена.');
        staffQuery('UPDATE users SET role=?,active=? WHERE id=?', [$role,$active,$id]);
    });
    return 'Права пользователя сохранены.';
}

function staffDateTime(string $key): ?string
{
    $raw = staffInput($key);
    if ($raw === '') {
        return null;
    }
    $value = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw);
    if (!$value || $value->format('Y-m-d\TH:i') !== $raw || (int) $value->format('Y') < 2000) {
        throw new HttpError(422, 'Укажите корректную дату и время действия промокода.');
    }
    return $value->format('Y-m-d H:i:s');
}

function staffSavePromo(): string
{
    $id = staffInt('promo_id', 'Промокод', 0);
    $code = strtoupper(staffText('code', 'Код', 25));
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,24}$/D', $code)) {
        throw new HttpError(422, 'Код должен состоять из 3–25 латинских букв, цифр, дефисов или подчёркиваний.');
    }
    $type = staffChoice('discount_type', 'Тип скидки', ['percent','fixed']);
    $discount = staffDecimal('discount_value', 'Скидка', 0.01, $type === 'percent' ? 100 : 10000000);
    $minimum = staffDecimal('min_subtotal', 'Минимальная сумма', 0, 10000000, 2, true) ?? '0';
    $active = (int) (staffInput('active') === '1');
    $starts = staffDateTime('starts_at');
    $ends = staffDateTime('ends_at');
    if ($starts && $ends && $ends < $starts) {
        throw new HttpError(422, 'Окончание действия промокода должно быть позже начала.');
    }
    if ($id) {
        staffFind('SELECT id FROM promo_codes WHERE id=?', [$id], 'Промокод не найден.');
        staffQuery('UPDATE promo_codes SET code=?,discount_type=?,discount_value=?,active=?,starts_at=?,ends_at=?,min_subtotal=? WHERE id=?',
            [$code,$type,$discount,$active,$starts,$ends,$minimum,$id]);
    } else {
        staffQuery('INSERT INTO promo_codes (code,discount_type,discount_value,active,starts_at,ends_at,min_subtotal) VALUES (?,?,?,?,?,?,?)',
            [$code,$type,$discount,$active,$starts,$ends,$minimum]);
    }
    return 'Промокод сохранён.';
}
