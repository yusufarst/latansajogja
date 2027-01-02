'use strict';
// Every mutation is an explicit authenticated request. A redirect is a receipt only after the controller accepts it.
const Bridge=(()=>{
 const J=AppData.project, S=boot.state;
 const endpoint=(p,rest='')=>'/projects/'+p.serverId+rest;
 const companyId=()=>Number(J.company),dollars=x=>Number(x||0),qty=n=>(+n/1000).toFixed(3);
 const signedId=x=>x?.serverId||null,number=x=>x?Number(x):null,day=x=>String(x||'').slice(0,10);
 const bodyFile=x=>x instanceof File?x:x?.file instanceof File?x.file:null;
 const latest=p=>registry.store.records.find(x=>x.serverId===p.serverId);
 const uuid=new Map(),token=k=>{if(!uuid.has(k))uuid.set(k,unique());return uuid.get(k)};
 function checks(data){
  if(!data||typeof data!=='object')return false;
  return data instanceof Blob||Object.values(data).some(checks)
 }
 function makeForm(values){
  const data=new FormData();
  function add(k,x){if(x===undefined)return;if(x instanceof Blob)data.append(k,x);else if(x!==null&&typeof x==='object')Object.entries(x).forEach(([i,v])=>add(k+'['+i+']',v));else data.append(k,x===true?'1':x===false?'0':x??'')}
  Object.entries(values).forEach(([k,x])=>add(k,x));return data
 }
 function fail(message){throw new Error(message)}
 const localPath=p=>typeof p==='string'&&/^\/(?![/\\])/.test(p)&&new URL(p,location.origin).origin===location.origin;
 async function request(method,path,data={},inertia=false){
  if(!localPath(path))fail('Tautan tidak tersedia.');
  const headers={Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':boot.csrf,'X-Jogja-Form':'1'};
  if(inertia){headers['X-Inertia']='true';headers['X-Inertia-Version']=boot.version||''}
  let body;
  if(method!=='GET'){
   if(checks(data)){body=makeForm(data);if(method!=='POST'){body.set('_method',method);method='POST'}}
   else{headers['Content-Type']='application/json';body=JSON.stringify(data)}
  }
  const response=await fetch(path,{method,body,headers,credentials:'same-origin',cache:'no-store',redirect:'error'});
  if(response.status===401||response.status===419){location.replace('/login');fail('Masuk kembali untuk melanjutkan.')}
  if(response.status===423){location.assign('/user/confirm-password');fail('Konfirmasikan kata sandi untuk melanjutkan.')}
  const out=response.status===204?{}:await response.json().catch(()=>null);
  if(!response.ok||out===null||out.toast?.type==='error'){
   const err=Object.values(out?.errors||{}).flat().find(Boolean);
   fail(err||out?.toast?.message||({403:'Anda tidak memiliki akses.',404:'Data sudah tidak tersedia.',409:'Data telah berubah. Muat ulang halaman.',429:'Terlalu banyak permintaan. Coba lagi sebentar.'})[response.status]||'Permintaan gagal. Periksa isian dan coba kembali.')
  }
  return out
 }
 let busy=false;
 async function run(fn){
  if(busy)return false;busy=true;
  const controls=$$('form [type=submit],.doc [data-act=final],.doc [data-act=save-draft]').filter(x=>!x.disabled);
  controls.forEach(b=>b.disabled=true);
  try{return await fn()}catch(e){warn(e.userMessage||(!navigator.onLine?'Periksa koneksi, lalu coba kembali.':e.message==='Failed to fetch'?'Tidak dapat terhubung. Periksa hasil sebelum mencoba kembali.':e.message||'Periksa isian dan coba kembali.'));return false}
  finally{busy=false;controls.forEach(b=>b.disabled=false)}
 }
 function fresh(target=location.hash){
  if(!target)target='#beranda';
  if(target.startsWith('#'))target='/dashboard'+target;
  if(!localPath(target))fail('Tautan tidak tersedia.');
  const next=new URL(target,location.origin);
  if(next.pathname===location.pathname&&next.search===location.search){history.replaceState(null,'',next);location.reload()}else location.assign(next);
 }
 const submit=(method,path,data={},target)=>run(async()=>{
  const out=await request(method,path,data);
  if(out.flash?.initial_password||out.flash?.temporary_password||out.flash?.credential){credentials(out.flash);return}
  fresh(target==='@redirect'?out.redirect:target)
 });
 const logout=()=>run(async()=>{await request('POST','/logout');location.replace('/login')});
 function after(){
  if(boot.flash?.toast?.message)tell(boot.flash.toast.message,boot.flash.toast.type==='error'?'bad':'ok');
 }
 function confirmPassword(fn){
  Tools.form('Konfirmasi akun',field('password','Kata sandi','',{type:'password',required:true,full:true}),async(v,d)=>{
    await request('POST','/user/confirm-password',{password:v.password});boot.state.confirmed=true;closeDialog(d,true);fn()
  },{label:'Lanjutkan',width:440})
 }
 const taxMode=x=>x==='Sudah termasuk PPN'?'inclusive':x==='Belum termasuk PPN'?'exclusive':'none';
 const itemRows=(items,keep)=>items.map(x=>({...(keep&&x.serverId?{id:x.serverId}:{}),kind:x.service?'service':'goods',name:x.name,
  product_id:number(x.productId||x.itemId),quantity:String(x.n),specification:x.spec||null,unit:x.unit,unit_price:x.price}));
 const match=(xs,s)=>xs?.find(x=>norm(x.name)===norm(s)&&x.active!==false);
 async function party(p){
  let client=match(registry.clients,p.buyer);
  if(!client){
   const made=await request('POST','/clients',{name:p.buyer.trim(),kind:'lainnya'});client={...made.client,active:true,contacts:[],units:[]};registry.clients.push(client);
  }
  const uri='/clients/'+client.id;
  async function resolve(type,name,extra){
   if(!name?.trim())return null;
   let row=match(client[type],name);
   if(!row){await request('POST',uri+'/'+type,{name:name.trim(),...extra});const fresh=await request('GET',uri);client[type]=fresh.data[type];row=match(client[type],name)}
   if(!row)fail('Pilih '+(type==='units'?'unit':'narahubung')+' yang aktif.');return number(row.id)
  }
  const unit=await resolve('units',p.unit,{}),pic=await resolve('contacts',p.pic,{roles:['pic'],client_unit_id:unit});
  return {client_id:number(client.id),client_unit_id:unit,client_contact_id:pic}
 }
 const saveProject=p=>run(async()=>{
  const edit=Boolean(p.serverId),payload={...await party(p),title:p.name,company_id:number(p.scope),channel:norm(p.channel),...(edit?{version:p.version}:{items:itemRows(p.items,false),tax_mode:taxMode(p.tax),client_uuid:token('project')})};
  const out=await request(edit?'PATCH':'POST',edit?endpoint(p):'/projects',payload);
  fresh(edit?'#proyek/'+p.id+'/data':out.redirect)
 });
 const saveItems=(p,items,tax)=>submit('PUT',endpoint(p,'/items'),{version:p.version,tax_mode:taxMode(tax||p.tax),items:itemRows(items,true)},'#proyek/'+p.id+'/data');
 function fields(p,k,e,joint){
  const list=[['date','Tanggal dokumen',{type:'date'}]];
  if(k==='PNW')list.push(['valid','Berlaku sampai',{type:'date'}]);
  if(k==='SJ')list.push(['address','Alamat tujuan',{area:true,required:false}]);
  if(k==='BAPB')list.push(['result','Hasil pemeriksaan',{options:[['','Pilih'],['complete','Baik dan lengkap'],['with_notes','Dengan catatan']]}],['resultNote','Catatan pemeriksaan',{area:true,required:false}]);
  if(k==='KW'||k==='KWP')list.push(['payer','Pembayar',{options:[['client','Klien'],['treasurer','Bendahara']]}]);
  const spec=Docs.spec(k,p.scope);
  for(const f of spec?.fields||[])list.push([f.id,f.name||f.label,{required:f.required,type:f.kind==='date'?'date':f.kind==='number'?'number':'text',area:f.kind==='long',...(f.kind==='choice'?{options:f.options.map(v=>[v,v])}:{})}]);
  if(k!=='LKW')list.push(['body','Isi dokumen',{area:true,limit:2000,required:false}]);return list
 }
 const sourceInvoice=(p,k)=>p.invoices.find(x=>x.id===p.activeInvoice)||p.invoices.find(x=>x.status==='draft')||p.invoices.findLast(x=>x.status==='final');
 async function draftId(p,k){
  if(p.drafts[k]?.serverId)return p.drafts[k].serverId;
  if(k==='LKW')fail('Buat lampiran bersama kuitansi.');
  const out=await request('POST',endpoint(p,'/documents'),{type:k,client_uuid:token('create:'+p.id+k),source_id:sourceInvoice(p,k)?.serverId??null});
  const id=number(out.redirect?.match(/^\/documents\/(\d+)/)?.[1]);
  if(!id)fail('Draf belum tersedia. Periksa sumber dokumen.');
  (p.drafts[k]??={}).serverId=id;return id;
 }
 const saveDraft=(p,k,e,issue=false)=>run(async()=>{
  const id=await draftId(p,k),uri='/documents/'+id;
  const before=(await request('GET',uri,{},true)).props;
  const doc=before.document;if(!doc||doc.status!=='draft')fail('Versi sudah berubah. Muat ulang dokumen.');
  if(e.version&&e.version!==doc.version)fail('Draf diubah pengguna lain. Muat ulang untuk memeriksanya.');
  if(e.serverId&&doc.profile&&(e.templateVersion||1)!==doc.profile.version+1)fail('Templat telah berubah. Muat ulang dan periksa isian.');
  const signer=J.org().signers.find(x=>x.name===e.sign&&x.active);
  const profile=doc.profile;
  const payload={version:doc.version,document_date:e.date,signatory_id:number(signer?.id),notes:e.notes||null,
   ...(k!=='LKW'?{body_override:e.body}:{}),...(k==='PNW'?{validity_date:e.valid||null}:{}),...(k==='SJ'?{address:e.address}:{}),
   ...(k==='BAST'?{show_values:!!e.showValues}:{}),
   ...(k==='BAPB'?{result:e.result||null,result_note:e.resultNote||null}:{}),
   ...(['KW','KWP'].includes(k)?{payer:e.payer||'client'}:{}),
   ...(profile?{profile_version:profile.version,profile_values:Object.fromEntries((profile.settings.fields||[]).map(x=>[x.key,e[x.key]??doc.profile_values?.[x.key]??'']))}:{}),
   ...(['BAST','BAPB'].includes(k)?{scope:Array.isArray(e.scope)?e.scope:doc.fields.scope?.length?doc.fields.scope:(before.scope?.options||[]).filter(t=>!t.disabled).map(t=>t.id)}:{})};
  if(k!=='LKW')await request('PATCH',uri,payload);
  if(issue){
   const saved=(await request('GET',uri,{},true)).props.document;
   e.version=saved.version;e.serverId=id;
   await request('POST',uri+'/finalize',{version:saved.version,client_uuid:token('issue:'+id+'-'+saved.version)})
  }
  fresh(uri)
 });
 const removeDraft=(p,k)=>{const id=p.drafts[k]?.serverId;if(id)return submit('DELETE','/documents/'+id,{},'#proyek/'+p.id);delete p.drafts[k];go(J.url(p))};
 function voidDoc(p,k,reason,source){
  const v=p.versions[k]?.findLast(x=>!x.void&&!x.archived&&(!source||x.sourceId===source));
  if(v)return submit('POST','/documents/'+v.serverId+'/void',{reason},'#proyek/'+p.id)
 }
 const previews=new Map();
 function pages(id,draw){
  const key=String(id);if(previews.has(key))return previews.get(key);
  if(!window.JogjaPdf){window.addEventListener('load',()=>{if(window.JogjaPdf)draw()},{once:true});return null}
  previews.set(key,null);
  window.JogjaPdf.render('/documents/'+id+'/preview').then(data=>{previews.set(key,data);draw()}).catch(()=>{previews.set(key,false);draw()});
  return null
 }
 function waitPDF(id){return h`<div class="stack">${previews.get(String(id))===null?'Memuat PDF…':''}<a class="btn" href="/documents/${id}/preview" target="_blank" rel="noopener">Buka PDF</a></div>`}
 function downloadDocument(p,k,e,final,view=false){
  const id=final?J.version(p,k)?.serverId:e.serverId;
  if(!id||e.dirty)return confirmAction('Simpan draf?','Simpan isian sebelum membuka PDF.','Simpan draf',()=>saveDraft(p,k,e));
  const url='/documents/'+id+(final&&!view?'/download':'/preview');if(!view){location.assign(url);return}
  $('#print-frame')?.remove();
  const frame=document.createElement('iframe');frame.id='print-frame';frame.title='Cetak PDF';frame.hidden=true;frame.setAttribute('aria-hidden','true');
  frame.addEventListener('load',()=>{try{frame.contentWindow.focus();frame.contentWindow.print()}catch{tell('Buka PDF lalu pilih Cetak di peramban.','warn');window.open(url,'_blank','noopener')}},{once:true});
  frame.src=url+'?v='+encodeURIComponent(e.version||id);document.body.append(frame)
 }
 const canShare=()=>{try{return typeof navigator.share==='function'&&navigator.canShare?.({files:[new File(['PDF'],'dokumen.pdf',{type:'application/pdf'})]})===true}catch{return false}};
 const share=()=>run(async()=>{
  const v=J.final&&J.version(J.current,J.code);
  if(!canShare()||!v?.serverId)return;
  const response=await fetch('/documents/'+v.serverId+'/download',{credentials:'same-origin',redirect:'error'});
  if(!response.ok||!response.headers.get('content-type')?.includes('application/pdf'))fail('Unduh berkas dahulu dari dokumen ini.');
  const file=new File([await response.blob()],v.number.replace(/[^a-z0-9.-]/ig,'-')+'.pdf',{type:'application/pdf'});
  if(!navigator.canShare({files:[file]}))fail('Berkas tidak dapat dibagikan. Gunakan Unduh.');
  try{await navigator.share({title:J.titles[J.code],files:[file]})}catch(e){if(e.name!=='AbortError')fail('Berkas tidak dapat dibagikan. Gunakan Unduh.')}
 });
 const batch=(p,mode,rows)=>run(async()=>{
  if(mode==='draft'){for(const x of rows)await draftId(p,x.key)}
  else if(mode==='final'){
   const results=[];
   for(let i=0;i<rows.length;i+=10){
    const documents=rows.slice(i,i+10).map(x=>({id:x.draft.serverId,version:x.draft.version}));
    const out=await request('POST',endpoint(p,'/documents/finalize'),{client_uuid:token('bulk:'+p.id+JSON.stringify(documents)),documents});
    results.push(...out.results)
   }
   const n=results.filter(x=>x.status==='finalized').length,failures=results.filter(x=>x.status==='failed').length,skips=results.length-n-failures;
   closeDialog(topDlg(),true);
   const d=modal('Hasil penerbitan',h`<p role="status">${n} dokumen diterbitkan. ${failures} gagal. ${skips} dilewati.</p>
   <ol class="rws">${results.map(x=>h`<li class="rw" data-result="${x.status}"><div class="grow"><b>${x.label}</b><small>${x.number||x.reason}</small></div>
    <a href="/documents/${x.id}" class="btn t">Buka dokumen</a></li>`)}</ol>`,
   h`${n?h`<a class="btn" href="${endpoint(p,'/documents/zip')}" download>Unduh ZIP</a>`:''}${closeBtn('Tutup')}`);
   d.addEventListener('close',()=>fresh(J.url(p)),{once:true});return
  }
  else{
   if(rows.every(x=>x.final)&&rows.length===Object.keys(p.issued).length){
    const link=document.createElement('a');link.href=endpoint(p,'/documents/zip');link.download='';link.click();closeDialog(topDlg(),true);return
   }
   const files=[];for(const x of rows){const id=x.draft?.serverId||J.version(p,x.key)?.serverId;if(!id)fail('Simpan draf dahulu.');const response=await fetch('/documents/'+id+(x.draft?'/preview':'/download'),{redirect:'error'});if(!response.ok||!response.headers.get('Content-Type')?.includes('pdf'))fail('PDF belum tersedia.');files.push([x.key+'.pdf',new Uint8Array(await response.arrayBuffer())])}
   Tools.download(Tools.zip(files),p.id+'.zip');closeDialog(topDlg(),true);return
  }
  fresh(J.url(p))
 });

 const updatePack=(p,data,dest)=>submit('PUT',endpoint(p,'/document-pack'),{types:[],uploads:[],remember:false,...data},dest);
 const pack=(p,add,drop=null)=>updatePack(p,drop?{change:'remove',key:drop}:{change:'add',append:true,
  types:add.filter(k=>k!=='TAX'),uploads:add.includes('TAX')?['faktur_pajak']:[]},J.url(p));
 const skip=(p,key,reason)=>updatePack(p,{change:'skip',key,reason},J.url(p));
 const shared=(p,values)=>updatePack(p,{change:'shared',shared:values},J.url(p,'data'));


 function protectedRoute(parts){
  if(!isOwner)return false;
  const server={pengguna:'users',perusahaan:'companies',cadangan:'backups'}[parts[1]];
  if(parts[0]!=='pengaturan'||!server)return false;
  const target='/settings/'+server;
  if(location.pathname===target&&(S.confirmed||server==='backups'))return false;
  if(location.pathname===target&&!S.confirmed){confirmPassword(()=>location.reload());return true}
  location.assign(target+location.hash);return true
 }
 function projectChange(p,kind,data,target){
  const url=endpoint(p),post=(uri,x)=>submit('POST',url+uri,x,target);
  if(kind==='status')return post('/'+({Batal:'cancel',Selesai:'complete','Selesai dengan catatan':'complete-with-note'}[data.key]||'reopen'),{reason:data.msg});
  if(kind==='facts'){
   const v=data,person=k=>v[k]?.trim()?{name:v[k],nip:v[k+'Nip']||null,position:v[k+'Post']||null}:null;
   const facts={location:v.location,delivery_period:v.period,fiscal_year:v.year,funding_source:v.source,account_code:v.account,siplah_code:v.sip,siplah_va:v.va,
    request_ref:{number:v.ref,date:v.request},ppk:person('ppk'),receiver:person('receiver'),treasurer:person('treasurer'),
    inspection_team:[person('team'),...(p.projectFacts?.inspection_team||[]).slice(1)].filter(Boolean)};
   return submit('PUT',url+'/facts',{facts,version:p.version},target)
  }
  if(kind==='order')return post('/client-order',{client_order_date:data.date,client_order_number:data.no,
   client_order_kind:({'Surat pesanan':'surat_pesanan',Kontrak:'kontrak',SIPLAH:'pesanan_siplah',PO:'po_klien',SPK:'spk','Persetujuan penawaran':'penawaran_disetujui'})[data.kind],
   quotation_id:data.kind==='Persetujuan penawaran'?J.version(p,'PNW')?.serverId:null,file:data.file});
  if(kind==='attachment'){
   if(!data.file)return warn('Pilih berkas yang akan diunggah.');
   return post('/attachments',{file:data.file,kind:data.key==='TAX'?'faktur_pajak':({'Dokumen klien':'pesanan_klien','Bukti terima':'foto_serah_terima','Bukti pembayaran':'bukti_transfer',HPS:'hps'})[data.kind]||'lainnya',
    reference_date:data.date,reference_number:data.no,invoice_id:data.invoice_id,replace_tax:Boolean(data.replaceTax)})
  }
  if(kind==='delivery'){
   const t=data,old=!t.service&&p.sjDraft,lines=t.lines.map(x=>({project_item_id:p.items[x.i].serverId,quantity:qty(x.q),...t.service?{}:{serial_numbers:x.serial||null,source:x.from}}));
   const shared={lines,notes:t.note,recipient_name:t.recipient,client_uuid:token('delivery:'+p.id+t.service)};
   if(t.service)return post('/handovers',{...shared,date:t.date,photo:t.file});
   return submit(old?'PATCH':'POST',old?'/deliveries/'+old.serverId:url+'/deliveries',{...shared,version:old?.version,send_date:t.date,address:t.address,finalize:false,finalize_uuid:token('send:'+p.id)},target)
  }
  if(kind==='invoice'){
   const t=data,old=t.draft;
   return submit(old?'PATCH':'POST',old?'/invoices/'+old.serverId:url+'/invoices',{client_uuid:token('invoice:'+p.id),version:old?.version,
    bank_account_id:number(t.bank),layout:t.layout==='NOTA'?'nota':'invoice',kind:t.kind==='Penuh'?'full':t.kind==='Per pengiriman'?'per_delivery':'termin',
    delivery_ids:p.deliveries.filter(d=>t.links.includes(d.id)).map(d=>d.serverId),termin_amount:t.kind==='Termin nominal'?t.amount:null,termin_percent:t.kind==='Termin persen'?t.percent:null,
    document_date:t.date,due_date:t.due,notes:t.note},target)
  }
  if(kind==='cost')return post('/costs',{client_uuid:token('cost:'+p.id),cost_date:data.date,description:data.name,amount:+data.value,proof:data.file,
   category:({Pengiriman:'pengiriman',Transportasi:'perjalanan',Administrasi:'biaya_bank',Jasa:'jasa_pihak_ketiga'})[data.category]||'lainnya'});
  return false
 }
 const methodOf=v=>({Transfer:'transfer',Tunai:'tunai','Cek/Giro':'cek_giro','Virtual account':'virtual_account'})[v]||'lainnya';
 const deduction={'PPh 21':'pph_lain','PPh lainnya':'pph_lain','PPh 22':'pph_22','PPh 23':'pph_23','PPh final':'pph_4_2','PPN dipungut':'ppn_dipungut','Fee SIPLAH/marketplace':'fee_marketplace','Biaya bank/admin':'biaya_bank','Pembulatan':'pembulatan','Penghapusan piutang':'penghapusan','Lainnya':'lainnya'};
 function collect(p,t,v,rows,target){
  const payload={client_uuid:token('collect:'+t.id),received_date:v.date,bank_account_id:v.method==='Transfer'?number(v.bank):null,
   method:methodOf(v.method),cash_amount:+v.cash,reference:v.ref||v.note,overpayment_confirmed:Boolean(v.over)};
  if(!p)return submit('POST','/opening-receivables/'+t.serverId+'/collections',{...payload,deduction_amount:rows[0]?.value,deduction_type:deduction[rows[0]?.kind]});
  return submit('POST','/invoices/'+t.serverId+'/payments',{...payload,deductions:rows.map(x=>({type:deduction[x.kind],amount:x.value,reference:x.ref||v.note}))},target)
 }

 function purchase(t,notesOnly=false){
  const p=J.findProject(t.project),supplier=match(registry.store['workspace:'+J.company+':pemasok'],t.supplier);
  if(!supplier)return warn('Pilih pemasok yang aktif.');
  const data={version:t.version,client_uuid:token('purchase'),company_id:companyId(),project_id:p?.serverId,supplier_id:number(supplier.id),order_date:t.date,
   po_title:t.raw?.po_title||'Purchase Order',tax_mode:t.taxMode||t.raw?.tax_mode||'none',notes:t.note,delivery_address:t.raw?.delivery_address,requested_delivery_date:day(t.raw?.requested_delivery_date)||null};
  if(!notesOnly)data.lines=t.lines.map(x=>({name:x.name,unit:x.unit,specification:x.spec||null,into_stock:!!x.stock,unit_price:x.price,quantity:qty(x.q),
   product_id:/^\d+$/.test(x.id)?+x.id:null,project_item_id:x.ref!==''&&x.ref!=null?p?.items[+x.ref]?.serverId:null}));
  return submit(t.serverId?'PATCH':'POST','/purchases'+(t.serverId?'/'+t.serverId:''),data,'@redirect')
 }
 const purchasePayment=(t,v,over)=>submit('POST','/purchases/'+t.serverId+'/payments',{client_uuid:token('paid:'+t.serverId),method:methodOf(v.method),
  amount:+v.value,reference:v.ref,paid_date:v.date,overpayment_confirmed:over},'#pembelian/'+t.id);

 function movement(mode,v,list,p){
  const incoming=mode==='in',details=incoming?{source:v.reason==='Stok awal'?'opening':'no_po',supplier_reference:v.ref||v.note}:
    {reason:({'Untuk proyek':'project',Rusak:'damaged','Pemakaian internal':'own_use',Hilang:'lost',Sampel:'sample'})[v.reason]||'other',note:[v.ref,v.note].filter(Boolean).join(' · '),project_id:p?.serverId};
  const lines=list.map(x=>({product_id:+x.id,quantity:qty(Math.abs(x.q)),unit_cost:x.cost}));
  return submit('POST',incoming?'/stock/receipts':'/stock/issues',{...details,lines,client_uuid:token('stock:'+mode),company_id:companyId(),record_date:v.date},'#stok/mutasi')
 }
 const startCount=v=>run(async()=>{
  const out=await request('POST','/stock/counts',{company_id:companyId(),scope:v.scope,product_ids:v.scope==='selected'?v.ids:undefined,client_uuid:token('count')});
  const id=out.redirect?.match(/^\/stock\/counts\/(\d+)/)?.[1];
  fresh('#stok/hitung'+(id?'/'+id:''))
 });
 const countLine=(c,id,n)=>submit('PUT','/stock/counts/'+c.serverId+'/lines/'+id,{counted_quantity:n===null?null:qty(n)},'#stok/hitung/'+c.id);
 const postCount=c=>submit('POST','/stock/counts/'+c.serverId+'/post',{version:c.version},'#stok/mutasi');


 const typedId=x=>/^[1-9][0-9]*$/.test(String(x));
 const catalogs={barang:'products',pemasok:'suppliers',klien:'clients'};
 function master(key,x,target){
  const rows=key==='barang'?registry.store['workspace:goods']:registry.store['workspace:'+J.company+':'+key];
  const prev=rows.find(y=>x.id===y.id&&(!y.org||y.org===J.company)),uri='/'+catalogs[key]+(prev?'/'+x.id:'');
  if(prev&&x.active!==prev.active)return submit('POST',uri+(x.active?'/activate':'/deactivate'));
  const data={name:x.name,version:prev?.version};
  if(key==='barang')Object.assign(data,{kind:x.service?'service':'goods',unit:x.unit,default_price:x.price,track_stock:x.track,code:x.sku,
    specification:x.spec,barcodes:[x.bc,...(x.codes||[])].filter(Boolean),photo:bodyFile(x.image),remove_photo:!!prev?.photo&&!x.image});
  else{
   Object.assign(data,{city:x.city,address:x.address,phone:x.phone,npwp:x.npwp,notes:x.note,email:x.email});
   if(key==='pemasok')data.contact_name=x.contact;
   else data.kind=x.kind==='Pribadi'?'perorangan':norm(x.kind)||'lainnya'
  }
  return submit(prev?'PATCH':'POST',uri,data,target)
 }
 function unit(parent,group,x){
  const edit=typedId(x.id);
  const data=group==='units'?{address:x.address,city:x.city}:{position:x.post,phone:x.phone,nip:x.nip,email:x.email,roles:x.tags.map(v=>norm(v)),client_unit_id:number(parent.units?.find(y=>y.name===x.unit)?.id)};
  return submit(edit?'PATCH':'POST','/clients/'+parent.id+'/'+group+(edit?'/'+x.id:''),{...data,name:x.name,is_active:x.active})
 }
 function company(k,x){
  const c=J.companies[k],uri='/settings/companies'+(c?'/'+k:''),dest='#pengaturan/perusahaan'+(c?'/'+k:'');
  const save=(part,data,update=false)=>submit(update?'PATCH':'POST',uri+part,data,dest);
  if(x.active!=null)return save(x.active?'/activate':'/deactivate',{});
  if(x.signers||x.banks){
   const b=!!x.banks,t=(x.banks||x.signers).at(-1),edit=typedId(t.id);
   const fields=b?{account_number:t.number,account_holder:t.holder,bank_name:t.name,branch:c.banks.find(y=>y.id===t.id)?.branch}:
    {name:t.name,position:t.post,default_for_types:t.keys.filter(y=>!['LKW','ORDER','RCV','TAX'].includes(y))};
   return save((b?'/bank-accounts':'/signatories')+(edit?'/'+t.id:''),{...fields,is_active:t.active,is_default:t.main},edit)
  }
  if(x.taxes){
   const t=x.taxes.at(-1);return save('/tax-settings',{effective_from:t.start,is_pkp:t.pkp,ppn_rate:t.rate,dpp_numerator:t.numer,dpp_denominator:t.denom,rounding:t.down?'down':'half_up'})
  }
  if(x.logo)return save('/logo',{logo:x.logo.file});
  if(x.docs){const doc=x.docs[0];return save('/files',{kind:({NPWP:'npwp',NIB:'nib'})[doc.kind]||'dokumen_perusahaan',file:doc.file})}
  if(x.days!=null)return submit('PUT',uri+'/document-texts',{version:c.version,payment_terms_text:x.terms,due_days:x.days,quotation_validity_days:x.valid,po_title:x.po,stock_negative_allowed:x.negative},dest);
  return save('',{legal_name:x.name,code:x.code,legal_form:x.legalForm||c?.legalForm,address:x.office,city:x.city||c?.city,nib:c?.nib,npwp:x.npwp,phone:x.phone,email:x.email,version:c?.version,
   initial_signatory:c?undefined:x.signer,initial_position:c?undefined:x.post},!!c)
 }
 const staff=(x,id)=>submit(id?'PATCH':'POST','/settings/users'+(id?'/'+id:''),{name:x.name,email:x.email,version:x.version,company_ids:x.grants.map(Number),
   can_purchases:!!x.purchases,can_profit:!!x.profit,can_reports:!!x.reports,can_import:!!x.import,can_stock_adjust:!!x.adjust},'/settings/users#pengaturan/pengguna');
 const staffAction=(x,op)=>submit('POST','/settings/users/'+x.id+'/'+(({two:'two-factor-reset',reset:'password-reset'})[op]||(x.active?'deactivate':'activate')),{},'/settings/users#pengaturan/pengguna');
 function credentials(data){
  const c=data.temporary_password||data.initial_password||data.credential;
  const prior=topDlg();
 if(prior){$('form',prior)?.reset();closeDialog(prior,true)}
 const dlg=modal('Kata sandi sementara',h`<p>Sampaikan secara pribadi kepada ${c.name}. Kata sandi hanya tampil sekali.</p><p><code data-test="temporary-password">${c.password}</code></p>`,closeBtn('Tutup'));
  dlg.addEventListener('close',()=>{dlg.replaceChildren();fresh('/settings/users#pengaturan/pengguna')},{once:true})
 }
 function importData(key){
 if(!AppData.authorized('import')||!catalogs[key])return;
 const kind=catalogs[key],name=({klien:'Klien',pemasok:'Pemasok',barang:'Barang dan jasa'})[key];
 const target='/'+kind;
 let preview=null,written=false,generation=0;
 const form=Tools.form('Impor data',h`<div class="full stack" data-test="imports-page" data-kind="${kind}">
    <div class="row-w"><b class="grow">${name}</b><a class="btn btn-t" data-action="A-IMP-01" data-test="import-template" href="/imports/templates/${kind}">${icon('download')}Unduh format</a></div>
    ${Tools.attachment('source','Berkas Excel','.xlsx',true)}
    <div id="import-state" class="stack" aria-live="polite"></div>
   </div>`,async(_,d,f)=>{
   if(preview){
    const p=preview,counts=p.counts;
    const summary=h`<p>${fmt(counts.created)} data baru dan ${fmt(counts.updated)} data diperbarui akan disimpan. ${fmt(counts.errors)} baris bergalat dilewati.</p>`;
    const check=modal('Terapkan impor?',summary,h`${closeBtn('Kembali')}${send('Terapkan','check','p','A-IMP-03')}`,
      async(_v,box)=>run(async()=>{
       if(!d.isConnected||preview!==p||!box.isConnected)return;
       await request('POST','/imports/'+p.token+'/apply',{});
       const result=await readPreview('/imports?token='+encodeURIComponent(p.token));
       if(!result?.applied||!result.result)fail('Periksa hasil impor sebelum mencoba kembali.');
       closeDialog(box,true);
       if(d.isConnected)showResult(result)
      }));
    $('button[type=submit]',check).dataset.test='import-apply-confirm';
    return
   }
   const file=f.elements.source.files[0];
   if(!file)return warn('Pilih berkas Excel terlebih dahulu.',d);
   const cycle=++generation;input.disabled=true;
   try{
    await run(async()=>{
     const out=await request('POST','/imports/preview',{kind,file});
     const p=await readPreview(out.redirect);
     if(!d.isConnected||cycle!==generation)return;
     if(!p||p.applied||p.kind!==kind)fail('Pratinjau impor tidak tersedia. Unggah ulang berkas.');
     showPreview(p)
    })
   }finally{input.disabled=false}
  },{label:'Tinjau',width:720,action:'A-IMP-02',after:()=>{if(written)fresh(target)}});
 const input=$('[name=source]',form),state=$('#import-state',form),submit=$('button[type=submit]',form);
 input.dataset.workbook='';input.dataset.test='import-file';$('[data-error]',form).dataset.test='import-error';
 const readPreview=async url=>(await request('GET',url,{},true)).props.preview;
 function reset(){
  preview=null;generation++;input.required=true;state.replaceChildren();submit.disabled=false;submit.hidden=false;submit.dataset.test='import-submit';submit.dataset.action='A-IMP-02';
  $('span',submit).textContent='Tinjau';$('[data-error]',form).hidden=true
 }
 function showResult(p){
  const x=p.result;reset();form._changed=false;written=true;input.value='';
  state.innerHTML=String(h`<div data-test="import-result" data-created="${x.created}" data-updated="${x.updated}" data-skipped="${x.skipped}">
   ${banner('ok','Impor selesai',fmt(x.created)+' baru, '+fmt(x.updated)+' diperbarui. '+fmt(x.skipped)+' baris dilewati.')}
   </div>`);
  submit.hidden=true;const back=$('footer [data-act=dlg-x] span',form);if(back)back.textContent='Tutup';Languages.apply(state)
 }
 function showPreview(p){
  const counts=p.counts;
  const tally=(id,n)=>h`<span data-test="preview-count-${id}">${fmt(n)}</span>`;
  const status={new:'Baru',updated:'Diperbarui',error:'Perbaiki'};
  state.innerHTML=String(h`<div class="stack" data-test="import-preview">
    ${facts([['Baru',tally('created',counts.created)],['Diperbarui',tally('updated',counts.updated)],['Perlu diperbaiki',tally('errors',counts.errors)]])}
    ${tbl(p.rows,[col('Baris',x=>x.row,{w:'74px'}),col('Nama',x=>h`<span data-import-line="${x.row}" data-status="${x.status}">${x.name||'–'}</span>`,{head:true,sub:x=>x.code||''}),col('Pemeriksaan',x=>x.reasons?.length?h`<span data-test="row-reason">${x.reasons.join(' ')}</span>`:st(status[x.status]||x.status,'ok'))],{caption:'Pratinjau impor'})}
    </div>`);
  for(const cell of $$('[data-import-line]',state)){
   const row=cell.closest('tr');if(row)Object.assign(row.dataset,{test:'preview-row',row:cell.dataset.importLine,status:cell.dataset.status})
  }
  if(counts.created+counts.updated>0){preview=p;submit.dataset.test='import-apply';delete submit.dataset.action;$('span',submit).textContent='Terapkan impor'}
  else{submit.hidden=true;warn('Perbaiki baris yang ditandai lalu unggah ulang.',form)}
  Languages.apply(state)
 }
 reset();input.addEventListener('change',reset);
 if(boot.page==='imports/index'&&boot.props.preview?.kind===kind){
  const p=boot.props.preview;if(p.applied&&p.result)showResult(p);else if(p.applied===false){input.required=false;showPreview(p)}
 }
 return form
}
const profileURI=id=>'/settings/companies/'+id+'/document-texts';
 const settings=(id,key,purpose)=>S.profiles.findLast(x=>x.type===key&&x.purpose===purpose&&String(x.company_id)===String(id));
 function profile(purpose,key,x,dest){
  const id=J.company,prior=settings(id,key,purpose),series=purpose==='series';
  const payload=series?{first:x.first,format:x.format,digits:x.digits,cycle:x.cycle==='stay'?'continuous':x.cycle}:{
   title:x.name,orientation:x.orientation,letter:x.letter,body:x.body,signer:number(x.signer),category:x.category,table:x.table,depends:x.depends,
   active:x.active!==false,optional:!!x.optional,use:x.use,formula:({price:'total',base:'dpp',tax:'ppn'})[x.formula]||x.formula||'none',
   percent:+x.rate||null,formula_label:x.formulaName,fields:x.fields.map(f=>({key:f.id.startsWith('f_')?f.id:'f_'+f.id,label:f.name,required:!!f.required,
    type:f.type==='number'?'integer':f.type,options:(f.options||[]).join('\n'),initial:f.initial}))};
  return submit('PUT',profileURI(id),{purpose,type:key,version:prior?.version||0,settings:payload},dest)
 }
 function copyProfile(type,id){
  return submit('PUT',profileURI(J.company),{purpose:'copy',type,version:settings(J.company,type,'template')?.version||0,target:+id,target_version:settings(id,type,'template')?.version||0},'#templat/detail/'+type)
 }
 function store(key,data){
  const site=key.match(/^workspace:(\d+):doc-config$/)?.[1];
  if(!site)return false;
  submit('PUT',profileURI(site),{purpose:'library',type:'*',version:settings(site,'*','template')?.version||0,
    settings:{categories:data.categories,variables:data.variables,letter:data.letter}});
  return false
 }

 return {canShare,share,protected:protectedRoute,collect,request,profile,copyProfile,after,logout,submit,saveProject,saveItems,fields,batch,saveDraft,pages,waitPDF,removeDraft,voidDoc,downloadDocument,updatePack,pack,skip,shared,confirmPassword,projectChange,master,unit,importData,company,staff,staffAction,store,movement,purchasePayment,countLine,startCount,postCount,purchase};
})();
