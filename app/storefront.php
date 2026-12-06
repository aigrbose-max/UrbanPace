<?php
declare(strict_types=1);

require __DIR__ . '/store-catalog.php';
require __DIR__ . '/store-orders.php';

const SHOP_AUDIENCE = ['women' => 'Женщинам', 'men' => 'Мужчинам', 'kids' => 'Детям'];
const SHOP_PUBLIC_ORIGIN = 'https://urbanpace.infinityfree.me';
const SHOP_PAGE_DESCRIPTIONS = [
    'home' => 'Интернет-магазин UrbanPace с мужской, женской и детской обувью. Новинки, городские подборки и модели со скидками.',
    'catalog' => 'Каталог обуви UrbanPace. Подберите кроссовки, кеды, ботинки или классическую обувь по размеру, бренду, сезону и цене.',
    'delivery' => 'Условия доставки, партнёрского самовывоза и возврата обуви, заказанной в магазине UrbanPace.',
];

function shop_param(string $name): string
{
    return is_string($_GET[$name] ?? null) ? trim($_GET[$name]) : '';
}

function shop_link(string $page = 'home', array $params = []): string
{
    return $page === 'home' ? app_url('/') : app_url('/?' . http_build_query(['page' => $page] + $params));
}

function shop_asset(string $relative): string
{
    return app_url('/assets/' . ltrim($relative, '/'));
}

function shop_photo(mixed $value): string
{
    if (is_string($value) && preg_match('~^/assets/(?:img|uploads)/[a-zA-Z0-9._/-]+$~D', $value) && !str_contains($value, '..')) {
        return app_url($value);
    }
    return shop_asset('img/empty-shoe.svg');
}

function shop_icon(string $name, bool $filled = false): string
{
    $paths = [
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'heart' => '<path d="M20.8 5.9a5.2 5.2 0 0 0-7.4 0L12 7.3l-1.4-1.4a5.2 5.2 0 0 0-7.4 7.3L12 22l8.8-8.8a5.2 5.2 0 0 0 0-7.3Z"/>',
        'user' => '<circle cx="12" cy="7" r="4"/><path d="M3.5 22v-2a6 6 0 0 1 6-6h5a6 6 0 0 1 6 6v2"/>',
        'bag' => '<path d="M4 8h16l1 14H3L4 8Z"/><path d="M8 9V6a4 4 0 0 1 8 0v3"/>',
        'arrow' => '<path d="M6 18 18 6M7 6h11v11"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'filter' => '<path d="M3 7h18M3 17h18"/><circle cx="9" cy="7" r="2" fill="var(--paper)"/><circle cx="15" cy="17" r="2" fill="var(--paper)"/>',
    ];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="' . ($filled ? 'currentColor' : 'none')
        . '" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? '') . '</svg>';
}

function shop_fields(string $action, array $fields = []): void
{
    echo csrf_field(), '<input type="hidden" name="action" value="', e($action), '">';
    foreach ($fields as $key => $value) {
        echo '<input type="hidden" name="', e($key), '" value="', e($value), '">';
    }
}

function shop_sitemap(): void
{
    $models = shop_rows('SELECT p.slug FROM products p JOIN categories c ON c.id=p.category_id WHERE p.active=1 AND c.active=1 ORDER BY p.id');
    header('Content-Type: application/xml; charset=utf-8');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n",
        "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach (array_keys(SHOP_PAGE_DESCRIPTIONS) as $page) {
        echo '  <url><loc>', SHOP_PUBLIC_ORIGIN, shop_link($page), "</loc></url>\n";
    }
    foreach ($models as $model) {
        $url = SHOP_PUBLIC_ORIGIN . shop_link('product', ['slug' => $model['slug']]);
        echo '  <url><loc>', htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8'), "</loc></url>\n";
    }
    echo "</urlset>\n";
}

