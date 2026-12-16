<?php
// Web-only cabinet economy. Only system recipe purchases are enabled.
if (!isset($active_tab, $db, $user_id) || $user_id <= 0 ||
    !in_array($active_tab, ['gold','brewery'], true)) {
    http_response_code(404);
    exit;
}
$economyEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$economyRarity = ['common'=>'Обычный','rare'=>'Редкий','unique'=>'Уникальный','legendary'=>'Легендарный'];
?>
<section class="cabinet-panel active pv-economy">
<?php if ($active_tab === 'gold'):
    $marketViews = [
        'buy'=>['Купить','cart-shopping'],
        'sell'=>['Продать','tag'],
        'lots'=>['Мои лоты','boxes-stacked'],
        'history'=>['История','clock-rotate-left'],
    ];
    $marketCategories = [
        'all'=>['Все','layer-group'],
        'promos'=>['Промокоды','ticket'],
        'recipes'=>['Рецепты','scroll'],
        'other'=>['Другие предметы','box-open'],
    ];
    $marketView = $_GET['view'] ?? 'buy';
    $marketCategory = $_GET['category'] ?? 'all';
    if (!is_string($marketView) || !isset($marketViews[$marketView])) $marketView = 'buy';
    if (!is_string($marketCategory) || !isset($marketCategories[$marketCategory])) $marketCategory = 'all';
