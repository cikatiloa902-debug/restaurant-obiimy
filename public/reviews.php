<?php
require_once __DIR__.'/../src/db.php';
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
$currentUser=currentUser();
$role=$currentUser['role']??'';
if(!in_array($role,['admin','client'],true)){http_response_code(403);exit;}
$admin=$role==='admin';
$uid=(int)$currentUser['user_id'];
$item=(int)($_GET['item']??0);
$error='';
$states=['pending'=>'На перевірці','published'=>'Опубліковано','hidden'=>'Приховано'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!validCsrf()){http_response_code(403);exit('Оновіть сторінку');}
    $id=filter_input(INPUT_POST,'item',FILTER_VALIDATE_INT);
    if(!$id){http_response_code(400);exit;}
    if($admin){
        $state=$_POST['state']??'';
        if(!in_array($state,['published','hidden'],true)){http_response_code(400);exit;}
        $result=query('UPDATE obi_review SET state=:state,revision=revision+1 WHERE item_id=:id AND client_id=:author AND revision=:rev',
            ['state'=>$state,'id'=>$id,'author'=>(int)($_POST['author']??0),'rev'=>(int)($_POST['revision']??0)]);
        if(!$result->rowCount()) $error='Відгук уже змінився. Перевірте його ще раз.';
    }else{
        $stars=filter_input(INPUT_POST,'stars',FILTER_VALIDATE_INT);
        $body=trim((string)($_POST['body']??''));
        if(!$stars || $stars<1 || $stars>5 || !preg_match('/^.{1,1000}$/usD',$body)){
            $error='Оберіть оцінку й напишіть від 1 до 1000 символів.';
        }elseif(!query('SELECT 1 FROM obi_bill b JOIN obi_line l ON l.order_id=b.order_id WHERE b.client_id=:u AND l.item_id=:i LIMIT 1',['u'=>$uid,'i'=>$id])->fetchColumn()){
            http_response_code(403);exit('Оцінювати можна лише оплачені позиції.');
        }else{
            query("INSERT INTO obi_review(client_id,item_id,stars,body) VALUES(:u,:i,:s,:b)
                ON DUPLICATE KEY UPDATE stars=:score,body=:txt,state='pending',revision=revision+1",
                ['u'=>$uid,'i'=>$id,'s'=>$stars,'b'=>$body,'score'=>$stars,'txt'=>$body]);
        }
    }
    if(!$error){
        $_SESSION['review_notice']=$admin?'Статус оновлено.':'Дякуємо! Відгук надіслано на перевірку.';
        header('Location: /reviews.php'.($item>0?'?item='.$item:''),true,303);exit;
    }
}
$notice=$error?:($_SESSION['review_notice']??'');
unset($_SESSION['review_notice']);
$title=$admin?'Модерація відгуків':'Мої відгуки';
$mine=$rows=[];
if($admin){
    $rows=query("SELECT r.*,i.title FROM obi_review r JOIN obi_item i ON i.id=r.item_id ORDER BY (state='pending') DESC,changed DESC",[])->fetchAll(PDO::FETCH_ASSOC);
}elseif($item>0){
    $title=query('SELECT title FROM obi_item WHERE id=:i',['i'=>$item])->fetchColumn();
    if(!$title){http_response_code(404);exit;}
    $rows=query("SELECT stars,body FROM obi_review WHERE item_id=:i AND state='published' ORDER BY changed DESC",['i'=>$item])->fetchAll(PDO::FETCH_ASSOC);
}
if(!$admin){
    $mine=query('SELECT DISTINCT i.id,i.title,r.stars,r.body,r.state FROM obi_bill b JOIN obi_line l ON l.order_id=b.order_id
        JOIN obi_item i ON i.id=l.item_id LEFT JOIN obi_review r ON r.client_id=b.client_id AND r.item_id=i.id
        WHERE b.client_id=:u'.($item>0?' AND i.id=:i':'').' ORDER BY i.title',['u'=>$uid]+($item>0?['i'=>$item]:[]))->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html><html lang="uk"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=h($title)?> · Обійми</title><link rel="stylesheet" href="/reviews.css">
<header><a href="<?= $admin?'/pay.php':'/profile.php' ?>">← <?= $admin?'Каса':'Мій профіль' ?></a>
<?php if(!$admin): ?><a href="/">Меню</a><a href="/reviews.php">Мої відгуки</a><?php endif; ?><strong>Обійми</strong></header>
<main><h1><?=h($title)?></h1>
<?php if($notice): ?><p role="status"><?=h($notice)?></p><?php endif; ?>
<?php if(!$admin && !$mine): ?><p>Залишити відгук можна після оплати позиції з меню.</p><?php endif; ?>
<?php foreach($mine as $m): ?>
<article><h2><?= $item>0?'Ваш відгук':h($m['title'])?></h2>
<?php if($m['state']): ?><b class="badge <?=h($m['state'])?>"><?=h($states[$m['state']])?></b> · Після редагування потрібна повторна перевірка.<?php endif; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrfToken())?>"><input type="hidden" name="item" value="<?=(int)$m['id']?>">
<fieldset><legend>Ваша оцінка</legend>
<?php for($n=1;$n<=5;$n++): ?><label><input type="radio" required aria-label="<?=$n?> з 5" name="stars" value="<?=$n?>" <?= $n==($m['stars']??0)?'checked':'' ?>><span aria-hidden="true">★</span></label> <?php endfor; ?>
</fieldset>
<label>Ваш відгук<textarea required maxlength="1000" rows="3" name="body"><?=h($m['body']??'')?></textarea></label>
<button><?= $m['state']?'Оновити відгук':'Надіслати на перевірку' ?></button></form></article>
<?php endforeach; ?>
<?php if(!$admin && $item>0): ?><h2>Відгуки гостей · <?=count($rows)?></h2><?php endif; ?>
<?php if($admin && !$rows): ?><p>Відгуків поки немає.</p><?php endif; ?>
<?php foreach($rows as $r): ?><article>
<?php if($admin): ?><h2><?=h($r['title'])?></h2><b class="badge <?=h($r['state'])?>"><?=h($states[$r['state']])?> · Гість № <?=(int)$r['client_id']?></b><br><?php endif; ?>
<strong><?=str_repeat('★',(int)$r['stars'])?> · <?=(int)$r['stars']?>/5</strong><p><?=h($r['body'])?></p>
<?php if($admin): ?><form method="post">
<input type="hidden" name="csrf" value="<?=h(csrfToken())?>">
<input type="hidden" name="item" value="<?=(int)$r['item_id']?>">
<input type="hidden" name="author" value="<?=(int)$r['client_id']?>">
<input type="hidden" name="revision" value="<?=(int)$r['revision']?>">
<button name="state" value="published">Опублікувати</button> <button name="state" value="hidden">Приховати</button></form><?php endif; ?>
</article><?php endforeach; ?></main></html>
