(() => {
  const cfg = document.currentScript.dataset;
  let saved = new Set(JSON.parse(cfg.saved));
  const link = document.querySelector('.obar a[href="/profile.php?tab=favorites"]');
  const note = document.getElementById('save-note');
  let busy = false, timer;
  function announce(text) {
    clearTimeout(timer);
    note.textContent = text;
    timer = setTimeout(() => note.textContent = '', 3500);
  }
  function render() {
    if (link) link.textContent = '♡ Обране · ' + saved.size;
    for (const heart of document.querySelectorAll('.save-heart')) {
      const on = saved.has(Number(heart.dataset.item));
      heart.textContent = on ? '♥' : '♡';
      heart.setAttribute('aria-pressed', String(on));
      heart.title = on ? 'Видалити з обраного' : 'Додати в обране';
    }
    const empty = document.getElementById('saved-empty');
    if (empty) empty.hidden = !!document.querySelector('#saved-list article');
  }
  for (const add of document.querySelectorAll('article .basket-add[data-id]')) {
    const card = add.closest('article');
    const id = Number(add.dataset.id);
    card.classList.add('save-card');
    const heart = document.createElement('button');
    heart.type = 'button';
    heart.className = 'save-heart';
    heart.dataset.item = id;
    heart.setAttribute('aria-label','Обране — '+card.querySelector('h2').textContent);
    card.append(heart);
    heart.onclick = async event => {
      event.stopPropagation();
      if (busy) return;
      busy = true;
      heart.disabled = true;
      const save = !saved.has(id);
      try {
        const res = await fetch('/favorite.php', {
          method:'POST',
          body:new URLSearchParams({csrf:cfg.token,item:id,save:save?'1':'0'})
        });
        if (!res.ok) throw Error();
        const data = await res.json();
        if (!Array.isArray(data) || data.includes(id)!==save) throw Error();
        saved = new Set(data);
        if (!save && card.closest('#saved-list')) card.remove();
        render();
        announce(save?'Додано в обране':'Видалено з обраного');
      } catch {
        announce('Не вдалося підтвердити зміни. Оновіть сторінку.');
      } finally {
        busy = false;
        heart.disabled = false;
      }
    };
  }
  render();
  window.addEventListener('pageshow', e => { if(e.persisted) location.reload(); });
})();
