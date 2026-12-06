<?php

declare(strict_types=1);

require_once __DIR__ . '/staff-actions.php';
require_once __DIR__ . '/staff-views.php';

const STAFF_STATUSES = [
    'S10' => 'Создан', 'S20' => 'Ожидает оплаты', 'S30' => 'На подтверждении',
    'S40' => 'Подтверждён', 'S50' => 'Готовится', 'S60' => 'Готов к самовывозу',
    'S61' => 'Передан в доставку', 'S70' => 'Выполнен', 'S80' => 'Отменён',
    'S90' => 'Возврат на рассмотрении', 'S95' => 'Возвращён',
];

const STAFF_ROLES = [
    'buyer' => 'Покупатель', 'order_manager' => 'Менеджер заказов',
    'content_manager' => 'Контент-менеджер', 'admin' => 'Администратор',
];

const STAFF_TAB_NAMES = [
    'orders' => 'Заказы', 'stock' => 'Остатки', 'catalog' => 'Каталог', 'categories' => 'Категории',
    'reviews' => 'Отзывы', 'users' => 'Пользователи', 'promos' => 'Промокоды', 'reports' => 'Отчёты',
];

const STAFF_AUDIENCES = ['men' => 'Мужская', 'women' => 'Женская', 'kids' => 'Детская'];
const STAFF_STYLES = ['10' => 'Повседневный', '20' => 'Деловой', '30' => 'Спортивный'];
const STAFF_SEASONS = ['01' => 'Демисезон', '02' => 'Лето', '03' => 'Зима', '04' => 'Всесезонная'];
const STAFF_COLORS = [
    'BLK' => ['Чёрный', '#262626'], 'WHT' => ['Белый', '#f2eee7'],
    'BRN' => ['Коричневый', '#674a35'], 'GRY' => ['Серый', '#878780'],
    'BEI' => ['Бежевый', '#c8b69e'], 'BLU' => ['Синий', '#3e526d'],
    'GRN' => ['Зелёный', '#54684c'], 'PNK' => ['Розовый', '#d593a0'],
    'RED' => ['Красный', '#a9473f'], 'MLT' => ['Разноцветный', '#967b63'],
];

const STAFF_PAYMENT_STATES = [
    'awaiting' => 'Ожидает оплаты', 'unpaid' => 'Не оплачен', 'failed' => 'Платёж отклонён',
    'paid' => 'Оплачен', 'refunded' => 'Возвращена', 'partially_refunded' => 'Частично возвращена',
];

function staffUser(): array
{
    return require_user(['order_manager', 'content_manager', 'admin']);
}

function staffTabs(string $role): array
{
    return match ($role) {
        'order_manager' => ['orders', 'stock'],
        'content_manager' => ['catalog', 'categories', 'reviews'],
        'admin' => array_keys(STAFF_TAB_NAMES),
        default => [],
    };
}

function staffLink(string $tab, array $params = []): string
{
    return app_url('/?' . http_build_query(['page' => 'staff', 'tab' => $tab] + $params));
}

function staffQuery(string $sql, array $args = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($args);
    return $statement;
}

function staffFind(string $sql, array $args, string $message): array
{
    $result = staffQuery($sql, $args)->fetch();
    if (!$result) {
        throw new HttpError(404, $message);
    }
    return $result;
}

function staffTransaction(callable $callback): void
{
    $db = db();
    $db->beginTransaction();
    try {
        $callback();
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function staffPage(): void
{
    $user = staffUser();
    $tabs = staffTabs($user['role']);
    $tab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : $tabs[0];
    if (!in_array($tab, $tabs, true)) {
        throw new HttpError(403, 'Этот раздел недоступен вашей роли.');
    }
    ?>
    <section class="container up-staff">
      <div class="staff-heading">
        <div>
          <span class="staff-role"><?= e(STAFF_ROLES[$user['role']]) ?></span>
          <h1>Рабочая панель</h1>
        </div>
        <div class="staff-heading-links">
          <a class="staff-back" href="<?= e(app_url('/')) ?>">На витрину <span aria-hidden="true">↗</span></a>
          <?php staffFormOpen('logout') ?><button class="staff-back staff-logout">Выйти</button></form>
        </div>
      </div>
      <nav class="staff-nav" aria-label="Разделы рабочей панели">
        <?php foreach ($tabs as $link): ?>
        <a href="<?= e(staffLink($link)) ?>" <?= $link === $tab ? 'aria-current="page"' : '' ?>><?= e(STAFF_TAB_NAMES[$link]) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php
      match ($tab) {
          'orders' => staffOrdersView(), 'stock' => staffStockView(), 'catalog' => staffCatalogView(),
          'categories' => staffCategoriesView(), 'reviews' => staffReviewsView(),
          'users' => staffUsersView($user), 'promos' => staffPromosView(),
          'reports' => staffReportsView(),
      };
      ?>
    </section>
    <?php
}
