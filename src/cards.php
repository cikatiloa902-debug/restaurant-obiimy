<?php
$list=query('SELECT r.reservation_id,r.table_number,r.reserved_date,s.begins,s.guests,v.state,v.revision,v.dishes,v.order_id,u.first_name,u.last_name
 FROM reservation r LEFT JOIN obi_slot s USING(reservation_id) LEFT JOIN obi_visit v USING(reservation_id)
 JOIN `user` u ON u.user_id=r.user_id '.($staff?' WHERE s.begins IS NOT NULL':' WHERE r.user_id=:uid').
 ' ORDER BY r.reserved_date DESC,s.begins DESC,r.reservation_id DESC',$staff?[]:compact('uid'))->fetchAll();
$months=explode(' ','_ січня лютого березня квітня травня червня липня серпня вересня жовтня листопада грудня');
$active=$past=[];
foreach($list as $r){
    if(!$r['begins'] || in_array(visitState($r),['done','cancelled'],true)) $past[]=$r;
    else $active[]=$r;
}
?>
<section id="visits" data-now="<?= time() ?>">
<?php foreach(['visit_note'=>'status','visit_error'=>'alert'] as $key=>$role): if(isset($_SESSION[$key])): ?>
<p role="<?= $role ?>"><?= h($_SESSION[$key]) ?></p>
<?php unset($_SESSION[$key]); endif; endforeach; ?>
<?php if(!$active): ?><p>Активних бронювань немає.</p><?php endif; ?>
<?php foreach([array_reverse($active),$past] as $archive=>$group): if($archive && $group): ?><h2>Історія</h2><?php endif; ?>
<?php foreach($group as $r):
$id=(int)$r['reservation_id']; $seat=(int)$r['table_number']; $rev=(int)$r['revision'];
$stamp=(int)$r['begins']; $when=visitTime($stamp); $state=visitState($r);
$lines=json_decode($r['dishes']??'[]',true);
$open=!$archive && in_array($state,['pending','confirmed'],true);
$can=$open && $stamp>time();
?>
<article class="visit" data-seat="<?= $seat ?>" data-start="<?= $stamp ?>" data-state="<?= $state ?>" data-day="<?= h($r['reserved_date']) ?>" data-name="<?= h($r['first_name'].' '.$r['last_name']) ?>" id="visit-<?= $id ?>">
<img src="/visit-<?= visitPicture($seat) ?>.jpg" loading="lazy" alt="">
<div><strong>Бронювання № <?= $id ?></strong>
<?php if($stamp): ?><span class="tag <?= $state ?>"><?= $visitLabels[$state] ?></span><?php endif; ?>
<h3>Столик № <?= $seat ?> · <?= $seat<=4?'Біля вікна':($seat<=12?'Центр залу':'Біля каміна') ?></h3>
<?php if($staff): ?><p><?= h($r['first_name'].' '.$r['last_name']) ?></p><?php endif; ?>
<?php if($stamp): ?>
<?= $when->format('j').' '.$months[$when->format('n')].$when->format(' Y · H:i').'–'.visitTime($stamp+7200)->format('H:i') ?> · Гостей <?= (int)$r['guests'] ?>
<?php else: ?><?= h($r['reserved_date']) ?> · Час не вказано<?php endif; ?>
<?php if(!$archive): ?><div class="countdown"></div><?php endif; ?>
<?php if($r['order_id']): ?><p>Замовлення № <?= (int)$r['order_id'] ?></p><?php endif; ?>
<?php if($lines): $sum=0; ?>
<div class="preorder"><strong><?= $r['order_id']?'Склад замовлення':'Попереднє замовлення' ?></strong>
<div class="trays">
<?php foreach($lines as $line):
$price=(int)round($line['price']*100); $quantity=(int)$line['qty']; $sum+=$price*$quantity; ?>
<div><img loading="lazy" src="<?= is_file(__DIR__.'/../html/menu/'.(int)$line['id'].'.webp') ? '/menu/'.(int)$line['id'].'.webp' : '/obiimy-mark.svg' ?>" alt="">
<b><?= h($line['title']) ?></b>
<small><?= $quantity ?> × <?= number_format($price/100,2,',',' ') ?> ₴</small>
<strong><?= number_format($price*$quantity/100,2,',',' ') ?> ₴</strong></div>
<?php endforeach; ?>
</div><div class="total">Разом <?= number_format($sum/100,2,',',' ') ?> ₴</div></div>
<?php endif; ?>
<?php if(!$archive): ?>
<form method="post" action="<?= h($home) ?>" class="actions">
<input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
<input type="hidden" name="rid" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= $rev ?>">
<?php if($staff): ?>
<input type="hidden" name="table_no" value="<?= $seat ?>">
<?php if($state==='pending'): ?><button name="visit_action" value="confirm">Підтвердити</button>
<?php elseif($state==='confirmed' && $stamp<=time()+900): ?><button name="visit_action" value="seat"><?= $stamp>time()?'Прийняти раніше':'Гості в закладі' ?></button>
<?php elseif($state==='seated'): ?><button name="visit_action" value="finish">Завершити візит</button><?php endif; ?>
<?php elseif($can): ?>
<a href="<?= h($home.'&'.http_build_query(['edit'=>$id,'revision'=>$rev,'day'=>$when->format('Y-m-d'),'hour'=>$when->format('H:i'),'guests'=>$r['guests'],'seat'=>$seat])) ?>">✎ Змінити бронювання</a>
<a href="<?= h($home.'&menu='.$id.'#menu') ?>"><?= $lines?'Змінити страви':'Замовити страви до бронювання' ?></a>
<?php endif; ?>
<?php if($open && ($staff||$can)): ?><button type="submit" class="cancel" name="visit_action" value="cancel">× Скасувати бронювання</button><?php endif; ?>
</form>
<?php endif; ?>
</div>
<?php if(!$staff && $can && (int)($_GET['menu']??0)===$id): $counts=array_column($lines,'qty','id'); ?>
<form id="menu" method="post" action="<?= h($home) ?>">
<h3>Страви до бронювання № <?= $id ?></h3>
<p>Готуємо після вашого прибуття. Щоб прибрати страву, поставте 0.</p>
<input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
<input type="hidden" name="rid" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= $rev ?>">
<?php $choices=visitMenu($stamp); $cats=array_unique(array_column($choices,'category')); sort($cats); ?>
<div class="menu-tools"><input type="search" placeholder="Пошук у меню" aria-label="Пошук у меню">
<select aria-label="Категорія"><option value="">Усі категорії</option>
<?php foreach($cats as $cat): ?><option><?= h($cat) ?></option><?php endforeach; ?></select>
<button type="button" id="chosen" aria-pressed="false">Вибрані</button></div>
<div class="dishes">
<?php foreach($choices as $item=>$dish): ?>
<div class="choice" data-category="<?= h($dish['category']) ?>">
<img loading="lazy" alt="" src="<?= is_file(__DIR__.'/../html/menu/'.(int)$item.'.webp') ? '/menu/'.(int)$item.'.webp' : '/obiimy-mark.svg' ?>">
<b><?= h($dish['title']) ?></b><span><?= h((string)$dish['price']) ?> ₴</span>
<input type="hidden" name="cost[<?= (int)$item ?>]" value="<?= h((string)$dish['price']) ?>">
<div class="stepper">
<button type="button" data-step="-1" aria-label="Зменшити · <?= h($dish['title']) ?>">−</button>
<input aria-label="<?= h($dish['title']) ?>" type="number" min="0" max="99" name="qty[<?= (int)$item ?>]" data-price="<?= h((string)$dish['price']) ?>" value="<?= (int)($counts[$item]??0) ?>">
<button type="button" data-step="1" aria-label="Додати · <?= h($dish['title']) ?>">+</button>
</div></div>
<?php endforeach; ?>
</div><p id="empty" hidden>Немає страв за цим фільтром.</p><p><output></output></p>
<button name="visit_action" value="menu">Зберегти вибір</button></form>
<?php endif; ?>
</article>
<?php endforeach; endforeach; ?>
</section>
