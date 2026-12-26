<?php
$zone=new DateTimeZone('Europe/Kyiv');
$staff=in_array($currentUser['role'],['admin','waiter'],true);
$uid=(int)$currentUser['user_id'];
$home=$staff?'/visits.php':'/account.php?tab=reservations';
$visitLabels=['confirmed'=>'Підтверджено','pending'=>'Очікується','seated'=>'Гості в закладі','done'=>'Завершено','cancelled'=>'Скасовано'];
function visitTime($time){
    return (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('Europe/Kyiv'));
}
function visitState($r){
    $state=$r['state']??'confirmed';
    if(in_array($state,['confirmed','pending'],true) && $r['begins'] && $r['begins']+7200<=time()) return 'done';
    return $state;
}
function visitPicture($i){
    return $i<=4?'window':($i<=12?'center':'fire');
}
function visitCheck($ok,$message='Дані змінилися. Оновіть сторінку.'){
    if(!$ok) throw new DomainException($message);
}
function visitMenu($ts){
    $t=visitTime($ts)->format('H:i:s');
    $items=[];
    foreach(query('SELECT i.id,i.title,i.price,i.available_from,i.available_until,c.title AS category FROM obi_item i JOIN obi_category c ON c.id=i.category_id ORDER BY i.title') as $i){
        $a=$i['available_from']; $b=$i['available_until'];
        if(!$a||!$b||($a<$b?($t>=$a&&$t<$b):($t>=$a||$t<$b))) $items[$i['id']]=$i;
    }
    return $items;
}
function visitSend($r,$lines){
    $id=(int)$r['user_id'];
    query("INSERT INTO `order`(user_id,order_status) VALUES(:id,'new')",compact('id'));
    $oid=(int)db()->lastInsertId();
    $details=json_encode(['Спосіб'=>'У закладі','Стіл'=>$r['table_number'],'Гостей'=>$r['guests'],'Бронювання'=>$r['reservation_id']],JSON_THROW_ON_ERROR);
    $token=bin2hex(random_bytes(18));
    query('INSERT INTO obi_checkout(order_id,client_id,request_id,details) VALUES(:oid,:id,:token,:details)',compact('oid','id','token','details'));
    foreach($lines as $i){
        query('INSERT INTO obi_line(order_id,item_id,title,qty,price) VALUES(:oid,:item,:title,:qty,:price)',
          ['oid'=>$oid,'item'=>$i['id'],'title'=>$i['title'],'qty'=>$i['qty'],'price'=>$i['price']]);
    }
    return $oid;
}
$selectVisit='SELECT r.reservation_id,r.user_id,r.reserved_date,r.table_number,s.begins,s.guests,v.state,v.revision,v.dishes,v.order_id
 FROM reservation r JOIN obi_slot s USING(reservation_id) LEFT JOIN obi_visit v USING(reservation_id)';
function visitLock($id,$revision){
    global $selectVisit,$staff,$uid;
    $r=query($selectVisit.' WHERE r.reservation_id=:id FOR UPDATE',compact('id'))->fetch();
    visitCheck($r && ($staff || (int)$r['user_id']===$uid) && (int)$r['revision']===$revision);
    return $r;
}
function visitSave($id,$state,$lines,$oid){
    $json=json_encode(array_values($lines),JSON_THROW_ON_ERROR);
    query('INSERT INTO obi_visit(reservation_id,state,dishes,order_id,revision) VALUES(:id,:state,:json,:oid,1)
      ON DUPLICATE KEY UPDATE state=:st,dishes=:js,order_id=:o,revision=revision+1',
      compact('id','state','json','oid')+['st'=>$state,'js'=>$json,'o'=>$oid]);
}
$action=$_POST['visit_action']??'';
if($_SERVER['REQUEST_METHOD']==='POST' && ($action!=='' || $staff)){
    if(!validCsrf()){http_response_code(403);exit('Оновіть сторінку.');}
    $pdo=db();
    try{
        $pdo->beginTransaction();
        $id=(int)($_POST['rid']??0);
        if($staff && $action==='seat'){
            $table=(int)($_POST['table_no']??0);
            visitCheck(query('SELECT table_no FROM obi_hall WHERE table_no=:n FOR UPDATE',['n'=>$table])->fetchColumn());
        }
        $r=visitLock($id,(int)($_POST['revision']??-1));
        $state=visitState($r);
        $oid=$r['order_id'];
        $lines=json_decode($r['dishes']??'[]',true);
        $open=in_array($state,['confirmed','pending'],true);
        $future=$r['begins']>time();
        if($action==='cancel' && $open && ($staff||$future)){
            $state='cancelled';
        }elseif($action==='menu' && !$staff && $open && $future){
            $menu=visitMenu($r['begins']);
            $lines=[];
            visitCheck(is_array($_POST['qty']??null));
            foreach($_POST['qty'] as $item=>$value){
                if($value===''||$value==='0') continue;
                $q=filter_var($value,FILTER_VALIDATE_INT);
                visitCheck($q>=1 && $q<=99 && isset($menu[$item]) && ($_POST['cost'][$item]??'')===(string)$menu[$item]['price']);
                $lines[]=$menu[$item]+['qty'=>$q];
            }
        }elseif($staff && $state==='pending' && $action==='confirm'){
            $state='confirmed';
        }elseif($staff && $state==='confirmed' && $action==='seat' && !$oid){
            $nowTs=time();
            $begin=(int)$r['begins'];
            visitCheck($table===(int)$r['table_number'] && $nowTs<$begin+7200);
            visitCheck($nowTs>=$begin-900,'Прийняти гостей можна за 15 хвилин до початку.');
            // Hold the same table lock as a booking. Preserve the scheduled end.
            $conflict=query("SELECT r.reservation_id FROM reservation r
                LEFT JOIN obi_slot s USING(reservation_id) LEFT JOIN obi_visit v USING(reservation_id)
                WHERE r.table_number=:num AND r.reservation_id<>:rid
                AND (v.state IS NULL OR v.state NOT IN ('done','cancelled'))
                AND (v.state='seated' OR (s.begins IS NULL AND r.reserved_date BETWEEN :today AND :last)
                  OR (s.begins<:endTs AND s.begins>:lowerTs)) LIMIT 1 FOR UPDATE",
                ['num'=>$table,'rid'=>$id,'today'=>visitTime($nowTs)->format('Y-m-d'),
                 'last'=>visitTime($begin+7199)->format('Y-m-d'),'endTs'=>$begin+7200,'lowerTs'=>$nowTs-7200])->fetchColumn();
            visitCheck(!$conflict,'Столик зайнятий. Перевірте попередній візит.');
            if($future && $lines){
                $available=visitMenu($nowTs);
                foreach($lines as $dish) visitCheck(isset($available[$dish['id']]),'Деякі страви ще недоступні. Дочекайтеся часу бронювання.');
            }
            $state='seated';
            if($lines) $oid=visitSend($r,$lines);
        }elseif($staff && $state==='seated' && $action==='finish'){
            $state='done';
        }else throw new DomainException('Ця дія вже недоступна.');
        visitSave($id,$state,$lines,$oid);
        $pdo->commit();
        $_SESSION['visit_note']="Бронювання № $id · ".($action==='menu'?($lines?'Страви збережено':'Страви прибрано'):$visitLabels[$state]);
    }catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        if(!($e instanceof DomainException)) error_log($e->getMessage());
        $_SESSION['visit_error']=$e instanceof DomainException?$e->getMessage():'Не вдалося зберегти зміни.';
    }
    header('Location: '.$home.'#visits',true,303);exit;
}
