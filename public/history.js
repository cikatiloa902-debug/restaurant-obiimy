(() => {
  const list=document.getElementById('tickets');
  const note=document.getElementById('sync');
  let busy=false;
  async function refresh(){
    if(busy || document.hidden) return;
    busy=true;
    try {
      const response=await fetch('/account.php?tab=orders',{cache:'no-store',signal:AbortSignal.timeout(9000)});
      if(response.redirected || response.status===403){location.reload();return;}
      if(!response.ok) throw Error();
      const html=await response.text();
      const template=document.createElement('template');
      template.innerHTML=html;
      const next=template.content.querySelector('#tickets');
      if(!next) throw Error();
      if(next.innerHTML!==list.innerHTML){
        for(const d of list.querySelectorAll('details[open]')){
          const same=next.querySelector('[data-order="'+d.closest('.ticket').dataset.order+'"] details');
          if(same) same.open=true;
        }
        if(next.innerHTML!==list.innerHTML){
          list.replaceChildren(...next.childNodes);
          note.textContent='Замовлення оновлено';
        }
      } else note.textContent='';
    } catch {note.textContent='Оновлення затримується. Повторимо автоматично.';}
    finally {busy=false;}
  }
  setInterval(refresh,15000);
  document.addEventListener('visibilitychange',refresh);
})();
