(() => {
  const open = document.querySelector('#basket-open');
  if (!open) return;
  const key = 'obiimy:' + open.dataset.key;
  let items = [];
  try { items = JSON.parse(sessionStorage.getItem(key)) || []; } catch {}
  const dialog = document.createElement('dialog');
  dialog.id = 'basket';
  dialog.setAttribute('aria-labelledby','basket-title');
  document.body.append(dialog);
  const money = value => (value/100).toLocaleString('uk-UA')+' ₴';
  const count = () => items.reduce((n,i)=>n+i.qty,0);
  const total = () => money(items.reduce((n,i)=>n+i.qty*i.price,0));
  const modes = {
    'У закладі':['Номер столика','Кількість гостей'],
    'Самовивіз':['Ім’я','Телефон','Час отримання'],
    'Доставка':['Ім’я','Телефон','Вулиця','Будинок','Квартира','Коментар кур’єру']
  };
  const values = {};
  let lastToken, lastSignature;
  function el(parent,tag,text,click) {
    const node = document.createElement(tag);
    node.textContent = text;
    if (click) { node.type='button'; node.onclick=click; }
    parent.append(node);
    return node;
  }
  function page(title,back) {
    dialog.replaceChildren();
    el(dialog,'button','×',()=>dialog.close()).setAttribute('aria-label','Закрити');
    if(back) el(dialog,'button','‹ Назад',back);
    const h=el(dialog,'h2',title);
    h.id='basket-title';
    h.tabIndex=-1;
    if(!dialog.open) dialog.showModal();
    h.focus();
    dialog.scrollTop=0;
  }
  function update() {
    open.textContent='Кошик · '+count();
    try { sessionStorage.setItem(key,JSON.stringify(items)); }
    catch { open.title='Кошик доступний лише на цій сторінці'; }
    for(const b of document.querySelectorAll('.basket-add')) {
      const item=items.find(i=>i.id===b.dataset.id);
      b.dataset.inBasket=String(item?.qty || 0);
      b.dataset.label=item?'У кошику · '+item.qty+'  +':'＋ До кошика';
      b.disabled=item?.qty>=99;
    }
  }
  function cart() {
    page('Ваш кошик');
    if(!items.length) el(dialog,'p','Кошик порожній');
    for(const i of items) {
      const row=el(dialog,'div','');
      const pic=el(row,'img','');
      pic.onerror = () => { pic.onerror = null; pic.src = '/obiimy-mark.svg'; };
      pic.src='/menu/'+encodeURIComponent(i.id)+'.webp';
      pic.alt='';
      el(row,'strong',i.name);
      el(row,'p',money(i.price)+' / порція');
      function change(q) {
        const y=dialog.scrollTop;
        i.qty=q;
        items=items.filter(x=>x.qty>0);
        update(); cart(); dialog.scrollTop=y;
      }
      el(row,'button','−',()=>change(i.qty-1)).setAttribute('aria-label','Зменшити — '+i.name);
      el(row,'span',' '+i.qty+' ');
      el(row,'button','+',()=>change(i.qty+1)).disabled=i.qty>=99;
      el(row,'b',money(i.qty*i.price));
      el(row,'button','Видалити',()=>change(0)).className='remove';
    }
    if(items.length) {
      el(dialog,'h3','Разом · '+total());
      el(dialog,'button','Оформити замовлення',choose).className='primary';
    }
    el(dialog,'button','Продовжити вибір',()=>dialog.close());
  }
  function choose() {
    page('Як отримати замовлення?',cart);
    for(const m of Object.keys(modes)) el(dialog,'button',m,()=>details(m)).className='option';
  }
  function details(m) {
    page(m,choose);
    if(m==='Доставка') el(dialog,'strong','Кур’єр ресторану «Обійми»');
    const form=el(dialog,'form','');
    const inputs=modes[m].map(label=>{
      const field=el(form,'label',label);
      const input=el(field,'input','');
      input.required=!['Квартира','Коментар кур’єру'].includes(label);
      input.type=m==='У закладі'?'number':label==='Телефон'?'tel':label==='Час отримання'?'time':'text';
      if(input.type==='number') input.min='1';
      if(input.type==='tel') input.pattern='[+]?[0-9]{9,15}';
      if(input.type==='tel') input.placeholder='+380XXXXXXXXX';
      input.maxLength=150;
      input.value=values[label]||'';
      input.oninput=()=>{values[label]=input.value;input.setCustomValidity('');};
      return input;
    });
    if (m === 'У закладі') {
      const [table, guests] = inputs;
      const capacities = JSON.parse(document.querySelector('script[data-capacities]').dataset.capacities);
      const hint = el(form, 'small', '');
      hint.setAttribute('aria-live', 'polite');
      function validateSeats() {
        const limit = capacities[table.valueAsNumber];
        const error = limit && guests.valueAsNumber > limit
          ? 'Забагато гостей. Змініть столик або кількість гостей.' : '';
        table.setCustomValidity(table.value && !limit ? 'Оберіть столик від 1 до 16.' : '');
        guests.setCustomValidity(error);
        hint.textContent = limit
          ? 'Кількість місць за столиком — ' + limit + '. ' + error
          : 'Столики № 1–4 мають 2 місця, № 5–16 — 4 місця.';
      }
      form.addEventListener('input', validateSeats);
      validateSeats();
    }
    el(form,'button','Перевірити замовлення').className='primary';
    form.onsubmit=e=>{
      e.preventDefault();
      for(const input of inputs) if(input.required&&!input.value.trim()){
        input.setCustomValidity('Заповніть поле'); input.reportValidity(); return;
      }
      page('Перевірка замовлення',()=>details(m));
      el(dialog,'h3',m);
      modes[m].forEach((label,j)=>{if(inputs[j].value) el(dialog,'p',label+': '+inputs[j].value);});
      for(const i of items) el(dialog,'p',i.name+' × '+i.qty+' — '+money(i.price*i.qty));
      el(dialog,'h3','Сума за страви й напої · '+total());
      if(m==='Доставка') el(dialog,'p','Доставка кур’єром ресторану. Вартість доставки не включено. Оплата при отриманні.');
      const message=el(dialog,'p','');
      message.setAttribute('role','status');
      const payload={
        mode:m,fields:JSON.stringify(inputs.map(x=>x.value.trim())),
        items:JSON.stringify(items.map(({id,qty,price})=>({id,qty,price})))
      };
      const signature=JSON.stringify(payload);
      if(lastSignature!==signature){
        lastToken=crypto.randomUUID();
        lastSignature=signature;
      }
      const submit=el(dialog,'button','Підтвердити замовлення',async()=>{
        const controls=[...dialog.querySelectorAll('button')];
        controls.forEach(x=>x.disabled=true);
        dialog.oncancel=e=>e.preventDefault();
        message.textContent='Надсилаємо…';
        try {
          const res=await fetch('/checkout.php',{
            method:'POST',
            body:new URLSearchParams({...payload,request:lastToken,csrf:document.querySelector('script[data-csrf]').dataset.csrf}),
            signal:AbortSignal.timeout(20000)
          });
          const result=await res.json();
          if(!res.ok){message.textContent=String(result);return;}
          if(!Number.isSafeInteger(result)||result<1) throw Error();
          items=[];
          lastSignature='';
          Object.keys(values).forEach(k=>delete values[k]);
          update();
          page('Замовлення № '+result);
          el(dialog,'p','Замовлення прийнято. Статус — Нове.');
          el(dialog,'button','Мої замовлення',()=>location.assign('/account.php?tab=orders')).className='primary';
        } catch {
          message.textContent='Не вдалося отримати відповідь. Перевірте «Мої замовлення» перед повторною спробою.';
        } finally {
          controls.forEach(x=>x.disabled=false);
          dialog.oncancel=null;
        }
      });
      submit.className='primary';
      el(dialog,'button','До кошика',cart).className='primary';
    };
  }
  open.onclick=cart;
  const tickets = document.getElementById('tickets');
  let repeating = false;
  tickets?.addEventListener('click', async event => {
    const button = event.target.closest('.repeat-order');
    if (!button || repeating || dialog.open) return;
    const order = button.closest('[data-order]').dataset.order;
    repeating = true;
    button.disabled = true;
    try {
      const response = await fetch('/repeat.php', {
        method:'POST',
        body:new URLSearchParams({order,csrf:document.querySelector('script[data-csrf]').dataset.csrf}),
        signal:AbortSignal.timeout(12000)
      });
      if (!response.ok) throw Error();
      const {items:lines,notes} = await response.json();
      if (dialog.open) return;
      if (!lines.length) {
        alert(['Зараз немає доступних позицій.',...notes].join('\n'));
        return;
      }
      const next = items.map(i=>({...i}));
      for (const line of lines) {
        const same = next.find(i=>i.id===line.id);
        if (same) {
          if (same.price!==line.price) notes.push(line.name+' — ціну оновлено для всіх порцій.');
          Object.assign(same,line,{qty:same.qty+line.qty});
        } else next.push(line);
      }
      if (next.length>191 || next.some(i=>i.qty>99)) {
        alert('Кошик не змінено. Ліміт — 99 порцій однієї позиції та 191 різна позиція.');
        return;
      }
      if (items.length || notes.length) {
        const sum = money(next.reduce((n,i)=>n+i.price*i.qty,0));
        const prompt = [items.length?'У кошику вже є позиції. Кількість однакових страв додасться.':'',
          ...notes,'Додати доступні позиції із замовлення № '+order+'? Разом у кошику: '+sum];
        if (!confirm(prompt.filter(Boolean).join('\n'))) return;
      }
      items=next;
      update();
      cart();
    } catch {
      alert('Не вдалося повторити замовлення. Перевірте кошик і оновіть сторінку.');
    } finally {
      button.disabled=false;
      repeating=false;
    }
  });
  function addPortions(b, qty) {
    const id=b.dataset.id;
    const current=items.find(i=>i.id===id);
    if (!Number.isInteger(qty) || qty < 1 || (current?.qty || 0) + qty > 99) return false;
    if(current) current.qty+=qty;
    else items.push({id,name:b.closest('article').querySelector('h2').textContent,price:Number(b.dataset.price),qty});
    update();
    return true;
  }
  for (const b of document.querySelectorAll('.basket-add')) {
    b.onclick = () => addPortions(b, 1);
    b.addEventListener('dish-add', event => {
      if (addPortions(b, event.detail)) event.preventDefault();
    });
  }
  update();
})();
