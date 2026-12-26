<?php
require_once __DIR__.'/../src/db.php';
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$user=currentUser();
if (($user['role']??'')!=='client'){http_response_code(403);exit;}
$uid=(int)$user['user_id'];
if ($_SERVER['REQUEST_METHOD']==='POST'){
    if (!validCsrf() || (int)($_POST['client']??0)!==$uid){http_response_code(403);exit;}
    $id=(int)($_POST['id']??0);
    $op=($_POST['action']??'')==='all'?'<=':'=';
    query("UPDATE obi_inbox SET seen_at=CURRENT_TIMESTAMP WHERE client_id=:uid AND id $op :id AND seen_at IS NULL",compact('uid','id'));
}
session_write_close();
$limit=min(250,max(10,(int)($_GET['limit']??10)));
$stats=query('SELECT COUNT(*) AS n,COUNT(*)-COUNT(seen_at) AS unread FROM obi_inbox WHERE client_id=:uid',compact('uid'))->fetch();
$items=[];
$zone=new DateTimeZone('Europe/Kyiv');
$money=static fn($n)=>number_format($n/100,2,',',' ').' ₴';
foreach(query("SELECT *,UNIX_TIMESTAMP(created_at) AS stamp FROM obi_inbox WHERE client_id=:uid ORDER BY id DESC LIMIT $limit",compact('uid')) as $r){
    $ref=(int)$r['ref_id'];
    $event=$r['event_code'];
    if ($r['topic']==='tier'){
        $title='Новий рівень · '.$event;
        $text='Вітаємо! Нова ставка кешбеку діє з наступної оплати.';
        $url='/profile.php';
    }elseif ($r['topic']==='bill'){
        $title="Чек № $ref · Оплачено";
        $text='Кешбек +'.$money($r['earned']);
        if ($r['spent']) $text.=' · Списано бонусів '.$money($r['spent']);
        $url='/pay.php#bill-'.$ref;
    }elseif ($r['topic']==='visit'){
        $title="Бронювання № $ref";
        $text=['confirmed'=>'Підтверджено','pending'=>'Зміни очікують підтвердження','menu'=>'Попереднє замовлення оновлено','seated'=>'Вітаємо в закладі!','done'=>'Візит завершено','cancelled'=>'Бронювання скасовано'][$event]??'Оновлено';
        $url='/account.php?tab=reservations#visits';
    }else{
        $title="Замовлення № $ref";
        $text=['new'=>'Прийнято','preparing'=>'Кухня почала готувати','ready'=>'Страви готові!','completed'=>'Замовлення виконано','cancelled'=>'Замовлення скасовано'][$event]??'Оновлено';
        $url='/account.php?tab=orders';
    }
    $items[]=['id'=>(int)$r['id'],'title'=>$title,'text'=>$text,'url'=>$url,'fresh'=>$r['seen_at']===null,
        'time'=>(new DateTimeImmutable('@'.$r['stamp']))->setTimezone($zone)->format('d.m.Y · H:i')];
}
echo json_encode(['client'=>$uid,'total'=>(int)$stats['n'],'unread'=>(int)$stats['unread'],'items'=>$items],JSON_THROW_ON_ERROR);
