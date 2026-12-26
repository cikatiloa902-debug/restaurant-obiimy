<?php
function obiReceipt(int $oid,array $viewer):void {
    $staff=in_array($viewer['role'],['admin','waiter'],true);
    $records=query('SELECT c.details,l.title,l.qty,l.price FROM obi_checkout c JOIN obi_line l USING(order_id)
        WHERE c.order_id=:oid AND (c.client_id=:uid OR :staff=1)',[
        'oid'=>$oid,'uid'=>(int)$viewer['user_id'],'staff'=>(int)$staff])->fetchAll();
    if(!$records)return;
    echo '<details><summary>Склад замовлення</summary>';
    foreach(json_decode($records[0]['details'],true) as $k=>$v) echo h($k).' · '.h($v).'<br>';
    $sum=0;
    foreach($records as $r){
        $amount=(int)round($r['price']*100)*$r['qty'];
        $sum+=$amount;
        echo h($r['title']).' × '.(int)$r['qty'].' — '.($amount/100).' ₴<br>';
    }
    echo '<strong>За меню · '.($sum/100).' ₴</strong></details>';
}
