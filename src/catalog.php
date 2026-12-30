<?php
$categories = array_unique(array_column($rows, 'category'));
$cuisines = array_unique(array_column($rows, 'cuisine'));
$photos = array_flip([4,7,12,9,5,151,17,13,20,14,132,128]);
?>
<section class="catalog">
    <h1><?= h($title) ?></h1>
    <div class="tools">
        <input id="find-item" type="search" placeholder="Назва або склад набору" aria-label="Пошук у меню">
        <?php if (count($cuisines) > 1): ?>
            <select id="cuisine" aria-label="Кухня">
                <option value="">Усі кухні</option>
                <?php foreach ($cuisines as $name): ?>
                    <option><?= h($name) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button id="reset-menu" type="button">Скинути</button>
    </div>
    <div class="choices" role="group" aria-label="Категорії">
        <button type="button" value="" aria-pressed="true">Усі</button>
        <?php foreach ($categories as $category): ?>
            <button type="button" value="<?= h($category) ?>" aria-pressed="false"><?= h($category) ?></button>
        <?php endforeach; ?>
    </div>
    <p role="status" id="found">Позицій у меню · <?= count($rows) ?></p>
    <div class="items">
        <?php foreach ($rows as $item):
            $key = (int) $item['id'];
            $image = $photos[$key] ?? null;
        ?>
            <article data-components="<?= h(json_encode($componentIds[$key] ?? [])) ?>" data-category="<?= h($item['category']) ?>" data-cuisine="<?= h($item['cuisine']) ?>">
                <?php if (is_file(__DIR__ . "/../html/menu/$key.webp")): ?>
                    <img class="menu-picture" src="/menu/<?= $key ?>.webp" alt="" loading="lazy" width="334" height="290">
                <?php elseif ($image === null): ?>
                    <img class="menu-picture" src="/obiimy-mark.svg" alt="" loading="lazy">
                <?php elseif ($image !== null): ?>
                    <div class="dish-photo" style="background-position:<?= ($image % 4)*100/3 ?>% <?= intdiv($image,4)*50 ?>%"></div>
                <?php endif; ?>
                <div class="details">
                    <small><?= h($item['cuisine']) ?> · <?= h($item['category']) ?></small>
                    <h2><?= h($item['title']) ?></h2>
                    <?php if (isset($parts[$key])): ?>
                        <p><?= h(implode(' · ', $parts[$key])) ?></p>
                    <?php endif; ?>
                    <?php if ($item['available_from'] !== null): ?>
                        <p>Київ · <?= h(substr($item['available_from'],0,5)) ?>–<?= h(substr($item['available_until'],0,5)) ?></p>
                    <?php endif; ?>
                    <div class="price">
                        <span><?= (int) $item['portion'] ?> <?= h($item['unit']) ?> · <?= (int) $item['prep_minutes'] ?> хв</span>
                        <strong><?= h(str_replace(',00', '', number_format((float) $item['price'], 2, ',', ' '))) ?> ₴</strong>
                        <button type="button" class="basket-add" data-id="<?= $key ?>" data-price="<?= (int) round(100 * $item["price"]) ?>" aria-label="До кошика — <?= h($item["title"]) ?>"></button>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
