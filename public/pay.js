for(const form of document.querySelectorAll('form[data-total]')){
  const update=()=>{
    const due=Number(form.dataset.total)-(form.elements.use?.checked?Number(form.dataset.max):0);
    form.elements.due.value=due;
    form.querySelector('span').textContent=(due/100).toLocaleString('uk-UA',{minimumFractionDigits:2})+' ₴';
  };
  form.addEventListener('change',update);
  update();
}
for(const button of document.querySelectorAll('.receipt button')){
  button.onclick=()=>{
    document.querySelector('.printing')?.classList.remove('printing');
    button.closest('article').classList.add('printing');
    window.print();
  };
}
