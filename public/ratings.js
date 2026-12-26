(() => {
  const ratings = JSON.parse(document.currentScript.dataset.ratings);
  for (const button of document.querySelectorAll('article .basket-add[data-id]')) {
    const id = Number(button.dataset.id);
    const score = ratings[id];
    const link = document.createElement('a');
    link.href = '/reviews.php?item=' + id;
    link.textContent = score
      ? '★ ' + String(score.score).replace('.', ',') + ' / 5 · Відгуки (' + score.total + ')'
      : '☆ Відгуки (0)';
    link.className = 'obi-rating';
    const card = button.closest('article');
    const title = card.querySelector('h2,h3,h4');
    if (title) title.insertAdjacentElement('afterend', link);
    else card.append(link);
  }
})();
