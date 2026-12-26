function bindPayments(){
for(const form of document.querySelectorAll('form[data-total]')){
  const update=()=>{
    const due=Number(form.dataset.total)-(form.elements.use?.checked?Number(form.dataset.max):0);
    form.elements.due.value=due;
    form.querySelector('span').textContent=(due/100).toLocaleString('uk-UA',{minimumFractionDigits:2})+' ₴';
  };
  form.addEventListener('change',update);
  update();
}
}
bindPayments();
const el=id=>document.getElementById(id);
const controls=['term','day','kind'].map(el);
function filterBills(){
  const [text,day,kind]=controls.map(x=>x.value.trim().toLowerCase());
  let count=0;
  for(const item of el('receipts').children){
    item.hidden=!!((kind && item.dataset.kind!==kind)||(day && item.dataset.day!==day)||!item.textContent.toLowerCase().includes(text));
    if(!item.hidden) count++;
  }
  el('found').textContent='Знайдено чеків · '+count;
}
controls.forEach(x=>x.oninput=filterBills);
el('clear').onclick=()=>{controls.forEach(x=>x.value='');filterBills()};
filterBills();
let busy=false,printing=false,dirty=false;
el('pending').onchange=()=>dirty=true;
el('pending').onsubmit=()=>dirty=true;
el('receipts').onclick=e=>{
  if(!e.target.closest('button')) return;
  printing=true;
  e.target.closest('article').classList.add('printing');
  window.print();
};
window.addEventListener('afterprint',()=>{
  printing=false;
  document.querySelector('.printing')?.classList.remove('printing');
});
async function syncBills(){
  if(busy||printing||document.hidden)return;
  busy=true;
  try{
    const res=await fetch('/pay.php',{cache:'no-store',signal:AbortSignal.timeout(10000)});
    if(res.redirected||res.status===403){location.replace('/pay.php');return}
    if(!res.ok)throw Error();
    const page=new DOMParser().parseFromString(await res.text(),'text/html');
    const next=page.getElementById('summary');
    if(!next)throw Error();
    if(['user','role'].some(k=>next.dataset[k]!==el('summary').dataset[k])){location.replace('/pay.php');return}
    if(printing)return;
    const pause=dirty||el('pending').contains(document.activeElement);
    for(const id of ['summary','receipts','pending']){
      if(id==='pending'&&pause)continue;
      const html=page.getElementById(id).innerHTML;
      if(el(id).innerHTML===html)continue;
      el(id).innerHTML=html;
      if(id==='pending')bindPayments();
    }
    filterBills();
    el('updated').textContent='Оновлено о '+new Date().toLocaleTimeString('uk-UA',{timeZone:'Europe/Kyiv'})+(pause?' · Оновлення форми призупинено під час вибору.':'');
  }catch{el('updated').textContent='Не вдалося оновити дані. Повторимо за 30 секунд.'}
  finally{busy=false}
}
if(el('summary').dataset.role!=='client')setInterval(syncBills,30000);
