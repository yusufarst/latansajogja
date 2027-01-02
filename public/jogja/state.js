'use strict';
// Scope, actor, versions and identifiers originate in a server-projected, authenticated page.
const boot=JSON.parse(document.getElementById('jogja-state').textContent);
const registry=(()=>{
 const s=boot.state,store=Object.create(null),str=x=>String(x??''),day=x=>str(x).slice(0,10),scale=x=>Math.round(+x*1000);
 const purchaseSheets=[];
 const products=s.products||[],clients=s.clients||[],suppliers=(s.suppliers||[]).map(x=>({...x,id:str(x.id)})),events=s.history||[];
 const all=store.records=s.projects||[],companies=store['org:companies']=Object.fromEntries(s.companies.map(x=>[x.id,x]));
 const item=id=>products.find(x=>x.id===str(id)),customer=id=>clients.find(x=>x.id===str(id));
 const project=id=>all.find(x=>x.serverId===+id),docs=s.documents||[],scopeOf=(xs,k)=>(xs||[]).filter(x=>str(x.company_id)===k);
 const stamp=x=>x?new Date(x).toLocaleString('id-ID',{timeZone:'Asia/Jakarta',dateStyle:'medium',timeStyle:'short'})+' WIB':'';
 const files=s.attachments||[],keyOf={pesanan_klien:'ORDER',hps:'HPS',faktur_pajak:'TAX',bukti_transfer:'PAY',sj_bertanda_tangan:'SIGNED'};
 for(const x of files){x.key=keyOf[x.kindCode]||'';x.pinned=x.internal}
 const asPayment=x=>{
  const deductions=(x.deductions||[]).map(y=>({kind:({pph_lain:'PPh lainnya',pph_22:'PPh 22',pph_23:'PPh 23',pph_4_2:'PPh final',ppn_dipungut:'PPN dipungut',fee_marketplace:'Fee SIPLAH/marketplace',biaya_bank:'Biaya bank/admin',pembulatan:'Pembulatan',penghapusan:'Penghapusan piutang',lainnya:'Lainnya'})[y.type]||y.type,value:+y.amount,ref:y.reference}));
  if(+x.deduction_amount)deductions.push({kind:x.deduction_type,value:+x.deduction_amount});
  return {id:str(x.id),cash:+x.cash_amount,date:day(x.received_date),method:({transfer:'Transfer',tunai:'Tunai',cek_giro:'Cek/Giro',virtual_account:'Virtual account'})[x.method]||'Lainnya',
   bank:str(x.bank_account_id),ref:x.reference,deductions,total:+x.cash_amount+deductions.reduce((a,y)=>a+y.value,0),void:x.status==='void'?x.void_reason||'Batal':null,proof:files.find(f=>+f.id===x.proof_attachment_id),write:deductions.some(y=>y.kind==='Penghapusan piutang'||y.kind==='penghapusan')};
 };
 for(const x of events){
  const p=project(x.projectId);x.by=x.actorName||'Pelaku tidak tercatat';x.when=stamp(x.timestamp);x.detail=p?.id||x.code;
  x.area=p?'Proyek':'Umum';x.date=day(x.timestamp);x.time=new Date(x.timestamp).toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit'});
 }
 store['org:history']=events;
 store['workspace:goods']=[];
 for(const [k,c] of Object.entries(companies)){
  const prefix='workspace:'+k+':',signer=c.signers.find(x=>x.active&&x.main)||c.signers.find(x=>x.active);
  c.signer=signer?.name||'';c.post=signer?.post||'';c.docs=files.filter(x=>!x.project&&x.scope===k);
  store[prefix+'klien']=clients;store[prefix+'pemasok']=suppliers;
  const config=store[prefix+'doc-config']={versions:{},series:{},variables:[],categories:{}};
  for(const row of scopeOf(s.profiles,k)){
   const v=typeof row.settings==='string'?JSON.parse(row.settings):row.settings,key=row.type;
   if(row.purpose==='series'){config.series[key]={...v,slot:key,cycle:v.cycle==='continuous'?'stay':v.cycle,version:row.version};continue}
       if(key==='*'){Object.assign(config,{categories:v.categories||{},variables:v.variables||[],letter:v.letter||''});continue}
const fields=(v.fields||[]).map(x=>({...x,id:x.key,name:x.label,initial:x.initial||'',options:(x.options||'').split('\n').filter(Boolean),type:x.type==='integer'?'number':x.type,kind:x.type==='integer'?'number':x.type}));
   (config.versions[key]??=[]).push({...v,key,name:v.title||key,signer:str(v.signer),active:v.active!==false,version:row.version+1,formulaName:v.formula_label||'',stamp:stamp(row.created_at)+' · '+row.actor_name,by:row.actor_name,at:row.created_at,
    created:day(row.created_at),date:day(row.created_at),category:v.category||(['PNW','TGP'].includes(key)?'bid':['BAST','SJ','BAPB'].includes(key)?'send':key==='PO'?'cost':'bill'),
    fields,header:v.header!==false,table:v.table||'price',use:v.use||'all',formula:({total:'price',ppn:'tax',dpp:'base'})[v.formula]||v.formula||'none',rate:v.percent||0});
  }
  const balances=scopeOf(s.balances,k);
  for(const x of products){
   const balance=balances.find(b=>+x.id===b.product_id);
   const value=balance?.cost_incomplete?null:balance?.value;
   store['workspace:goods'].push({...x,org:k,min:0,bc:x.codes[0]||'',codes:x.codes.slice(1),image:x.photo?{data:x.photo}:null,stock:+(balance?.quantity||0),cost:balance?.last_cost==null?null:+balance.last_cost,
    incomplete:Boolean(balance?.cost_incomplete),value:value==null?null:+value});
  }
  const book=store['workspace:inventory:'+k]={docs:[],counts:[]};
  const stock=scopeOf(s.stock,k),moves=scopeOf(s.movements,k),byLine=new Map();
  book.moves=moves;
  for(const m of moves)if(m.stock_record_line_id&&!byLine.has(m.stock_record_line_id))byLine.set(m.stock_record_line_id,m);
  for(const t of stock){
   const ref=str(t.number||t.id),date=day(t.record_date),kind=({receipt:'Penerimaan',issue:'Pengeluaran',count:'Penghitungan'})[t.type];
   const rows=t.lines.map(y=>{
    const m=byLine.get(y.id),q=m?scale(m.quantity):t.type==='count'?scale(y.counted_quantity)-scale(y.system_quantity):scale(y.quantity)*(t.type==='issue'?-1:1);
    const after=m?scale(m.running):t.type==='count'?scale(y.counted_quantity):null;
    return {id:str(y.product_id),name:item(y.product_id)?.name,unit:item(y.product_id)?.unit,q,before:after==null?null:after-q,after,delta:m?.value==null||m.cost_incomplete?null:+m.value}
   });
   const by=t.poster?.name||t.creator?.name||'–';
   if(t.type==='count')book.counts.push({id:str(t.id),serverId:t.id,version:t.version,scope:t.scope,eligible:t.scope==='selected'?t.lines.map(x=>str(x.product_id)):null,state:t.status==='cancelled'?'void':t.status,date,no:t.number,note:t.note,by,lines:Object.fromEntries(t.lines.filter(y=>y.counted_quantity!==null).map(y=>[str(y.product_id),{q:scale(y.counted_quantity),snapshot:scale(y.system_quantity),seq:0,last:''}]))});
   const label=({project:'Untuk proyek',damaged:'Rusak',own_use:'Dipakai sendiri',sample:'Sampel',lost:'Hilang',other:'Lainnya',no_po:'Tanpa PO',purchase:'Dari pembelian',opening:'Stok awal'})[t.reason||t.source];
   if(t.status!=='draft')book.docs.push({no:ref,serverId:t.id,kind,date,rows,ref:t.supplier_reference||'',project:project(t.project_id)?.id||'',
    memo:[label,t.note,project(t.project_id)?.name].filter(Boolean).join(' · '),time:t.posted_at?stamp(t.posted_at):'',by,reversed:t.status==='cancelled'?t.cancel_reason||'Batal':'',
    source:t.purchase_id?'#pembelian/'+t.purchase_id:''});

  }
  const buys=store[prefix+'purchases']=scopeOf(s.purchases,k).map(t=>{
   const receipts=stock.filter(a=>a.purchase_id===t.id&&a.status==='posted');
   const received=y=>receipts.flatMap(x=>x.lines).filter(x=>x.purchase_line_id===y.id).reduce((m,x)=>m+scale(x.quantity),0);
   return {id:str(t.id),serverId:t.id,version:t.version,project:project(t.project_id)?.id||'',supplier:suppliers.find(x=>+x.id===t.supplier_id)?.name||'',
    supplierId:t.supplier_id,reason:t.cancel_reason,po:docs.findLast(d=>d.type==='PO'&&d.source_id===t.id),status:({cancelled:'void',partially_received:'partial'})[t.status]||t.status,date:day(t.order_date),note:t.notes,amount:t.total,raw:t,
    lines:t.lines.map((y,i)=>({id:str(y.product_id||'non-'+y.id),serverId:y.id,i,name:y.name,unit:y.unit,price:y.unit_price,spec:y.specification,ref:y.project_item_id?str(project(t.project_id)?.items.findIndex(x=>x.serverId===y.project_item_id)):'',q:scale(y.quantity),received:received(y),stock:y.into_stock})),
    receipts:receipts.map(x=>({date:day(x.record_date),no:x.number,serverId:x.id,lines:x.lines.map(l=>({i:t.lines.findIndex(y=>y.id===l.purchase_line_id),q:scale(l.quantity)}))})),
    payments:s.supplierPayments.filter(y=>y.purchase_id===t.id).map(y=>({id:str(y.id),value:y.amount,date:day(y.paid_date),method:y.method,ref:y.reference,void:y.status==='void'?y.void_reason||'Batal':null}))};
  });
  store[prefix+'opening']=scopeOf(s.opening,k).map(t=>({id:t.number,serverId:t.id,scope:k,legacy:t.legacy_reference,date:day(t.effective_date),buyer:customer(t.client_id)?.name||'',amount:t.amount,due:day(t.due_date),note:t.notes,status:t.status==='void'?'void':'final',payments:t.collections.map(asPayment)}));
  for(const b of buys)if(b.po&&!b.project){
   purchaseSheets.push({scope:k,id:'PO-'+b.id,serverId:null,standalone:b.id,name:'Pembelian · '+b.supplier,date:b.date,items:b.lines.map(x=>({...x,n:x.q/1000})),tax:'Tanpa PPN',costs:[],payments:[]})
  }
  for(const p of [...all,...purchaseSheets].filter(p=>p.scope===k)){
   const id=p.serverId,client=customer(p.clientId),f=p.projectFacts||{},purchase=buys.find(y=>p.standalone?y.id===p.standalone:p.id===y.project);
   const own=xs=>(xs||[]).filter(x=>p.standalone?x.type==='PO'&&str(x.source_id)===p.standalone:x.project_id===id);
    for(const line of p.items)line.tracked=!!line.itemId&&!line.service&&!!item(line.itemId)?.track;
   const relevant=own(docs);
   const deliveryDoc=t=>relevant.findLast(d=>d.type==='SJ'&&d.source_id===t.id);
   const deliveryRef=t=>deliveryDoc(t)?.number||str(t.id);
   const deliveries=own(s.deliveries).map(t=>{
    const ix=y=>p.items.findIndex(x=>x.serverId===y.project_item_id);
    const lines=t.lines.map(y=>({...p.items[ix(y)],i:ix(y),lineId:y.id,q:scale(y.quantity),from:y.source,serial:y.serial_numbers}));
    return {id:deliveryRef(t),serverId:t.id,version:t.version,lines,status:t.status==='cancelled'?'void':t.status,service:t.kind!=='goods',
      address:t.address,recipient:t.recipient_name,date:day(t.send_date),receiver:t.received_by,received:day(t.received_date),note:t.notes,reason:t.cancel_reason,proof:t.receipt_attachment_id?str(t.receipt_attachment_id):'',
      returns:t.returns.map(y=>({id:y.number,serverId:y.id,date:day(y.return_date),reason:y.reason,note:y.note,void:y.status==='cancelled'?y.cancel_reason||'Batal':null,
        lines:y.lines.map(z=>({...lines.find(l=>l.lineId===z.delivery_line_id),q:scale(z.quantity)}))}))};
   });
   const sent=deliveries.filter(t=>!['void','draft'].includes(t.status)),receipt=sent.findLast(x=>x.status==='received');
   const invoices=own(s.invoices).map(y=>{
    const layout=y.layout==='nota'?'NOTA':'INV';
    const doc=relevant.findLast(d=>d.type===layout&&d.source_id===y.id);
    return {id:doc?.number||str(y.id),serverId:y.id,version:y.version,layout,kind:({full:'Penuh',per_delivery:'Per pengiriman',termin:y.termin_percent?'Termin persen':'Termin nominal'})[y.kind],
      status:y.status==='cancelled'?'void':y.status,amount:y.total,percent:+y.termin_percent||0,bank:str(y.bank_account_id),date:day(doc?.document_date),due:day(y.due_date),tax:y.tax_invoice_number,billedAt:day(y.billed_date),
      payments:y.payments.map(asPayment),links:y.deliveries.map(x=>deliveries.find(d=>d.serverId===x.id)?.id).filter(Boolean)};
   });
   const final=invoices.filter(i=>i.status==='final');
   const att=files.filter(x=>!p.standalone&&x.project===id&&!x.internal);
   const proofs=Object.fromEntries(att.filter(x=>x.key).reverse().map(x=>[x.key,x]));
   if(p.order)proofs.ORDER??={no:p.order,date:p.orderDate,kind:'Pesanan klien'};
   Object.assign(p,{buyer:client?.name||purchase?.supplier||'',unit:client?.units.find(x=>+x.id===p.unitId)?.name||'',pic:client?.contacts.find(x=>+x.id===p.contactId)?.name||'',
    destination:client?.units.find(x=>+x.id===p.unitId)?.address||client?.address,recipient:client?.contacts.find(x=>+x.id===p.contactId&&x.active)?.name||client?.contacts.find(x=>x.active)?.name,facts:{ref:f.request_ref?.number,request:f.request_ref?.date,ppkPost:f.ppk?.position,ppkNip:f.ppk?.nip,receiverNip:f.receiver?.nip,treasurerPost:f.treasurer?.position,treasurerNip:f.treasurer?.nip,teamNip:f.inspection_team?.[0]?.nip,location:f.location,period:f.delivery_period,account:f.account_code,source:f.funding_source,year:f.fiscal_year,ppk:f.ppk?.name,receiver:f.receiver?.name,receiverPost:f.receiver?.position,
      treasurer:f.treasurer?.name,sip:f.siplah_code,va:f.siplah_va,team:f.inspection_team?.[0]?.name,teamPost:f.inspection_team?.[0]?.position},
    purchase:purchase?.id,events:events.filter(x=>x.projectId===id),files:att,proofs,versions:{},issued:{},drafts:{},skips:p.pack?.skips||{},
    shared:p.pack?.shared||{},extra:[...p.pack?.types||[],...p.pack?.uploads?.includes('faktur_pajak')?['TAX']:[]],exclude:p.pack?.exclude||[],invoices,deliveries:deliveries.filter(x=>x.status!=='draft'),sjDraft:deliveries.find(x=>x.status==='draft'),delivery:receipt?'received':sent.length?'sent':'',receivedAt:receipt?.received,receiver:receipt?.receiver,
    costs:own(s.costs).map(t=>({id:str(t.id),date:day(t.cost_date),name:t.description,value:t.amount,category:t.category,proof:files.find(x=>+x.id===t.proof_attachment_id)})),
    billed:final.reduce((a,t)=>a+t.amount,0),paid:final.flatMap(t=>t.payments).filter(x=>!x.void).reduce((a,x)=>a+x.total,0),
    due:final.map(t=>t.due).filter(Boolean).sort()[0],layout:invoices.find(t=>t.status==='draft')?.layout||final.at(-1)?.layout||'INV'});
   // A receipt annex belongs to the specific receipt edition named by the server.
   const receipts=new Map(relevant.filter(d=>d.type==='KW').map(d=>[d.id,d]));
   for(const d of relevant){
    const key=d.type,fields=d.fields||{},sig=c.signers.find(x=>+x.id===d.signatory_id);
    const parent=key==='LKW'?receipts.get(d.parent_document_id):null;
    const source=key==='LKW'?parent?.source_id:d.source_id;
    const src=key==='KWP'?str(d.source_id):key==='SJ'?deliveries.find(t=>t.serverId===d.source_id)?.id:key==='PO'?str(d.source_id):invoices.find(t=>t.serverId===source)?.id;
    if(parent&&!p.extra.includes(key))p.extra.push(key);
    const base={serverId:d.id,version:d.version,date:day(d.document_date)||p.date,...(fields.body_override?{body:fields.body_override}:{}),...fields.profile_version?{templateVersion:fields.profile_version+1}:{},notes:fields.notes||'',revision:d.revision,revisionReason:d.revision_reason,sourceId:src,sign:d.frozen_signer||sig?.name||'',post:d.frozen_position||sig?.post||'',signId:str(d.signatory_id),
      result:fields.result||'',resultNote:fields.result_note||'',scope:d.deliveryScope,showValues:!!fields.show_values,valid:day(fields.validity_date),payer:fields.payer||'client',...fields.profile_values};
    if(d.status==='draft'){if(p.drafts[key]?.serverId!==Number(location.pathname.match(/^\/documents\/(\d+)$/)?.[1]))p.drafts[key]=base;continue}
    const signed=s.signed.filter(z=>z.document_id===d.id).map(z=>({...z,data:'/documents/'+d.id+'/download?signed='+z.id,url:'/documents/'+d.id+'/download?signed='+z.id,
      date:day(z.created_at),actorName:z.actor,owner:z.actor,uploaded:z.created_at,out:{by:z.actor,date:day(z.created_at),why:z.reason}}));
    const snap={by:d.by,versionId:str(d.id),serverId:d.id,fields:base,date:base.date,stamp:stamp(d.finalized_at),number:d.number,sourceId:src,
      signed:signed.at(-1),signedLog:signed.slice(0,-1),void:d.status==='void'?d.void_reason||'Batal':null,revision:d.revision,reason:d.revision_reason,archived:d.status==='revised'};
    if(parent&&src&&parent.number&&parent.number===d.number&&parent.company_id===d.company_id){
     const index=p.versions.KW?.findIndex(v=>v.serverId===parent.id)??-1;
     if(index>=0)snap.receiptParent={key:'KW',index,versionId:str(parent.id),number:parent.number,sourceId:src}
    }
    (p.versions[key]??=[]).push(snap);
    if(d.status==='final')p.issued[key]=d.number;
   }
  }
 }
 const deep=location.pathname,documentId=deep.match(/^\/documents\/(\d+)$/)?.[1];
 const [,section,id,action]=deep.split('/');
 const delivery=(s.deliveries||[]).find(x=>x.id===+id&&section==='deliveries');
 const document=docs.find(x=>x.id===+documentId),current=document?.type==='PO'&&!document.project_id?purchaseSheets.find(x=>x.standalone===str(document.source_id)):project(deep.match(/^\/projects\/(\d+)/)?.[1]||document?.project_id||delivery?.project_id);
 store.company=current?.scope||s.company;
 let hash=deep.match(/^\/purchases\/(\d+)$/)?'pembelian/'+deep.split('/')[2]:current?'proyek/'+current.id+(document?'/dok/'+document.type:({'items':'/data/barang',order:'/data',deliveries:'/kirim',billing:'/tagihan',costs:'/biaya',activity:'/riwayat'}[deep.split('/')[3]]||'')):
  ({'/projects':new URLSearchParams(location.search).has('create')?'baru':'proyek','/documents':'dokumen','/clients':'klien','/suppliers':'pemasok','/products':'barang','/invoices':'tagihan','/purchases':'pembelian','/device':'pengaturan/perangkat','/settings/profile':'akun/profil','/settings/password':'akun/sandi','/settings/companies':'pengaturan/perusahaan','/settings/users':'pengaturan/pengguna','/settings/activity':'pengaturan/audit','/settings/backups':'pengaturan/cadangan','/stock':'stok','/stock/records':'stok/mutasi','/stock/receipts/create':'stok/masuk','/stock/issues/create':'stok/keluar','/stock/counts':'stok/hitung','/opening-receivables':'tagihan/awal','/reports/receivables':'laporan/piutang','/reports/project-profit':'laporan/laba','/reports/stock-value':'laporan/stok','/reports/sales':'laporan/penjualan'})[deep]||'beranda';
 const invoice=(s.opening||[]).find(x=>x.id===+id);
 const record=(s.stock||[]).find(x=>x.id===+action),purchase=(s.purchases||[]).find(x=>x.id===+id);
 const change=x=>{if(x?.company_id&&companies[x.company_id])store.company=str(x.company_id)};
 let open='';
 if(section==='projects'&&action==='completion'&&current){hash='proyek/'+current.id+'/data';open='cycle'}
 if(section==='deliveries'&&delivery&&current){hash='proyek/'+current.id+'/kirim';if(action==='edit')open='ship-edit'}
 if(section==='purchases'){change(purchase);if(id==='create'){hash='pembelian';open='purchase'}}
 if(section==='opening-receivables'&&invoice){change(invoice);hash='tagihan/awal/'+encodeURIComponent(invoice.number)}
 if(section==='settings'&&id==='companies'&&/^[0-9]+$/.test(action))hash='pengaturan/perusahaan/'+action;
 if(section==='stock'&&id==='records'&&record){change(record);hash='stok/bukti/'+encodeURIComponent(record.number||record.id)}
 if(section==='stock'&&id==='counts'&&record){change(record);hash='stok/hitung/'+action+(deep.endsWith('/review')?'/tinjau':'')}
 if(section==='stock'&&/^\d+$/.test(id))hash='stok/'+id;
 if(section==='imports'){hash=({suppliers:'pemasok',clients:'klien',products:'barang'})[boot.props?.preview?.kind||new URLSearchParams(location.search).get('kind')]||'barang';open='master-import'}
 if(section==='labels')hash='label';
 if(['clients','products','suppliers'].includes(section)&&/^\d+$/.test(id))hash=({clients:'klien',products:'barang',suppliers:'pemasok'})[section]+'/'+id;
 return {store,hash,project,clients,docs,files,document,open,purchaseSheets};
})();
