<?php
declare(strict_types=1);

function getAnalytics(
    ?string $from = null,
    ?string $to = null
): array {
    $user = currentUser();

    if (!$user || $user['role'] !== 'admin') {
        throw new RuntimeException('Access denied');
    }

    foreach ([$from, $to] as $date) {
        if ($date !== null && $date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if (strlen($date) !== 10 || !$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException('Invalid date');
            }
        }
    }

    if ($from && $to && $from > $to) {
        throw new InvalidArgumentException('Invalid date range');
    }

    $pdo = db();

    $orders = query(
        "SELECT
            COUNT(*) AS total,
            COUNT(CASE WHEN order_status = 'new' THEN 1 END) AS new_count,
            COUNT(CASE WHEN order_status = 'preparing' THEN 1 END) AS preparing,
            COUNT(CASE WHEN order_status = 'completed' THEN 1 END) AS completed,
            COUNT(CASE WHEN order_status = 'cancelled' THEN 1 END) AS cancelled
         FROM `order`"
    )->fetch(PDO::FETCH_ASSOC);

    $conditions = [];
    $params = [];

    if ($from) {
        $conditions[] = 'transaction_date >= :date_from';
        $params['date_from'] = $from;
    }

    if ($to) {
        $conditions[] = 'transaction_date <= :date_to';
        $params['date_to'] = $to;
    }

    $where = $conditions
        ? ' WHERE ' . implode(' AND ', $conditions)
        : '';

    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS payment_count,
            COUNT(DISTINCT order_id) AS paid_orders,
            COALESCE(SUM(amount), 0) AS revenue,
            COALESCE(
                ROUND(SUM(amount) /
                NULLIF(COUNT(DISTINCT order_id), 0), 2), 0
            ) AS average_check,
            COALESCE(MIN(amount), 0) AS minimum_payment,
            COALESCE(MAX(amount), 0) AS maximum_payment
         FROM `transaction`" . $where
    );

    $stmt->execute($params);
    $payments = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare(
        "SELECT
            transaction_date,
            COUNT(*) AS payment_count,
            SUM(amount) AS revenue
         FROM `transaction`" . $where . "
         GROUP BY transaction_date
         ORDER BY transaction_date DESC"
    );

    $stmt->execute($params);
    $dailyRevenue = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $methods = query(
        "SELECT COALESCE(b.method,'archive') AS channel, COUNT(*) AS n,
                SUM(t.amount) AS revenue, COALESCE(SUM(b.earned),0) AS earned,
                COALESCE(SUM(b.spent),0) AS spent
         FROM `transaction` t LEFT JOIN obi_bill b ON b.transaction_id=t.transaction_id
         $where GROUP BY COALESCE(b.method,'archive') ORDER BY revenue DESC", $params
    )->fetchAll(PDO::FETCH_ASSOC);

    // Prefer menu lines for an entire order. Legacy rows each represent one portion.
    $items = "SELECT l.order_id,CONVERT(l.title USING utf8mb4) COLLATE utf8mb4_unicode_ci AS name,l.qty,
                     CASE WHEN i.kind='drink' THEN 'drink' ELSE 'food' END AS kind
              FROM obi_line l JOIN obi_item i ON i.id=l.item_id
              UNION ALL
              SELECT oi.order_id,COALESCE(CONVERT(f.name USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                               CONVERT(d.name USING utf8mb4) COLLATE utf8mb4_unicode_ci),1,
                     CASE WHEN f.food_id IS NULL THEN 'drink' ELSE 'food' END
              FROM order_item oi
              LEFT JOIN food f ON f.food_id=oi.food_id
              LEFT JOIN drink d ON d.drink_id=oi.drink_id
              WHERE NOT EXISTS (SELECT 1 FROM obi_line x WHERE x.order_id=oi.order_id)";
    $ranking = query(
        "SELECT sold.kind,sold.name,SUM(sold.qty) AS total
         FROM ($items) sold
         JOIN `order` o ON o.order_id=sold.order_id AND o.order_status='completed'
         JOIN `transaction` t ON t.order_id=o.order_id
         $where GROUP BY sold.kind,sold.name ORDER BY total DESC,sold.name", $params
    )->fetchAll(PDO::FETCH_ASSOC);
    $topFood = $topDrinks = [];
    foreach ($ranking as $row) {
        if ($row['kind'] === 'drink') {
            if (count($topDrinks)<5) $topDrinks[]=$row;
        } elseif (count($topFood)<5) {
            $topFood[]=$row;
        }
    }

    $visitWhere = str_replace('transaction_date','r.reserved_date',$where);
    $tables = query(
        "SELECT r.table_number,COUNT(*) AS booked,
                SUM(CASE WHEN v.state='cancelled' THEN 0 ELSE 1 END) AS total,
                SUM(CASE WHEN v.state='done' THEN 1 ELSE 0 END) AS done
         FROM reservation r LEFT JOIN obi_visit v ON v.reservation_id=r.reservation_id
         $visitWhere GROUP BY r.table_number ORDER BY total DESC,r.table_number", $params
    )->fetchAll(PDO::FETCH_ASSOC);

    $clients = (int) query(
        "SELECT COUNT(*)
         FROM `user`
         WHERE role = 'client'"
    )->fetchColumn();

    $reservations = (int) query(
        "SELECT COUNT(*) FROM reservation"
    )->fetchColumn();

    return [
        'orders' => $orders,
        'payments' => $payments,
        'methods' => $methods,
        'dailyRevenue' => $dailyRevenue,
        'topFood' => $topFood,
        'topDrinks' => $topDrinks,
        'tables' => $tables,
        'clients' => $clients,
        'reservations' => $reservations
    ];
}