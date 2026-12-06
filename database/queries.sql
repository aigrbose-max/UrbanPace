-- 1. Активные варианты и количество, доступное покупателю.
SELECT p.model_code, p.name, v.sku, v.color, v.size,
       v.stock_qty, v.reserved_qty, v.stock_qty - v.reserved_qty AS available_qty
FROM product_variants AS v
JOIN products AS p ON p.id = v.product_id
JOIN categories AS c ON c.id = p.category_id
WHERE v.active = 1 AND p.active = 1 AND c.active = 1
ORDER BY p.name, v.color, v.size;

-- 2. Демонстрационный отчёт за последние 30 дней.
--    Для выбранного периода в приложении используются связанные параметры PDO.
SELECT DATE(created_at) AS order_day, COUNT(*) AS orders,
       SUM(status = 'S70') AS completed, SUM(status = 'S80') AS cancelled,
       SUM(status = 'S95') AS returned,
       SUM(paid_total) AS paid_total, SUM(refunded_total) AS refunded_total,
       SUM(paid_total - refunded_total) AS net_payment
FROM orders
WHERE created_at >= CURRENT_DATE - INTERVAL 29 DAY
GROUP BY order_day
ORDER BY order_day DESC;

-- 3. История заказов демонстрационного покупателя.
SELECT o.number, h.status, h.note, h.created_at, a.name AS changed_by
FROM orders AS o
JOIN users AS u ON u.id = o.user_id
JOIN order_status_history AS h ON h.order_id = o.id
LEFT JOIN users AS a ON a.id = h.actor_id
WHERE u.email = 'buyer@urbanpace.test'
ORDER BY o.created_at DESC, h.id;
