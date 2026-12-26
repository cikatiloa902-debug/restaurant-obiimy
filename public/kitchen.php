<?php
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
if(!hasRole(['admin','waiter','chef'])) {http_response_code(403);exit('Доступ заборонено');}
$queue=query("SELECT o.order_id,o.order_status,l.qty,l.title,c.created_at FROM `order` o
 JOIN obi_checkout c USING(order_id) JOIN obi_line l USING(order_id)
 WHERE o.order_status IN ('new','preparing') ORDER BY o.order_id,l.item_id")->fetchAll();
?>
<!doctype html><html lang="uk"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Кухня · Обійми</title>
<style>body{background:#042e24;color:#fff3d6;font:18px system-ui;margin:5%}a{color:#ffd87c}section{background:#fff6e4;color:#062e24;border-radius:18px;padding:12px 24px;margin:16px 0}</style>
<h1>Кухня · Обійми</h1><a href="/kitchen.php">Оновити чергу</a>
<?php $prev=null; foreach($queue as $line):
if($prev!==$line['order_id']):
if($prev!==null) echo '</section>';
$prev=$line['order_id']; ?>
<section><h2>№ <?= (int)$prev ?> · <?= $line['order_status']==='new'?'Нове':'Готується' ?></h2>
<?php endif; ?>
<p><?= h($line['title']) ?> × <?= (int)$line['qty'] ?></p>
<?php endforeach; echo $prev===null?'<p>Нових замовлень із кошика немає.</p>':'</section>'; ?>
</html>