function shop_shell(string $page, string $title, string $body, ?array $user, ?array $details = null): void
{
    $favoriteIds = $page === 'error' ? [] : commerce_favorite_ids();
    $favoriteCount = $favoriteIds ? shop_products(['ids' => $favoriteIds], count: true) : 0;
    $cartCount = $page === 'error' ? 0 : commerce_cart_count();
    $audience = shop_param('audience');
    $salePage = $page === 'catalog' && shop_param('sale') === '1';
    $assetDirectory = __DIR__ . '/../public/assets/';
    $loggedInPage = $user && $user['role'] !== 'buyer' ? 'staff' : ($user ? 'account' : 'login');
    $documentTitle = ($details['title'] ?? $title) . ' — UrbanPace';
    $description = $details['description'] ?? SHOP_PAGE_DESCRIPTIONS[$page] ?? null;
    $canonical = SHOP_PUBLIC_ORIGIN . shop_link($page, $details['params'] ?? []);
    $previewImage = SHOP_PUBLIC_ORIGIN . ($details['image'] ?? shop_asset('img/campaign.webp'));
    ?>
<!doctype html>
<html lang="ru" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($documentTitle) ?></title>
    <?php if ($description !== null): ?>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e($canonical) ?>">
    <meta property="og:title" content="<?= e($documentTitle) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:type" content="<?= $page === 'product' ? 'product' : 'website' ?>">
    <meta property="og:url" content="<?= e($canonical) ?>">
    <meta property="og:image" content="<?= e($previewImage) ?>">
    <meta property="og:locale" content="ru_RU">
    <meta property="og:site_name" content="UrbanPace">
    <?php else: ?>
    <meta name="robots" content="noindex">
    <?php endif; ?>
    <link rel="icon" href="<?= e(shop_asset('img/icon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(shop_asset('shop.css') . '?v=' . filemtime($assetDirectory . 'shop.css')) ?>">
    <?php if ($page === 'staff'): ?><link rel="stylesheet" href="<?= e(shop_asset('staff.css')) ?>"><?php endif; ?>
    <script src="<?= e(shop_asset('shop.js') . '?v=' . filemtime($assetDirectory . 'shop.js')) ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">К содержимому</a>
<header class="site-header">
    <div class="container masthead">
        <a class="wordmark" href="<?= e(shop_link()) ?>" aria-label="UrbanPace — главная">UrbanPace<span>.</span></a>
        <nav class="top-nav" aria-label="Разделы каталога">
            <a <?= $page === 'catalog' && !$salePage && $audience === '' ? 'aria-current="page"' : '' ?> href="<?= e(shop_link('catalog')) ?>">Каталог</a>
            <?php foreach (SHOP_AUDIENCE as $key => $label): ?>
                <a <?= $page === 'catalog' && !$salePage && $audience === $key ? 'aria-current="page"' : '' ?> href="<?= e(shop_link('catalog', ['audience' => $key])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <a class="nav-sale" <?= $salePage ? 'aria-current="page"' : '' ?> href="<?= e(shop_link('catalog', ['sale' => '1'])) ?>">Акции</a>
        </nav>
        <div class="header-actions">
            <button type="button" class="icon-btn" data-dialog="find-dialog" aria-label="Поиск" title="Поиск"><?= shop_icon('search') ?></button>
            <a class="icon-btn header-counter" href="<?= e(shop_link('favorites')) ?>" aria-label="Избранное<?= $favoriteCount ? ', моделей: ' . $favoriteCount : '' ?>" title="Избранное"><?= shop_icon('heart') ?><?php if ($favoriteCount): ?><span class="header-count" aria-hidden="true"><?= e($favoriteCount) ?></span><?php endif; ?></a>
            <a class="icon-btn" href="<?= e(shop_link($loggedInPage)) ?>" aria-label="<?= $user ? 'Личный кабинет' : 'Войти' ?>" title="<?= $user ? 'Личный кабинет' : 'Войти' ?>"><?= shop_icon('user') ?></a>
            <a class="icon-btn header-counter" href="<?= e(shop_link('cart')) ?>" aria-label="Корзина<?= $cartCount ? ', товаров: ' . $cartCount : '' ?>" title="Корзина"><?= shop_icon('bag') ?><?php if ($cartCount): ?><span class="header-count" aria-hidden="true"><?= e($cartCount) ?></span><?php endif; ?></a>
        </div>
    </div>
</header>
<dialog class="shop-dialog search-dialog" id="find-dialog">
    <div class="dialog-head"><h2>Поиск по каталогу</h2><form method="dialog"><button class="icon-btn" aria-label="Закрыть"><?= shop_icon('close') ?></button></form></div>
    <form method="get" action="<?= e(shop_link()) ?>" class="search-form">
        <input type="hidden" name="page" value="catalog">
        <label class="sr-only" for="global-q">Название, бренд или артикул</label>
        <input id="global-q" type="search" name="q" value="<?= e(shop_param('q')) ?>" placeholder="Название, бренд или артикул" maxlength="100" required>
        <button class="btn" type="submit">Найти</button>
    </form>
</dialog>
<main id="main" class="site-main">
    <?php foreach (flashes() as $flash): ?>
        <div class="container"><p role="status" class="notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></p></div>
    <?php endforeach; ?>
    <?= $body ?>
</main>
<footer class="site-footer">
    <div class="container footer-content">
        <div class="footer-brand">
            <a class="wordmark" href="<?= e(shop_link()) ?>">UrbanPace<span>.</span></a>
            <p>Обувь для города.</p>
            <a class="footer-about-link" href="<?= e(shop_link() . '#about') ?>">О магазине</a>
        </div>
        <nav aria-label="Покупки" class="footer-links">
            <p>Покупки</p>
            <a href="<?= e(shop_link('catalog')) ?>">Каталог</a>
            <?php foreach (SHOP_AUDIENCE as $audience => $label): ?>
                <a href="<?= e(shop_link('catalog', ['audience' => $audience])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(shop_link('catalog', ['sale' => '1'])) ?>">Акции</a>
        </nav>
        <nav aria-label="Помощь" class="footer-links">
            <p>Помощь</p>
            <a href="<?= e(shop_link('delivery')) ?>">Доставка и возврат</a>
            <a href="<?= e(shop_link('favorites')) ?>">Избранное</a>
            <a href="<?= e(shop_link($loggedInPage)) ?>">Личный кабинет</a>
        </nav>
        <small>© <?= date('Y') ?> UrbanPace</small>
    </div>
</footer>
</body>
</html>
<?php
}

