<?php
$links = [
    'food' => ['Страви', '/?section=food'],
    'drinks' => ['Напої', '/?section=drinks'],
    'orders' => ['Мої замовлення', '/account.php?tab=orders'],
    'reservations' => ['Мої бронювання', '/account.php?tab=reservations'],
];
?>
<header class="obi">
    <div class="obar">
        <a class="ologo" href="/"><img src="/obiimy-mark.svg" width="40" height="40" alt="" style="vertical-align:middle;margin-right:8px">Обійми</a>
        <nav aria-label="Розділи">
            <?php foreach ($links as $page => [$label, $href]): ?>
                <a href="<?= h($href) ?>" <?= $activePage === $page ? 'aria-current="page"' : '' ?>><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <strong><?= h($currentUser['first_name']) ?></strong>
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
