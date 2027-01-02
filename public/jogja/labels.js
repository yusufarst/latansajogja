'use strict';
// Label sheets are temporary. The authenticated controller supplies initial lines and renders every print.
window.JogjaLabels=(()=>{
 const selected=new Set();
 const {body}=Tools;
 const props=boot.page==='labels/create'?boot.props:null;
 const lines=(props?.lines||[]).map(row=>({product:row.product,quantity:String(row.quantity)}));
 const limits=props?.limits;
 const papers={a4:'A4',roll58:'Rol 58 mm',roll80:'Rol 80 mm'};
 const paper=value=>({'58 mm':'roll58','80 mm':'roll80',58:'roll58',80:'roll80'})[value]||'a4';
 let layout=paper(load('personal:device',{}).paper),start='1',factor=1;
 const toLabels=query=>location.assign('/labels'+query);
 const queue=()=>toLabels('');
 function open(x,codes=[]){
  if(!x||!/^[1-9]\d*$/.test(x.id))return;
  if(x.active===false)return tell(x.name+' nonaktif.','warn');
  // Never put a barcode or display name in the print URL. The server resolves the selected product again.
  if(!codes.length&&!x.sku)return tell('Kode barang tidak tersedia.','warn');
  toLabels('?products='+x.id)
 }
 function receipt(doc){
  if(doc.kind!=='Penerimaan'||doc.reversed||doc.inverse||!doc.serverId)return '';
  return h`<a class="btn btn-t" data-action="A-LBL-02" href="/labels?receipt=${doc.serverId}">${icon('print')}Cetak label</a>`
 }
 function selection(key){
  if(key!=='barang')return {};
  return {select:{id:'labels',has:id=>selected.has(String(id))},key:x=>String(x.id),name:x=>x.name}
 }
 function installSelection(){
  const list=$('#md-table');
  if(path[0]!=='barang'||!list){selected.clear();return}
  const actions=document.createElement('div');
  list.before(actions);
  const sync=()=>{
   const items=$$('input[data-sel=labels][data-key]',list),all=$('input[data-sel=labels][data-act=sel-all]',list);
   for(const box of items){
    if(!box.closest('label')){
     const hit=document.createElement('label');
     // This hit area selects the product, independently of the row's detail link.
     hit.className='label-choice';
     hit.addEventListener('click',event=>event.stopPropagation());
     box.before(hit);hit.appendChild(box)
    }
    const x=Warehouse.product(box.dataset.key);
    box.disabled=!x||x.active===false;
    box.checked=!box.disabled&&selected.has(box.dataset.key);
    box.closest('tr').classList.toggle('on',box.checked)
   }
   if(all){const eligible=items.filter(x=>!x.disabled);all.disabled=!eligible.length;all.checked=eligible.length>0&&eligible.every(x=>x.checked);all.indeterminate=!all.checked&&eligible.some(x=>x.checked)}
   actions.innerHTML=selected.size?String(h`<div class="bar" data-test="product-selection"><b data-test="selection-caption" aria-live="polite">${fmt(selected.size)} dipilih</b>
    ${B('Batal','labels-clear',null,'t')}<a class="btn btn-p" data-action="A-LBL-02" href="/labels?products=${[...selected].join(',')}">${icon('print')}Cetak label</a></div>`):''
  };
  list.onchange=e=>{
   const box=e.target;
   if(!box.matches('input[data-sel=labels]'))return;
   const which=box.dataset.key?[box]:$$('input[data-sel=labels][data-key]:enabled',list);
   for(const item of which)if(box.checked)selected.add(item.dataset.key);else selected.delete(item.dataset.key);
   sync()
  };
  on('labels-clear',()=>{selected.clear();sync()});
  new MutationObserver(sync).observe(list,{childList:true});
  sync()
 }
 const printMessage='Label tidak bisa dicetak. Coba lagi atau buka Cetak label dari daftar barang.';
 function print(url){
  $('#print-frame')?.remove();
  const frame=document.createElement('iframe');
  frame.id='print-frame';frame.title='Lembar label';frame.className='sr';frame.tabIndex=-1;frame.setAttribute('aria-hidden','true');
  const focus=()=>{if(!mobile())$('#label-scan')?.focus({preventScroll:true})};
  frame.onload=()=>{
   if(!frame.isConnected)return;
   const doc=frame.contentDocument;
   if(!doc?.body.hasAttribute('data-layout')){
    const reason=doc?$$('[data-test=label-refusal]',doc).map(el=>el.textContent).join(' '):'';
    return tell(reason||printMessage,'bad')
   }
   try{frame.contentWindow.print();focus()}
   catch{modal('Cetak label',h`<p>Buka lembar label lalu pilih Cetak dari peramban.</p>`,h`${closeBtn()}<a class="btn btn-p" href="${url}" target="_blank" rel="noopener">Buka lembar</a>`)}
  };
  frame.onerror=()=>tell(printMessage,'bad');frame.src=url;document.body.appendChild(frame);focus()
 }
 const testLabel=()=>print('/device/test-label?layout='+paper($('#device-options [name=paper]')?.value));
 const barcodeText=x=>x.symbology==='ean13'?'EAN-13 '+x.barcode:x.symbology==='upca'?'UPC-A '+x.barcode:'Code 128';
 function barcode(product){
  for(const code of product.barcodes||[]){
   if(!/^\d{12,13}$/.test(code))continue;
   const digits=Array.from(code,Number).reverse();
   if(digits.reduce((sum,n,i)=>sum+n*(i%2?3:1),0)%10===0)return {symbology:code.length===13?'ean13':'upca',barcode:code}
  }
  return {symbology:'code128',barcode:product.code}
 }
 const total=()=>sum(lines,line=>Number(line.quantity)||0);
 const reason=()=>!lines.length?'Pindai atau pilih barang yang akan diberi label.':
   lines.some(x=>!Number.isInteger(+x.quantity)||+x.quantity<1||+x.quantity>limits.quantity)?'Masukkan jumlah antara 1 dan '+fmt(limits.quantity)+' untuk setiap barang.':
   total()>limits.total?'Jumlah melebihi '+fmt(limits.total)+' label. Cetak dalam beberapa kali.':'';
 const startField=()=>layout==='a4'?field('start','Mulai di label ke',start,{mode:'numeric',limit:3,note:'1–'+limits.cells+' pada lembar pertama.'}):'';
 const countRows=()=>!lines.length?h`<p class="pad muted" data-test="label-empty">Belum ada barang.</p>`:tbl(lines,[
  col('Barang',x=>x.product.name,{head:true,sub:x=>x.product.code}),
  col('Barcode',x=>h`<span data-test="label-symbology">${barcodeText(x.product)}</span>`),
  col('Jumlah',x=>h`<input class="in sc-qty" aria-label="Jumlah label ${x.product.name}" inputmode="numeric" autocomplete="off" data-label-count="${x.product.id}" value="${x.quantity}">`,{w:'110px'}),
  col('',x=>IB('trash','Hapus '+x.product.name,'label-drop',{data:{id:x.product.id}}),{acts:true,w:'52px'})
 ],{caption:'Barang yang akan dicetak',key:x=>String(x.product.id)});
 function screen(){
  if(!props)return denied();
  return page('Cetak label',h`${head('Cetak label',{crumb:crumb([['Stok','#stok'],['Cetak label']])})}
  ${body(
   props.skipped?.length?banner('warn','Barang nonaktif tidak dicetak',props.skipped.join(', ')):'',
   card('Kertas',h`<div class="fg fg-a"><fieldset class="fld"><legend class="flab">Ukuran kertas</legend><div class="row-w">${Object.entries(papers).map(([id,title])=>h`<label class="checkline"><input type="radio" name="layout" value="${id}"${at({checked:id===layout})}>${title}</label>`)}</div></fieldset>
   <div id="label-start">${startField()}</div></div>`),
   card(props.record?'Barang dari '+props.record.number:'Barang',h`<div class="stack">
   <div class="row-w"><label class="find grow">${icon('scan')}<input id="label-scan" class="in" type="search" data-scan-field placeholder="Pindai kode atau cari barang" aria-label="Pindai kode atau cari barang" autocomplete="off" maxlength="64"></label><span id="label-factor"></span></div>
   <div id="label-search"></div><div id="label-unknown"></div>
   <span class="small muted" role="status" aria-live="polite" data-test="scan-live"></span><div id="label-lines">${countRows()}</div>
   <p data-test="label-disabled-reason" class="muted small"></p></div>`),
   h`<div class="v3-actions row-w"><b class="grow" data-test="label-summary" aria-live="polite"></b>
   ${B('Cetak label','label-print','print','p',{data:{action:'A-LBL-01'},disabled:!!reason()})}</div>`
  )}`,'stok')
 }
 function update(redraw=false){
  if(!$('#label-lines'))return;
  if(redraw)$('#label-lines').innerHTML=String(countRows());
  $('[data-test=label-summary]').textContent=fmt(lines.length)+' barang · '+fmt(total())+' label';
  $('[data-test=label-disabled-reason]').textContent=reason();
  $('[data-act=label-print]').disabled=!!reason();
  $('#label-factor').innerHTML=factor>1?String(h`<button class="btn" data-test="scan-multiplier" data-act="label-reset" type="button" aria-label="Batalkan pengali">×${factor} ${icon('x')}</button>`):''
 }
 on('label-print',()=>{
  if(!props||reason())return;
  const items=lines.map(x=>x.product.id+':'+x.quantity).join(',');
  print('/labels/print?layout='+layout+(layout==='a4'?'&start='+(+start||1):'')+'&items='+items)
 });
 on('label-reset',()=>{factor=1;update();$('#label-scan').focus()});
 on('label-drop',(_,d)=>{const i=lines.findIndex(x=>String(x.product.id)===d.id);if(i!==-1)lines.splice(i,1);update(true)});

 function installScanner(){
  const scan=$('#label-scan');if(!scan)return;
  const search=$('#label-search'),unknown=$('#label-unknown'),status=$('[data-test=scan-live]');
  let debounce=0,sequence=0,last='',stamp=0,chain=Promise.resolve(),matches=[],burst=0,prev=0,idle=0;
  const refocus=()=>{if(!mobile())scan.focus({preventScroll:true})};
  const resetSearch=()=>{clearTimeout(debounce);clearTimeout(idle);sequence++;matches=[];search.replaceChildren();unknown.replaceChildren()};
  function announce(message){status.textContent=message}
  function add(product,n){
   if(!product.is_active)return announce(product.name+' nonaktif.');
   const prior=lines.find(x=>x.product.id===product.id),quantity=Math.min(limits.quantity,Number(prior?.quantity||0)+n);
   if(prior)prior.quantity=String(quantity);
   else lines.push({product:{...product,...barcode(product)},quantity:String(quantity)});
   announce(product.name+', jumlah '+fmt(quantity));update(true);refocus()
  }
  function showUnknown(code){
   unknown.innerHTML=String(h`<section class="grp" data-test="unknown-code-panel" aria-label="Kode belum dikenal"><div class="row"><b class="grow">Kode belum dikenal</b><button class="ib" data-test="unknown-close" type="button" aria-label="Tutup">${icon('x')}</button></div>
    <p class="clip" title="${code}">${code}</p><p>Tidak ada yang dibuat otomatis.</p>
    <div class="row-w">${B('Tambah barang baru','label-new-master','plus','',{disabled:LJ.ro(),data:{code}})}
    ${B('Tautkan ke barang','master-attach','link','',{disabled:LJ.ro(),data:{code}})}
    <button class="btn" type="button" data-manual>Cari manual</button></div></section>`);
   $('[data-test=unknown-close]',unknown).onclick=$('[data-manual]',unknown).onclick=()=>{unknown.replaceChildren();scan.focus()}
  }
  const lookup=(key,value)=>Bridge.request('GET','/products/lookup?'+key+'='+encodeURIComponent(value));
  const fail=()=>announce('Pencarian belum selesai. Periksa koneksi lalu coba lagi.');
  function submitScan(){
   const code=scan.value.trim();
   if(!code)return;
   resetSearch();scan.value='';burst=0;
   const now=performance.now();if(last===code&&now-stamp<350)return;
   stamp=now;last=code;
   const n=factor;factor=1;update();
   chain=chain.then(async()=>{
    const {match}=await lookup('code',code);
    if(!scan.isConnected)return;
    if(match)add(match,n);else{announce('Kode belum dikenal.');showUnknown(code)}
   }).catch(()=>{if(scan.isConnected){if(!scan.value){scan.value=code;factor=n;update()}last='';fail()}})
  }
  scan.oninput=()=>{
   resetSearch();
   const q=scan.value.trim(),m=q.match(/^(\d{1,4})\*$/);
   if(m){
    factor=Math.min(limits.quantity,Number(m[1]))||1;scan.value='';burst=0;
    announce(+m[1]?'Jumlah berikutnya '+fmt(factor):'Jumlah tidak valid.');update();return
   }
   if(q.length<2)return;
   if(burst>=5)idle=setTimeout(submitScan,100);
   const ticket=sequence;
   debounce=setTimeout(async()=>{
    try{
     const data=await lookup('q',q);
     if(ticket!==sequence||!scan.isConnected)return;
     matches=data.results;
     search.innerHTML=String(matches.length?h`<ul class="rws">${matches.map((p,i)=>h`<li><button type="button" class="rw" data-result="${i}"><span class="grow">${p.name}<small>${p.code}</small></span>${icon('plus')}</button></li>`)}</ul>`:empty('Barang tidak ditemukan','Ubah pencarian atau tekan Enter untuk memeriksa kode.'))
    }catch{if(ticket===sequence)fail()}
   },240)
  };
  search.onclick=e=>{
   const button=e.target.closest('[data-result]');if(!button)return;
   const product=matches[Number(button.dataset.result)],n=factor;factor=1;scan.value='';resetSearch();add(product,n)
  };
  scan.onkeydown=e=>{
   if(e.isComposing||e.altKey||e.ctrlKey||e.metaKey)return;
   if(e.key==='Escape'){resetSearch();scan.value='';factor=1;update();return}
   if(e.key==='Enter'||(e.key==='Tab'&&burst>=5&&scan.value)){
    e.preventDefault();e.stopPropagation();submitScan();return
   }
   if(e.key.length===1){const now=performance.now();burst=now-prev<40?burst+1:1;prev=now}
  };
  $('#label-lines').oninput=e=>{
   const el=e.target;if(!el.dataset.labelCount)return;
   const x=lines.find(row=>String(row.product.id)===el.dataset.labelCount);
   const digits=el.value.replace(/\D/g,'').replace(/^0+/,'');
   x.quantity=el.value=digits?String(Math.min(+digits,limits.quantity)):'';update()
  };
  $('#label-start').oninput=e=>{
   const v=e.target.value.replace(/\D/g,'').replace(/^0+/,'');
   start=e.target.value=v?String(Math.min(+v,limits.cells)):''
  };
  $('#label-start').onfocusout=e=>{if(!start)start=e.target.value='1'};
  for(const radio of $$('[name=layout]'))radio.onchange=()=>{layout=radio.value;$('#label-start').innerHTML=String(startField());update()};
  update();refocus()
 }
 function install(){
  AppData.register('label',screen);
  AppData.steps.push(()=>{installSelection();installScanner()});
  document.addEventListener('keydown',e=>{
   if(e.defaultPrevented||path[0]!=='label'||topDlg()||dropdown||e.altKey||e.ctrlKey||e.metaKey||e.key.length!==1||e.target.closest('input,select,textarea,[contenteditable=true]'))return;
   $('#label-scan')?.focus({preventScroll:true})
  })
 }
 install();
 return {open,queue,receipt,selection,testLabel}
})();
