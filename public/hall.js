(()=>{
const filters=document.querySelector('.hall .filters');
const menu=document.querySelector('#menu');
let dirty=false;
filters?.addEventListener('input',()=>{
    dirty=true;
    document.querySelector('.hall aside button').disabled=true;
    document.querySelector('.hall .plan').inert=true;
    document.querySelector('.hall aside h2').textContent='Натисніть «Показати»';
});
document.addEventListener('submit',e=>{
    if(e.submitter?.value==='seat'&&!confirm('Підтвердити прибуття гостей? Якщо є страви, замовлення буде передано на кухню.'))e.preventDefault();
    if(e.submitter?.value==='cancel'&&!confirm('Скасувати бронювання та вибрані страви?')) e.preventDefault();
});
const lookup=document.querySelector('#lookup');
const fmt=n=>String(n).padStart(2,'0');
let delta=0;
function syncClock(){
    delta=Number(document.querySelector('#visits').dataset.now)*1000-Date.now();
}
function update(){
    const now=Math.floor((Date.now()+delta)/1000);
    const counts={all:0,waiting:0,seated:0,done:0,cancelled:0};
    let shown=0,history=0;
    const term=lookup?.elements.term.value.trim().toLowerCase().replace(/^№\s*/,'');
    const date=lookup?.elements.date.value;
    const state=lookup?.elements.state.value;
    for(const card of document.querySelectorAll('#visits .visit')){
        const d=card.dataset;
        const wait=['confirmed','pending'].includes(d.state);
        const diff=Number(d.start)-now;
        const late=wait&&diff<0&&diff>-7200;
        const clock=card.querySelector('.countdown');
        if(clock){
            let msg='';
            const seconds=Math.abs(diff);
            const elapsed=[Math.floor(seconds/3600),Math.floor(seconds/60)%60,seconds%60].map(fmt).join(':');
            if(wait) msg=diff>0?'До візиту · '+elapsed:diff<=-7200?'Час візиту минув':lookup?'Очікуємо гостей · '+elapsed:'Час візиту настав';
            if(clock.textContent!==msg)clock.textContent=msg;
        }
        if(!lookup)continue;
        card.classList.toggle('late',late);
        const selected=(!date||date===d.day)&&(!term||(/^\d+$/.test(term)?term===d.seat:d.name.toLowerCase().includes(term)));
        if(selected){
            counts.all++;
            counts[wait?'waiting':d.state]++;
        }
        card.hidden=!(selected&&(state==='all'||state===d.state||(state==='waiting'&&wait)||(state==='late'&&late)));
        if(!card.hidden){shown++;if(['cancelled','done'].includes(d.state))history++;}
    }
    if(lookup){
        for(const b of document.querySelectorAll('[data-count]')){
            b.querySelector('b').textContent=counts[b.dataset.count];
            b.setAttribute('aria-pressed',String(state===b.dataset.count));
        }
        const title=document.querySelector('#visits h2');
        if(title)title.hidden=!history;
        const found=document.querySelector('#found');
        const message=shown?'Показано візитів · '+shown:'За цими умовами візитів немає';
        if(found.textContent!==message)found.textContent=message;
    }
}
if(lookup){
    lookup.onsubmit=e=>e.preventDefault();
    lookup.oninput=update;
    lookup.onreset=()=>setTimeout(update);
    document.querySelectorAll('[data-count]').forEach(b=>b.onclick=()=>{
        lookup.elements.state.value=b.dataset.count;update();
    });
}
syncClock();update();setInterval(update,1000);
if(menu){
    const search=menu.querySelector('[type=search]');
    const category=menu.querySelector('select');
    const selected=menu.querySelector('#chosen');
    const rows=[...menu.querySelectorAll('.choice')];
    let only=false;
    function calculate(){
        let cents=0,count=0,visible=0;
        for(const row of rows){
            const field=row.querySelector('[data-price]');
            const qty=Number(field.value);
            row.hidden=(only&&!qty)||(category.value&&row.dataset.category!==category.value)||
                !row.querySelector('b').textContent.toLowerCase().includes(search.value.toLowerCase().trim());
            if(!row.hidden)visible++;
            row.classList.toggle('picked',qty>0);
            cents+=Math.round(Number(field.dataset.price)*100)*qty;
            count+=qty;
        }
        menu.querySelector('#empty').hidden=visible>0;
        menu.querySelector('output').value='Порцій · '+count+'   /   Разом · '+(cents/100).toFixed(2)+' ₴';
    }
    selected.onclick=()=>{only=!only;selected.setAttribute('aria-pressed',String(only));calculate();};
    menu.addEventListener('click',e=>{
        const b=e.target.closest('[data-step]');
        if(!b)return;
        const field=b.parentElement.querySelector('input');
        field.value=Math.max(0,Math.min(99,Number(field.value)+Number(b.dataset.step)));
        calculate();
    });
    menu.addEventListener('input',calculate);
    calculate();
}
const note=document.createElement('small');
note.setAttribute('aria-live','polite');
document.querySelector('.hall h1').after(note);
let loading=false;
async function refresh(){
    if(loading||document.hidden)return;
    loading=true;
    try{
        const url=new URL(location.href);
        if(filters&&!dirty){for(const [key,val] of new FormData(filters))url.searchParams.set(key,val);}
        const response=await fetch(url,{cache:'no-store',signal:AbortSignal.timeout(10000)});
        if(!response.ok||response.redirected)throw Error();
        const doc=new DOMParser().parseFromString(await response.text(),'text/html');
        const visits=doc.querySelector('#visits');
        if(!visits)throw Error();
        if(filters&&!dirty){
            const plan=document.querySelector('.plan');
            const next=doc.querySelector('.plan');
            if(!next||plan.dataset.selected!==next.dataset.selected){
                document.querySelector('.hall aside button').disabled=true;
                if(next)plan.replaceWith(next);
                throw Error();
            }
            if(plan.innerHTML!==next.innerHTML)plan.replaceWith(next);
        }
        const old=document.querySelector('#visits');
        if(!menu&&!old.contains(document.activeElement)){
            old.replaceWith(visits);
            syncClock();
            update();
        }
        note.textContent='Оновлено о '+new Date().toLocaleTimeString('uk-UA',{timeZone:'Europe/Kyiv'});
    }catch{
        note.textContent='Дані могли змінитися. Оновіть сторінку.';
    }finally{loading=false;}
}
setInterval(refresh,15000);
})();
