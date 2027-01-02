'use strict';
// Adapt native language segments. Preserve the DOM, draft controls and chosen options on a language change.
((L)=>{
 const original=new WeakMap(),skip='[translate="no"],.a4,svg,style,script,textarea,kbd,code,.paper,.printed-slip,.struk,.receipt,.ticket,.slip,.thermal,.auth-v .art,.pj,.pt-b,.me .clip:first-child,.num.amt,option:not([value]),[contenteditable=true]';
 const attrs=['aria-label','placeholder','title','data-tip','data-l','alt'];
 function renderText(node,key){
  let a=original.get(node);const raw=key?node.getAttribute(key):node.data;
  if(!raw?.trim())return;
  if(!a&&L.now==='id')return;
  if(!a)original.set(node,a=new Map());
  const prev=a.get(key);if(raw===prev?.shown&&L.now===prev.lang)return;
  const source=raw===prev?.shown?prev.source:raw;
  let shown=L.text(source);
  if(L.now==='en'&&source.trim()==='Masuk'&&!node.parentElement.closest('.auth'))shown=source.replace('Masuk','Incoming');
  if(shown!==raw){if(key)node.setAttribute(key,shown);else node.data=shown}
  a.set(key,{source,shown,lang:L.now})
 }
 const touch=n=>{if(n.nodeType===3)renderText(n,'');else if(n.nodeType===1)for(const a of attrs)if(n.hasAttribute(a))renderText(n,a)};
 L.apply=function(root,reverse=false){
  if(!root||!reverse&&L.now==='id'||(root.nodeType===3?root.parentElement:root)?.closest?.(skip))return;
  const F=NodeFilter,tw=document.createTreeWalker(root,F.SHOW_ELEMENT|F.SHOW_TEXT,{acceptNode:n=>n.nodeType===1&&n.matches(skip)?F.FILTER_REJECT:F.FILTER_ACCEPT});
  touch(root);for(let n=tw.nextNode();n;n=tw.nextNode())touch(n)
 };
 L.options=by=>h`<div class="segc" role="group" translate="no"${at(by?{'aria-labelledby':by}:{'aria-label':'Bahasa / Language'})}>${L.LIST.map(x=>h`<button type="button" data-act="lang" data-v="${x.id}" lang="${x.id}" aria-label="${x.name}" aria-pressed="${String(L.now===x.id)}">${by?x.short:x.name}</button>`)}</div>`;
 function protect(){
  const data=AppData.project?.projects()||AppData.retail?.catalog||[];
  L.protect(data.flatMap(x=>[x.name,x.buyer,x.pic,x.note,x.notes,...(x.items||[]).map(y=>y.name)]))
 }
 function apply(){
  protect();L.apply(document.body,true);
  for(const el of $$('[data-act=lang]'))el.setAttribute('aria-pressed',String(L.now===el.dataset.v));
  if(!entryRequired)U.level()
 }
 L.add('en',{
  "Pengaturan": "Settings",
  "Cari pengaturan": "Search settings",
  "Bagian pengaturan": "Settings sections",
  "Kembali ke aplikasi": "Back to application",
  "Kembali ke daftar pengaturan": "Back to settings",
  "Tidak ada pengaturan yang cocok.": "No matching settings.",
  "Preferensi": "Preferences",
  "Bahasa aplikasi": "App language",
  "Struk dan dokumen tetap dalam bahasa Indonesia.": "Receipts and documents remain in Indonesian.",
  "Saat membuka lonceng": "When opening notifications",
  "Pilihan awal": "Default filter",
  "Semua pemberitahuan tetap dapat dibuka.": "All notifications remain available.",
  "Tampilkan yang belum dibaca": "Show unread first",
  "Kondisi aktif": "Active conditions",
  "Sebelumnya": "Earlier",
  "Baru saja": "Just now",
  "{0} menit lalu": "{0} [minute|minutes] ago",
  "{0} jam lalu": "{0} [hour|hours] ago",
  "Atur pemberitahuan": "Notification settings",
  "Semua sudah dibaca": "All caught up",
  "Belum ada pemberitahuan": "No notifications yet",
  "Cari produk atau transaksi": "Find products or sales",
  "Cari proyek atau dokumen": "Find projects or files",
  "Cari proyek atau klien": "Find projects or clients",
  "Lengkapi isian ini.": "Complete this field.",
  "Pilih satu untuk melanjutkan.": "Select an option to continue.",
  "Gunakan alamat email yang lengkap.": "Enter a complete email address.",
  "Periksa tanggal yang dimasukkan.": "Check the date.",
  "Masukkan angka yang valid.": "Enter a valid number.",
  "Periksa kembali format isian ini.": "Check the format of this field.",
  "Simpan perubahan": "Save changes",
  "Pilih tanggal": "Choose date",
  "Bulan sebelumnya": "Previous month",
  "Bulan berikutnya": "Next month",
  "Sekarang {0}": "Currently {0}",
  "Buka halaman sesuai peran Anda di toko ini.": "Open a page available to your role in this store.",
  "Ganti berkas": "Replace file",
  "Lepas berkas": "Remove file",
  "atau letakkan di sini": "or drop it here",
  "Letakkan satu berkas.": "Drop one file.",
  "Setiap tahun": "Every year",
  "Kembali ke {0}": "Back to {0}",
  "Ubah": "Edit",
  "Rincian": "Details",
  "Struk": "Receipt",
  "Lihat": "View",
  "Buka": "Open",
  "Pintasan papan tombol": "Keyboard shortcuts",
  "Tentang pratinjau": "About this preview",
  "Tandai dibaca": "Mark as read",
  "Tandai semua dibaca": "Mark all as read",
  "Susunan format nomor": "Number format",
  "Pilih bagian dan pemisah. Gunakan panah untuk mengubah urutan.": "Choose parts and separators. Use the arrows to reorder them.",
  "Pengaturan umum": "General settings",
  "Atur deret nomor": "Configure number series",
  "Pola lanjutan (format teknis)": "Advanced pattern (technical format)",
  "Pola teknis": "Technical pattern",
  "Nomor contoh": "Sample number",
  "Urutan": "Sequence",
  "Kode usaha": "Company code",
  "Kode dokumen": "Document code",
  "Teks tetap": "Fixed text",
  "Geser ke kiri bagian {0}": "Move part {0} to the left",
  "Geser ke kanan bagian {0}": "Move part {0} to the right",
  "Hapus bagian {0}": "Remove part {0}",
  "Pemisah sebelum bagian {0}": "Separator before part {0}",
  "Teks tetap bagian {0}": "Fixed text for part {0}",
  "Gunakan satu bagian Urutan.": "Include one sequence part.",
  "Pulihkan": "Restore",
  "Umum": "General",
  "Isian": "Fields",
  "Kalimat": "Wording",
  "Pemakaian": "Usage",
  "Versi": "Versions",
  "Pratinjau": "Preview",
  "Ukuran kertas": "Paper size",
  "Pengaturan templat": "Template settings",
  "Nama jenis dokumen": "Document type name",
  "Ubah isian {0}": "Edit field {0}",
  "Isi dokumen": "Document fields",
  "Isian baru": "New field",
  "Diisi saat membuat dokumen": "Filled in when creating a document",
  "Data untuk pratinjau": "Preview data",
  "Tanpa data proyek": "Without project data",
  "Versi {0} dipakai": "Version {0} in use",
  "Draf versi {0}": "Draft version {0}",
  "Uji di proyek memakai versi tersimpan.": "Project testing uses the saved version.",
  "Pas lebar": "Fit width",
  "Pas halaman": "Fit page",
  "Simpan versi baru": "Save new version",
  "Simpan templat": "Save template",
  "Susunan bagian nomor": "Number parts",
  "mengikuti Kuitansi induk": "matches the parent receipt",
  "Lampiran Kuitansi mengikuti nomor Kuitansi induk. Nomor lama tetap tersimpan setelah revisi, pembatalan, dan perubahan format.": "Receipt attachments share their receipt number. Previous numbers are retained after revision, voiding and format changes.",
  "Nomor contoh mengikuti deret dan tanggal hari ini. Nomor diambil saat penerbitan. Nomor lama tetap tersimpan.": "The example uses today's date and the current series. Numbers are assigned at issue. Previous numbers are kept.",
  "Lembar templat": "Template page",
  "Draf": "Draft",
  "Uji di proyek": "Try in project",
  "Nama proyek": "Project name",
  "Ukuran tampilan": "Zoom",
  "Perkecil": "Zoom out",
  "Perbesar": "Zoom in",
  "Templat v{0} tersimpan.": "Template v{0} saved.",
  "Tambahkan Tahun untuk deret yang dimulai ulang setiap tahun.": "Add a year for an annually repeating series."
});
 L.use(L.device());
 on('lang',(b,{v})=>{
  const inForm=b.closest('.auth');L.keep(L.use(v));apply();
  (b.isConnected&&b.closest(".set-p")?b:inForm?$('button[data-act=lang][data-v="'+v+'"]'):$$('.me').find(x=>x.offsetWidth))?.focus({preventScroll:true})
 });
 AppData.steps.push(()=>{if(L.now==='en')protect()});
 const changes=new MutationObserver(entries=>{
  if(L.now==='id')return;
  const nodes=new Set();for(const ev of entries){
   if(ev.type==='childList')for(const el of ev.addedNodes)nodes.add(el);
   else nodes.add(ev.target)
  }
  for(const el of nodes)if(el.isConnected&&!nodes.has(el.parentElement))L.apply(el)
 });
 changes.observe(document.body,{childList:true,subtree:true,characterData:true});
})(Languages);
