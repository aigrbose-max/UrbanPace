<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog-migration.php';

function demo_catalog_upgrade_v5(PDO $pdo): array
{
    return demo_catalog_migration($pdo, 'catalog-v5', function () use ($pdo): array {
        $pdo->exec("UPDATE categories SET active = 0
            WHERE active = 1 AND (slug IN ('sandalii-k', 'tufli-k') OR name IN ('Сандалии', 'Сандали', 'Школьные туфли'))");
        $pdo->exec("UPDATE products SET active = 0 WHERE active = 1
            AND slug IN ('dr-martens-1460', 'clarks-desert-boot', 'clarks-wallabee', 'clarks-daisy-talk')");

        return demo_catalog_add_models($pdo, [], [
            41 => ['New Balance 740', 'new-balance-740', 'New Balance', 'krossovki-w', 'Молочный', 'CRM', '#ded8c8', 9490, null, '10', '04', 36, 42,
                'Сетчатый текстиль, синтетические накладки, резина',
                'Светлые кроссовки с открытой сеткой и угловатыми накладками. Лёгкий силуэт в духе беговых моделей нулевых сочетается с широкими джинсами и спортивными брюками.'],
            42 => ['New Balance 9060', 'new-balance-9060', 'New Balance', 'krossovki-w', 'Серый', 'GRY', '#a8a6a4', 12990, null, '10', '04', 36, 43,
                'Замша, сетчатый текстиль, резина',
                'Серые замшевые панели, сетчатый верх и объёмная фигурная подошва. Приглушённая палитра подходит к однотонным городским комплектам.'],
            43 => ['New Balance 990v4', 'new-balance-990v4', 'New Balance', 'krossovki-m', 'Серо-зелёный', 'SGR', '#6c7267', 14990, null, '10', '04', 39, 47,
                'Замша, сетчатый текстиль, синтетические накладки, резина',
                'Серо-зелёная пара с тёмными вставками и небольшим мятным акцентом. Сдержанный беговой силуэт легко сочетать с прямым денимом и карго.'],
            44 => ['New Balance 327 Lace Kids', 'new-balance-327-lace-kids', 'New Balance', 'krossovki-k', 'Бежевый', 'BGE', '#d2c8b9', 5990, null, '10', '04', 35, 40,
                'Замша, текстиль, резина',
                'Светлые детские кроссовки с чёрной буквой N и подошвой с выступающим протектором. Шнуровка регулирует посадку, а спокойные цвета подходят для повседневных комплектов.'],
        ]);
    });
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../app/bootstrap.php';
    $result = demo_catalog_upgrade_v5(db());
    if (!$result['applied']) {
        echo "Обновление каталога v5 уже установлено.\n";
        exit;
    }
    echo 'Школьные туфли и предыдущие добавления скрыты. Добавлено кроссовок: ' . $result['added'] . ".\n";
}
