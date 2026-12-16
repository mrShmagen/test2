<?php
/** System recipe shop. All gold and inventory mutations use one InnoDB transaction. */
final class PvBreweryPurchaseRejected extends RuntimeException {}

function pv_brewery_statement(mysqli $db, string $sql, string $types = '', ...$params): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Prepare failed', $db->errno);
    try {
        if ($types !== '' && !$stmt->bind_param($types, ...$params)) {
            throw new RuntimeException('Bind failed', $stmt->errno);
        }
        if (!$stmt->execute()) throw new RuntimeException('Execute failed', $stmt->errno);
        return $stmt;
    } catch (Throwable $e) {
        $stmt->close();
        throw $e;
    }
}

function pv_brewery_rows(mysqli $db, string $sql, string $types = '', ...$params): array
{
    $stmt = pv_brewery_statement($db, $sql, $types, ...$params);
    try {
        $result = $stmt->get_result();
        if (!$result) throw new RuntimeException('Read failed', $stmt->errno);
        try { return $result->fetch_all(MYSQLI_ASSOC); }
        finally { $result->free(); }
    } finally { $stmt->close(); }
}

function pv_brewery_execute(mysqli $db, string $sql, string $types, ...$params): int
{
    $stmt = pv_brewery_statement($db, $sql, $types, ...$params);
    try { return $stmt->affected_rows; }
    finally { $stmt->close(); }
}

function pv_brewery_offers(mysqli $db): array
{
    return pv_brewery_rows($db, "SELECT r.id,r.name,r.description,r.rarity,r.required_skill,o.price_gold
        FROM brewery_recipe_offers o JOIN brewery_recipes r ON r.id=o.recipe_id
        WHERE o.enabled=1 AND r.enabled=1 AND o.price_gold>0 ORDER BY r.id");
}

function pv_brewery_inventory(mysqli $db, int $userId): array
{
    return pv_brewery_rows($db, "SELECT r.name,r.rarity,r.required_skill,i.quantity
        FROM brewery_recipe_inventory i JOIN brewery_recipes r ON r.id=i.recipe_id
        WHERE i.user_id=? AND i.quantity>0 ORDER BY r.id", 'i', $userId);
}

function pv_brewery_history(mysqli $db, int $userId): array
{
    return pv_brewery_rows($db, "SELECT r.name,p.price_gold,p.created_at
        FROM brewery_recipe_purchases p JOIN brewery_recipes r ON r.id=p.recipe_id
        WHERE p.user_id=? ORDER BY p.id DESC LIMIT 50", 'i', $userId);
}

/** Returns purchased or replayed. A failed operation never leaves a debit or receipt. */
function pv_brewery_purchase(mysqli $db, int $userId, int $recipeId, int $expectedPrice, string $token): string
{
    if ($userId <= 0 || $recipeId <= 0 || $expectedPrice <= 0 || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        throw new PvBreweryPurchaseRejected('Некорректный запрос. Обновите страницу.');
    }
    if (!$db->begin_transaction()) throw new RuntimeException('Begin failed', $db->errno);
    try {
        // Serialize all purchases by the same player, including duplicate concurrent submissions.
        $wallet = pv_brewery_rows($db, 'SELECT balance FROM user_gold_coins WHERE user_id=? FOR UPDATE', 'i', $userId);
        $receipt = pv_brewery_rows($db, 'SELECT recipe_id,price_gold FROM brewery_recipe_purchases WHERE user_id=? AND request_token=?', 'is', $userId, $token);
        if ($receipt) {
            if ((int)$receipt[0]['recipe_id'] !== $recipeId || (int)$receipt[0]['price_gold'] !== $expectedPrice) {
                throw new PvBreweryPurchaseRejected('Этот запрос уже использован. Обновите страницу.');
            }
            if (!$db->commit()) throw new RuntimeException('Commit failed', $db->errno);
            return 'replayed';
        }
        if (!$wallet) throw new PvBreweryPurchaseRejected('Недостаточно золота.');

        // Lock the current server-side price against edits until the transaction commits.
        $offers = pv_brewery_rows($db, "SELECT o.price_gold FROM brewery_recipe_offers o
            JOIN brewery_recipes r ON r.id=o.recipe_id
            WHERE o.recipe_id=? AND o.enabled=1 AND r.enabled=1 AND o.price_gold>0 LOCK IN SHARE MODE", 'i', $recipeId);
        if (!$offers) throw new PvBreweryPurchaseRejected('Рецепт больше не продаётся.');
        $price = (int)$offers[0]['price_gold'];
        if ($price !== $expectedPrice) throw new PvBreweryPurchaseRejected('Цена изменилась. Проверьте новую цену и повторите покупку.');

        if (pv_brewery_execute($db, 'UPDATE user_gold_coins SET balance=balance-? WHERE user_id=? AND balance>=?', 'iii', $price, $userId, $price) !== 1) {
            throw new PvBreweryPurchaseRejected('Недостаточно золота.');
        }
        $credited = pv_brewery_execute($db, 'INSERT INTO brewery_recipe_inventory (user_id,recipe_id,quantity) VALUES (?,?,1)
            ON DUPLICATE KEY UPDATE quantity=quantity+1', 'ii', $userId, $recipeId);
        if (!in_array($credited, [1,2], true)) throw new RuntimeException('Inventory credit failed');
        if (pv_brewery_execute($db, 'INSERT INTO brewery_recipe_purchases (user_id,request_token,recipe_id,price_gold) VALUES (?,?,?,?)',
            'isii', $userId, $token, $recipeId, $price) !== 1) throw new RuntimeException('Receipt insert failed');
        if (!$db->commit()) throw new RuntimeException('Commit failed', $db->errno);
        return 'purchased';
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}
