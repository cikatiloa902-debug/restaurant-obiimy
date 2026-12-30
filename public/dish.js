(() => {
  const menu = document.querySelector('.catalog');
  if (!menu) return;
  const modal = document.createElement('dialog');
  modal.id = 'dish-view';
  modal.setAttribute('aria-labelledby','dish-name');
  document.body.append(modal);
  modal.innerHTML = `
    <div class="dish-layout">
      <img alt="" class="dish-hero">
      <button type="button" aria-label="Закрити" class="dish-close" autofocus>×</button>
      <div class="dish-info">
        <small></small><h2 id="dish-name"></h2>
        <article class="dish-rating"></article><p class="dish-meta"></p>
        <div class="dish-parts"></div>
        <p class="dish-hint">Склад та інформацію про алергени уточнюйте у персоналу.</p>
        <div class="dish-row">
          <button type="button" aria-label="Зменшити кількість">−</button>
          <output aria-live="polite"></output>
          <button type="button" aria-label="Збільшити кількість">+</button>
          <strong></strong>
        </div>
        <button type="button" class="dish-buy"></button>
        <button type="button" class="dish-save"></button>
        <div role="status"></div>
      </div>
    </div>`;
  const get = selector => modal.querySelector(selector);
  get('.dish-close').onclick = () => modal.close();
  modal.onclick = e => { if (e.target === modal) modal.close(); };
  function show(card) {
    const add = card.querySelector('.basket-add');
    const heart = card.querySelector('.save-heart');
    const rating = card.querySelector('.obi-rating');
    const buy = get('.dish-buy'), save = get('.dish-save');
    const [minus, plus] = modal.querySelectorAll('.dish-row button');
    const max = 99 - Number(add.dataset.inBasket || 0);
    const money = n => (n / 100).toLocaleString('uk-UA') + ' ₴';
    let qty = Math.min(1,max);
    get('[role=status]').textContent = '';
    get('.dish-hero').onerror = function () { this.onerror = null; this.src = '/obiimy-mark.svg'; };
    get('.dish-hero').src = '/menu/' + add.dataset.id + '.webp';
    get('small').textContent = card.querySelector('small').textContent;
    get('h2').textContent = card.querySelector('h2').textContent;
    get('.dish-rating').replaceChildren(...(rating ? [rating.cloneNode(true)] : []));
    const lines = [...card.querySelectorAll('.details p')].map(n => n.textContent);
    const ids = JSON.parse(card.dataset.components);
    const parts = get('.dish-parts');
    parts.replaceChildren();
    if (ids.length) {
      const names = lines.shift().split(' · ');
      ids.forEach((id,i) => {
        const row = document.createElement('div');
        const img = new Image();
        img.src = '/menu/' + id + '.webp';
        img.alt = '';
        row.append(img,names[i] || '');
        parts.append(row);
      });
    }
    get('.dish-meta').textContent = [card.querySelector('.price span').textContent,
      money(add.dataset.price), ...lines].join(' · ');
    function render() {
      minus.disabled = qty <= 1;
      plus.disabled = qty >= max;
      get('output').textContent = qty;
      get('strong').textContent = money(qty * Number(add.dataset.price));
      buy.disabled = !qty;
      buy.textContent = qty ? 'Додати до кошика' : 'У кошику вже 99 порцій';
    }
    minus.onclick = () => { if(qty>1) qty--; render(); };
    plus.onclick = () => { if(qty<max) qty++; render(); };
    buy.onclick = () => {
      const accepted = !add.dispatchEvent(new CustomEvent('dish-add',{cancelable:true,detail:qty}));
      if (!accepted) {
        get('[role=status]').textContent = 'Оновіть сторінку та перевірте кошик.';
        return;
      }
      modal.close();
      document.querySelector('#basket-open').click();
    };
    save.hidden = !heart;
    if (heart) {
      save.textContent = heart.getAttribute('aria-pressed') === 'true' ? '♥ Видалити з обраного' : '♡ Додати в обране';
      save.onclick = () => { modal.close(); heart.click(); };
    }
    render();
    modal.showModal();
    modal.scrollTop = 0;
  }
  for (const card of menu.querySelectorAll('article')) {
    const title = card.querySelector('h2');
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'dish-title';
    trigger.setAttribute('aria-haspopup','dialog');
    trigger.textContent = title.textContent;
    title.replaceChildren(trigger);
    trigger.onclick = () => show(card);
    const image = card.querySelector('.menu-picture,.dish-photo');
    if (image) image.onclick = () => trigger.click();
  }
})();
