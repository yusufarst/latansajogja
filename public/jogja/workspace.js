'use strict';
(()=>{
 const J=AppData.project,D=Docs,{form,body,end,button,attachment}=Tools;
 const variables=p=>D.library(p.scope).variables;
 AppData.variableCard=p=>card('Variabel bersama',variables(p).length?facts(variables(p).map(x=>[x.name,p.shared?.[x.key]||'Belum diisi'])):facts([['Proyek',p.name],['Klien',p.buyer],['Pesanan',p.order||'–']]),{acts:h`${!LJ.ro(p)&&variables(p).length?button('Isi variabel','shared-edit','','edit'):''}${isOwner?B('Kelola','#templat/variabel','settings','',{small:true}):''}`});
 AppData.linkedVariables=(p,e)=>facts(variables(p).filter(x=>D.tokens(e).includes(x.key)).map(a=>[a.name,p.shared?.[a.key]||'Belum diisi']));
 on('shared-edit',()=>{
  const p=J.current;if(!p||LJ.ro(p))return;
  form('Variabel bersama',h`${variables(p).map(x=>field(x.key,x.name,p.shared?.[x.key]||'',{area:x.type==='long',type:x.type==='long'?'text':x.type,optional:true,limit:170}))}`,(values,d)=>{
   return Bridge.shared(p,values)
  })
 });
 function differences(rows){
  if(!rows.length)return h`<p class="muted">Tidak ada perbedaan nilai yang dapat ditampilkan.</p>`;
  return h`<div class="version-changes"><b>${rows.length} perubahan</b>
   <div class="changes-head"><span>Bidang</span><span>Sebelumnya</span><span>Sekarang</span></div>
   ${rows.map(([field,old,value])=>h`<div class="changes-row"><b>${field}</b><span><small>Sebelumnya</small>${old}</span><span><small>Sekarang</small>${value}</span></div>`)}</div>`
 }
 function earlier(p,k,i){
  const versions=p.versions[k]||[],v=versions[i];
  return v?versions.findLastIndex((x,j)=>j<i&&x.number===v.number&&x.fields):-1
 }
 AppData.compareVersions=(p,k,i)=>earlier(p,k,i)<0?'':B('Bandingkan','version-compare','list-checks','t',{small:true,data:{k,id:i},aria:'Bandingkan versi '+(i+1)});
 on('version-compare',(_,{k,id})=>{
  const p=J.current;if(!p||!J.activeDoc(k)||p.scope!==J.company||!J.buy&&k==='PO')return;
  const i=+id,n=earlier(p,k,i);if(n<0)return;
  const old=p.versions[k][n],current=p.versions[k][i];
  modal('Bandingkan versi',body(facts([['Dokumen',J.titles[k]],['Nomor',current.number],['Versi',(n+1)+' → '+(i+1)],current.fields.revisionReason&&['Alasan revisi',current.fields.revisionReason]]),differences(D.compare(p,k,old.fields,current.fields))),closeBtn('Tutup'),null,{width:690})
 });
 on('source-compare',()=>{
  const p=J.current,k=J.code;if(!p||!J.activeDoc(k)||!J.editor)return;
  modal('Perubahan sumber',body(h`<p>Salinan terbit tetap utuh.</p>`,differences(D.compare(p,k,J.editor))),closeBtn('Tutup'),null,{width:690})
 });
 function review(p,x,e,final){
  const changes=D.change(p,x.key,e),missing=final?[]:D.missingVars(p,D.spec(x.key,p.scope),e);
  const pair=x.key==='LKW'?(final?'Nomor dan versi mengikuti kuitansi.':J.done(p,'KW')&&!p.drafts.KW?'Buat revisi kuitansi untuk menerbitkan lampiran ini.':'Lampiran diterbitkan bersama kuitansi dan memakai nomor yang sama.'):x.key==='KW'&&LJ.hasAttachment(p)?'Lampiran Kuitansi ikut diterbitkan dengan nomor yang sama.':'';
  return h`${pair?h`<p class="muted small">${pair} ${B(x.key==='KW'?'Buka lampiran':'Buka kuitansi',J.url(p,'dok/'+(x.key==='KW'?'LKW':'KW')),null,'t',{small:true})}</p>`:''}${changes.length?banner('warn',final?'Sumber berubah':'Data berubah',changes.join(', ')+(final?'. Salinan terbit tetap utuh.':'. Tinjau sumber sebelum menerbitkan.'),final?button('Bandingkan','source-compare',x.key,'list-checks'):''):''}
   ${missing.length?banner('warn','Data proyek belum lengkap',missing.map(k=>'{'+k+'}').join(', '),B('Data proyek',J.url(p,'data'),'arrow-right','t',{small:true})):''}
   ${!final&&e.revision?h`<p class="muted small">Revisi · ${e.localNo}</p>`:''}`
 }
 AppData.sourceReview=review;
 AppData.issuedInfo=(p,x,e)=>{
  const k=x.key,v=J.version(p,k),i=p.versions[k].indexOf(v),day=dateID(v.date),who=v.by;
  const fold=(ic,title,hint,inside,open=false)=>h`<details class="grp" ${open?'open':''}><summary>${icon(ic)}<h2>${title}</h2><span class="push small muted clip">${hint}</span></summary>${inside}</details>`;
  const info=facts([['Tanggal',day],who&&['Diterbitkan',h`${who}<span class="sub">${v.stamp}</span>`],['Penanda tangan',e.sign],['Nomor',v.number],['Versi',i+1],v.void&&['Alasan pembatalan',v.void],e.revisionReason&&['Alasan revisi',e.revisionReason]]);
  const fields=J.fieldsFor(e).filter(([id])=>!['date','body'].includes(id)&&e[id]).map(([id,label,o])=>[label,o?.type==='date'?dateID(e[id]):e[id]]);
  return h`<div class="stack" id="native-fields">${review(p,x,e,true)}${AppData.signedArea(p,k)}
    ${fold('info','Keterangan',day,info,true)}
    ${fold('file','Isi dokumen','Versi '+(i+1),h`<div class="stack-s">${facts([...fields,e.notes&&['Catatan',e.notes]])}${e.body?h`<p>${e.body}</p>`:''}${e.attachment?B('Lihat lampiran','editor-proof','eye','t',{small:true}):''}</div>`)}
    ${fold('history','Riwayat versi',p.versions[k].length+' versi',h`<div class="row-w">${B('Buka riwayat','doc-history','history','t',{small:true,data:{id:k}})}${AppData.compareVersions(p,k,i)}</div>`)}
   </div>`
 };
 on('source-refresh',()=>{
  const p=J.current,k=J.code,e=J.editor;if(!p||!e||J.final||LJ.ro(p))return;
  const changed=D.change(p,k,e),n=D.spec(k,p.scope);if(!changed.length||!n)return;
  const current=D.signature(p,k,e);
  modal('Tinjau perubahan',body(facts([['Dokumen',n.name],['Sumber berubah',changed.join(', ')]]),
   differences(D.compare(p,k,e)),h`<p>Isian manual yang masih berlaku dipertahankan. Versi terbit sebelumnya tetap utuh.</p>`),
   h`${closeBtn()}${send('Perbarui draf','refresh')}`,(_,d)=>{
    if(e!==J.editor||LJ.ro(p)||D.signature(p,k,e)!==current)return warn('Sumber berubah. Tinjau kembali sebelum melanjutkan.',d);
    const old=structuredClone(e),previous=p.drafts[k];D.refresh(p,k,e);p.drafts[k]={...e};
    if(!J.record(p,'meninjau perubahan sumber '+k)){Object.assign(e,old);if(previous)p.drafts[k]=previous;else delete p.drafts[k];return}
    closeDialog(d,true);repaint();tell('Draf diperbarui.')
   },{width:690})
 });

 function selected(){
  const p=J.current,k=J.code,v=p&&J.version(p,k);return p&&J.canScope(p.scope)&&p.scope===J.company&&J.final&&v&&!v.void&&(k!=='PO'||J.buy)?{p,k,v}:null
 }
 function oldFile(k,version,index,title){
  return B(title,'signed-prior','eye','t',{small:true,data:{k,version,index}})
 }
 on('signed-prior',(_,d)=>{
  const p=J.current;if(!p||p.scope!==J.company||d.k==='PO'&&!J.buy)return;
  const v=p.versions[d.k]?.[d.version],f=d.index==='last'?v?.signed:v?.signedLog?.[d.index];if(f)Tools.showFile(f)
 });
 AppData.signedHistory=(p,k,v,i)=>v.signed?h`<div class="stack-s">${oldFile(k,i,'last','Dokumen bertanda tangan · v'+(i+1))}${(v.signedLog||[]).map((x,n)=>oldFile(k,i,n,'Salinan lama · '+x.name))}</div>`:'';
 AppData.signedArea=(p,k)=>{
  const v=J.version(p,k);if(!v)return '';
  const f=v.signed,rev=p.versions[k].indexOf(v),edit=!LJ.ro(p)&&!v.archived&&!v.void,meta='Versi '+(rev+1)+' · '+v.number;
  const row=f?h`<div class="filer sig-row">${icon(f.data.startsWith('data:image')?'camera':'file')}<div class="grow"><span class="nm clip" title="${f.name}">${f.name}</span><span class="sig-meta" title="${meta}">Versi ${rev+1} · <span class="num">${v.number.split('/').map((part,i)=>i?h`/<wbr>${part}`:part)}</span></span></div><div class="fa">${IB('eye','Lihat '+f.name,'signed-view',{small:true,tip:'Lihat'})}${IB('download','Unduh '+f.name,'signed-save',{small:true,tip:'Unduh'})}${edit?IB('refresh','Ganti berkas','signed-add',{small:true,tip:'Ganti berkas'}):''}</div></div>`:'';
  return h`<section class="grp sig ${f?'sig-has':'sig-nil'}"><div class="row sig-h">${icon('sign','i-s')}<h2 class="grow">Dokumen bertanda tangan</h2>${!f?h`<span class="muted small">Belum diunggah</span>`:''}</div>${row}
   ${v.signedLog?.length?h`<details class="old-sig"><summary>Berkas sebelumnya (${v.signedLog.length})</summary><ul class="stack-s">${v.signedLog.map((z,i)=>h`<li>${oldFile(k,rev,i,z.name)}<small class="muted">Diganti ${z.out.by} · ${z.out.date} · ${z.out.why}</small></li>`)}</ul></details>`:''}
   ${!f&&edit?h`<div class="sig-up">${B('Unggah dokumen bertanda tangan','signed-add','upload','',{small:true})}</div>`:''}</section>`
 };
 on('signed-view',()=>{const t=selected();if(t?.v.signed)Tools.showFile(t.v.signed)});
 on('signed-save',()=>{const f=selected()?.v.signed;if(f)location.assign(f.url)});
 on('signed-add',()=>{
  const ref=selected();if(!ref||LJ.ro(ref.p))return;
  const {p,k,v}=ref,old=v.signed,revision=p.versions[k].indexOf(v)+1;
  form(old?'Ganti dokumen bertanda tangan':'Unggah dokumen bertanda tangan',h`<div class="full">${facts([['Dokumen',J.titles[k]],['Nomor',v.number],['Versi',revision]])}</div>${attachment('signed','Berkas PDF atau gambar','.pdf,image/png,image/jpeg',true)}${old?field('why','Alasan penggantian','',{required:true,full:true}):''}`,async(x,d,f)=>{
  if(!d.isConnected||selected()?.v!==v||LJ.ro(p))return;
  if(old&&!x.why?.trim())return markField(f.elements.why,'Isi alasan penggantian.');
  return Bridge.submit('PATCH','/documents/'+v.serverId,{upload_signed:true,signed_file:f.elements.signed.files[0],previous_file:old?.id||0,replacement_reason:x.why||null})
  },{width:480,label:old?'Ganti berkas':'Unggah'})
 });
 on('doc-print',()=>{
  if(!J.current||!J.editor||J.code==='PO'&&!J.buy)return;
  Bridge.downloadDocument(J.current,J.code,J.editor,J.final,true);
 });
})();
