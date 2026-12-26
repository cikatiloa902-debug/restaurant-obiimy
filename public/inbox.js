(()=>{
 const by=id=>document.getElementById(id);
 const root=by('alerts'),panel=by('letters'),ring=by('ring'),rows=by('mailrows');
 let limit=10,latest=0,version=0,last='',saving=false;
 function open(show){
   panel.hidden=!show;
   ring.setAttribute('aria-expanded',String(show));
   if(show)load();
 }
 ring.onclick=()=>open(panel.hidden);
 by('dismiss').onclick=()=>{open(false);ring.focus()};
 document.addEventListener('click',e=>{if(!root.contains(e.target))open(false)});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!panel.hidden)by('dismiss').click()});
 function draw(data){
   const n=data.unread;
   by('badge').hidden=!n;
   by('badge').textContent=n>99?'99+':n;
   ring.setAttribute('aria-label','Сповіщення · непрочитаних '+n);
   by('mailnote').textContent=data.total?'Непрочитаних · '+n:'Нових повідомлень поки немає';
   by('readall').hidden=!n;
   by('older').hidden=data.total<=limit||limit>=250;
   latest=data.items[0]?.id||0;
   const key=JSON.stringify(data.items);
   if(key===last)return;
   last=key;
   rows.replaceChildren();
   for(const item of data.items){
     const link=document.createElement('a');
     link.href=item.url;
     if(item.fresh)link.className='fresh';
     for(const part of ['title','text','time']){
       const line=document.createElement('span');
       line.textContent=item[part];
       link.append(line);
     }
     link.onclick=async e=>{
       if(!item.fresh||e.ctrlKey||e.metaKey)return;
       e.preventDefault();
       if(await load('one',item.id))location.assign(item.url);
     };
     rows.append(link);
   }
 }
 async function load(action,id){
   if(saving)return false;
   const serial=++version;
   const opts={cache:'no-store',signal:AbortSignal.timeout(9000)};
   if(action){
     saving=true;
     opts.method='POST';
     opts.body=new URLSearchParams({action,id,csrf:root.dataset.csrf,client:root.dataset.client});
   }
   try{
     const res=await fetch('/inbox.php?limit='+limit,opts);
     if(!res.ok)throw Error();
     const data=await res.json();
     if(serial!==version)return false;
     if(String(data.client)!==root.dataset.client)throw Error();
     draw(data);
     return true;
   }catch{
     if(serial===version){
       last='';rows.replaceChildren();
       by('badge').hidden=by('readall').hidden=by('older').hidden=true;
       by('mailnote').textContent='Не вдалося оновити повідомлення. Оновіть сторінку.';
     }
     return false;
   }finally{if(action)saving=false}
 }
 by('readall').onclick=()=>load('all',latest);
 by('older').onclick=()=>{limit=Math.min(250,limit+20);load()};
 load();
 setInterval(()=>{if(!document.hidden)load()},15000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)load()});
})();
