<?php
// Общие правила наличия разливных напитков на витрине и в API.
function pv_stock_parse_threshold($value) {
    if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
    $number = filter_var($value, FILTER_VALIDATE_FLOAT);
    return $number !== false && is_finite($number) && $number >= 0 && $number <= 1000000
        ? (float)$number : null;
}

function pv_stock_low_threshold(): float {
    return pv_stock_parse_threshold(get_setting('draft_low_stock_liters', '5')) ?? 5.0;
}

// ss - shop_stock, c - categories. Суммировать остатки разных магазинов нельзя.
function pv_stock_low_case_sql(): string {
    $threshold = json_encode(pv_stock_low_threshold());
    return "CASE WHEN ss.quantity > 0 AND ss.quantity <= $threshold AND LOWER(c.name) LIKE '%разлив%' THEN 1 ELSE 0 END";
}

function pv_stock_summary($db, array $product_ids, bool $include_price = false): array {
    $ids = implode(',', array_unique(array_map('intval', $product_ids)));
    if ($ids === '') return [];
    $low_case = pv_stock_low_case_sql();
    $price_sql = $include_price ? ', MIN(NULLIF(ss.price, 0)) AS min_price' : '';
    $result = mysqli_query($db, "SELECT ss.product_id, COUNT(*) AS cnt, SUM($low_case) AS low_cnt $price_sql
        FROM shop_stock ss
        LEFT JOIN products p ON p.id = ss.product_id
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE ss.product_id IN ($ids) AND ss.quantity > 0 GROUP BY ss.product_id");
    $out = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = ['cnt' => (int)$row['cnt'], 'low_cnt' => (int)$row['low_cnt']];
            if ($include_price) $entry['min_price'] = (float)$row['min_price'];
            $out[(int)$row['product_id']] = $entry;
        }
    }
    return $out;
}
