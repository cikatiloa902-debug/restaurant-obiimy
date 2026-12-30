<?php
$uid=(int)$currentUser['user_id'];
$orders=[];
$states=['new'=>'Нове','preparing'=>'Готується','ready'=>'Готове','completed'=>'Виконано'];
$colors=['new'=>'#165ebe','preparing'=>'#ac4b05','ready'=>'#08764a','completed'=>'#07533b','cancelled'=>'#ab2431'];
$stmt=query("SELECT o.order_id, o.order_status, c.details, UNIX_TIMESTAMP(c.created_at) AS stamp,
 r.ready_at, l.item_id,l.title,l.qty,l.price,i.prep_minutes
 FROM `order` o
 LEFT JOIN obi_checkout c ON c.order_id=o.order_id AND c.client_id=o.user_id
 LEFT JOIN obi_ready r ON r.order_id=o.order_id
 LEFT JOIN obi_line l ON l.order_id=c.order_id
 LEFT JOIN obi_item i ON i.id=l.item_id
 WHERE o.user_id=:uid ORDER BY o.order_id DESC,l.item_id",['uid'=>$uid]);
foreach($stmt as $line){
    $id=(int)$line['order_id'];
    $orders[$id]??=['row'=>$line,'items'=>[],'sum'=>0,'minutes'=>0];
    if($line['item_id']===null) continue;
    $line['cents']=(int)round(100*$line['price']);
    $orders[$id]['items'][]=$line;
    $orders[$id]['sum']+=$line['cents']*$line['qty'];
    $orders[$id]['minutes']=max($orders[$id]['minutes'],(int)$line['prep_minutes']);
}
$money=static fn($n)=>number_format($n/100,$n%100?2:0,',',' ').' ₴';
$months=explode(' ','_ січня лютого березня квітня травня червня липня серпня вересня жовтня листопада грудня');
$catalog=true;
$activePage='orders';
?>
<!doctype html>
<html lang="uk"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Мої замовлення | Обійми</title>
<link rel="stylesheet" href="/obiimy.css">
<link rel="stylesheet" href="/room.css?v=2">
<link rel="stylesheet" href="/basket.css">
<link rel="stylesheet" href="/history.css">
<script defer src="/obiimy.js?v=room1"></script>
<script defer src="/basket.js?v=capacity1" data-capacities="<?= h(json_encode(hallCapacities())) ?>" data-csrf="<?= h(csrfToken()) ?>"></script>
<script defer src="/history.js"></script>
</head><body data-room="day">
<?php require __DIR__.'/obiimy.php'; ?>
<main><section class="catalog history">
<h1>Мої замовлення</h1>
<p style="text-align:center"><a style="color:#ffe198" href="/pay.php">Оплата · Бонуси · Чеки</a></p>
<div id="sync" role="status"></div>
<div id="tickets">
<?php if(!$orders): ?><p>Ви ще не робили замовлень. <a href="/">Переглянути меню</a></p><?php endif; ?>
<?php foreach($orders as $id=>$order):
$row=$order['row'];
$status=$row['order_status'];
if($status==='preparing' && $row['ready_at']) $status='ready';
$label=$states[$status]??($status==='cancelled'?'Скасовано':'Статус уточнюється');
$meta=json_decode($row['details']??'{}',true)?:[];
$info=[$meta['Спосіб']??''];
if(isset($meta['Стіл'])) $info[]='Стіл № '.$meta['Стіл'];
if(isset($meta['Гостей'])) $info[]='Гостей · '.$meta['Гостей'];
if(isset($meta['Час отримання'])) $info[]='Отримання о '.$meta['Час отримання'];
?>
<div class="ticket" data-order="<?= $id ?>" data-status="<?= h($status) ?>" style="--tone:<?= $colors[$status]??'#555' ?>">
<div class="heading"><h2>Замовлення № <?= $id ?></h2><span class="state"><?= h($label) ?></span>
<?php if($row['stamp']):
$date=(new DateTimeImmutable('@'.$row['stamp']))->setTimezone(new DateTimeZone('Europe/Kyiv')); ?>
<time datetime="<?= h($date->format('c')) ?>"><?= $date->format('j').' '.$months[(int)$date->format('n')].$date->format(' Y · H:i') ?></time>
<?php endif; ?></div>
<div><?= h(implode(' · ',$info)) ?></div>
<?php if(isset($meta['Вулиця'])): ?>
<details><summary>Дані доставки</summary>
<?php foreach($meta as $name=>$value) if($name!=='Спосіб') echo h($name).' · '.h($value).'<br>'; ?>
</details>
<?php endif; ?>
<?php if(isset($states[$status])): ?>
<ol class="track" aria-label="Стан замовлення">
<?php $passed=true; foreach($states as $code=>$caption):
 ?>
<li class="<?= $passed?'on':'' ?>" <?= $status===$code?'aria-current="step"':'' ?>><?= $caption ?></li>
<?php if($status===$code) $passed=false; endforeach; ?></ol>
<?php endif; ?>
<?php if($order['items']): ?>
<div class="plates">
<?php foreach($order['items'] as $dish): ?>
<div><img loading="lazy" alt="" src="/menu/<?= (int)$dish['item_id'] ?>.webp">
<strong><?= h($dish['title']) ?></strong>
<?= (int)$dish['qty'] ?> × <?= $money($dish['cents']) ?>
</div>
<?php endforeach; ?></div>
<div class="bill">
<?php if($status==="completed"): ?>
<button type="button" class="repeat-order" style="background:#ffdf91;color:#05392e;border:1px solid #dbb85b;border-radius:12px;padding:11px 16px;font-weight:700;cursor:pointer">↻ Повторити замовлення</button>
<?php endif; ?>
<?php if(in_array($status,['new','preparing'],true)): ?>
<span>◷ Приготування · орієнтовно <?= $order['minutes'] ?> хв</span>
<?php endif; ?>
<b><?= isset($meta['Вулиця'])?'За меню':'Разом' ?> <?= $money($order['sum']) ?></b></div>
<?php endif; ?></div>
<?php endforeach; ?></div></section></main></body></html>
