(() => {
  const ratings = JSON.parse(document.currentScript.dataset.ratings);
  for (const button of document.querySelectorAll('article .basket-add[data-id]')) {
    const id = Number(button.dataset.id);
    const score = ratings[id];
    const link = document.createElement('a');
    link.href = '/reviews.php?item=' + id;
    const stars = document.createElement('i');
    stars.setAttribute('aria-hidden', 'true');
    const value = Number(score?.score || 0);
    for (let n = 0; n < 5; n++) {
      const star = document.createElement('i');
      const fill = Math.max(0, Math.min(10, Math.round(value * 10) - n * 10));
      star.className = 'fill-' + fill;
      star.textContent = '★';
      stars.append(star);
    }
    link.append(stars, score
      ? value.toFixed(1).replace('.', ',') + ' / 5 · Відгуки (' + score.total + ')'
      : 'Відгуки (0)');
    link.className = 'obi-rating';
    const card = button.closest('article');
    const title = card.querySelector('h2,h3,h4');
    if (title) title.insertAdjacentElement('afterend', link);
    else card.append(link);
  }
})();
