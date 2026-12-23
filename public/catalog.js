(() => {
  const menu = document.querySelector('.catalog');
  if (!menu) return;
  const search = menu.querySelector('#find-item');
  const cuisine = menu.querySelector('#cuisine');
  const buttons = menu.querySelectorAll('.choices button');
  // Keep both meal deals together, including after a filter reset.
  const combos = [...buttons].filter(b =>
    ['Комплексні сніданки', 'Комплексні обіди'].includes(b.value));
  if (combos.length) {
    const row = document.createElement('div');
    row.className = 'meal-deals';
    menu.querySelector('.choices').append(row);
    row.append(...combos);
  }
  const cards = [...menu.querySelectorAll('article')];
  let category = '';
  function refresh() {
    const term = search.value.trim().toLowerCase();
    let count = 0;
    for (const card of cards) {
      card.hidden = Boolean((category && card.dataset.category !== category) ||
        (cuisine?.value && card.dataset.cuisine !== cuisine.value) ||
        !card.textContent.toLowerCase().includes(term));
      if (!card.hidden) count++;
    }
    for (const b of buttons) b.setAttribute('aria-pressed', String(b.value === category));
    menu.querySelector('#found').textContent = count ? 'Знайдено · ' + count : 'Збігів немає. Змініть пошук або скиньте фільтри.';
  }
  for (const b of buttons) b.onclick = () => { category = b.value; refresh(); };
  search.oninput = refresh;
  if (cuisine) cuisine.onchange = refresh;
  menu.querySelector('#reset-menu').onclick = () => {
    search.value = category = '';
    if (cuisine) cuisine.value = '';
    refresh();
  };
  refresh();
})();