function shop_empty(string $title, string $message, string $label, string $url): void
{
    ?>
    <section class="container empty-page">
        <h1><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <a class="btn" href="<?= e($url) ?>"><?= e($label) ?> <?= shop_icon('arrow') ?></a>
    </section>
    <?php
}

function shop_head(string $title, string $previous = '', string $previousUrl = ''): void
{
    if ($previous && $previousUrl): ?>
        <nav class="breadcrumbs" aria-label="Путь"><a href="<?= e($previousUrl) ?>"><?= e($previous) ?></a><span aria-hidden="true">/</span><span><?= e($title) ?></span></nav>
    <?php endif; ?>
    <h1 class="page-title"><?= e($title) ?></h1>
    <?php
}

function shop_home(): void
{
    $selection = ['new-balance-530', 'adidas-handball-spezial', 'asics-gel-kayano-14', 'nike-p-6000'];
    $classicSelection = ['kontur', 'mayak', 'lento', 'forma'];
    $featuredSlugs = array_merge($selection, $classicSelection);
    $featured = array_column(shop_products(['slugs' => $featuredSlugs], count($featuredSlugs)), null, 'slug');
    $products = [];
    foreach ($selection as $slug) {
        if (isset($featured[$slug])) {
            $products[$slug] = $featured[$slug];
        }
    }
    if (count($products) < count($selection)) {
        $products += array_column(shop_products(['sort' => 'new'], count($selection)), null, 'slug');
    }
    $products = array_slice($products, 0, count($selection));
    $classics = array_intersect_key($featured, array_flip($classicSelection));
    $discounts = shop_sale_products(array_merge(array_column($products, 'id'), array_column($classics, 'id')));
    $slides = [
        ['В своём', 'темпе', 'Обувь для города — от первых шагов до последнего метро.', 'campaign.webp', 'Светлые кроссовки на бетонном парапете', 1500, 939],
        ['Городской', 'силуэт', 'Ретро-кроссовки для привычных улиц и новых маршрутов.', 'campaign-crosswalk.webp', 'Серебристые кроссовки на пешеходном переходе', 887, 887],
        ['Маленькие', 'маршруты', 'Кроссовки и кеды для школы, двора и выходных.', 'campaign-playground.webp', 'Детские кроссовки с липучками на игровой площадке', 887, 887],
        ['Классика', 'без спешки', 'Дерби, балетки и лоферы для привычных и новых сочетаний.', 'campaign-classic.webp', 'Чёрные дерби на городских каменных ступенях', 1550, 775],
    ];
    $departments = [
        ['Кроссовки', ['type' => 'Кроссовки'], 'category-runners.webp'],
        ['Кеды', ['type' => 'Кеды'], 'category-canvas.webp'],
        ['Ботинки', ['type' => 'Ботинки'], 'category-boots.webp'],
        ['Туфли и лоферы', ['style' => '20'], 'category-classics.webp'],
    ];
    $brands = shop_rows('SELECT DISTINCT p.brand FROM products p JOIN categories c ON c.id=p.category_id WHERE p.active=1 AND c.active=1');
    $featuredBrands = array_intersect(['New Balance', 'adidas', 'Nike', 'ASICS', 'Converse', 'Vans', 'Salomon',
        'Dr. Martens', 'Red Wing', 'Repetto', 'G.H.BASS', 'Merrell'], array_column($brands, 'brand'));
    ?>
    <div class="container home">
        <h1 class="sr-only">Интернет-магазин обуви UrbanPace</h1>
        <section class="home-carousel" aria-label="Подборки UrbanPace" data-carousel>
            <div class="hero">
                <div class="hero-copy">
                    <?php foreach ($slides as $index => [$lineOne, $lineTwo, $description]): ?>
                        <div class="hero-message" data-slide-copy <?= $index ? 'hidden' : 'data-slide-current' ?>>
                            <p class="hero-title"><?= e($lineOne) ?> <br><?= e($lineTwo) ?><span>.</span></p>
                            <p class="hero-description"><?= e($description) ?></p>
                        </div>
                    <?php endforeach; ?>
                    <a class="btn btn-white" href="<?= e(shop_link('catalog')) ?>">Смотреть каталог <?= shop_icon('arrow') ?></a>
                </div>
                <div class="hero-media">
                    <?php foreach ($slides as $index => [, , , $image, $alt, $width, $height]): ?>
                        <img data-slide class="hero-photo" src="<?= e(shop_asset('img/' . $image)) ?>" alt="<?= e($alt) ?>"
                             fetchpriority="<?= $index === 0 ? 'high' : 'low' ?>" width="<?= $width ?>" height="<?= $height ?>" <?= $index ? 'hidden' : 'data-slide-current' ?>>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <section class="department-section" aria-labelledby="department-title">
            <div class="section-head"><h2 id="department-title">Обувь по типу</h2></div>
            <nav class="department-grid" aria-labelledby="department-title">
                <?php foreach ($departments as [$label, $query, $image]):
                    $photo = 'img/' . $image;
                    $photoUrl = shop_asset($photo) . '?v=' . filemtime(__DIR__ . '/../public/assets/' . $photo);
                    ?>
                    <a class="department-link" href="<?= e(shop_link('catalog', $query)) ?>">
                        <span class="department-media"><img src="<?= e($photoUrl) ?>" alt="" width="900" height="580" loading="lazy"></span>
                        <span class="department-name"><?= e($label) ?> <?= shop_icon('arrow') ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        </section>
        <section class="home-selection">
            <div class="section-head">
                <h2>Новые модели</h2>
                <a class="text-link" href="<?= e(shop_link('catalog', ['sort' => 'new'])) ?>">Все новинки <?= shop_icon('arrow') ?></a>
            </div>
            <?php shop_grid($products, 'home-grid', heading: 'h3'); ?>
        </section>
        <?php if ($discounts): ?>
        <section class="home-selection sale-selection" aria-labelledby="sale-title">
            <div class="sale-intro">
                <h2 id="sale-title">Акции</h2>
                <a class="btn btn-white" href="<?= e(shop_link('catalog', ['sale' => '1'])) ?>">Все акции <?= shop_icon('arrow') ?></a>
            </div>
            <?php shop_grid($discounts, 'home-grid', showDiscount: true, heading: 'h3'); ?>
        </section>
        <?php endif; ?>
        <?php if ($classics): ?>
        <section class="home-selection classic-selection">
            <div class="classic-intro">
                <h2>Классика <br>и&nbsp;ботинки</h2>
                <p>Дерби, балетки, лоферы и кожаные ботинки.</p>
            </div>
            <?php shop_grid($classics, 'home-grid', heading: 'h3'); ?>
        </section>
        <?php endif; ?>
        <?php if ($featuredBrands): ?>
        <section class="brand-section" aria-labelledby="brand-title">
            <h2 id="brand-title">По брендам</h2>
            <nav aria-labelledby="brand-title">
                <?php foreach ($featuredBrands as $brand): ?>
                    <a href="<?= e(shop_link('catalog', ['brand' => $brand])) ?>"><?= e($brand) ?></a>
                <?php endforeach; ?>
            </nav>
        </section>
        <?php endif; ?>
        <section class="home-about" id="about" aria-labelledby="about-title">
            <div class="about-panel">
                <div class="about-copy">
                    <h2 id="about-title">О UrbanPace</h2>
                    <p>UrbanPace — интернет-магазин мужской, женской и детской обуви. В каталоге есть кроссовки и кеды на каждый день, ботинки на холодную погоду и классические пары для работы и учёбы.</p>
                    <a class="btn" href="<?= e(shop_link('catalog')) ?>">Перейти в каталог <?= shop_icon('arrow') ?></a>
                </div>
                <div class="about-photo">
                    <img src="<?= e(shop_asset('img/about-urbanpace.webp')) ?>" width="1200" height="800" loading="lazy"
                         alt="Пара высоких кроссовок на каменных ступенях">
                </div>
            </div>
            <nav class="about-links" aria-label="Информация о заказе">
                <a href="<?= e(shop_link('delivery') . '#courier') ?>">
                    <strong>Доставка курьером <?= shop_icon('arrow') ?></strong>
                    <span>На адрес, указанный при заказе</span>
                </a>
                <a href="<?= e(shop_link('delivery') . '#pickup') ?>">
                    <strong>Самовывоз <?= shop_icon('arrow') ?></strong>
                    <span>Из партнёрского пункта выдачи</span>
                </a>
                <a href="<?= e(shop_link('delivery') . '#returns') ?>">
                    <strong>Отмена и возврат <?= shop_icon('arrow') ?></strong>
                    <span>Заявка через личный кабинет</span>
                </a>
            </nav>
        </section>
    </div>
    <?php
}
