<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog-migration.php';

function demo_catalog_upgrade_v2(PDO $pdo): array
{
    $version = require __DIR__ . '/catalog-v2-data.php';
    return demo_catalog_migration($pdo, 'catalog-v2', function () use ($pdo, $version): array {
        $result = demo_catalog_relabel($pdo, $version['labels']);
        $addition = demo_catalog_add_models($pdo, $version['categories'], $version['models']);
        $result['added'] = $addition['added'];
        $result['preserved'] = array_merge($result['preserved'], $addition['preserved']);
        return $result;
    });
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../app/bootstrap.php';
    $result = demo_catalog_upgrade_v2(db());
    if (!$result['applied']) {
        echo "Обновление каталога v2 уже установлено.\n";
        exit;
    }
    echo 'Обновлено названий: ' . count($result['renamed']) . '. Добавлено моделей: ' . $result['added'] . ".\n";
    if ($result['preserved']) {
        echo 'Записи с изменёнными исходными данными оставлены без изменений: ' . implode(', ', $result['preserved']) . ".\n";
    }
}
