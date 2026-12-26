<?php
$ratings=query("SELECT item_id,ROUND(AVG(stars),1) score,COUNT(*) total FROM obi_review WHERE state='published' GROUP BY item_id",[])->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
?>
<script defer src="/ratings.js" data-ratings="<?=h(json_encode($ratings))?>"></script>
