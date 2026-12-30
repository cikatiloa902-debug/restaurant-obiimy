(() => {
  const entry = document.currentScript?.hasAttribute('data-entry');
  const clock = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Europe/Kyiv', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
  });
  function refresh() {
    const time = clock.format(new Date());
    const hour = Number(time.slice(0, 2));
    const period = hour < 5 || hour >= 22 ? 'night' :
      hour < 11 ? 'morning' : hour < 17 ? 'day' : 'evening';
    if (entry) {
      document.documentElement.dataset.room = period;
      return;
    }
    document.querySelector('.ohall').dataset.period = period;
    if (document.querySelector(".catalog")) document.body.dataset.room = period;
    document.querySelector('#kyiv').textContent = 'Київ · ' + time;
    document.querySelector('#offer').textContent =
      hour >= 5 && hour < 11 ? 'Комплексні сніданки · 05:00–11:00' :
      hour >= 11 && hour < 16 ? 'Комплексні обіди · 11:00–16:00' :
      hour >= 17 && hour < 22 ? 'Вечеря для двох · 17:00–22:00' :
      'Меню доступне цілодобово';
  }
  refresh();
  window.addEventListener('pageshow', refresh);
  setInterval(refresh, 10000);
  document.addEventListener('visibilitychange', refresh);
})();
