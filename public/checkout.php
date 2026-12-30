<?php
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function replyOrder($code,$message) {
    http_response_code($code);
    echo json_encode($message);
    exit;
}
function ensureOrder($ok,$message='Перевірте дані замовлення.') {
    if (!$ok) throw new InvalidArgumentException($message);
}
$user=currentUser();
if ($_SERVER['REQUEST_METHOD']!=='POST'||($user['role']??'')!=='client'||!validCsrf())
    replyOrder(403,'Увійдіть знову або оновіть сторінку.');
$pdo=db();
try {
    $id=(int)$user['user_id'];
    $token=input($_POST,'request');
    ensureOrder(preg_match('/^[a-f0-9-]{36}$/D',$token));
    $pdo->beginTransaction();
    query('SELECT user_id FROM `user` WHERE user_id=:id FOR UPDATE',['id'=>$id]);
    $prior=query('SELECT order_id FROM obi_checkout WHERE client_id=:id AND request_id=:token',compact('id','token'))->fetchColumn();
    if ($prior) {
        $pdo->commit();
        replyOrder(200,(int)$prior);
    }
    $mode=input($_POST,'mode');
    $fields=json_decode(input($_POST,'fields'),true);
    $items=json_decode(input($_POST,'items'),true);
    ensureOrder(is_array($items)&&count($items)>0&&count($items)<=191&&is_array($fields));
    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Kyiv'));
    $when=$now;
    $labels=match($mode){
        'У закладі'=>['Стіл','Гостей'],
        'Самовивіз'=>['Ім’я','Телефон','Час отримання'],
        'Доставка'=>['Ім’я','Телефон','Вулиця','Будинок','Квартира','Коментар кур’єру'],
        default=>[]
    };
    ensureOrder($labels&&count($labels)===count($fields));
    $data=['Спосіб'=>$mode];
    foreach($labels as $n=>$label){
        ensureOrder(is_string($fields[$n]??null));
        $v=trim($fields[$n]);
        ensureOrder(strlen($v)<=600&&($v!==''||$n>=4));
        if($mode==='У закладі') ensureOrder(preg_match('/^[1-9][0-9]{0,3}$/D',$v));
        if($label==='Телефон') ensureOrder(preg_match('/^[+]?[0-9]{9,15}$/D',$v));
        if($label==='Час отримання'){
            ensureOrder(preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$v));
            $when=$now->setTime((int)substr($v,0,2),(int)substr($v,3));
            ensureOrder($when>$now,'Оберіть майбутній час на сьогодні за Києвом.');
        }
        if($v!=='') $data[$label]=$v;
    }
    if ($mode === 'У закладі') {
        $table = (int)$data['Стіл'];
        $capacity = hallCapacities()[$table] ?? 0;
        ensureOrder($capacity && query('SELECT table_no FROM obi_hall WHERE table_no=:n FOR SHARE',
            ['n'=>$table])->fetchColumn(), 'Оберіть наявний столик від 1 до 16.');
        ensureOrder(hallFits($table, (int)$data['Гостей']),
            "За столиком № $table кількість місць — $capacity. Змініть столик або кількість гостей.");
    }
    $lines=[];
    foreach($items as $i){
        $key=(int)($i['id']??0);
        $qty=$i['qty']??0;
        ensureOrder($key>0&&!isset($lines[$key])&&is_int($qty)&&$qty>=1&&$qty<=99);
        $row=query('SELECT * FROM obi_item WHERE id=:id FOR SHARE',['id'=>$key])->fetch();
        ensureOrder($row&&(int)round($row['price']*100)===($i['price']??null),'Ціна або меню змінилися. Оновіть сторінку та додайте позицію заново.');
        $t=$when->format('H:i:s');
        $a=$row['available_from']; $b=$row['available_until'];
        if($a&&$b) ensureOrder($a<$b?($t>=$a&&$t<$b):($t>=$a||$t<$b),
            $row['title'].' — доступно '.substr($a,0,5).'–'.substr($b,0,5).' за Києвом. Змініть час або склад кошика.');
        if($mode==='Самовивіз') ensureOrder($when->getTimestamp()-$now->getTimestamp()>=60*$row['prep_minutes'],'Оберіть пізніший час. Приготування займає щонайменше '.$row['prep_minutes'].' хв.');
        $lines[$key]=[$row,$qty];
    }
    query("INSERT INTO `order`(user_id,order_status) VALUES(:id,'new')",['id'=>$id]);
    $oid=(int)$pdo->lastInsertId();
    query('INSERT INTO obi_checkout(order_id,client_id,request_id,details) VALUES(:oid,:id,:token,:details)',compact('oid','id','token')+['details'=>json_encode($data,JSON_THROW_ON_ERROR)]);
    foreach($lines as $key=>[$row,$qty]){
        query('INSERT INTO obi_line(order_id,item_id,title,qty,price) VALUES(:oid,:key,:title,:qty,:price)',compact('oid','key','qty')+['title'=>$row['title'],'price'=>$row['price']]);
    }
    $pdo->commit();
    replyOrder(201,$oid);
} catch(Throwable $e){
    if($pdo->inTransaction()) $pdo->rollBack();
    if($e instanceof InvalidArgumentException) replyOrder(422,$e->getMessage());
    error_log('Checkout failure: '.get_class($e).' '.$e->getCode());
    replyOrder(500,'Не вдалося підтвердити замовлення. Перевірте «Мої замовлення».');
}
