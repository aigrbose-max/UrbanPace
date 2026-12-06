<?php
declare(strict_types=1);

function demo_catalog_migration(PDO $pdo, string $version, callable $migrate): array
{
    $result = ['applied' => false, 'renamed' => [], 'added' => 0, 'preserved' => []];
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $marker = $pdo->prepare('INSERT IGNORE INTO demo_catalog_migrations (version) VALUES (?)');
        $marker->execute([$version]);
        if ($marker->rowCount() !== 0) {
            $demo = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'buyer'");
            $demo->execute(['buyer@urbanpace.test']);
            if (!$demo->fetchColumn()) {
                throw new RuntimeException('Обновление предназначено для учебной базы UrbanPace с демонстрационным покупателем.');
            }
            $result = array_replace($result, $migrate());
            $result['applied'] = true;
        }

        if ($ownTransaction) {
            $pdo->commit();
        }
        return $result;
    } catch (Throwable $error) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function demo_catalog_relabel(PDO $pdo, array $labels, bool $requireOriginalPhoto = false): array
{
    $fixtures = require __DIR__ . '/catalog-base.php';
    $result = ['renamed' => [], 'preserved' => []];
    $findOriginal = $pdo->prepare('SELECT p.*, c.slug AS category_slug FROM products p JOIN categories c ON c.id = p.category_id WHERE p.slug = ? FOR UPDATE');
    $findPhoto = $pdo->prepare('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 1 FOR UPDATE');
    $writeLabel = $pdo->prepare('UPDATE products SET name = ?, brand = ?, description = ?, materials = ? WHERE id = ?');
    $writeImageAlt = $pdo->prepare('UPDATE product_images SET alt = ? WHERE product_id = ? AND path = ? AND CAST(alt AS BINARY) = CAST(? AS BINARY)');

    foreach ($labels as $imageNumber => $label) {
        [$name, $brand, $description] = $label;
        [$oldName, $slug, $oldBrand, $category, $color, , , $price, $previousPrice, $style, $season, , , $materials, $oldDescription] = $fixtures[$imageNumber - 1];
        $findOriginal->execute([$slug]);
        $row = $findOriginal->fetch();
        if (!$row || $row['name'] !== $oldName || $row['brand'] !== $oldBrand || $row['category_slug'] !== $category
            || $row['description'] !== $oldDescription || $row['materials'] !== $materials || $row['style'] !== $style
            || $row['season'] !== $season || (float) $row['price'] !== (float) $price
            || ($row['old_price'] === null ? null : (float) $row['old_price']) !== ($previousPrice === null ? null : (float) $previousPrice)
            || (int) $row['active'] !== 1 || $row['model_code'] !== sprintf('UP-%06d', $row['id'])) {
            $result['preserved'][] = $slug;
            continue;
        }

        $stem = sprintf('/assets/img/product-%02d', $imageNumber);
        if ($requireOriginalPhoto) {
            $findPhoto->execute([$row['id']]);
            if ($findPhoto->fetchColumn() !== $stem . '.webp') {
                $result['preserved'][] = $slug;
                continue;
            }
        }

        $writeLabel->execute([$name, $brand, $description, $label[3] ?? $materials, $row['id']]);
        $colorNote = ', цвет ' . mb_strtolower($color, 'UTF-8');
        $writeImageAlt->execute([$name . $colorNote, $row['id'], $stem . '.webp', $oldName . $colorNote]);
        $writeImageAlt->execute([$name . ', детали модели', $row['id'], $stem . '-detail.webp', $oldName . ', детали модели']);
        $result['renamed'][(int) $row['id']] = $name;
    }

    return $result;
}

function demo_catalog_add_models(PDO $pdo, array $categories, array $models): array
{
    $result = ['added' => 0, 'preserved' => []];
    $findCategory = $pdo->prepare('SELECT id FROM categories WHERE slug = ? FOR UPDATE');
    $createCategory = $pdo->prepare('INSERT INTO categories (name, slug, audience) VALUES (?, ?, ?)');
    foreach ($categories as $slug => [$name, $audience]) {
        $findCategory->execute([$slug]);
        if (!$findCategory->fetchColumn()) {
            $createCategory->execute([$name, $slug, $audience]);
        }
    }

    $knownCategories = [];
    foreach ($pdo->query('SELECT id, slug, audience FROM categories') as $category) {
        $knownCategories[$category['slug']] = $category;
    }
    $findModel = $pdo->prepare('SELECT id FROM products WHERE slug = ? FOR UPDATE');
    $createModel = $pdo->prepare('INSERT INTO products (category_id, name, slug, brand, description, materials, style, season, price, old_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $setCode = $pdo->prepare('UPDATE products SET model_code = ? WHERE id = ?');
    $createImage = $pdo->prepare('INSERT INTO product_images (product_id, path, alt, sort_order) VALUES (?, ?, ?, ?)');
    $createVariant = $pdo->prepare('INSERT INTO product_variants (product_id, sku, color, color_code, color_hex, size, stock_qty) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $expectedAudience = ['w' => 'women', 'm' => 'men', 'k' => 'kids'];
    foreach ($models as $imageNumber => [$name, $slug, $brand, $categorySlug, $color, $colorCode, $hex, $price, $previousPrice, $style, $season, $firstSize, $lastSize, $materials, $description]) {
        $category = $knownCategories[$categorySlug] ?? null;
        $findModel->execute([$slug]);
        if ($findModel->fetchColumn() || !$category || $category['audience'] !== $expectedAudience[substr($categorySlug, -1)]) {
            $result['preserved'][] = $slug;
            continue;
        }

        $createModel->execute([$category['id'], $name, $slug, $brand, $description, $materials, $style, $season, $price, $previousPrice]);
        $productId = (int) $pdo->lastInsertId();
        $modelCode = sprintf('UP-%06d', $productId);
        $setCode->execute([$modelCode, $productId]);
        $stem = sprintf('/assets/img/product-%02d', $imageNumber);
        $createImage->execute([$productId, $stem . '.webp', $name . ', ' . mb_strtolower($color, 'UTF-8'), 0]);
        if (is_file(APP_ROOT . '/public' . $stem . '-detail.webp')) {
            $createImage->execute([$productId, $stem . '-detail.webp', $name . ', детали модели', 1]);
        }
        for ($size = $firstSize; $size <= $lastSize; $size++) {
            $sku = sprintf('%s-%s-%04d', $modelCode, $colorCode, $size * 10);
            $stock = 3 + ($imageNumber + $size * 3) % 7;
            $createVariant->execute([$productId, $sku, $color, $colorCode, $hex, $size, $stock]);
        }
        $result['added']++;
    }
    return $result;
}
