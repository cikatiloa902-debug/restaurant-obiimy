<?php
require_once __DIR__.'/../src/db.php';
require_once __DIR__.'/../src/helpers.php';
require_once __DIR__.'/../src/auth.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
header('Cache-Control: no-store');
$currentUser=currentUser();
if(!in_array($currentUser['role']??'', ['admin','waiter'],true)){http_response_code(403);exit('Доступ заборонено');}
require __DIR__.'/../src/visits.php';
?>
<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Візити | Обійми</title><link rel="stylesheet" href="/obiimy.css"><link rel="stylesheet" href="/hall.css?v=16"></head>
<body class="desk">
<header class="obi"><div class="obar">
<a class="ologo" href="/"><span class="cup" aria-hidden="true"></span>Обійми</a>
<nav><a href="/">До кабінету</a><a href="/visits.php" aria-current="page">Візити</a><a href="/kitchen.php">Кухня</a></nav>
<strong><?= h($currentUser['first_name']) ?> · <?= $currentUser['role']==='admin'?'Адміністратор':'Офіціант' ?></strong>
</div></header>
<main class="hall"><h1>Візити</h1>
<p>Час за Києвом. Коли гості прибули, підтвердьте посадку, щоб передати страви на кухню.</p>
<div id="stats">
<?php foreach(['all'=>'Усього','waiting'=>'Очікуємо гостей','seated'=>'У закладі','done'=>'Завершено','cancelled'=>'Скасовано'] as $code=>$text): ?>
<button type="button" data-count="<?= $code ?>"><b>0</b><?= $text ?></button>
<?php endforeach; ?>
</div>
<form id="lookup">
<label>Клієнт або № столика<input type="search" placeholder="Ім’я, прізвище або номер" name="term"></label>
<label>Дата візиту<input type="date" name="date"></label>
<label>Статус<select name="state"><option value="all">Усі статуси</option><option value="waiting">Очікуємо гостей</option>
<?php foreach($visitLabels as $code=>$text): ?><option value="<?= $code ?>"><?= $text ?></option><?php endforeach; ?>
<option value="late">Час минув</option></select></label>
<button type="reset">Скинути</button></form>
<p id="found" aria-live="polite"></p>
<?php require __DIR__.'/../src/cards.php'; ?>
</main><script src="/hall.js?v=16"></script></body></html>
