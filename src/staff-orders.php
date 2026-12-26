<?php
require_once __DIR__.'/receipt.php';
$labels=['new'=>'Нове','preparing'=>'Готується','ready'=>'Готове','completed'=>'Виконано','cancelled'=>'Скасовано'];
$filter=$_GET['state']??'';
if(!is_string($filter)||!isset($labels[$filter])) $filter='';
$base=" FROM (SELECT o.order_id,TRIM(CONCAT_WS(' ',u.first_name,u.last_name)) AS customer,
 CASE WHEN o.order_status='preparing' AND r.order_id IS NOT NULL THEN 'ready'
 ELSE o.order_status END AS stage FROM `order` o
 LEFT JOIN `user` u ON u.user_id=o.user_id
 LEFT JOIN obi_ready r ON r.order_id=o.order_id) AS tickets";
$counts=array_fill_keys(array_keys($labels),0);
foreach(query('SELECT stage,COUNT(*) AS n'.$base.' GROUP BY stage') as $group){
    $counts[$group['stage']]=(int)$group['n'];
}
$paths=[
 'all'=>'M8 5h13M8 12h13M8 19h13M3 5h.1M3 12h.1M3 19h.1',
 'new'=>'M4 18h16l-2-4V9a6 6 0 0 0-12 0v5zM10 21h4M12 1v2',
 'preparing'=>'M2 19h20M4 16a8 8 0 0 1 16 0zM12 8V6M8 5l1-2M15 5l1-2',
 'ready'=>'M3 12l5 5L21 4M11 19l10-10',
 'completed'=>'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M8 12l3 3 6-6',
 'book'=>'M3 5h18v16H3zM3 10h18M8 3v4M16 3v4'
];
$metrics=$currentUser['role']==='admin'
 ? ['all'=>'Усього замовлень','new'=>'Нові','preparing'=>'Готуються','completed'=>'Виконано']
 : ['new'=>'Нові','preparing'=>'Готуються','ready'=>'Готові до видачі','book'=>'Бронювання'];
$counts['all']=array_sum($counts);
if(isset($metrics['book'])) $counts['book']=(int)query('SELECT COUNT(*) FROM reservation')->fetchColumn();
$where=[];$params=[];
if($filter!==''){$where[]='stage=:state';$params['state']=$filter;}
if(trim($search)!==''){
    $cases=["CAST(order_id AS CHAR) LIKE :num ESCAPE '!'","customer LIKE :name ESCAPE '!'","stage LIKE :code ESCAPE '!'"];
    $needle='%'.strtr(trim($search),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    $params+=array_fill_keys(['num','name','code'],$needle);
    foreach($labels as $code=>$caption){
        if(preg_match('~'.preg_quote(trim($search),'~').'~iu',$caption)){
            $cases[]='stage=:stage_'.$code;
            $params['stage_'.$code]=$code;
        }
    }
    $where[]='('.implode(' OR ',$cases).')';
}
if($where) $base.=' WHERE '.implode(' AND ',$where);
$n=(int)query('SELECT COUNT(*)'.$base,$params)->fetchColumn();
$last=max(1,(int)ceil($n/8));
$current=max(1,min($last,(int)($_GET['page']??1)));
$list=query('SELECT order_id,customer,stage'.$base.' ORDER BY order_id DESC LIMIT 8 OFFSET '.(($current-1)*8),$params)->fetchAll();
$link=static fn($p)=>url('orders',['page'=>$p,'q'=>$search,'state'=>$filter]);
$edit=canAccess($currentUser['role'],'orders','edit');
$remove=canAccess($currentUser['role'],'orders','delete');
?>
<div class="metrics">
<?php foreach($metrics as $kind=>$caption): ?>
<div data-kind="<?= $kind ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="<?= $paths[$kind] ?>"/></svg>
<div><b><?= $counts[$kind] ?></b><?= h($caption) ?></div></div>
<?php endforeach; ?>
</div>
<section class="panel staff-list">
<form method="get" class="filters">
<input type="hidden" name="section" value="orders">
<input type="search" name="q" aria-label="Пошук" placeholder="Номер, клієнт або статус" maxlength="100" value="<?= h($search) ?>">
<select name="state" aria-label="Статус замовлення"><option value="">Усі статуси</option>
<?php foreach($labels as $code=>$caption): ?>
<option value="<?= $code ?>" <?= $filter===$code?'selected':'' ?>><?= h($caption) ?></option>
<?php endforeach; ?></select>
<button class="button primary">Знайти</button>
<?php if($filter!==''||$search!==''): ?><a href="<?= h(url('orders')) ?>">Очистити</a><?php endif; ?>
</form>
<div class="table-scroll"><table>
<thead><tr><th>№</th><th>Клієнт</th><th>Статус</th><?php if($edit||$remove): ?><th>Дії</th><?php endif; ?></tr></thead>
<tbody>
<?php foreach($list as $ticket):
$oid=(int)$ticket['order_id'];$stage=$ticket['stage']; ?>
<tr><th scope="row"><?= $oid ?><?php obiReceipt($oid,$currentUser); ?></th>
<td><?= h($ticket['customer']) ?></td>
<td><span class="badge" data-state="<?= h($stage) ?>"><?= h($labels[$stage]??$stage) ?></span></td>
<?php if($edit||$remove): ?><td class="actions">
<?php if($edit): ?><a href="<?= h(url('orders',['action'=>'edit','id'=>$oid])) ?>">✎ Редагувати</a><?php endif; ?>
<?php if($remove): ?><a class="danger-link" aria-label="Видалити замовлення № <?= $oid ?>" title="Видалити" href="<?= h(url('orders',['action'=>'confirm','id'=>$oid])) ?>"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7"/></svg></a><?php endif; ?>
</td><?php endif; ?></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if(!$list): ?><p class="empty">Замовлень не знайдено.</p><?php endif; ?>
<nav class="pagination" aria-label="Сторінки замовлень"><span>Знайдено · <?= $n ?></span>
<?php if($current>1): ?><a href="<?= h($link($current-1)) ?>">← Попередня</a><?php endif; ?>
<span>Сторінка <?= $current ?> з <?= $last ?></span>
<?php if($current<$last): ?><a href="<?= h($link($current+1)) ?>">Наступна →</a><?php endif; ?></nav>
</section>
