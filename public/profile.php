<?php
require_once __DIR__.'/../src/loyalty.php';
require_once __DIR__.'/../src/db.php';
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
$currentUser=currentUser();
if(($currentUser['role']??'')!=='client'){http_response_code(403);exit('Увійдіть як гість ресторану.');}
$uid=(int)$currentUser['user_id'];
$args=['id'=>$uid];
$notice=$_SESSION['profile_notice']??'';
unset($_SESSION['profile_notice']);
$error='';
$action='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!validCsrf()){http_response_code(403);exit('Оновіть сторінку');}
    $action=input($_POST,'action');
    try {
        $hash=query('SELECT password FROM `user` WHERE user_id=:id',$args)->fetchColumn();
        $old=input($_POST,'old',false);
        if(!is_string($hash)||!password_verify($old,$hash)) throw new DomainException('Перевірте поточний пароль.');
        if($action==='password'){
            $new=input($_POST,'new',false);
            if(!preg_match('/^.{12,72}$/uD',$new)||strlen($new)>72||str_contains($new,"\0")||password_verify($new,$hash))
                throw new DomainException('Оберіть інший пароль від 12 символів, до 72 байтів.');
            if($new!==input($_POST,'repeat',false)) throw new DomainException('Паролі не збігаються.');
            $set='password=:newhash';
            $args['newhash']=password_hash($new,PASSWORD_DEFAULT);
        } elseif($action==='details'){
            $first=input($_POST,'first');
            $last=input($_POST,'last');
            $email=input($_POST,'email');
            foreach([$first,$last] as $name)
                if(!preg_match("/^[\\p{L}][\\p{L}\\p{M} ’ʼ'\\-]{0,49}$/uD",$name)) throw new DomainException('Перевірте ім’я та прізвище.');
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>100) throw new DomainException('Перевірте електронну адресу.');
            if(query('SELECT 1 FROM `user` WHERE email=:email AND user_id<>:id',['id'=>$uid,'email'=>$email])->fetchColumn())
                throw new DomainException('Ця адреса вже використовується.');
            $set='first_name=:first,last_name=:last,email=:email';
            $args+=compact('first','last','email');
        } else throw new DomainException('Невідома дія.');
        $changed=query("UPDATE `user` SET $set WHERE user_id=:id AND role='client' AND BINARY password=:hash",$args+['hash'=>$hash]);
        if(!$changed->rowCount()) throw new DomainException('Змін немає. Оновіть сторінку та перевірте дані.');
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['profile_notice']=$action==='password'?'Пароль змінено.':'Дані збережено. Для входу використовуйте адресу з профілю.';
        header('Location: /profile.php',true,303);exit;
    } catch(DomainException $e){$error=$e->getMessage();}
    catch(PDOException $e){error_log('Profile update SQLSTATE '.$e->getCode());$error='Не вдалося зберегти зміни. Перевірте дані та права доступу.';}
}
function guestMoney($n){return number_format($n/100,2,',',' ').' ₴';}
$args=['id'=>$uid];
$wallet=query('SELECT balance FROM obi_wallet WHERE client_id=:id',$args)->fetchColumn();
$stats=query('SELECT COUNT(*) payments,COUNT(DISTINCT t.order_id) orders_n,
 COALESCE(SUM(t.amount),0)*100 total,COALESCE(SUM(b.earned),0) earned,COALESCE(SUM(b.spent),0) spent
 FROM `transaction` t JOIN `order` o ON o.order_id=t.order_id LEFT JOIN obi_bill b ON b.transaction_id=t.transaction_id
 WHERE COALESCE(b.client_id,o.user_id)=:id',$args)->fetch(PDO::FETCH_ASSOC);
$items=query('SELECT l.item_id,l.title,SUM(l.qty) portions FROM obi_bill b JOIN obi_line l ON l.order_id=b.order_id
 WHERE b.client_id=:id GROUP BY l.item_id,l.title ORDER BY portions DESC,l.item_id LIMIT 4',$args)->fetchAll(PDO::FETCH_ASSOC);
$visits=query("SELECT r.reserved_date,r.table_number FROM reservation r JOIN obi_visit v USING(reservation_id)
 WHERE r.user_id=:id AND v.state='done' ORDER BY r.reserved_date DESC,r.reservation_id DESC LIMIT 5",$args)->fetchAll(PDO::FETCH_ASSOC);
$onlySaved=input($_GET,'tab')==='favorites';
$activePage=$onlySaved?'favorites':'profile';
$catalog=true;
?>
<!doctype html><html lang="uk"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/loyalty.css?v=2"><title><?=$onlySaved?"Обране":"Мій профіль"?> · Обійми</title>
<link rel="stylesheet" href="/obiimy.css"><link rel="stylesheet" href="/profile.css">
<link rel="stylesheet" href="/basket.css">
<script defer src="/basket.js?v=capacity1" data-capacities="<?= h(json_encode(hallCapacities())) ?>" data-csrf="<?=h(csrfToken())?>"></script>
<body class="guest"><?php require __DIR__.'/../src/obiimy.php'; ?>
<main id="guest">
<?php if($onlySaved): ?>
<h1>Обране</h1>
<nav><a href="/profile.php">Мій профіль</a><a href="/?section=food">Страви</a><a href="/?section=drinks">Напої</a></nav>
<?php require __DIR__.'/../src/saved-grid.php'; else: ?>
<h1>Мій профіль</h1>
<?php if($notice): ?><p role="status"><?=h($notice)?></p><?php endif; ?>
<?php if($error): ?><p role="alert"><?=h($error)?></p><?php endif; ?>
<?php $level=guestLevel((int)$stats['total']); ?>
<section class="pass tier <?= $level['name'] ?>">
<div><small>ОБІЙМИ　 /　 КАРТКА ГОСТЯ</small>
<h2><?=h($currentUser['first_name'].' '.$currentUser['last_name'])?></h2><?=h($currentUser['email'])?></div>
<div>Бонусний баланс<strong><?=guestMoney((int)$wallet)?></strong>
<b><?= $level['name'] ?></b> · Кешбек <?= $level['rate'] ?>% · Бонусами можна покрити до 30% рахунку
<?php guestProgress($level); ?></div></section>
<details><summary>Рівні лояльності</summary>
<p>Рівень залежить від суми всіх оплат без списаних бонусів. Нова ставка діє з наступної оплати.</p>
<div class="club-grid">
<?php foreach(GUEST_LEVELS as [$floor,$tierName,$percent]):
    $active=$level['name']===$tierName; ?>
<div class="club-card <?= $tierName ?>" <?= $active?'aria-current="true"':'' ?>>
<div class="club-title">
<svg aria-hidden="true" width="28" height="34" viewBox="0 0 28 34" fill="currentColor">
<path d="M7 19 3 33l6-3 4 4 1-14 1 14 4-4 6 3-4-14Z"/>
<circle cx="14" cy="12" r="11" stroke="white"/>
<path fill="white" d="m14 5 2 5 5 .4-4 3.4 1.4 5-4.4-3-4.4 3 1.4-5-4-3.4 5-.4Z"/>
</svg><?= $tierName ?></div>
<div class="club-rate"><?= $percent ?>% <small>кешбек</small></div>
від <?= guestMoney($floor) ?>
<?php if($active): ?><div class="club-current">✓ Ваш рівень</div><?php endif; ?>
</div>
<?php endforeach; ?>
</div></details>
<nav><a href="/account.php?tab=orders">Мої замовлення</a><a href="/account.php?tab=reservations#visits">Мої бронювання</a><a href="/pay.php">Мої чеки та бонуси →</a><a href="/reviews.php">Мої відгуки</a></nav>
<div class="metrics">
<?php foreach(['Оплачених замовлень'=>$stats['orders_n'],'Сплачено'=>guestMoney($stats['total']),'Середній чек'=>guestMoney($stats['total']/max(1,$stats['payments'])),'Нараховано'=>guestMoney($stats['earned']),'Списано'=>guestMoney($stats['spent'])] as $label=>$value): ?>
<section><?=h($label)?><strong><?=h($value)?></strong></section><?php endforeach; ?></div>
<?php require __DIR__.'/../src/saved-grid.php'; ?>
<section><h2>Найчастіше замовляєте</h2>За кількістю порцій у деталізованих чеках
<div class="foods"><?php foreach($items as $i): ?><div><img alt="" src="/menu/<?=(int)$i['item_id']?>.webp"><?=h($i['title'])?> × <?=(int)$i['portions']?></div><?php endforeach; ?></div>
<?php if(!$items): ?>Ще немає покупок із меню.<?php endif; ?></section>
<section><h2>Останні завершені візити</h2>
<?php if(!$visits): ?>Завершених візитів ще немає.<?php endif; ?>
<?php foreach($visits as $v): ?><p><?=h(date('d.m.Y',strtotime($v['reserved_date'])))?> · Столик № <?=(int)$v['table_number']?></p><?php endforeach; ?></section>
<?php foreach(['details'=>'Особисті дані','password'=>'Змінити пароль'] as $mode=>$title): ?>
<details <?=$action===$mode?'open':''?>><summary><?=$title?></summary>
<form method="post" action="/profile.php">
<input type="hidden" name="csrf" value="<?=h(csrfToken())?>"><input type="hidden" name="action" value="<?=$mode?>">
<?php if($mode==='details'): ?>
<label>Ім’я<input required name="first" maxlength="50" value="<?=h($currentUser['first_name'])?>"></label>
<label>Прізвище<input required name="last" maxlength="50" value="<?=h($currentUser['last_name'])?>"></label>
<label>Електронна адреса для входу<input required type="email" maxlength="100" name="email" value="<?=h($currentUser['email'])?>"></label>
<?php else: ?>
<label>Новий пароль · від 12 символів до 72 байтів<input type="password" name="new" autocomplete="new-password" required minlength="12"></label>
<label>Повторіть пароль<input type="password" name="repeat" autocomplete="new-password" required></label>
<?php endif; ?>
<label>Поточний пароль<input required type="password" autocomplete="current-password" name="old"></label>
<button>Зберегти зміни</button></form></details>
<?php endforeach; ?><?php endif; ?></main></body></html>
