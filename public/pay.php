<?php
require_once __DIR__.'/../src/loyalty.php';
require_once __DIR__.'/../src/db.php';
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
$currentUser=currentUser();
$role=$currentUser['role']??'';
if(!in_array($role,['client','admin','waiter'],true)){http_response_code(403);exit;}
$staff=$role!=='client';
$uid=(int)$currentUser['user_id'];
$today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Kyiv')))->format('Y-m-d');
function billMoney($n){return number_format($n/100,2,',',' ').' ₴';}
function billLines($id,$lock=false){
    return query('SELECT item_id,title,qty,CAST(price*100 AS SIGNED) AS cents FROM obi_line WHERE order_id=:id ORDER BY item_id'.($lock?' FOR SHARE':''),['id'=>$id])->fetchAll(PDO::FETCH_ASSOC);
}
function billSum($lines){
    $sum=0;
    foreach($lines as $l) $sum+=$l['qty']*$l['cents'];
    return $sum;
}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!validCsrf()){http_response_code(403);exit('Оновіть сторінку');}
    $pdo=db();
    try{
        $pdo->beginTransaction();
        $id=(int)($_POST['order']??0);
        $client=query("SELECT c.client_id FROM obi_checkout c JOIN `order` o ON o.order_id=c.order_id AND o.user_id=c.client_id WHERE c.order_id=:id AND o.order_status='completed' FOR UPDATE OF o FOR SHARE OF c",['id'=>$id])->fetchColumn();
        if(!$client || (!$staff && (int)$client!==$uid)) throw new DomainException('Замовлення недоступне.');
        if(query('SELECT transaction_id FROM `transaction` WHERE order_id=:id FOR UPDATE',['id'=>$id])->fetchColumn())
            throw new DomainException('Це замовлення вже оплачено.');
        $lines=billLines($id,true);
        $total=billSum($lines);
        query('INSERT INTO obi_wallet(client_id) VALUES(:id) ON DUPLICATE KEY UPDATE balance=balance',['id'=>$client]);
        $balance=(int)query('SELECT balance FROM obi_wallet WHERE client_id=:id FOR UPDATE',['id'=>$client])->fetchColumn();
        $spent=isset($_POST['use'])?min($balance,intdiv($total*3,10)):0;
        $due=$total-$spent;
        $prior=guestPaidCents((int)$client);
        $level=guestLevel($prior);
        $earned=guestReward($due,$level);
        $after=guestLevel($prior+$due);
        $method=$_POST['method']??'';
        if(!in_array($method,['card','cash'],true) || $due<=0 || (string)$due!==($_POST['due']??''))
            throw new DomainException('Перевірте оновлену суму та повторіть спробу.');
        query('INSERT INTO `transaction`(order_id,amount,transaction_date) VALUES(:id,:amount,:day)',
            ['id'=>$id,'amount'=>number_format($due/100,2,'.',''),'day'=>$today]);
        $tid=(int)$pdo->lastInsertId();
        query('INSERT INTO obi_bill(transaction_id,order_id,client_id,method,spent,earned,lines_json) VALUES(:t,:o,:c,:m,:s,:e,:l)',
            ['t'=>$tid,'o'=>$id,'c'=>$client,'m'=>$method,'s'=>$spent,'e'=>$earned,'l'=>json_encode($lines,JSON_THROW_ON_ERROR)]);
        query('UPDATE obi_wallet SET balance=balance+:delta WHERE client_id=:id',['delta'=>$earned-$spent,'id'=>$client]);
        if($after['name']!==$level['name']){
            query("INSERT INTO obi_inbox(client_id,topic,ref_id,event_code) VALUES(:id,'tier',:tid,:tier)",
                ['id'=>$client,'tid'=>$tid,'tier'=>$after['name']]);
        }
        $pdo->commit();
        header('Location: /pay.php#bill-'.$tid,true,303);
        exit;
    }catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        if($e instanceof DomainException) $error=$e->getMessage();
        else {error_log($e->getMessage());$error='Не вдалося провести оплату. Перевірте історію.';}
    }
}
$args=$staff?[]:['uid'=>$uid];
$pending=query("SELECT c.order_id,c.client_id,COALESCE(w.balance,0) AS balance FROM obi_checkout c
 JOIN `order` o ON o.order_id=c.order_id AND o.user_id=c.client_id
 LEFT JOIN obi_wallet w ON w.client_id=c.client_id
 LEFT JOIN `transaction` t ON t.order_id=c.order_id
 WHERE t.transaction_id IS NULL AND o.order_status='completed' ".($staff?'':'AND c.client_id=:uid').' ORDER BY c.order_id DESC',$args)->fetchAll();
$bills=query('SELECT t.transaction_id,t.order_id,t.transaction_date,CAST(t.amount*100 AS SIGNED) AS paid,b.method,b.earned,b.spent,b.lines_json
 FROM `transaction` t JOIN `order` o ON o.order_id=t.order_id LEFT JOIN obi_bill b ON b.transaction_id=t.transaction_id '.
 ($staff?'':'WHERE COALESCE(b.client_id,o.user_id)=:uid').' ORDER BY t.transaction_id DESC',$args)->fetchAll();
$photos=[];
foreach(query('SELECT id,title FROM obi_item') as $item) $photos[$item['title']]=(int)$item['id'];
$daily=$top=[];
foreach($bills as $b){
    $day=$b['transaction_date'];
    $daily[$day]=($daily[$day]??0)+(int)$b['paid'];
    foreach(json_decode($b['lines_json']??'[]',true)?:[] as $line){
        $name=$line['title'];
        $top[$name]=($top[$name]??0)+(int)$line['qty'];
    }
}
krsort($daily);
arsort($top);
function dishPhoto($line,$photos){
    $id=(int)($line['item_id']??$photos[$line['title']]??0);
    if($id) echo '<img loading="lazy" alt="" src="/menu/'.$id.'.webp">';
}
?>
<!doctype html><html lang="uk"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/loyalty.css?v=2"><title>Обійми · Оплати</title><link rel="stylesheet" href="/pay.css?v=2"><script defer src="/pay.js?v=2"></script>
<header><a href="<?= $staff?'/':'/account.php?tab=orders' ?>">← <?= $staff?'До кабінету':'Мої замовлення' ?></a><?php if($role==='admin'): ?><a href="/analytics.php">Аналітика · CSV</a><a href="/reviews.php">Відгуки</a><?php endif; ?><?php require __DIR__."/../src/bell.php"; ?><b>Обійми</b></header>
<main><h1><?= $staff?'Каса':'Оплата та бонуси' ?></h1>
<p>Навчальний режим · Кошти не списуються. Сума за меню без вартості доставки.</p>
<?php if($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<div id="summary" data-user="<?= $uid ?>" data-role="<?= h($role) ?>">
<?php if(!$staff): ?>
<?php $level=guestLevel((int)array_sum(array_column($bills,'paid'))); ?>
<section class="tier <?= $level['name'] ?>">ОБІЙМИ  /  Картка гостя · <?= h($currentUser["first_name"]) ?><br>Ваш бонусний рахунок<strong><?= billMoney((int)query('SELECT balance FROM obi_wallet WHERE client_id=:id',['id'=>$uid])->fetchColumn()) ?></strong>
<b><?= $level['name'] ?></b> · Кешбек <?= $level['rate'] ?>% від сплаченої суми · Бонусами можна покрити до 30% рахунку.<?php guestProgress($level); ?></section>
<?php elseif($role==='admin'): ?>
<section>Надходження за сьогодні · Київ<strong><?= billMoney(array_sum(array_column(array_filter($bills,fn($b)=>$b['transaction_date']===$today),'paid'))) ?></strong>
За весь час · <?= count($bills) ?> оплат · <?= billMoney(array_sum(array_column($bills,'paid'))) ?> · Використано бонусів <?= billMoney(array_sum(array_column($bills,'spent'))) ?></section>
<div class="metrics">
<div>Середній чек<b><?= billMoney(count($bills)?round(array_sum(array_column($bills,'paid'))/count($bills)):0) ?></b></div>
<div>Нараховано кешбеку<b><?= billMoney(array_sum(array_column($bills,'earned'))) ?></b></div>
<div>Списано бонусів<b><?= billMoney(array_sum(array_column($bills,'spent'))) ?></b></div>
</div>
<div class="charts">
<article><h3>Виручка за днями</h3><small>Останні 7 днів з оплатами</small>
<?php foreach(array_slice($daily,0,7,true) as $day=>$amount): ?>
<p><?= h($day) ?><em><?= billMoney($amount) ?></em></p>
<meter min="0" max="<?= max(1,max($daily)) ?>" value="<?= $amount ?>"></meter>
<?php endforeach; ?></article>
<article><h3>Популярні позиції</h3><small>За кількістю в деталізованих чеках</small>
<?php foreach(array_slice($top,0,5,true) as $name=>$qty): ?>
<div class="line"><?php dishPhoto(['title'=>$name],$photos) ?><span><?= h((string)$name) ?></span><em>× <?= $qty ?></em></div>
<?php endforeach; ?></article></div>
<?php endif; ?></div>
<small id="updated" role="status"></small>
<div id="pending"><h2>До сплати</h2>
<?php if(!$pending): ?>Немає неоплачених виконаних замовлень із меню.<?php endif; ?>
<?php foreach($pending as $p):
$id=(int)$p['order_id'];$lines=billLines($id);$sum=billSum($lines);$max=min((int)$p['balance'],intdiv($sum*3,10)); ?>
<article><h3>Замовлення № <?= $id ?> · <?= billMoney($sum) ?></h3>
<?php foreach($lines as $l): ?><div class="line"><?php dishPhoto($l,$photos) ?><span><?= h($l['title']) ?> × <?= (int)$l['qty'] ?></span><em><?= billMoney($l['qty']*$l['cents']) ?></em></div><?php endforeach; ?>
<?php $tier=guestLevel(guestPaidCents((int)$p['client_id'])); ?>
<p>Рівень гостя · <span class="club-label <?= $tier['name'] ?>"><?= $tier['name'] ?></span> · Кешбек <?= $tier['rate'] ?>% від сплаченої суми</p>
<form method="post" data-total="<?= $sum ?>" data-max="<?= $max ?>">
<input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>"><input type="hidden" name="order" value="<?= $id ?>">
<input type="hidden" name="due" value="<?= $sum ?>">
<?php if($max): ?><label><input type="checkbox" name="use"> Використати <?= billMoney($max) ?> бонусів<?= $staff?' за згодою гостя':'' ?></label><?php endif; ?>
<p><label>Спосіб оплати <select name="method"><option value="card">Картка</option><option value="cash">Готівка</option></select></label></p>
<button>Оплатити <span><?= billMoney($sum) ?></span> · демо</button></form></article>
<?php endforeach; ?>
</div><h2>Історія оплат</h2>
<div class="filters">
<input id="term" type="search" aria-label="Пошук" placeholder="№ чека, замовлення або страва">
<input id="day" type="date" aria-label="Дата оплати">
<select id="kind" aria-label="Спосіб оплати"><option value="">Усі способи</option><option value="card">Картка</option><option value="cash">Готівка</option><option value="old">Архів</option></select>
<button type="button" id="clear">Скинути</button></div>
<p id="found" role="status"></p><div id="receipts">
<?php if(!$bills): ?>Оплат ще немає.<?php endif; ?>
<?php foreach($bills as $b): ?>
<article class="receipt" data-kind="<?= h($b['method']??'old') ?>" data-day="<?= h($b['transaction_date']) ?>" id="bill-<?= (int)$b['transaction_id'] ?>">
<small>ОБІЙМИ · НАВЧАЛЬНИЙ НЕФІСКАЛЬНИЙ ЧЕК · <?= h($b['transaction_date']) ?></small>
<h3>Чек № <?= (int)$b['transaction_id'] ?> · Замовлення № <?= (int)$b['order_id'] ?></h3>
<?php if($b['method']): ?>
<?php foreach(json_decode($b['lines_json'],true) as $l): ?>
<div class="line"><?php dishPhoto($l,$photos) ?><span><?= h($l['title']) ?><small> <?= (int)$l['qty'] ?> × <?= billMoney($l['cents']) ?></small></span><em><?= billMoney($l['qty']*$l['cents']) ?></em></div>
<?php endforeach; ?>
<p><mark><?= $b['method']==='cash'?'Готівка':'Картка' ?></mark> · Бонусами <?= billMoney($b['spent']) ?> · Кешбек +<?= billMoney($b['earned']) ?></p>
<?php else: ?><p>Архівна оплата · Без деталізації</p><?php endif; ?>
<h3>Сплачено <?= billMoney($b['paid']) ?></h3><button type="button">Друк / PDF</button></article>
<?php endforeach; ?></div></main></html>
