<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog-migration.php';

function demo_catalog_upgrade_v4(PDO $pdo): array
{
    return demo_catalog_migration($pdo, 'catalog-v4', function () use ($pdo): array {
        $pdo->exec("UPDATE categories SET active = 0 WHERE active = 1 AND (slug = 'sandalii-k' OR name IN ('Сандалии', 'Сандали'))");

        return demo_catalog_add_models($pdo, ['tufli-k' => ['Школьные туфли', 'kids']], [
            37 => ['Dr. Martens 1460', 'dr-martens-1460', 'Dr. Martens', 'botinki-w', 'Вишнёвый', 'CHR', '#862f39', 11990, null, '10', '01', 35, 42,
                'Гладкая кожа, комбинированная подкладка, полимерная подошва',
                'Вишнёвые ботинки на восьми парах люверсов с жёлтой строчкой и петлёй на пятке. Подойдут к прямым джинсам, юбкам и пальто.'],
            38 => ['Clarks Desert Boot', 'clarks-desert-boot', 'Clarks', 'botinki-m', 'Песочный', 'SND', '#bcab91', 9990, null, '10', '01', 39, 46,
                'Замша, кожаная подкладка, креповая подошва',
                'Песочные дезерты с короткой шнуровкой и светлой подошвой. Хорошо сочетаются с чиносами и денимом в сухую погоду.'],
            39 => ['Clarks Wallabee', 'clarks-wallabee', 'Clarks', 'lofery-m', 'Коричневый', 'BRN', '#806142', 10990, null, '20', '01', 39, 46,
                'Замша, кожаная подкладка, креповая подошва',
                'Замшевые туфли с характерным швом вокруг носка. Коричневый цвет подходит к спокойным сочетаниям с хлопком, денимом и шерстью.'],
            40 => ['Clarks Daisy Talk', 'clarks-daisy-talk', 'Clarks', 'tufli-k', 'Чёрный', 'BLK', '#262728', 4290, null, '20', '04', 27, 35,
                'Кожа, комбинированная подкладка, резиновая подошва',
                'Школьные туфли с ремешком и круглым носком. Ремешок удерживает стопу, а невысокая подошва подходит для сменной обуви.'],
        ]);
    });
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../app/bootstrap.php';
    $result = demo_catalog_upgrade_v4(db());
    if (!$result['applied']) {
        echo "Обновление каталога v4 уже установлено.\n";
        exit;
    }
    echo 'Сандалии скрыты с витрины. Добавлено моделей: ' . $result['added'] . ".\n";
}
