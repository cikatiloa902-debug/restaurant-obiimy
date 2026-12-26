<?php
$saved=query('SELECT i.id,i.title,i.price FROM obi_favorite f JOIN obi_item i ON i.id=f.item_id
 WHERE f.client_id=:uid ORDER BY f.saved_at DESC,i.id',['uid'=>(int)$currentUser['user_id']])->fetchAll(PDO::FETCH_ASSOC);
?>
<link rel="stylesheet" href="/favorites.css">
<script defer src="/favorites.js" data-saved="<?=h(json_encode(array_map('intval',array_column($saved,'id'))))?>" data-token="<?=h(csrfToken())?>"></script>
<div id="save-note" role="status"></div>
