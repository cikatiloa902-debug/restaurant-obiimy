<?php
require __DIR__.'/visits.php';
$zone=new DateTimeZone('Europe/Kyiv');
$now=new DateTimeImmutable('now',$zone);
$first=$now->setTime((int)$now->format('H'),0)->modify('+1 hour');
$post=$_SERVER['REQUEST_METHOD']==='POST';
if ($post && !validCsrf()) { http_response_code(403); exit('Оновіть сторінку.'); }
$data=$post?$_POST:$_GET;
$day=(string)($data["day"] ?? "") ?: $first->format('Y-m-d');
$hour=(string)($data["hour"] ?? "") ?: $first->format('H:i');
$guests=filter_var($data['guests']??2,FILTER_VALIDATE_INT);
$n=filter_var($data['seat']??0,FILTER_VALIDATE_INT);
$min=$now->format('Y-m-d');
$max=$now->modify('+90 days')->format('Y-m-d');
$start=DateTimeImmutable::createFromFormat('!Y-m-d H:i',"$day $hour",$zone);
if (!$start || $start->format('Y-m-d H:i')!=="$day $hour" || !preg_match('/:(00|30)$/D',$hour)
    || $day<$min || $day>$max || $guests<1 || $guests>4 || $n<0 || $n>16 || $n===false) {
    http_response_code(400); exit('Перевірте дату, час і кількість гостей. <a href="?tab=reservations">Назад</a>');
}
$uid=(int)$currentUser['user_id'];
$ts=$start->getTimestamp();
$edit=(int)($data['edit']??0);
$revision=(int)($data['revision']??0);
if($edit){
    $old=query($selectVisit.' WHERE r.reservation_id=:edit AND r.user_id=:uid',compact('edit','uid'))->fetch();
    if(!$old || $old['begins']<=time() || !in_array(visitState($old),['pending','confirmed'],true) || (int)$old['revision']!==$revision){
        http_response_code(409);exit('Бронювання змінилося. <a href="?tab=reservations">Оновити</a>');
    }
}
$busy=function() use($ts,$zone,$day,$edit){
    $last=(new DateTimeImmutable('@'.($ts+7199)))->setTimezone($zone)->format('Y-m-d');
    return query('SELECT DISTINCT r.table_number FROM reservation r LEFT JOIN obi_slot s USING(reservation_id)
      LEFT JOIN obi_visit v USING(reservation_id)
      WHERE r.reservation_id<>:edit AND (v.state IS NULL OR v.state IN (\'pending\',\'confirmed\',\'seated\'))
      AND ((s.begins IS NULL AND r.reserved_date BETWEEN :day AND :last)
      OR (v.state=\'seated\' AND s.begins > :earlyLo)
      OR (s.begins > :lo AND s.begins < :hi))',
      ['edit'=>$edit,'day'=>$day,'last'=>$last,'earlyLo'=>$ts-7200,'lo'=>$ts-7200,'hi'=>$ts+7200])->fetchAll(PDO::FETCH_COLUMN);
};
$fits=static fn($i)=>hallFits($i, $guests);
$error=$start<=$now?'Виберіть майбутній час.':'';
$params=compact('day','hour','guests');
$params+=compact('edit','revision');
$url='?tab=reservations&'.http_build_query($params);
if ($post && !$error) {
    $pdo=db();
    try {
        $pdo->beginTransaction();
        if (!$n || !$fits($n) || !query('SELECT table_no FROM obi_hall WHERE table_no=:n FOR UPDATE',compact('n'))->fetchColumn())
            throw new DomainException('Оберіть відповідний столик.');
        if($edit){
            $old=visitLock($edit,$revision);
            visitCheck($old['begins']>time() && in_array(visitState($old),['pending','confirmed'],true));
        }
        if (in_array($n,$busy())) throw new DomainException('Столик уже зайнято. Оберіть інший.');
        if($edit){
            $id=$edit;
            $lines=json_decode($old['dishes']??'[]',true);
            if($lines){
                $menu=visitMenu($ts);
                foreach($lines as $dish) visitCheck(isset($menu[$dish['id']]),'Для нового часу змініть попереднє замовлення.');
            }
            query('UPDATE reservation SET reserved_date=:day,table_number=:n WHERE reservation_id=:id AND user_id=:uid',compact('id','day','n','uid'));
            query('UPDATE obi_slot SET begins=:ts,guests=:guests WHERE reservation_id=:id',compact('id','ts','guests'));
            visitSave($id,'pending',$lines,null);
        }else{
        query('INSERT INTO reservation(user_id,reserved_date,table_number) VALUES (:uid,:day,:n)',compact('uid','day','n'));
        $id=(int)$pdo->lastInsertId();
        query('INSERT INTO obi_slot(reservation_id,begins,guests) VALUES (:id,:ts,:guests)',compact('id','ts','guests'));
        }
        $pdo->commit();
        $_SESSION['hall_ok']="Бронювання № $id · ".($edit?'Зміни очікують підтвердження':'Підтверджено');
        $url=$home.'&'.http_build_query(compact('day','hour','guests'));
        header('Location: '.$url, true,303); exit;
    } catch(Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error=$e instanceof DomainException?$e->getMessage():'Не вдалося зберегти бронювання. Спробуйте ще раз.';
        if (!($e instanceof DomainException)) error_log($e->getMessage());
    }
}
$taken=$busy();
if (!$fits($n) || in_array($n,$taken) || $error) $n=0;
$activePage='reservations';
$catalog=true;
?>
<!doctype html><html lang="uk"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Мої бронювання | Обійми</title>
<link rel="stylesheet" href="/obiimy.css"><link rel="stylesheet" href="/basket.css">
<link rel="stylesheet" href="/hall.css?v=16">
<script defer src="/basket.js?v=capacity1" data-capacities="<?= h(json_encode(hallCapacities())) ?>" data-csrf="<?= h(csrfToken()) ?>"></script>
</head><body>
<?php require __DIR__.'/obiimy.php'; ?>
<main class="hall">
<h1>Бронювання столика</h1>
<?php if(isset($_SESSION['hall_ok'])): ?><p role="status"><?= h($_SESSION['hall_ok']) ?></p><?php unset($_SESSION['hall_ok']); endif; ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if($edit): ?><p>Зміна бронювання № <?= $edit ?> · <a href="<?= $home ?>">Скасувати редагування</a></p><?php endif; ?>
<div class="layout"><div>
<form class="filters" method="get">
<input type="hidden" name="tab" value="reservations">
<input type="hidden" name="edit" value="<?= $edit ?>"><input type="hidden" name="revision" value="<?= $revision ?>">
<label>Дата<input type="date" name="day" min="<?= $min ?>" max="<?= $max ?>" required value="<?= h($day) ?>"></label>
<label>Час · Київ<input type="time" required step="1800" name="hour" value="<?= h($hour) ?>"></label>
<label>Гостей<select name="guests"><?php foreach(range(1,4) as $i): ?><option <?= $i==$guests?'selected':'' ?>><?= $i ?></option><?php endforeach; ?></select></label>
<button>Показати</button></form>
<div class="plan" data-selected="<?= $n ?>">
<?php foreach(range(1,16) as $i):
$x=[24.2,41.8,62.9,80.7][intdiv($i-1,4)];
$y=[20,40.5,60.8,81][($i-1)%4];
$state=in_array($i,$taken)?'busy':(!$fits($i)?'small':($n==$i?'chosen':'free'));
$label=['busy'=>'Зайнято','small'=>'Замало місць','chosen'=>'Обрано','free'=>'Вільно'][$state];
?>
<a class="<?= $state ?>" style="left:<?= $x ?>%;top:<?= $y ?>%" aria-label="Столик <?= $i ?>. <?= $label ?>" title="<?= $label ?>" <?php if(in_array($state,['chosen','free'])): ?>href="<?= h($url) ?>&amp;seat=<?= $i ?>"<?php endif; ?>><?= $i ?></a>
<?php endforeach; ?>
</div>
<p class="legend"><span>🟢 Вільно</span><span>🟡 Обрано</span><span>🔴 Зайнято</span><?php if($guests>2): ?><span>⚪ Замало місць</span><?php endif; ?></p>
</div>
<aside><img src="/visit-<?= visitPicture($n?:6) ?>.jpg" alt="Зал ресторану">
<h2><?= $n?"Столик № $n":'Оберіть столик' ?></h2>
<?= !$n?'Натисніть на вільний номер на схемі.':($n<=4?'Біля вікна · 2 місця':($n<=12?'Центр залу · 4 місця':'Біля каміна · 4 місця')) ?>
<p><?= $start->format('d.m.Y · H:i') ?> · 2 години</p><p>Гостей · <?= $guests ?></p>
<form method="post" action="?tab=reservations">
<?php foreach($params+['seat'=>$n,'csrf'=>csrfToken()] as $key=>$val): ?>
<input type="hidden" name="<?= $key ?>" value="<?= h((string)$val) ?>">
<?php endforeach; ?>
<button <?= $n?'':'disabled' ?>><?= $edit?'Зберегти зміни':'Забронювати' ?></button></form></aside></div>
<h2>Мої бронювання</h2>
<?php require __DIR__.'/cards.php'; ?>
</main><script src="/hall.js?v=16"></script></body></html>
