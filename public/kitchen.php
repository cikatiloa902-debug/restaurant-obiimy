<?php
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
if(!hasRole(['admin','waiter','chef'])) {http_response_code(403);exit('Доступ заборонено');}
$steps=['new'=>['Нове','Почати готувати'],'preparing'=>['Готується','Позначити готовим'],'ready'=>['Готове','Завершити замовлення']];
function kitchenState($row){
    return $row['order_status']==='preparing' && $row['ready_at'] ? 'ready' : $row['order_status'];
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!validCsrf()){http_response_code(403);exit('Оновіть сторінку');}
    $id=(int)($_POST['id']??0);
    $pdo=db();
    $pdo->beginTransaction();
    try {
        $row=query("SELECT o.order_status,r.ready_at FROM `order` o
            JOIN obi_checkout c USING(order_id) LEFT JOIN obi_ready r USING(order_id)
            WHERE o.order_id=:id FOR UPDATE OF o",['id'=>$id])->fetch();
        if($row && kitchenState($row)===($_POST['from']??'')){
            switch(kitchenState($row)){
                case 'new':
                    query("UPDATE `order` SET order_status='preparing' WHERE order_id=:id",['id'=>$id]);
                    break;
                case 'preparing':
                    query("INSERT INTO obi_ready(order_id) VALUES(:id)",['id'=>$id]);
                    break;
                case 'ready':
                    query("UPDATE `order` SET order_status='completed' WHERE order_id=:id",['id'=>$id]);
                    break;
            }
        }
        $pdo->commit();
    } catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log('Kitchen update failed: '.$e->getCode());
        http_response_code(500);
        exit('Не вдалося змінити статус. Оновіть чергу.');
    }
    header('Location: /kitchen.php',true,303);
    exit;
}
$columns=['new'=>'Нові','preparing'=>'Готуються','ready'=>'Готові'];
$groups=array_fill_keys(array_keys($columns),[]);
$rows=query("SELECT o.order_id,o.order_status,r.ready_at,UNIX_TIMESTAMP(c.created_at) AS stamp,
 c.details,l.title,l.qty FROM `order` o JOIN obi_checkout c USING(order_id)
 JOIN obi_line l USING(order_id) LEFT JOIN obi_ready r USING(order_id)
 WHERE o.order_status IN ('new','preparing') ORDER BY c.created_at,o.order_id,l.item_id");
foreach($rows as $row){
    $state=kitchenState($row);
    $id=(int)$row['order_id'];
    $groups[$state][$id]??=['meta'=>json_decode($row['details'],true)?:[],
        'stamp'=>(int)$row['stamp'],'lines'=>[]];
    $groups[$state][$id]['lines'][]=$row;
}
$zone=new DateTimeZone('Europe/Kyiv');
$token=csrfToken();
?>
<!doctype html>
<html lang="uk"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Кухня · Обійми</title>
<link rel="stylesheet" href="/kitchen.css">
<script defer src="/kitchen.js"></script>
</head><body>
<header><a class="brand" href="/">Обійми</a><a href="/">← До кабінету</a></header>
<main>
<div class="bar"><h1>Кухня</h1><span id="sync" role="status"></span><a href="/kitchen.php">Оновити чергу</a></div>
<div id="queue" data-now="<?= time() ?>">
<?php foreach($columns as $state=>$name): ?>
<section class="<?= $state ?>">
<h2><?= $name ?><span><?= count($groups[$state]) ?></span></h2>
<?php if(!$groups[$state]): ?><p class="empty">Замовлень немає</p><?php endif; ?>
<?php foreach($groups[$state] as $id=>$order):
$meta=$order['meta'];
$at=(new DateTimeImmutable('@'.$order['stamp']))->setTimezone($zone);
?>
<article>
<div class="row"><h3>№ <?= $id ?></h3><strong><?= h($meta['Спосіб']??'') ?></strong></div>
<?php if(isset($meta['Стіл'])): ?>
<p>Стіл № <?= (int)$meta['Стіл'] ?> · Гостей <?= (int)($meta['Гостей']??0) ?></p>
<?php elseif(isset($meta['Час отримання'])): ?>
<p>Забрати о <?= h($meta['Час отримання']) ?></p>
<?php endif; ?>
<div class="row timing"><time datetime="<?= $at->format('c') ?>">Прийнято <?= $at->format('d.m · H:i') ?></time>
<span>Очікування <b data-start="<?= $order['stamp'] ?>">—</b></span></div>
<ul><?php foreach($order['lines'] as $line): ?>
<li><?= h($line['title']) ?><b>× <?= (int)$line['qty'] ?></b></li>
<?php endforeach; ?></ul>
<form method="post" action="/kitchen.php">
<input type="hidden" name="csrf" value="<?= h($token) ?>">
<input type="hidden" name="id" value="<?= $id ?>">
<input type="hidden" name="from" value="<?= $state ?>">
<button id="move-<?= $id ?>-<?= $state ?>"><?= $steps[$state][1] ?></button>
</form></article>
<?php endforeach; ?></section>
<?php endforeach; ?></div></main></body></html>
