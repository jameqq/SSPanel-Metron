(()=>{
 const path=location.pathname.replace(/\/$/,'');
 const nav=[...document.querySelectorAll('#ui_menu a[href^="/admin"]')]
  .filter(a=>a.pathname===path||(a.pathname!=='/admin'&&path.startsWith(a.pathname+'/')))
  .sort((a,b)=>b.pathname.length-a.pathname.length)[0];
 if(nav)nav.setAttribute('aria-current',nav.pathname===path?'page':'location');
 const main=document.querySelector('main.content:not(#admin-dashboard)');
 if(!main)return;

 // Keep existing destinations and handlers. Multi-action floating menus stay intact.
 const create=main.querySelector('.fbtn-container a.fbtn[href="'+path+'/create"]');
 const title=main.querySelector('.content-heading');
 if(create&&title&&create.closest('.fbtn-container').querySelectorAll('a').length===1){
  const bar=create.closest('.fbtn-container');
  title.parentNode.classList.add('ad-top');
  create.className='ad-add';
  create.textContent='＋ 新建';
  title.after(create);
  bar.remove();
 }

 const checks=[...main.querySelectorAll('.checkbox-inline input[id^="checkbox_"]')];
 if(checks.length){
  const first=checks[0].closest('.checkbox-inline');
  const prev=first.previousElementSibling;
  if(prev?.matches('p')&&/^显示表项[：:]?$/.test(prev.textContent.trim()))prev.remove();
  const block=document.createElement('details'),label=document.createElement('summary'),grid=document.createElement('div');
  block.className='ad-columns';
  first.before(block);block.append(label,grid);
  checks.forEach(c=>grid.append(c.closest('.checkbox-inline')));
  const count=()=>{label.textContent='显示列　'+checks.filter(c=>c.checked).length+' / '+checks.length};
  block.addEventListener('change',count);
  window.addEventListener('load',()=>requestAnimationFrame(count));
  count();
 }
 const table=main.querySelector('#table_1');
 if(!table)return;
 function layout(){
  const cell=table.closest('.dt-table > .mdl-cell');
  if(!cell||cell.classList.contains('ad-scroll'))return;
  cell.classList.add('ad-scroll');
  cell.setAttribute('tabindex','0');
  cell.setAttribute('role','region');
  cell.setAttribute('aria-label','数据列表，可横向滚动');
  const search=main.querySelector('#table_1_filter input');
  if(search)search.placeholder='输入关键词';
  const hint=document.createElement('span');
  hint.className='ad-hint';
  hint.textContent='左右滑动查看更多列';
  cell.parentNode.before(hint);
  const measure=()=>{hint.hidden=cell.scrollWidth<=cell.clientWidth+1};
  if(window.ResizeObserver){
   const observer=new ResizeObserver(measure);
   observer.observe(cell);observer.observe(table);
  }
  measure();
 }
 if(window.jQuery)window.jQuery(table).on('init.dt',layout);
 layout();
})();
