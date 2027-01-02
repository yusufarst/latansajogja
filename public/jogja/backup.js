'use strict';
// S-76 uses the existing backup-transfer library and password-protected server queue.
const JogjaVault=(()=>{
 const P=boot.props,{body,form,attachment,button}=Tools;
 const ready=()=>isOwner&&location.pathname==='/settings/backups'&&Array.isArray(P.packages);
 const canRun=()=>!!P.recipient&&!P.running&&!P.maintenance;
 const human=x=>x?new Date(x).toLocaleString('id-ID',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'}).replaceAll('/','-').replaceAll('.',':').replace(',','')+' WIB':'–';
 const size=n=>n==null?'–':n<1048576?fmt(Math.ceil(n/1024))+' KB':fmt(Math.round(n/10485.76)/100)+' MB';
 const copyLabels={none:'Belum tersalin',written:'Tersalin',matched:'Salinan cocok',confirmed:'Dikonfirmasi pemilik'};
 const rawLabel=(test,text)=>h`<span data-test="${test}">${text}</span>`;
 const ctrl=(label,act,id,test,action,icon,more={})=>B(label,act,icon,more.kind||'t',{small:!more.kind,...more,data:{test,action,id}});
 const box=(d,name)=>d.querySelector('[data-test="'+name+'"]');
 const busy=new Set(),requests=new Map();
 const req=name=>{if(!requests.has(name))requests.set(name,unique());return requests.get(name)};
 function trouble(message){const e=new Error('Operasi cadangan tidak selesai.');e.userMessage=message;return e}
 function gated(api){
  return new Promise((resolve,reject)=>{
   const d=form('Konfirmasi akun',field('password','Kata sandi','',{type:'password',required:true,full:true}),async(v,d)=>{
    const result=await api.confirmPassword(v.password);
    if(!result.ok){warn(result.status===422?'Kata sandi salah.':result.message,d);return}
    P.passwordConfirmedUntil=Date.now()+300000;
    closeDialog(d,true);resolve()
   },{width:426,label:'Lanjutkan',after:ok=>{if(!ok)reject(trouble('Konfirmasi dibatalkan.'))}});
   d.dataset.test='password-gate';
   $('input[name=password]',d).dataset.test='gate-password';
   $('[type=submit]',d).dataset.test='gate-confirm';
   $('[data-error]',d).dataset.test='gate-error'
  })
 }
 async function checked(api,call,secret=false){
  // Before sending private restore material, ask locally. Public keys and download tickets use the server's 423 challenge.
  if(secret&&!(Date.now()<P.passwordConfirmedUntil))await gated(api);
  let result=await call();
  if(result.status===423){await gated(api);result=await call()}
  if(!result.ok)throw trouble(Object.values(result.errors||{}).flat()[0]||result.message||'Permintaan gagal. Coba kembali.');
  return result.data
 }
 async function withVault(name,fn,d=topDlg()){
  if(!ready()||busy.has(name))return;
  busy.add(name);
  try{
   if(!window.JogjaArchive)throw trouble('Modul cadangan belum dimuat. Muat ulang halaman.');
   const {files,api}=await window.JogjaArchive();
   return await fn(files,api)
  }catch(e){if(e.name!=='AbortError')warn(e.userMessage||'Periksa koneksi dan berkas, lalu coba lagi.',d?.isConnected?d:null)}
  finally{busy.delete(name)}
 }
 function action(){
  if(!ready())return '';
  return ctrl('Cadangkan sekarang','backup-create','','backup-now','A-BAK-03','database',{kind:'p',disabled:!canRun()})
 }
 const external=()=>P.externalCopy?.lastConfirmedAt?P.externalCopy.daysAgo===0?'Dikonfirmasi hari ini':human(P.externalCopy.lastConfirmedAt):'Belum dikonfirmasi';
 function view(){
  if(!ready())return empty('Halaman belum termuat','Buka kembali menu Backup & pemulihan.',B('Muat ulang','vault-refresh','refresh'));
  const key=P.recipient,hs=P.health,rs=P.running;
  const info=body(h`<div data-test="backup-health" data-level="${hs.level}">${st(hs.label,hs.level==='healthy'?'ok':'warn')}${hs.reasons.map(x=>h`<p class="small">${x.text}</p>`)}</div>`,
    facts([['Kunci pemulihan',key?rawLabel('key-active',key.fingerprint):rawLabel('backup-blocked','Buat kunci pemulihan dulu.')],
     ['Jadwal',rawLabel('fact-schedule','Setiap hari pukul '+P.schedule.time+' WIB')],
     ['Terakhir dicadangkan',P.lastBackup?.ok?human(P.lastBackup.finishedAt):P.lastBackup?.message||'Belum ada'],
     ['Penyimpanan eksternal',rawLabel('fact-external-copy',external())],
     ['Di luar server',rawLabel('fact-offsite',P.offsite.configured?P.offsite.last?.message||'Diatur':'Belum diatur, jadi tidak ada yang diunggah ke luar server')],
     ['Ruang tersedia',size(P.disk.freeBytes)]]),
    rs?banner('info',rs.kind==='backup'?'Pencadangan':'Pemulihan',rs.progress?.note||rs.progress?.step||(rs.status==='queued'?'Dalam antrean':'Sedang diproses')):'');
  const records=tbl(P.packages,[
   col('Salinan',x=>h`<span class="clip" title="${x.fileName}" data-test="row-file-name">${x.fileName}</span>`,{head:true,sub:x=>h`<span data-test="row-date">${human(x.createdAt)}</span> · <span data-test="row-size">${size(x.sizeBytes)}</span><span class="sr" data-test="row-sha256">${x.sha256||''}</span>`}),
   col('Status',x=>h`<span data-test="row-verified">${st(x.state==='verified'?'Terverifikasi':'Dibuat',x.state==='verified'?'ok':'warn')}</span>`,{stat:true}),
   col('Salinan eksternal',x=>h`<span data-test="row-copy" data-copy="${x.copyState}">${copyLabels[x.copyState]}</span>`,{p:2}),
   col('',x=>h`<div class="row">${ctrl('Simpan ke penyimpanan eksternal','backup-copy',x.id,'row-save','A-BAK-04','download',{disabled:!x.filePresent||x.state!=='verified',aria:'Simpan ke penyimpanan eksternal '+x.fileName,cls:'vault-copy'})}${IB('eye','Rincian '+x.fileName,'backup-detail',{small:true,data:{id:x.id}})}</div>`,{acts:true,w:'230px'})
   ],{key:x=>x.id,cls:'vault-rows',caption:'Riwayat cadangan',empty:empty('Belum ada cadangan',key?'Pilih Cadangkan sekarang untuk membuat salinan.':'Siapkan kunci pemulihan dahulu.')});
  const more=P.recoveries.length?card('Riwayat pemulihan',body(...P.recoveries.map(x=>body(facts([['Tanggal',human(x.createdAt)],['Jenis',x.mode==='recovery'?'Pemulihan':'Latihan'],['Status',x.statusLabel],['Tahap',x.steps.at(-1)?.label||'–']]),x.error?banner('bad','Pemulihan',x.error.message):'',...x.warnings.map(w=>banner('warn','Perhatian',w)),x.status==='awaiting_close'?button('Tutup pemulihan','vault-close',x.id,'check'):'')))):'';
  return h`<div data-test="backups-page">${body(
   card('Backup & pemulihan',info,{acts:ctrl(key?'Ganti kunci':'Buat kunci','backup-key','',key?'key-replace':'key-create',key?'A-BAK-02':'A-BAK-01','lock'),foot:h`<div class="row">${ctrl('Periksa file cadangan','backup-check','','check-file','A-BAK-08','file-check')}${ctrl('Pulihkan dari cadangan','backup-restore','','recover-open','A-BAK-14','archive-restore',{disabled:!!rs||P.maintenance})}</div>`}),
   card('Riwayat cadangan',records,{flush:true,acts:button('Muat ulang','vault-refresh','','refresh')}),more
  )}</div>`
 }
 let polling=0;
 function bind(){
  clearTimeout(polling);
  if(!ready()||!$('[data-test=backups-page]'))return;
  for(const row of $$('.vault-rows tr[data-key]')){
   row.dataset.test='backup-row-'+row.dataset.key;
   const num=$('.no',row);if(num)num.dataset.test='list-row-number'
  }
  if(P.running)polling=setTimeout(()=>{if(!topDlg()&&!busy.size&&$('[data-test=backups-page]')&&!document.hidden)refresh().catch(()=>tell('Periksa koneksi, lalu muat ulang.','bad'));else bind()},5000)
 }
 AppData.steps.push(bind);
 async function refresh(){
  if(!ready())return;
  const out=await Bridge.request('GET','/settings/backups',{},true);
  if(out?.props?.health){Object.assign(P,out.props);if(!topDlg()&&$('[data-test=backups-page]'))repaint()}
 }
 on('vault-refresh',()=>withVault('refresh',refresh));
 on('backup-create',()=>withVault('run',async(_,api)=>{
  if(!canRun())return;
  await checked(api,()=>api.startBackup(req('new')));
  requests.delete('new');await refresh();tell('Cadangan masuk antrean.')
 }));
 on('backup-detail',(_,{id})=>{
  if(!ready())return;
  const x=P.packages.find(z=>z.id===+id);if(!x)return;
  modal('Rincian cadangan',facts([['Nama berkas',x.fileName],['Tanggal',human(x.createdAt)],['Ukuran',size(x.sizeBytes)],['Pemeriksaan',human(x.verifiedAt)],['Sidik jari',x.keyFingerprint||'–'],['SHA-256',x.sha256||'–'],['Salinan',copyLabels[x.copyState]]]),closeBtn('Tutup'))
 });
 on('backup-key',()=>withVault('key',async(files,api)=>{
  const replace=!!P.recipient;
  let pair=null;
  const d=modal(replace?'Ganti kunci pemulihan':'Buat kunci pemulihan',body(
   h`<p>${replace?'Cadangan yang sudah ada tetap butuh kunci lama, jadi simpan kedua kunci.':'Simpan kunci di tempat aman dan terpisah dari cadangan. Kunci ini hanya ditampilkan sekali.'}</p>`,
   h`<div data-key-box>${ctrl('Buat kunci di perangkat ini',null,'','key-make',null,'lock')}</div>`
  ),closeBtn('Tutup'),null,{width:514,after:()=>{pair=null;d.replaceChildren()}});
  d.dataset.test='key-dialog';
  const make=box(d,'key-make');
  make.onclick=async()=>{
   make.disabled=true;
   try{
    const next=await files.createRecoveryKey();if(!d.open)return;
    pair=next;
    $('[data-key-box]',d).innerHTML=String(body(
     h`<code data-test="recovery-key" class="vault-code">${pair.identity}</code><div>Sidik jari kunci <b data-test="key-fingerprint">${pair.fingerprint}</b></div>`,
     h`<div class="row">${ctrl('Unduh kunci',null,'','key-download',null,'download')}${ctrl('Cetak kunci',null,'','key-print',null,'printer')}</div>`,
     h`<label class="row"><input type="checkbox" data-test="key-saved">Saya sudah menyimpan kunci ini dengan aman.</label>`,
     ctrl(replace?'Ganti kunci':'Gunakan kunci',null,'','key-install',null,'check',{kind:'p',disabled:true})));
    const install=box(d,'key-install'),saved=box(d,'key-saved');
    box(d,'key-download').onclick=()=>{
     const url=URL.createObjectURL(new Blob([files.keyFileText(pair)],{type:'text/plain'})),a=document.createElement('a');
     a.href=url;a.download=files.keyFileName();a.click();setTimeout(()=>URL.revokeObjectURL(url),2000)
    };
    box(d,'key-print').onclick=()=>{
     const tab=window.open('','_blank');
     if(!tab)return warn('Izinkan jendela cetak di peramban.',d);
     tab.opener=null;tab.document.open();tab.document.write(files.printableKeyHtml(pair));tab.document.close();tab.focus();tab.print()
    };
    saved.onchange=()=>install.disabled=!saved.checked;
    install.onclick=()=>withVault('recipient',async()=>{
     if(!pair||!saved.checked)return;
     install.disabled=true;
     try{
      const recipient=pair.recipient;
      const result=await checked(api,()=>replace?api.replaceRecipient(recipient):api.createRecipient(recipient));
      P.recipient=result.recipient;
      closeDialog(d,true);await refresh();tell(result.message)
     }finally{if(d.isConnected)install.disabled=!saved.checked}
    },d)
   }catch{make.disabled=false;warn('Kunci belum dapat dibuat. Pastikan peramban mendukung enkripsi dan gunakan sambungan aman.',d)}
  }
 }));
 const mismatch='File tidak cocok dengan cadangan manapun. Pilih berkas asli yang sudah selesai disalin.';
 function note(d,text){box(d,'save-message').textContent=text}
 function reflect(x,state){
  x.copyState=state;
  const el=$('[data-test="backup-row-'+x.id+'"] [data-test="row-copy"]');
  if(el){el.dataset.copy=state;el.textContent=copyLabels[state]}
  if(state==='confirmed'){
   P.externalCopy={lastConfirmedAt:new Date().toISOString(),daysAgo:0};
   const value=$('[data-test="fact-external-copy"]');if(value)value.textContent=external()
  }
 }
 const shown=(test,name,accept)=>h`<label class="fld full"><span class="flab">${name}</span><input type="file" class="in" data-test="${test}" accept="${accept}"></label>`;
 function track(d,x){
  const states=Object.keys(copyLabels),n=states.indexOf(x.copyState);
  box(d,'copy-state').innerHTML=String(h`<div>${st(copyLabels[x.copyState],n>=2?'ok':'netral')}</div>
    <ol class="small">${states.slice(1).map((s,i)=>h`<li data-test="copy-step-${s}" data-reached="${String(n>i)}">${n>i?icon('check','i-s'):''}${copyLabels[s]}</li>`)}</ol>`);
  const area=box(d,'copy-accept');
  area.innerHTML=String(x.copyState==='matched'?body(h`<label class="row"><input type="checkbox" data-test="copy-confirm-box">Salinan ini sudah saya simpan di luar server.</label>`,
    ctrl('Konfirmasi salinan',null,'','copy-confirm','A-BAK-07','check',{kind:'p',disabled:true})):'');
  if(x.copyState==='confirmed')box(d,'copy-options').replaceChildren();
  if(x.copyState!=='matched')return;
  const yes=box(d,'copy-confirm'),tick=box(d,'copy-confirm-box');
  tick.onchange=()=>yes.disabled=!tick.checked;
  yes.onclick=()=>withVault('confirm',async(_,api)=>{
   if(!tick.checked)return;
   const result=await checked(api,()=>api.confirmCopy(x.id));
   reflect(x,result.copyState);track(d,x);note(d,result.message)
  },d)
 }
 on('backup-copy',(_,{id})=>withVault('copy',async(files,api)=>{
  const x=P.packages.find(z=>z.id===+id);if(!x?.filePresent||x.state!=='verified')return;
  const stream=files.canStreamToFile();let stop=null;
  const d=modal('Simpan ke penyimpanan eksternal',body(
   h`<b data-test="save-file-name" class="vault-code">${x.fileName}</b><div data-test="copy-state"></div>`,
   h`<div data-test="copy-options"><div class="stack">${stream?ctrl('Pilih lokasi dan simpan',null,'','save-stream',null,'hard-drive',{kind:'p'}):h`<p class="small">Peramban ini tidak bisa menulis langsung ke file pilihan Anda. Unduh lalu pilih file untuk memeriksa hasilnya.</p>`}
    ${ctrl(stream?'Unduh biasa':'Unduh file',null,'','save-download',null,'download')}
    ${shown('save-check-input','Periksa salinan yang disimpan','.age,.backup,application/octet-stream')}</div></div>
    <button class="btn btn-t btn-s" type="button" data-test="save-cancel" hidden>Batalkan penyimpanan</button>
    <span class="small" role="status" data-test="save-message"></span><div data-test="copy-accept"></div>`
   ),closeBtn('Tutup'),null,{after:()=>stop?.abort()});
  d.dataset.test='save-external-dialog';
  const link=async()=>{
   const info=await checked(api,()=>api.createDownload(x.id));
   const target=new URL(info.url,location.origin);
   if(target.origin!==location.origin||target.pathname!=='/settings/backups/'+x.id+'/download'||info.fileName!==x.fileName||info.sha256!==x.sha256||info.sizeBytes!==x.sizeBytes)throw trouble('Berkas berubah. Muat ulang daftar cadangan.');
   return info
  };
  box(d,'save-download').onclick=()=>withVault('download',async()=>{
   const info=await link();if(!d.open)return;
   const a=document.createElement('a');a.download=x.fileName;a.href=info.url;a.referrerPolicy='no-referrer';a.click();
   note(d,'Unduhan yang selesai belum berarti salinan cocok. Pilih file hasil unduhan untuk memeriksanya.')
  },d);
  const compare=async(method,proof)=>{
   const record=await checked(api,()=>api.recordMatched(x.id,method,{sha256:proof.sha256,size:proof.size}));
   reflect(x,record.copyState);track(d,x);note(d,record.message)
  };
  box(d,'save-check-input').onchange=e=>withVault('match',async()=>{
   const file=e.target.files[0];if(!file)return;
   note(d,'Memeriksa salinan…');
   const proof=await files.checkPickedFile(file,[x]);
   if(proof.kind!=='match'){note(d,mismatch);return}
   await compare('file',proof)
  },d);
  const pick=box(d,'save-stream');
  if(pick)pick.onclick=async()=>{
   if(stop||pick.disabled)return;
   pick.disabled=true;
   let file;
   try{file=await window.showSaveFilePicker({suggestedName:x.fileName})}
   catch(e){pick.disabled=false;if(e.name!=='AbortError')warn('Pilih lokasi lain untuk menyimpan berkas.',d);return}
   stop=new AbortController();
   const cancel=box(d,'save-cancel');cancel.hidden=false;cancel.onclick=()=>stop.abort();
   try{await withVault('save',async()=>{
    const info=await link();
    const result=await fetch(info.url,{signal:stop.signal,credentials:'same-origin',redirect:'error',cache:'no-store'});
    if(!result.ok||!result.body)throw trouble('Unduhan terputus. Coba lagi.');
    const saved=await files.saveToHandle({handle:file,source:result.body,expected:{sha256:x.sha256,size:x.sizeBytes},signal:stop.signal,
     onProgress:v=>note(d,'Menyimpan '+size(v)+' dari '+size(x.sizeBytes)),
     recorder:{
      written:async()=>{const out=await checked(api,()=>api.recordWritten(x.id));reflect(x,out.copyState);track(d,x)},
      matched:proof=>compare('stream',proof)
     }});
    if(saved.state==='aborted')note(d,'Penyimpanan dibatalkan. File tidak disimpan. Status tetap belum tersalin.');
    else if(saved.state==='failed')note(d,saved.reason==='write'?'File tidak bisa ditulis ke lokasi itu. File tidak disimpan. Pilih lokasi lain.':'Salinan belum terverifikasi. Periksa berkas yang tersimpan.')
   },d)}finally{stop=null;pick.disabled=false;cancel.hidden=true}
  };
  track(d,x)
 }));
 on('backup-check',()=>withVault('inspect',async(files,api)=>{
  const d=modal('Periksa file cadangan',body(shown('check-file-input','Pilih cadangan di perangkat ini','.age,.backup,application/octet-stream'),h`<div data-verdict role="status"></div>`),closeBtn('Tutup'));
  d.dataset.test='check-file-dialog';
  const area=$('[data-verdict]',d);
  let version=0;
  box(d,'check-file-input').onchange=async e=>{
   const file=e.target.files[0],id=++version;if(!file)return;
   area.textContent='Memeriksa berkas…';
   try{
    const proof=await files.checkPickedFile(file,P.packages.filter(x=>x.state==='verified'));
    if(!d.open||id!==version)return;
    if(proof.kind!=='match'){area.innerHTML=String(rawLabel('check-file-mismatch',mismatch));return}
    const x=proof.package;
    area.innerHTML=String(h`<div data-test="check-file-match">${body(h`<p>File cocok dengan cadangan ${x.fileName}.</p>${proof.renamed?'Nama file ini berbeda dari nama aslinya, tetapi isinya sama persis.':''}`,st(copyLabels[x.copyState]),x.copyState==='confirmed'?'':ctrl('Catat salinan ini',null,'','check-file-record','A-BAK-06','check'))}</div>`);
    const b=box(d,'check-file-record');if(b)b.onclick=()=>withVault('match-check',async()=>{
     const result=await checked(api,()=>api.recordMatched(x.id,'file',{sha256:proof.sha256,size:proof.size}));
     reflect(x,result.copyState);
     area.innerHTML=String(rawLabel('check-file-recorded',result.message))
    },d)
   }catch{warn('Berkas tidak dapat dibaca. Pilih kembali.',d)}
  }
 }));
 on('backup-restore',()=>withVault('restore-dialog',async(files,api)=>{
  let batch=P.uploads.find(u=>['receiving','complete','checked'].includes(u.status)),stop=null;
  const d=modal('Pulihkan dari cadangan',h`<div class="stack" data-upload></div><div data-test="recovery-error" class="err" role="alert" hidden></div>`,closeBtn('Tutup'),null,{width:548,after:()=>{
   stop?.abort();showStatus();d.replaceChildren()
  }});
  d.dataset.test='recovery-dialog';
  const region=$('[data-upload]',d),error=box(d,'recovery-error');
  function showStatus(){refresh().catch(()=>{})}
  async function run(fn){
   if(d.dataset.pending||!d.open)return;
   d.dataset.pending='yes';error.hidden=true;
   try{await fn()}catch(e){if(!d.open)return;error.textContent=e.userMessage||'Proses belum selesai. Periksa berkas atau jaringan, lalu coba lagi.';error.hidden=false}
   finally{delete d.dataset.pending}
  }
  const discard=()=>ctrl('Batal, hapus unggahan',null,'','upload-discard','A-BAK-12','trash');
  function wireDiscard(){
   const remove=box(d,'upload-discard');
   if(remove)remove.onclick=()=>run(async()=>{
    if(batch)await checked(api,()=>api.discardUpload(batch.id));
    closeDialog(d,true);tell('Unggahan dihapus.')
   })
  }
  function start(){
   region.innerHTML=String(body(batch?rawLabel('resume-hint','Lanjutkan unggahan '+batch.fileName+' dengan memilih berkas yang sama.'):'',
    shown('recovery-file-input','Berkas cadangan terenkripsi','.age,.backup,application/octet-stream'),
    h`<span class="small" role="status" data-progress></span>`,batch?discard():''));
   wireDiscard();
   const input=box(d,'recovery-file-input');
   input.onchange=e=>run(async()=>{
    const file=e.target.files[0];if(!file)return;
    if(batch&&(batch.fileName!==file.name||batch.size!==file.size))throw trouble('Pilih berkas yang sama atau hapus unggahan sebelumnya.');
    if(!batch){
     const key='file-'+file.name+'-'+file.size;
     const x=await checked(api,()=>api.startUpload({file_name:file.name,size:file.size,client_uuid:req(key)}),true);
     requests.delete(key);batch=x.upload
    }
    if(!d.open)return;
    input.disabled=true;stop=new AbortController();
    try{
     await files.uploadChunks({file,plan:batch,signal:stop.signal,
      putChunk:(index,chunk,hash)=>api.putChunk(batch.id,index,chunk,hash),
      onProgress:(done,total)=>{const p=$('[data-progress]',d);if(p)p.textContent='Mengunggah '+Math.floor(done*100/total)+'%'}
     });
     batch=(await checked(api,()=>api.completeUpload(batch.id))).upload;
     if(d.open)checkKey()
    }catch(e){
     if(d.open)start();
     throw trouble(e instanceof files.UploadFailed?e.message:'Unggahan terputus. Pilih kembali berkas untuk melanjutkan.')
    }finally{stop=null;input.disabled=false}
   })
  }
  function checkKey(){
   region.innerHTML=String(body(h`<b class="vault-code">${batch.fileName}</b>`,
    shown('recovery-key-file','Pilih berkas kunci pemulihan','.txt,.key,text/plain'),
    h`<label class="fld"><span class="flab">Atau tempel kunci</span><input type="password" class="in" data-test="recovery-key-text" autocomplete="off" maxlength="512"></label>
    <span data-test="recovery-key-fingerprint" class="small"></span>`,
    h`<div class="row">${discard()}${ctrl('Periksa cadangan',null,'','recovery-check','A-BAK-13','file-check',{kind:'p'})}</div>`));
   wireDiscard();
   const text=box(d,'recovery-key-text'),file=box(d,'recovery-key-file'),signature=box(d,'recovery-key-fingerprint');
   let seq=0;
   text.oninput=async()=>{
    const id=++seq,value=files.extractIdentity(text.value);
    signature.textContent='';
    if(!value)return;
    const result=await files.identityFingerprint(value).catch(()=>null);
    if(id===seq&&result)signature.textContent='Sidik jari kunci ini: '+result
   };
   file.onchange=()=>run(async()=>{
    const data=file.files[0];if(!data)return;
    if(data.size>65536)throw trouble('Pilih berkas kunci pemulihan yang diunduh sebelumnya.');
    text.value=files.extractIdentity(await data.text())||'';file.value='';await text.oninput();
    if(!text.value)throw trouble('Kunci tidak ditemukan di dalam berkas.')
   });
   box(d,'recovery-check').onclick=()=>run(async()=>{
    let key=files.extractIdentity(text.value);
    if(!key)throw trouble('Pilih berkas kunci atau tempel kunci pemulihan yang lengkap.');
    text.value='';file.value='';signature.textContent='';seq++;
    try{
     const result=await checked(api,()=>api.checkUpload(batch.id,key),true);
     batch=result.upload;
     if(d.open)confirmStep(result.summary)
    }finally{key=null}
   })
  }
  function confirmStep(info){
   const count=items=>Object.entries(items||{}).map(([k,v])=>[k.replaceAll('_',' '),fmt(v)]);
   region.innerHTML=String(body(facts([['Tanggal cadangan',info.created_at.wib],['Ruang dibutuhkan',size(info.needed_bytes)],['Ruang tersedia',size(info.free_bytes)]]),
    Tools.details('Isi cadangan',facts(count(info.counts))),
    count(info.newer).length?Tools.details('Data sesudah cadangan yang akan hilang',facts(count(info.newer)),true):'',
    info.older_schema?banner('warn','Versi lama','Struktur data akan disesuaikan saat pemulihan.'):'',
    info.capacity_ok?'':banner('bad','Ruang tidak cukup','Tambah ruang kosong sebelum memulihkan.'),
    ctrl('Latihan pemulihan',null,'','recovery-rehearse',null,'play',{disabled:!info.capacity_ok}),
    h`<p>Pemulihan mengganti data aktif dengan isi cadangan. Perubahan setelah tanggal tersebut akan hilang. Jalankan latihan terlebih dahulu.</p>`,
    field('confirmation','Ketik PULIHKAN','',{full:true,limit:40}),
    h`<div class="row">${discard()}${ctrl('Pulihkan',null,'','recovery-start','A-BAK-14','archive-restore',{kind:'dp',disabled:true})}</div>`));
   wireDiscard();
   const input=$('[name=confirmation]',d),start=box(d,'recovery-start');
   input.oninput=()=>start.disabled=input.value!=='PULIHKAN'||!info.capacity_ok;
   const begin=mode=>run(async()=>{
    if(!info.capacity_ok||mode==='recovery'&&input.value!=='PULIHKAN')return;
    const id=mode+batch.id;
    const result=await checked(api,()=>api.startRecovery({upload:batch.id,mode,confirmation:mode==='recovery'?input.value:null,client_uuid:req(id)}),true);
    requests.delete(id);closeDialog(d,true);tell(result.message)
   });
   box(d,'recovery-rehearse').onclick=()=>begin('rehearsal');start.onclick=()=>begin('recovery')
  }
  if(batch?.status==='checked'&&batch.summary)confirmStep(batch.summary);
  else if(batch?.status==='complete')checkKey();
  else start()
 }));
 on('vault-close',(_,{id})=>{
  if(!ready())return;
  confirmAction('Tutup pemulihan?','Pastikan data dan berkas yang dipulihkan sudah sesuai.','Tutup pemulihan',()=>withVault('close',async(_,api)=>{
   const result=await checked(api,()=>api.closeRecovery(id));await refresh();tell(result.message)
  }))
 });
 return {view,action}
})();