?>
    <header class="pv-economy-hero">
        <div class="pv-economy-heading">
            <h2>Золото и биржа</h2>
            <p>Внутренняя валюта и торговля между участниками Пивляндии.</p>
        </div>
        <span class="pv-ach-art pv-economy-art" data-art="gold" aria-hidden="true"></span>
    </header>
    <?php pv_gold_badge($db, true); ?>

    <nav class="pv-economy-tabs" aria-label="Разделы биржи">
        <?php foreach ($marketViews as $key=>$item): ?>
            <a class="<?= $marketView===$key ? 'active' : '' ?>" href="cabinet.php?tab=gold&amp;view=<?= $economyEscape($key) ?>"<?= $marketView===$key ? ' aria-current="page"' : '' ?>><i class="fa-solid fa-<?= $economyEscape($item[1]) ?>" aria-hidden="true"></i><span><?= $economyEscape($item[0]) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($marketView === 'buy'): ?>
        <nav class="pv-economy-filters" aria-label="Категории лотов">
            <?php foreach ($marketCategories as $key=>$item): ?>
                <a class="<?= $marketCategory===$key ? 'active' : '' ?>" href="cabinet.php?tab=gold&amp;view=buy&amp;category=<?= $economyEscape($key) ?>"<?= $marketCategory===$key ? ' aria-current="page"' : '' ?>><i class="fa-solid fa-<?= $economyEscape($item[1]) ?>" aria-hidden="true"></i> <?= $economyEscape($item[0]) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php
        $offers = [];
        $offerError = false;
        if (in_array($marketCategory, ['all','recipes'], true)) {
            try { $offers = pv_brewery_offers($db); }
            catch (Throwable $e) { $offerError = true; error_log('Pivland: recipe offers unavailable'); }
        }
        ?>
        <?php if ($offers): ?>
            <div class="pv-economy-card">
                <h3>Рецепты</h3>
                <div class="pv-recipe-list">
                    <?php foreach ($offers as $offer): ?>
                        <div class="pv-recipe-row pv-recipe-offer">
                            <div class="pv-recipe-name">
                                <i class="fa-solid fa-scroll" aria-hidden="true"></i>
                                <div><strong><?= $economyEscape($offer['name']) ?></strong>
                                <small><?= $economyEscape($economyRarity[$offer['rarity']] ?? $offer['rarity']) ?> · Навык <?= (int)$offer['required_skill'] ?></small></div>
                            </div>
                            <div class="pv-recipe-seller"><span>Пивляндия</span><small>Без ограничений</small></div>
                            <form method="POST" action="cabinet.php?tab=gold&amp;view=buy&amp;category=recipes">
                                <?= pv_csrf_input() ?>
                                <input type="hidden" name="buy_brewery_recipe" value="1">
                                <input type="hidden" name="recipe_id" value="<?= (int)$offer['id'] ?>">
                                <input type="hidden" name="expected_price" value="<?= (int)$offer['price_gold'] ?>">
                                <input type="hidden" name="purchase_token" value="<?= bin2hex(random_bytes(32)) ?>">
                                <button class="btn btn-outline btn-sm" type="submit" aria-label="Купить за <?= (int)$offer['price_gold'] ?> золотых">Купить · <?= (int)$offer['price_gold'] ?> <i class="fa-solid fa-coins" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="pv-economy-note">Купленные рецепты поступают <a href="cabinet.php?tab=brewery#brewery-warehouse">на склад Пивзавода</a>.</p>
            </div>
        <?php else: ?>
            <div class="pv-economy-card pv-economy-empty">
                <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
                <h3><?= $offerError ? 'Биржа временно недоступна' : 'Нет доступных лотов' ?></h3>
                <p><?= $offerError ? 'Попробуйте зайти позже.' : 'В этой категории пока нет предложений.' ?></p>
            </div>
        <?php endif; ?>
    <?php elseif ($marketView === 'sell'): ?>
        <div class="pv-economy-card">
            <h3>Что можно будет выставлять на биржу</h3>
            <div class="pv-economy-grid">
                <?php foreach (array_slice($marketCategories, 1, null, true) as $key=>$item): ?>
                    <div class="pv-economy-tile">
                        <i class="fa-solid fa-<?= $economyEscape($item[1]) ?>" aria-hidden="true"></i>
                        <strong><?= $economyEscape($item[0]) ?></strong>
                        <button class="btn btn-outline btn-sm" type="button" disabled>Скоро</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="pv-economy-note">Выставление лотов и передача предметов пока отключены.</p>
        </div>
    <?php elseif ($marketView === 'lots'): ?>
        <div class="pv-economy-card pv-economy-empty">
            <i class="fa-solid fa-box-open" aria-hidden="true"></i><h3>У вас пока нет лотов</h3><p>Здесь появятся выставленные вами предметы после запуска биржи.</p>
        </div>
    <?php else: ?>
        <?php
        $history = [];
        $historyError = false;
        try { $history = pv_brewery_history($db, $user_id); }
        catch (Throwable $e) { $historyError = true; error_log('Pivland: recipe purchase history unavailable'); }
        ?>
        <div class="pv-economy-card">
            <h3>История покупок</h3>
            <?php if ($history): ?>
                <div class="pv-recipe-list">
                <?php foreach ($history as $purchase): ?>
                    <div class="pv-recipe-row">
                        <div class="pv-recipe-name"><i class="fa-solid fa-scroll" aria-hidden="true"></i><div>
                            <strong><?= $economyEscape($purchase['name']) ?></strong>
                            <small>Пивляндия · <?= $economyEscape(date('d.m.Y H:i', strtotime($purchase['created_at']))) ?></small>
                        </div></div>
                        <span class="pv-recipe-amount">-<?= (int)$purchase['price_gold'] ?> <i class="fa-solid fa-coins" aria-hidden="true"></i></span>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php else: ?><p><?= $historyError ? 'История временно недоступна.' : 'Покупок пока нет.' ?></p><?php endif; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <header class="pv-economy-hero">
        <div class="pv-economy-heading">
            <h2>Пивзавод</h2>
            <p>Изучайте рецепты, развивайте мастерство и варите виртуальные напитки.</p>
        </div>
        <span class="pv-ach-art pv-economy-art" data-art="beer" aria-hidden="true"></span>
    </header>

    <div class="pv-economy-card pv-brew-skill">
        <div class="pv-brew-skill-head">
            <div><h3>Мастерство пивовара</h3><p>Начальный уровень</p></div>
            <span class="pv-brew-level">Уровень 1</span>
        </div>
        <div class="pv-brew-progress" role="progressbar" aria-label="Стартовый опыт" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"><span></span></div>
        <div class="pv-brew-progress-label"><span>0 опыта</span><span>0%</span></div>
        <p class="pv-economy-note">Предпросмотр стартового мастерства. Прокачка пока не запущена.</p>
    </div>

    <div class="pv-economy-grid pv-brew-grid">
        <div class="pv-economy-card pv-brew-feature">
            <i class="fa-solid fa-scroll" aria-hidden="true"></i><h3>Книга рецептов</h3><p>Изученные рецепты и требования к мастерству.</p>
            <div class="pv-brew-rarities" aria-label="Предлагаемые редкости рецептов">
                <span>Обычные</span><span>Редкие</span><span>Уникальные</span><span>Легендарные</span>
            </div>
            <a class="btn btn-outline btn-sm" href="cabinet.php?tab=gold&amp;view=buy&amp;category=recipes">Рецепты на бирже</a>
        </div>
        <div class="pv-economy-card pv-brew-feature">
            <i class="fa-solid fa-industry" aria-hidden="true"></i><h3>Варочный цех</h3><p>Выбор рецепта, ингредиенты, изготовление и получение опыта.</p>
            <button type="button" class="btn btn-outline btn-sm" disabled>Начать варку</button>
        </div>
        <div class="pv-economy-card pv-brew-feature">
            <i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i><h3>Склад</h3><p>Ингредиенты, готовые виртуальные напитки и игровые предметы.</p>
            <a class="btn btn-outline btn-sm" href="#brewery-warehouse">Открыть склад</a>
        </div>
    </div>
    <?php
    $inventory = [];
    $inventoryError = false;
    try { $inventory = pv_brewery_inventory($db, $user_id); }
    catch (Throwable $e) { $inventoryError = true; error_log('Pivland: recipe inventory unavailable'); }
    ?>
    <div class="pv-economy-card" id="brewery-warehouse">
        <h3>Склад игрока</h3>
        <?php if ($inventory): ?>
            <div class="pv-recipe-list">
            <?php foreach ($inventory as $recipe): ?>
                <div class="pv-recipe-row">
                    <div class="pv-recipe-name"><i class="fa-solid fa-scroll" aria-hidden="true"></i><div>
                        <strong><?= $economyEscape($recipe['name']) ?></strong>
                        <small><?= $economyEscape($economyRarity[$recipe['rarity']] ?? $recipe['rarity']) ?> · Навык <?= (int)$recipe['required_skill'] ?></small>
                    </div></div>
                    <strong class="pv-recipe-amount"><?= (int)$recipe['quantity'] ?> шт.</strong>
                </div>
            <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p><?= $inventoryError ? 'Склад временно недоступен.' : 'На складе пока нет рецептов.' ?></p>
        <?php endif; ?>
    </div>
    <p class="pv-economy-note">Изучение рецептов и варка пока недоступны. Реальные покупки и бонусы не изменяются.</p>
<?php endif; ?>
</section>

