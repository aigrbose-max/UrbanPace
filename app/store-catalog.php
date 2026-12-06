<?php
declare(strict_types=1);

const SHOP_STYLES = ['10' => 'Повседневный', '20' => 'Деловой', '30' => 'Спортивный'];
const SHOP_SEASONS = ['01' => 'Демисезон', '02' => 'Лето', '03' => 'Зима', '04' => 'Всесезонная'];

function shop_rows(string $sql, array $params = []): array
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}

function shop_products(array $filter, int $limit = 24, int $offset = 0, bool $count = false): array|int
{
    $conditions = ['p.active = 1', 'c.active = 1'];
    $values = [];
    if (in_array($filter['sale'] ?? null, [1, '1'], true)) {
        $conditions[] = 'p.old_price > p.price';
    }
    foreach (['audience' => 'c.audience', 'category' => 'c.slug', 'type' => 'c.name', 'brand' => 'p.brand', 'style' => 'p.style', 'season' => 'p.season'] as $key => $column) {
        if (($filter[$key] ?? '') !== '') {
            $conditions[] = $column . ' = ?';
            $values[] = $filter[$key];
        }
    }
    if (($filter['q'] ?? '') !== '') {
        $query = preg_replace('/^(?:нью[ -]?баланс|new balanc?t)(?=\s|$)/iu', 'New Balance', $filter['q']);
        $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';
        $conditions[] = "(p.name LIKE ? ESCAPE '!' OR CONCAT_WS(' ',p.brand,p.name) LIKE ? ESCAPE '!' OR p.model_code LIKE ? ESCAPE '!')";
        array_push($values, $term, $term, $term);
    }
    foreach (['min' => '>=', 'max' => '<='] as $key => $operator) {
        if (is_numeric($filter[$key] ?? null) && $filter[$key] >= 0) {
            $conditions[] = 'p.price ' . $operator . ' ?';
            $values[] = $filter[$key];
        }
    }
    $variantConditions = [];
    foreach (['size', 'color'] as $key) {
        if (($filter[$key] ?? '') !== '') {
            $variantConditions[] = 'v.' . $key . ' = ?';
            $values[] = $filter[$key];
        }
    }
    if ($variantConditions || !empty($filter['in_stock'])) {
        $availableVariant = array_merge(['v.product_id = p.id', 'v.active = 1', 'v.stock_qty > v.reserved_qty'], $variantConditions);
        $conditions[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE ' . implode(' AND ', $availableVariant) . ')';
    }
    foreach (['ids' => 'p.id', 'slugs' => 'p.slug'] as $key => $column) {
        if (!isset($filter[$key])) {
            continue;
        }
        if (!$filter[$key]) {
            return $count ? 0 : [];
        }
        $conditions[] = $column . ' IN (' . implode(',', array_fill(0, count($filter[$key]), '?')) . ')';
        $values = array_merge($values, $filter[$key]);
    }
    $from = ' FROM products p JOIN categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $conditions);
    if ($count) {
        return (int) shop_rows('SELECT COUNT(*) AS total' . $from, $values)[0]['total'];
    }
    $sort = match ($filter['sort'] ?? '') {
        'price_up' => 'p.price ASC, p.id ASC',
        'price_down' => 'p.price DESC, p.id ASC',
        'new' => 'p.created_at DESC, p.id DESC',
        default => 'p.id ASC',
    };
    return shop_rows(
        'SELECT p.*, c.name AS category, c.audience, (SELECT i.path FROM product_images i WHERE i.product_id = p.id ORDER BY i.sort_order, i.id LIMIT 1) AS image'
        . $from . ' ORDER BY ' . $sort . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        $values
    );
}

function shop_sale_products(array $featuredIds): array
{
    $limit = 4;
    $products = shop_products(['sale' => '1', 'in_stock' => true], $limit + count($featuredIds));
    $offers = array_column($products, null, 'id');
    $otherOffers = array_diff_key($offers, array_flip($featuredIds));
    return array_slice($otherOffers + $offers, 0, $limit);
}

