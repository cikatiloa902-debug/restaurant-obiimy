<?php
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$user=currentUser();
if(($_SERVER['REQUEST_METHOD']!=='POST')||($user['role']??'')!=='client'||!validCsrf()){
    http_response_code(403);exit('null');
}
$id=positiveInt(input($_POST,'order'));
if(!$id){http_response_code(400);exit('null');}
$lines=query("SELECT l.item_id,l.title AS old_title,l.qty,i.title,i.price,i.available_from,i.available_until
 FROM `order` o JOIN obi_checkout c ON c.order_id=o.order_id AND c.client_id=o.user_id
 JOIN obi_line l ON l.order_id=c.order_id LEFT JOIN obi_item i ON i.id=l.item_id
 WHERE o.order_id=:id AND o.user_id=:uid AND o.order_status='completed' ORDER BY l.item_id",
 ['id'=>$id,'uid'=>(int)$user['user_id']])->fetchAll(PDO::FETCH_ASSOC);
if(!$lines){http_response_code(404);exit('null');}
$now=(new DateTimeImmutable('now',new DateTimeZone('Europe/Kyiv')))->format('H:i:s');
$result=['items'=>[],'notes'=>[]];
foreach($lines as $line){
    if($line['title']===null){
        $result['notes'][]=$line['old_title'].' — більше немає в меню.';
        continue;
    }
    $a=$line['available_from'];
    $b=$line['available_until'];
    if($a&&$b&&!($a<$b?($now>=$a&&$now<$b):($now>=$a||$now<$b))){
        $result['notes'][]=$line['title'].' — доступно '.substr($a,0,5).'–'.substr($b,0,5).' за Києвом.';
        continue;
    }
    $result['items'][]=['id'=>(string)$line['item_id'],'name'=>$line['title'],
        'qty'=>(int)$line['qty'],'price'=>(int)round(100*$line['price'])];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
