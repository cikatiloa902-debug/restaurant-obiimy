(() => {
  const queue = document.getElementById('queue');
  const sync = document.getElementById('sync');
  let snapshot = queue.innerHTML;
  let offset = Number(queue.dataset.now)*1000 - Date.now();
  let busy = false, sending = false;
  function elapsed(seconds) {
    const n = Math.max(0, Math.floor(seconds));
    return [Math.floor(n/3600), Math.floor(n/60)%60, n%60]
      .map(v => String(v).padStart(2,'0')).join(':');
  }
  function tick() {
    const now = (Date.now()+offset)/1000;
    for (const el of queue.querySelectorAll('[data-start]')) {
      el.textContent = elapsed(now-Number(el.dataset.start));
    }
  }
  async function refresh() {
    if (document.hidden || busy || sending) return;
    busy = true;
    try {
      const response = await fetch('/kitchen.php',{cache:'no-store',signal:AbortSignal.timeout(8000)});
      if (response.redirected || response.status===403) {
        location.reload();
        return;
      }
      if (!response.ok) throw Error();
      const doc = new DOMParser().parseFromString(await response.text(),'text/html');
      const next = doc.getElementById('queue');
      if (!next) throw Error();
      if (sending) return;
      offset = Number(next.dataset.now)*1000 - Date.now();
      if (snapshot!==next.innerHTML) {
        const focus = document.activeElement.id;
        snapshot = next.innerHTML;
        queue.replaceChildren(...next.childNodes);
        if (focus) document.getElementById(focus)?.focus({preventScroll:true});
      }
      tick();
      sync.textContent='Оновлено о '+new Date(Date.now()+offset).toLocaleTimeString('uk-UA',{timeZone:'Europe/Kyiv'});
    } catch {
      sync.textContent='Черга не оновилась. Повторимо за 10 с.';
    } finally { busy=false; }
  }
  queue.addEventListener('submit', e => {
    if (sending) e.preventDefault();
    sending=true;
  });
  window.addEventListener('pageshow',e=>{sending=false;if(e.persisted) refresh();});
  document.addEventListener('visibilitychange',refresh);
  tick();
  setInterval(tick,1000);
  setInterval(refresh,10000);
})();
