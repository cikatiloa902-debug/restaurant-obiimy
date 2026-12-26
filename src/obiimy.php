<?php
$links = [
    'food' => ['Страви', '/?section=food'],
    'drinks' => ['Напої', '/?section=drinks'],
    'orders' => ['Мої замовлення', '/account.php?tab=orders'],
    'reservations' => ['Мої бронювання', '/account.php?tab=reservations'],
];
if (($currentUser['role']??'')==='client') {
    require __DIR__.'/favorites.php';
    require __DIR__."/ratings.php";
    echo '<link rel="stylesheet" href="/rating-link.css">';
    $links['favorites']=['♡ Обране · '.count($saved),'/profile.php?tab=favorites'];
}
?>
<header class="obi">
    <div class="obar">
        <a class="ologo" href="/"><span aria-hidden="true" style="display:inline-block;vertical-align:middle;margin-right:8px;width:46px;height:48px;background:url(/obiimy-original.png) 4.3% 33% / 153.6px 102.4px no-repeat;mix-blend-mode:lighten"></span>Обійми</a>
        <nav aria-label="Розділи">
            <?php foreach ($links as $page => [$label, $href]): ?>
                <a href="<?= h($href) ?>" <?= $activePage === $page ? 'aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php require __DIR__."/bell.php"; ?>
        <?php if (($currentUser["role"]??"")==="client"): ?><a href="/profile.php" title="Мій профіль"><strong><?= h($currentUser["first_name"]) ?></strong></a><?php else: ?><strong><?= h($currentUser["first_name"]) ?></strong><?php endif; ?>
        <?php if (!empty($catalog)): ?>
            <button type="button" id="basket-open" data-key="<?= $_SESSION["basket_nonce"] ??= bin2hex(random_bytes(12)) ?>">Кошик · 0</button>
        <?php endif; ?>
        <form method="post" action="/logout.php">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <button type="submit">Вийти</button>
        </form>
    </div>
    <div class="ohall">
        <div>
            <small>СІМЕЙНИЙ РЕСТОРАН · ВІДЧИНЕНО 24/7</small>
            <p>Смаки світу.<br><em>Тепло рідного дому.</em></p>
            <span id="offer"></span>
        </div>
        <time id="kyiv" title="Київський час"></time>
    </div>
</header>
