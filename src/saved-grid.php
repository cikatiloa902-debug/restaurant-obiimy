<section id="saved-list">
<?php if(!$onlySaved): ?><h2>Обране</h2><?php endif; ?>
<p id="saved-empty" <?=$saved?'hidden':''?>>Натисніть ♡ на фото страви або напою в меню, щоб додати сюди.</p>
<div class="foods">
<?php foreach($saved as $dish): $dishId=(int)$dish['id']; ?>
<article>
<img src="<?= is_file(__DIR__.'/../html/menu/'.$dishId.'.webp') ? '/menu/'.$dishId.'.webp' : '/obiimy-mark.svg' ?>" loading="lazy" alt="">
<h2><?=h($dish['title'])?></h2>
<span><?=guestMoney(round(100*$dish['price']))?></span>
<button type="button" class="basket-add" data-id="<?=$dishId?>" data-price="<?=(int)round(100*$dish['price'])?>" aria-label="До кошика — <?=h($dish['title'])?>"></button>
</article>
<?php endforeach; ?>
</div>
</section>