function shop_grid(array $products, string $class = '', array $selection = [], bool $showDiscount = false, string $heading = 'h2'): void
{
    $favorites = commerce_favorite_ids();
    $inStock = [];
    if ($products) {
        $ids = array_column($products, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $available = shop_rows("SELECT DISTINCT product_id FROM product_variants WHERE product_id IN ($placeholders)
            AND active=1 AND stock_qty>reserved_qty", $ids);
        $inStock = array_fill_keys(array_column($available, 'product_id'), true);
    }
    ?>
    <div class="product-grid <?= e($class) ?>">
        <?php foreach ($products as $product):
            $url = shop_link('product', ['slug' => $product['slug']] + $selection);
            $liked = in_array((int) $product['id'], $favorites, true);
            $discount = 0;
            if ($showDiscount && $product['old_price'] && $product['old_price'] > $product['price']) {
                $oldPrice = commerce_to_cents($product['old_price']);
                $discount = intdiv(100 * ($oldPrice - commerce_to_cents($product['price'])), $oldPrice);
            }
            ?>
            <article class="product-card">
                <div class="card-media">
                    <a href="<?= e($url) ?>" aria-label="<?= e($product['name']) ?>"><img src="<?= e(shop_photo($product['image'])) ?>" alt="<?= e($product['name']) ?>" loading="lazy" width="362" height="362"></a>
                    <?php if ($discount): ?><span class="card-discount"><span aria-hidden="true">−<?= e($discount) ?>%</span><span class="sr-only">Скидка <?= e($discount) ?>%</span></span><?php endif; ?>
                    <?php shop_heart((int) $product['id'], $liked); ?>
                </div>
                <<?= $heading ?> class="card-title"><a href="<?= e($url) ?>"><?= e($product['name']) ?></a></<?= $heading ?>>
                <p class="card-meta"><?= e(shop_product_context($product)) ?></p>
                <div>
                    <p class="price"><?= e(money($product['price'])) ?> <?php if ($product['old_price'] && $product['old_price'] > $product['price']): ?><del><?= e(money($product['old_price'])) ?></del><?php endif; ?></p>
                    <?php if (!isset($inStock[$product['id']])): ?><p class="card-stock">Нет в наличии</p><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
}

function shop_product_context(array $product): string
{
    return str_starts_with(mb_strtolower($product['name']), mb_strtolower($product['brand']) . ' ')
        ? $product['category']
        : $product['category'] . ' · ' . $product['brand'];
}

function shop_heart(int $productId, bool $liked): void
{
    ?>
    <form method="post" class="favorite-form">
        <?php shop_fields('favorite_toggle', ['product_id' => $productId, 'return_to' => $_SERVER['REQUEST_URI'] ?? '/']); ?>
        <button class="icon-btn favorite-button" aria-label="<?= $liked ? 'Убрать из избранного' : 'В избранное' ?>" title="<?= $liked ? 'Убрать из избранного' : 'В избранное' ?>" aria-pressed="<?= $liked ? 'true' : 'false' ?>"><?= shop_icon('heart', $liked) ?></button>
    </form>
    <?php
}

function shop_options(array $options, string $current): void
{
    foreach ($options as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= (string) $value === $current ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach;
}

function shop_size(mixed $value): string
{
    return str_replace('.', ',', preg_replace('/\.0$/', '', (string) $value));
}

function shop_catalog(): array
{
    $filter = [];
    foreach (['audience', 'category', 'type', 'q', 'brand', 'size', 'color', 'min', 'max', 'sort', 'style', 'season'] as $key) {
        $filter[$key] = mb_substr(shop_param($key), 0, 100);
    }
    foreach (['min', 'max'] as $key) {
        $price = filter_var($filter[$key], FILTER_VALIDATE_FLOAT);
        $filter[$key] = $price !== false && $price >= 0 ? (string) $price : '';
    }
    $sale = shop_param('sale') === '1';
    $filter['sale'] = $sale ? '1' : '';
    foreach (['style' => SHOP_STYLES, 'season' => SHOP_SEASONS] as $key => $values) {
        $filter[$key] = isset($values[$filter[$key]]) ? $filter[$key] : '';
    }
    $filter['size'] = str_replace(',', '.', $filter['size']);
    if (!preg_match('/^\d{2}(?:\.\d)?$/D', $filter['size'])) {
        $filter['size'] = '';
    } else {
        $filter['size'] = number_format((float) $filter['size'], 1, '.', '');
    }
    $aud = isset(SHOP_AUDIENCE[$filter['audience']]) ? $filter['audience'] : '';
    $filter['audience'] = $aud;
    $categories = shop_rows('SELECT slug, name, audience FROM categories WHERE active = 1' . ($aud ? ' AND audience = ?' : '') . ' ORDER BY name, slug', $aud ? [$aud] : []);
    $brands = shop_rows('SELECT DISTINCT p.brand FROM products p JOIN categories c ON c.id=p.category_id WHERE p.active=1 AND c.active=1' . ($aud ? ' AND c.audience=?' : '') . ' ORDER BY p.brand', $aud ? [$aud] : []);
    $options = shop_rows('SELECT DISTINCT v.size, v.color FROM product_variants v JOIN products p ON p.id=v.product_id JOIN categories c ON c.id=p.category_id WHERE v.active=1 AND p.active=1 AND c.active=1 AND v.stock_qty>v.reserved_qty' . ($aud ? ' AND c.audience=?' : '') . ' ORDER BY v.size, v.color', $aud ? [$aud] : []);
    $sizes = $colors = [];
    foreach ($options as $option) {
        $sizes[$option['size']] = shop_size($option['size']);
        $colors[$option['color']] = $option['color'];
    }
    ksort($colors, SORT_NATURAL);
    $total = shop_products($filter, count: true);
    $pages = max(1, (int) ceil($total / 24));
    $current = min($pages, max(1, (int) shop_param('p')));
    $products = shop_products($filter, 24, ($current - 1) * 24);
    $title = $sale ? 'Акции' : (SHOP_AUDIENCE[$aud] ?? 'Каталог обуви');
    $queryParams = array_filter($filter, static fn ($value) => $value !== '');
    $resetParams = array_intersect_key($queryParams, ['audience' => true, 'sale' => true]);
    $categoryLabels = [];
    foreach ($categories as $category) {
        $categoryLabels[$category['slug']] = $category['name'] . ($aud ? '' : ' · ' . mb_strtolower(SHOP_AUDIENCE[$category['audience']]));
    }
    $types = array_unique(array_column($categories, 'name'));
    $withoutCategory = array_diff_key($queryParams, ['category' => true, 'type' => true]);
    $chips = [
        'q' => $filter['q'] !== '' ? '«' . $filter['q'] . '»' : '',
        'category' => $categoryLabels[$filter['category']] ?? '',
        'type' => $filter['type'],
        'brand' => $filter['brand'],
        'size' => $filter['size'] ? 'EU ' . shop_size($filter['size']) : '',
        'color' => $filter['color'],
        'style' => SHOP_STYLES[$filter['style']] ?? '',
        'season' => SHOP_SEASONS[$filter['season']] ?? '',
        'sale' => $sale ? 'Со скидкой' : '',
        'min' => is_numeric($filter['min']) ? 'От ' . money($filter['min']) : '',
        'max' => is_numeric($filter['max']) ? 'До ' . money($filter['max']) : '',
    ];
    $chips = array_filter($chips);
    $subtitles = [
        '' => 'Кроссовки, кеды, ботинки и классические модели. Подберите пару по бренду, размеру и сезону.',
        'women' => 'От лёгких кед до кроссовок для прогулок и классических лоферов.',
        'men' => 'Повседневные кроссовки, кеды, ботинки и классические пары.',
        'kids' => 'Кроссовки и кеды для школы, двора и выходных.',
    ];
    ?>
    <section class="container page-section">
        <?php shop_head($title, 'Главная', shop_link()); ?>
        <p class="catalog-lead"><?= e($sale ? 'Модели по сниженным ценам. Подберите пару по размеру, бренду и сезону.' : $subtitles[$aud]) ?></p>
        <nav class="catalog-tabs" aria-label="Категории обуви">
            <a class="<?= $filter['category'] === '' && $filter['type'] === '' ? 'active' : '' ?>" href="<?= e(shop_link('catalog', $withoutCategory)) ?>">Все модели</a>
            <?php if ($aud): foreach ($categoryLabels as $key => $label): ?>
                <a class="<?= $filter['category'] === $key ? 'active' : '' ?>" href="<?= e(shop_link('catalog', ['category' => $key] + $withoutCategory)) ?>"><?= e($label) ?></a>
            <?php endforeach; else: foreach ($types as $type): ?>
                <a class="<?= $filter['type'] === $type ? 'active' : '' ?>" href="<?= e(shop_link('catalog', ['type' => $type] + $withoutCategory)) ?>"><?= e($type) ?></a>
            <?php endforeach; endif; ?>
        </nav>
        <div class="catalog-layout">
            <details class="filters" open>
                <summary><?= shop_icon('filter') ?> Фильтры<?= $chips ? ' · ' . count($chips) : '' ?></summary>
                <form class="filter-form" method="get" action="<?= e(shop_link()) ?>">
                    <input type="hidden" name="page" value="catalog">
                    <?php if ($aud): ?><input type="hidden" name="audience" value="<?= e($aud) ?>"><?php endif; ?>
                    <label class="field">Поиск<input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Название или артикул" maxlength="100"></label>
                    <?php if ($aud): ?>
                    <label class="field">Категория<select name="category"><?php shop_options(['' => 'Все категории'] + $categoryLabels, $filter['category']); ?></select></label>
                    <?php else: ?>
                    <label class="field">Категория<select name="type"><?php shop_options(['' => 'Все категории'] + array_combine($types, $types), $filter['type']); ?></select></label>
                    <?php endif; ?>
                    <label class="field">Бренд<select name="brand"><?php shop_options(['' => 'Все бренды'] + array_column($brands, 'brand', 'brand'), $filter['brand']); ?></select></label>
                    <label class="field">Размер EU<select name="size"><?php shop_options(['' => 'Любой размер'] + $sizes, $filter['size']); ?></select></label>
                    <label class="field">Цвет<select name="color"><?php shop_options(['' => 'Все цвета'] + $colors, $filter['color']); ?></select></label>
                    <label class="field">Стиль<select name="style"><?php shop_options(['' => 'Любой стиль'] + SHOP_STYLES, $filter['style']); ?></select></label>
                    <label class="field">Сезон<select name="season"><?php shop_options(['' => 'Любой сезон'] + SHOP_SEASONS, $filter['season']); ?></select></label>
                    <label class="field">Скидки<select name="sale"><?php shop_options(['' => 'Все модели', '1' => 'Только со скидкой'], $filter['sale']); ?></select></label>
                    <fieldset class="price-range"><legend>Цена, ₽</legend>
                        <input type="number" name="min" min="0" step="any" placeholder="От" aria-label="Цена от" value="<?= e($filter['min']) ?>">
                        <input type="number" name="max" min="0" step="any" placeholder="До" aria-label="Цена до" value="<?= e($filter['max']) ?>">
                    </fieldset>
                    <label class="field">Сортировать<select name="sort"><?php shop_options(['' => 'По умолчанию', 'new' => 'Сначала новые', 'price_up' => 'По возрастанию цены', 'price_down' => 'По убыванию цены'], $filter['sort']); ?></select></label>
                    <button class="btn btn-dark">Показать</button>
                    <a class="clear-filters" href="<?= e(shop_link('catalog', $resetParams)) ?>"><?= $sale ? 'Сбросить остальные фильтры' : 'Сбросить фильтры' ?></a>
                </form>
            </details>
            <div>
                <div class="catalog-meta"><span><?= e($total) ?> <?= e(shop_model_word($total)) ?></span></div>
                <?php if ($chips): ?><div class="filter-chips" role="group" aria-label="Применённые фильтры">
                    <?php foreach ($chips as $key => $label): ?>
                        <a href="<?= e(shop_link('catalog', array_diff_key($queryParams, [$key => true]))) ?>" aria-label="<?= e('Снять фильтр ' . $label) ?>"><?= e($label) ?> <?= shop_icon('close') ?></a>
                    <?php endforeach; ?>
                </div><?php endif; ?>
                <?php if ($products): shop_grid($products, selection: array_intersect_key($queryParams, ['size' => true, 'color' => true]));
                else: ?><div class="inline-empty"><h2>Модели не найдены</h2><p>Попробуйте другой размер, цвет или поисковый запрос.</p></div><?php endif; ?>
                <?php if ($pages > 1): ?><nav class="pagination" aria-label="Страницы каталога">
                    <?php for ($i = 1; $i <= $pages; $i++): ?><a <?= $current === $i ? 'aria-current="page"' : '' ?> href="<?= e(shop_link('catalog', ['p' => $i] + $queryParams)) ?>"><?= $i ?></a><?php endfor; ?>
                </nav><?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return ['params' => !$queryParams && $current > 1 ? ['p' => $current] : []];
}

function shop_model_word(int $count): string
{
    if ($count % 100 >= 11 && $count % 100 <= 14) return 'моделей';
    return match ($count % 10) {1 => 'модель', 2, 3, 4 => 'модели', default => 'моделей'};
}

function shop_favorites(): void
{
    $products = shop_products(['ids' => commerce_favorite_ids()], 100);
    if (!$products) {
        shop_empty('Избранное', 'Сохраните модели, к которым хотите вернуться. Для этого нажмите на сердечко в каталоге.', 'Перейти в каталог', shop_link('catalog'));
        return;
    }
    ?>
    <section class="container page-section">
        <?php shop_head('Избранное', 'Каталог', shop_link('catalog')); ?>
        <?php shop_grid($products, 'home-grid'); ?>
    </section>
    <?php
}

function shop_product(string $slug): array
{
    $product = shop_rows('SELECT p.*, c.name AS category, c.audience FROM products p JOIN categories c ON c.id=p.category_id WHERE p.slug=? AND p.active=1 AND c.active=1', [$slug])[0] ?? null;
    if (!$product) {
        throw new HttpError(404, 'Эта модель недоступна.');
    }
    $id = (int) $product['id'];
    $images = shop_rows('SELECT path, alt FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$id]);
    $variants = shop_rows('SELECT *, stock_qty-reserved_qty AS available FROM product_variants WHERE product_id=? AND active=1 ORDER BY color_code,size', [$id]);
    $groups = [];
    foreach ($variants as $variant) {
        $groups[$variant['color_code']][] = $variant;
    }
    $hasStock = (bool) array_filter($variants, static fn ($variant) => $variant['available'] > 0);
    $sizes = array_unique(array_column($variants, 'size'));
    sort($sizes, SORT_NUMERIC);
    $requestedSize = str_replace(',', '.', shop_param('size'));
    $requestedColor = shop_param('color');
    $selectedVariant = null;
    foreach ($variants as $variant) {
        if ($variant['available'] > 0 && is_numeric($requestedSize) && (float) $variant['size'] === (float) $requestedSize
            && ($requestedColor === '' || $variant['color'] === $requestedColor)) {
            $selectedVariant = $variant;
            break;
        }
    }
    $facts = [
        'Бренд' => $product['brand'],
        'Стиль' => SHOP_STYLES[$product['style']] ?? '',
        'Сезон' => SHOP_SEASONS[$product['season']] ?? '',
        'Артикул UrbanPace' => $product['model_code'] ?? '',
    ];
    $liked = in_array($id, commerce_favorite_ids(), true);
    $reviews = shop_rows("SELECT r.rating,r.body,r.created_at,u.name FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? AND r.status='published' ORDER BY r.created_at DESC LIMIT 30", [$id]);
    ?>
    <section class="container page-section product-page">
        <nav class="breadcrumbs" aria-label="Путь"><a href="<?= e(shop_link('catalog')) ?>">Каталог</a><span>/</span><a href="<?= e(shop_link('catalog', ['audience' => $product['audience']])) ?>"><?= e(SHOP_AUDIENCE[$product['audience']]) ?></a><span>/</span><span><?= e($product['name']) ?></span></nav>
        <div class="product-layout">
            <div class="product-gallery">
                <img data-gallery-main class="product-main-img" src="<?= e(shop_photo($images[0]['path'] ?? null)) ?>" alt="<?= e(($images[0]['alt'] ?? '') ?: $product['name']) ?>" width="620" height="620">
                <?php if (count($images) > 1): ?><div class="gallery-strip" role="group" aria-label="Фотографии товара"><?php foreach ($images as $index => $item): ?>
                    <button type="button" data-gallery-image="<?= e(shop_photo($item['path'])) ?>" data-gallery-alt="<?= e($item['alt'] ?: $product['name']) ?>" aria-label="Фото <?= $index + 1 ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>"><img src="<?= e(shop_photo($item['path'])) ?>" alt="" width="72" height="72"></button>
                <?php endforeach; ?></div><?php endif; ?>
            </div>
            <div class="product-info">
                <p class="feature-meta"><?= e(shop_product_context($product)) ?></p>
                <h1><?= e($product['name']) ?></h1>
                <p class="price product-price"><?= e(money($product['price'])) ?> <?php if ($product['old_price'] && $product['old_price'] > $product['price']): ?><del><?= e(money($product['old_price'])) ?></del><?php endif; ?></p>
                <form method="post" class="variant-form" data-variant-form>
                    <?php shop_fields('cart_add', ['quantity' => 1]); ?>
                    <div class="size-heading"><strong>Размер EU</strong><button class="bare-link" type="button" data-dialog="size-dialog">Таблица размеров</button></div>
                    <?php foreach ($groups as $group):
                        $color = $group[0];
                        $hex = preg_match('/^#[0-9a-f]{6}$/i', $color['color_hex']) ? $color['color_hex'] : '#252525';
                        ?>
                        <fieldset class="variant-group">
                            <legend><span class="swatch" style="background:<?= e($hex) ?>"></span><?= e($color['color']) ?></legend>
                            <div class="size-list">
                                <?php foreach ($group as $variant): $available = (int) $variant['available']; ?>
                                    <label class="size-option" title="<?= $available > 0 ? 'В наличии' : 'Нет в наличии' ?>">
                                        <input type="radio" name="variant_id" value="<?= e($variant['id']) ?>" <?= $available > 0 ? 'required' : 'disabled' ?> <?= ($selectedVariant['id'] ?? null) === $variant['id'] ? 'checked' : '' ?> aria-label="<?= e(shop_size($variant['size']) . ', ' . $variant['color']) ?>" data-available="<?= e($available) ?>" data-size="<?= e(shop_size($variant['size'])) ?>" data-color="<?= e($variant['color']) ?>">
                                        <span><?= e(shop_size($variant['size'])) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                    <p class="size-help"><span data-size-stock aria-live="polite"><?php if ($selectedVariant): ?>
                        <?= e('EU ' . shop_size($selectedVariant['size']) . ' · ' . $selectedVariant['color'] . ' — в наличии ' . $selectedVariant['available'] . ' шт.') ?>
                        <?php else: ?><?= $hasStock ? 'Выберите размер' : 'Модель сейчас недоступна' ?><?php endif; ?>
                    </span></p>
                    <div class="product-buy"><button class="btn" <?= $hasStock ? '' : 'disabled' ?>>В корзину <?= shop_icon('arrow') ?></button></div>
                </form>
                <div class="product-favorite"><?php shop_heart($id, $liked); ?><span><?= $liked ? 'В избранном' : 'Сохранить модель' ?></span></div>
                <dl class="product-facts">
                    <?php foreach (array_filter($facts) as $label => $value): ?>
                        <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <div class="product-detail">
                    <details open><summary>Описание</summary><p><?= e($product['description']) ?></p></details>
                    <details><summary>Материалы</summary><p><?= e($product['materials']) ?></p></details>
                    <details><summary>Доставка и возврат</summary><p>Доставка курьером или партнёрский самовывоз. Запрос на отмену или возврат доступен в личном кабинете.</p><p><a class="bare-link" href="<?= e(shop_link('delivery')) ?>">Условия получения</a></p></details>
                </div>
            </div>
        </div>
        <dialog class="shop-dialog" id="size-dialog">
            <div class="dialog-head"><h2>Таблица размеров</h2><form method="dialog"><button class="icon-btn" aria-label="Закрыть"><?= shop_icon('close') ?></button></form></div>
            <p>Измерьте стопу от пятки до самого длинного пальца. Таблица поможет сориентироваться. Перед заказом сверяйтесь с размерной сеткой производителя.</p>
            <table class="size-table"><thead><tr><th>Размер EU</th><th>Длина стопы, см</th></tr></thead><tbody>
            <?php foreach ($sizes as $size): ?><tr><td><?= e(shop_size($size)) ?></td><td><?= e(number_format(((float) $size - 2) / 1.5, 1, ',', '')) ?></td></tr><?php endforeach; ?>
            </tbody></table>
        </dialog>
        <section class="reviews-section">
            <h2>Отзывы</h2>
            <?php if (!$reviews): ?><p class="muted">Отзывов пока нет. После получения заказа вы сможете поделиться впечатлением в личном кабинете.</p><?php endif; ?>
            <?php foreach ($reviews as $review): ?>
                <article class="review"><div><h3 class="review-author"><?= e($review['name']) ?></h3> <span class="review-stars" role="img" aria-label="Оценка <?= e($review['rating']) ?> из 5"><?= str_repeat('★', (int) $review['rating']) . str_repeat('☆', 5 - (int) $review['rating']) ?></span></div><p><?= nl2br(e($review['body'])) ?></p></article>
            <?php endforeach; ?>
        </section>
    </section>
    <?php
    $description = trim(preg_replace('/\s+/u', ' ', strip_tags($product['description'])));
    return [
        'title' => $product['name'],
        'description' => mb_strimwidth($product['name'] . '. ' . ($description ?: shop_product_context($product)), 0, 160, '…'),
        'params' => ['slug' => $product['slug']],
        'image' => isset($images[0]) ? shop_photo($images[0]['path']) : shop_asset('img/campaign.webp'),
    ];
}
