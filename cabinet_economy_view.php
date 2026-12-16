<?php
// Web-only cabinet preview. No trade or crafting operations are enabled.
if (!isset($active_tab, $db, $user_id) || $user_id <= 0 ||
    !in_array($active_tab, ['gold','brewery'], true)) {
    http_response_code(404);
    exit;
}
$economyEscape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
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
        <div class="pv-economy-card pv-economy-empty">
            <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
            <h3>Биржа готовится к открытию</h3>
            <p>Пока нет доступных лотов<?= $marketCategory !== 'all' ? ' в выбранной категории' : '' ?>. Покупки появятся после запуска торгов.</p>
        </div>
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
        <div class="pv-economy-card pv-economy-empty">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><h3>История операций</h3><p>Журнал движения золота пока не подключён.</p>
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
            <button type="button" class="btn btn-outline btn-sm" disabled>Открыть склад</button>
        </div>
    </div>
    <?php
    $breweryRecipes = [];
    $breweryReady = false;
    try {
        $recipeResult = mysqli_query($db, "SELECT name, rarity, required_skill FROM brewery_recipes WHERE enabled=1 ORDER BY id");
        if ($recipeResult) {
            $breweryReady = true;
            while ($recipeRow = mysqli_fetch_assoc($recipeResult)) $breweryRecipes[] = $recipeRow;
            mysqli_free_result($recipeResult);
        }
    } catch (Throwable $e) { error_log('Pivland: brewery recipes unavailable'); }
    ?>
    <?php if ($breweryReady): ?>
        <div class="pv-economy-card"><h3>Каталог рецептов</h3>
        <div class="pv-economy-grid">
        <?php foreach ($breweryRecipes as $recipe): ?>
            <div class="pv-economy-tile"><i class="fa-solid fa-scroll" aria-hidden="true"></i><strong><?= $economyEscape($recipe['name']) ?></strong><span><?= $economyEscape(['common'=>'Обычный','rare'=>'Редкий','unique'=>'Уникальный','legendary'=>'Легендарный'][$recipe['rarity']] ?? $recipe['rarity']) ?> · Навык <?= (int)$recipe['required_skill'] ?></span></div>
        <?php endforeach; ?>
        </div></div>
    <?php endif; ?>
    <p class="pv-economy-note">Все игровые механики пивзавода находятся в разработке. Реальные покупки и бонусы не изменяются.</p>
<?php endif; ?>
</section>
