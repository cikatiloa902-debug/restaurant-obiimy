<?php if (($currentUser['role']??'')==='client'): ?>
<link rel="stylesheet" href="/inbox.css">
<div id="alerts" data-client="<?= (int)$currentUser['user_id'] ?>" data-csrf="<?= h(csrfToken()) ?>">
<button id="ring" aria-label="Сповіщення" aria-controls="letters" aria-expanded="false" type="button">
<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 10a7 7 0 0 1 14 0q0 5 2 7H3q2-2 2-7M10 20q2 3 4 0M12 1v2"/></svg>
<span id="badge" hidden></span></button>
<div id="letters" hidden>
<div class="mailhead">Сповіщення<button type="button" id="dismiss" aria-label="Закрити">×</button></div>
<div id="mailnote" role="status">Завантаження…</div>
<button type="button" id="readall" hidden>Прочитати всі</button>
<div id="mailrows"></div>
<button type="button" id="older" hidden>Показати ще</button>
</div></div>
<script defer src="/inbox.js"></script>
<?php endif; ?>
