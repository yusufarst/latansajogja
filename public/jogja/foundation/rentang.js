'use strict';
// Local calendar only. No accounts, application state, seed records or frozen reference clock.
const Ranges=(()=>{
 const C={uniq:list=>Array.from(new Set(list))},state=new Map(),defaults=new Map(),hooks=new Map();
 const A={narrow:()=>matchMedia('(max-width: 640px)').matches,on,q:k=>state.get(k),setQ:patch=>{for(const [k,v] of Object.entries(patch))apply(k,v)}};
  const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
  const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  Object.assign(C, { BULAN, BLN, HARI });
  const WIB = 7 * 3600e3;
  C.ts=()=>Date.now();
  const wib = (t) => new Date((typeof t === 'number' ? t : Date.parse(t)) + WIB); // read with getUTC*
  const p2 = (n) => String(n).padStart(2, '0');
  C.isoOf = (t) => { const d = wib(t); return `${d.getUTCFullYear()}-${p2(d.getUTCMonth() + 1)}-${p2(d.getUTCDate())}`; };
  C.today = () => C.isoOf(C.ts());
  C.year = () => Number(C.today().slice(0, 4));
  const parts = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
    if (!m) return null;
    const y = +m[1], mo = +m[2], d = +m[3];
    const t = new Date(Date.UTC(y, mo - 1, d));
    return t.getUTCMonth() === mo - 1 && t.getUTCDate() === d ? { y, m: mo, d, t } : null;
  };
  C.validDate = (iso) => !!parts(iso);
  C.addDays = (iso, n) => { const p = parts(iso); return p ? new Date(p.t.getTime() + n * 864e5).toISOString().slice(0, 10) : null; };
  C.addMonths = (iso, n) => {
    const p = parts(iso);
    if (!p) return null;
    const t = new Date(Date.UTC(p.y, p.m - 1 + n, 1));
    const last = new Date(Date.UTC(t.getUTCFullYear(), t.getUTCMonth() + 1, 0)).getUTCDate();
    t.setUTCDate(Math.min(p.d, last));
    return t.toISOString().slice(0, 10);
  };
  C.daysBetween = (a, b) => { const x = parts(a), y = parts(b); return x && y ? Math.round((y.t - x.t) / 864e5) : null; };
  C.weekday = (iso) => { const p = parts(iso); return p ? p.t.getUTCDay() : null; };

 const F=C.fmt={num:fmt,
    short: (x) => { const p = parts(x && x.length > 10 ? C.isoOf(x) : x); return p ? `${p.d} ${BLN[p.m - 1]} ${p.y}` : '–'; },
    day: (x) => { const p = parts(x && x.length > 10 ? C.isoOf(x) : x); return p ? `${HARI[p.t.getUTCDay()]}, ${p.d} ${BULAN[p.m - 1]} ${p.y}` : '–'; },
 };
  C.PERIODS = [['hari-ini', 'Hari ini'], ['kemarin', 'Kemarin'], ['minggu-ini', 'Minggu ini'], ['minggu-lalu', 'Minggu lalu'], ['7-hari', '7 hari terakhir'],
    ['30-hari', '30 hari terakhir'], ['bulan-ini', 'Bulan ini'], ['bulan-lalu', 'Bulan lalu'], ['3-bulan', '3 bulan terakhir'], ['6-bulan', '6 bulan terakhir'],
    ['tahun-ini', 'Tahun ini'], ['tahun-lalu', 'Tahun lalu'], ['semua', 'Semua waktu']];
  /* Periods of the compact date range only. They are read everywhere, so an address keeps its meaning for every role. */
  const MORE = { 'triwulan-ini': 'Triwulan ini', 'semester-ini': 'Semester ini', 'tahun-berjalan': 'Tahun ini' };
  C.period = function (key) {
    const t = C.today(), y = +t.slice(0, 4), m1 = t.slice(0, 8) + '01', wd = (C.weekday(t) + 6) % 7, mon = C.addDays(t, -wd), mm = +t.slice(5, 7) - 1, q3 = mm - (mm % 3), half = mm > 5;
    const r = { 'hari-ini': [t, t], kemarin: [C.addDays(t, -1), C.addDays(t, -1)], 'minggu-ini': [mon, C.addDays(mon, 6)],
      'minggu-lalu': [C.addDays(mon, -7), C.addDays(mon, -1)], '7-hari': [C.addDays(t, -6), t], '30-hari': [C.addDays(t, -29), t],
      'bulan-ini': [m1, C.addDays(C.addMonths(m1, 1), -1)], 'bulan-lalu': [C.addMonths(m1, -1), C.addDays(m1, -1)], '3-bulan': [C.addMonths(t, -3), t],
      '6-bulan': [C.addMonths(t, -6), t], 'tahun-ini': [`${y}-01-01`, `${y}-12-31`], 'tahun-lalu': [`${y - 1}-01-01`, `${y - 1}-12-31`],
      'triwulan-ini': [`${y}-${p2(q3 + 1)}-01`, C.addDays(C.addMonths(`${y}-${p2(q3 + 1)}-01`, 3), -1)],
      'semester-ini': half ? [`${y}-07-01`, `${y}-12-31`] : [`${y}-01-01`, `${y}-06-30`], 'tahun-berjalan': [`${y}-01-01`, t], semua: [null, null]
    }[key];
    if (r) return { key, label: MORE[key] || C.PERIODS.find((p) => p[0] === key)[1], from: r[0], to: r[1] };
    const m = /^(\d{4}-\d\d-\d\d)\.\.(\d{4}-\d\d-\d\d)$/.exec(key || '');
      if (m && C.validDate(m[1])
        && C.validDate(m[2])) return { key, custom: true, from: m[1], to: m[2], label: m[1] === m[2] ? F.short(m[1]) : `${F.short(m[1])} – ${F.short(m[2])}` };
    return C.period('semua');
  };
  C.inPeriod = (x, key) => {
    const p = typeof key === 'string' ? C.period(key) : key;
    if (!p.from) return true;
    if (!x) return false;
    const d = x.length > 10 ? C.isoOf(x) : x;
    return d >= p.from && d <= p.to;
  };
/* The range of dates in the compact look: ready periods at the left, two months beside them, and nothing changes before "Terapkan".
   A day is a day of the calendar in Jakarta, both ends count, and a week starts on Monday. The result is the same text in the address as everywhere:
   the name of a period or "from..to", read by C.period and applied by the page itself. */
(function (w) {
  'use strict';
  const { h } = U;
  /* Five periods and one's own range (OD-94). "Tahun ini" is the calendar year up to today. Every other period C.period knows stays valid in an address and shows as a range. */
  const LIST = ['hari-ini', 'minggu-ini', 'bulan-ini', 'tahun-berjalan', 'semua'];
  const DAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'], month = (ym) => `${C.BULAN[+ym.slice(5) - 1]} ${ym.slice(0, 4)}`, step = (ym, n) => C.addMonths(`${ym}-01`, n).slice(0, 7);
  const span = () => (A.narrow() ? 1 : 2), last = (ym) => C.addDays(`${step(ym, 1)}-01`, -1);
  /** The first month to show, so that the end of the range is in view. */
  const from = (d) => {
    const end = (d.to || d.from || C.today()).slice(0, 7), start = (d.from || end).slice(0, 7);
    return start === end || span() === 1 ? (span() === 1 ? end : start) : step(end, -1);
  };
  const begin = (d) => { const p = C.period(A.q(d.k) || d.d); d.pick = LIST.includes(p.key) ? p.key : null; d.from = p.from; d.to = p.to; d.ym = from(d); d.was = `${d.from}..${d.to}`; };
  const length = (d) => Math.round((Date.parse(d.to) - Date.parse(d.from)) / 864e5) + 1;

  function monthOf(d, ym, i) {
    const lead = (C.weekday(`${ym}-01`) + 6) % 7, n = +last(ym).slice(8), t = C.today(), focus = d.focus || d.from || t,
      there = focus.slice(0, 7) >= d.ym && focus.slice(0, 7) <= step(d.ym, span() - 1) ? focus : `${d.ym}-01`, Y = +t.slice(0, 4),
      years = C.uniq([...Array.from({ length: 12 }, (_, k) => Y - 9 + k), +ym.slice(0, 4)]).sort();
    const day = (k) => {
      const x = `${ym}-${String(k).padStart(2, '0')}`, a = x === d.from, z = x === d.to, mid = d.from && d.to && x > d.from && x < d.to;
      return h`<button type="button" data-act="rng-day" data-v="${x}" class="${[a ? 'a' : '', z ? 'z' : '', mid ? 'mid' : '', x === t ? 'now' : ''].join(' ')
        .trim()}"${U.at(
        { 'aria-label': `${F.day(x)}${a ? ', tanggal mulai' : ''}${z ? ', tanggal akhir' : ''}`, 'aria-pressed': String(a || z),
          tabindex: x === there ? 0 : -1 })}><span>${k}</span></button>`;
    };
    return h`<section class="rng-m" data-key="bulan-${i}" aria-label="${month(
      ym)}"><header>${i ? ''
        : U.iconBtn('chev-left', 'Bulan sebelumnya', { act: 'rng-go', small: true, data: { n: -1 } })}${i ? h`<b>${month(ym)}</b>`
          : h`<div class="rng-s"><select class="sel" data-rng="m" aria-label="Bulan">${C.BULAN.map(
            (b, k) =>
              h`<option value="${k + 1}"${U.at(
                { selected: k + 1 === +ym.slice(5) })}>${b}</option>`)}</select><select class="sel" data-rng="y" aria-label="Tahun">${years.map(
              (q) => h`<option${U.at({ selected: q === +ym.slice(0, 4) })}>${q}</option>`)}</select></div>`}${i === span() - 1
            ? U.iconBtn('chev-right', 'Bulan berikutnya', { act: 'rng-go', small: true, data: { n: 1 } }) : ''}</header>
      <div class="rng-d" aria-hidden="true">${DAYS.map(
        (x) => h`<span>${x}</span>`)}</div><div class="rng-g">${Array.from({ length: lead },
          () => h`<i></i>`)}${Array.from({ length: n }, (_, k) => day(k + 1))}</div></section>`;
  }
  const said = (d) =>
    (d.from && d.to ? h`<b>${F.short(d.from)}${d.from === d.to ? '' : ` – ${F.short(d.to)}`}</b> <span>${F.num(length(d))} hari</span>`
      : d.from ? h`<b>Mulai ${F.short(d.from)}</b><span>Pilih tanggal akhir</span>`
        : d.pick === 'semua' ? h`<b>Semua waktu</b>` : h`<span>Pilih tanggal mulai</span>`);

  A.range = {
    list: LIST.map((k) => [k, C.period(k).label]), wide: 680,
    view: (d) => {
      if (!d.ym) begin(d);
      const ready = !!(d.from && d.to) || d.pick === 'semua';
      return h`<div class="rng"><div class="rng-p" role="group" aria-label="Pilihan cepat">${LIST.map(
        (k) =>
          h`<button type="button" data-act="rng-set" data-v="${k}"${U.at(
            { 'aria-pressed': String(d.pick === k), autofocus: d.pick === k })}>${C.period(k).label}</button>`)}<button type="button" data-act="rng-own"${U.at(
          { 'aria-pressed': String(!d.pick), autofocus: !d.pick })}>Pilih sendiri</button></div>
      <div class="rng-c">${Array.from({ length: span() }, (_, i) => monthOf(d, step(d.ym, i), i))}</div>
      <footer class="rng-f"><p role="status">${said(
        d)}</p>${U.btn('Batal',
          { act: 'rng-no', small: true })}${U.btn('Terapkan', { act: 'rng-ok', small: true, kind: 'p', disabled: !ready })}</footer></div>`;
      },
    mount: (el, d, L) => {
      el.__rng = { d, L };
      el.addEventListener('change',
        (e) => {
          const k = e.target.dataset.rng;
          if (!k) return;
          const [y, m] = d.ym.split('-');
          d.ym = k === 'm' ? `${y}-${String(e.target.value).padStart(2, '0')}` : `${e.target.value}-${m}`;
          L.paint();
          el.querySelector(`[data-rng="${k}"]`)?.focus({preventScroll:true});
        });
      el.addEventListener('keydown', (e) => {
        const b = e.target.closest('[data-act="rng-day"]'); if (!b) return; const x = b.dataset.v, wd = (C.weekday(x) + 6) % 7;
        const to = { ArrowLeft: () => C.addDays(x, -1), ArrowRight: () => C.addDays(x, 1), ArrowUp: () => C.addDays(x, -7), ArrowDown: () => C.addDays(x, 7),
          Home: () => C.addDays(x, -wd), End: () => C.addDays(x, 6 - wd), PageUp: () => C.addMonths(x, -1), PageDown: () => C.addMonths(x, 1) }[e.key];
          if (!to) return;
        e.preventDefault();
          d.focus = to();
          const ym = d.focus.slice(0, 7);
          if (ym < d.ym) d.ym = ym; else if (ym > step(d.ym, span() - 1)) d.ym = step(ym, 1 - span());
          L.paint();
          const n = el.querySelector(`[data-v="${d.focus}"]`);
          if (n) n.focus();
      });
    },
  };
  const at = (t) => t.closest('.pop').__rng, paint = (c, sel) => { c.L.paint(); const n = sel && c.L.el.querySelector(sel); if (n) n.focus({ preventScroll: true }); };
  A.on('rng-set',
    (t, d) => {
      const c = at(t), p = C.period(d.v);
      Object.assign(c.d, { pick: d.v, from: p.from, to: p.to, focus: null });
      c.d.ym = from(c.d);
      paint(c, `[data-act="rng-set"][data-v="${d.v}"]`);
    });
  A.on('rng-own', (t) => { const c = at(t); Object.assign(c.d, { pick: null, from: null, to: null, focus: null }); paint(c, '.rng-g [tabindex="0"]'); });
  A.on('rng-go', (t, d) => { const c = at(t); c.d.ym = step(c.d.ym, +d.n); paint(c,`[data-act="rng-go"][data-n="${d.n}"]`); });
  /* The first press is the start, the second the end. A second day before the first one becomes the start. */
  A.on('rng-day',
    (t, x) => {
      const c = at(t), d = c.d;
      if (!d.from || d.to || x.v < d.from) { d.from = x.v; d.to = null; } else d.to = x.v;
      d.pick = null;
      d.focus = x.v;
      paint(c, `[data-v="${x.v}"]`);
    });
  A.on('rng-no', (t) => at(t).L.close());
  A.on('rng-ok', (t) => { const { d, L } = at(t), v = d.pick || `${d.from}..${d.to}`; L.close(); A.setQ({ [d.k]: v === d.d ? null : v }); });
})(window);

  const periodQuick = (key = 'waktu', dflt = 'bulan-ini', label = 'Rentang waktu') => {
    const now = C.period(A.q(key) || dflt), quick = ['hari-ini', 'minggu-ini', 'bulan-ini'], own = !quick.includes(now.key);
    return h`<div class="perq" data-key="perq-${key}"><div class="segc" role="group" aria-label="${label}">${quick.map(
      (k) =>
        h`<button type="button" data-act="per-quick" data-k="${key}" data-d="${dflt}" data-v="${k}" aria-pressed="${String(
          now.key === k)}">${C.period(k).label}</button>`)}</div><button type="button" class="cb ${own
        ? 'on'
        : ''}" data-pop="periode" data-k="${key}" data-d="${dflt}" aria-haspopup="dialog" aria-expanded="false" aria-label="${own || mobile() ? `${label}: ${now.label}`
          : 'Rentang lain, Lainnya'}">${icon('calendar')}<span class="v">${own ? now.label : h`<span class="v3-long">Lainnya</span><span class="v3-short">${now.label}</span>`}</span>${icon('chev-down')}</button></div>`;
  };

 function stateOf(k,dflt=defaults.get(k)||'semua'){return C.period(state.get(k)||dflt)}
 function set(k,v){if(v)state.set(k,v);else state.delete(k);return stateOf(k)}
 function apply(k,v){
  const s=set(k,v);if(hooks.get(k)?.(s)===false)return;
  repaint();
  const group=$$('[data-pop="periode"]').find(t=>t.dataset.k===k);
  const target=(group?.parentElement.querySelector('[aria-pressed="true"]')||group);
  (target?.getClientRects().length?target:group)?.focus({preventScroll:true})
 }
 function widget(k,dflt='semua',fn){
  defaults.set(k,dflt);if(fn)hooks.set(k,fn);else hooks.delete(k);
  return periodQuick(k,dflt)
 }
 on('per-quick',(_,d)=>apply(d.k,d.v));
 openWith('periode',(btn,x)=>{
  const d={k:x.k,d:x.d},o={width:A.range.wide,title:'Rentang waktu'};
  pop(btn,A.range.view(d),o);
  const el=dropdown.el;if(A.narrow())el.style.removeProperty('width');
  const revealPreset=()=>{
   const row=el.querySelector('.rng-p'),selected=row?.querySelector('[aria-pressed=true]');
   if(!row||!selected||row.scrollWidth===row.clientWidth)return;
   const box=row.getBoundingClientRect(),hit=selected.getBoundingClientRect();
   row.scrollLeft+=hit.right>box.right?hit.right-box.right+16:hit.left<box.left?hit.left-box.left-16:0
  };
  const L={el,paint(){el.innerHTML=String(A.range.view(d));Languages.apply(el);U.place(el,btn);revealPreset()},close(){closePop(true)}};
  A.range.mount(el,d,L);revealPreset();el.querySelector('[autofocus]')?.focus({preventScroll:true})
 });

 // PALAPA single-day calendar. Keep a real named, constrained input for serialization.
 const calendar = (d, o) => {
    const t = C.today(), [y, m] = d.ym.split('-').map(Number), first = `${d.ym}-01`, lead = (C.weekday(first) + 6) % 7, start = C.addDays(first, -lead),
      rows = 6;
      const off = (x) => (o.min && x < o.min) || (o.max && x > o.max);
      const Y = +t.slice(0, 4);
    return h`<div class="cal-h">${U.iconBtn('chev-left', 'Bulan sebelumnya',
      { act: 'cal', small: true, data: { v: C.addMonths(first, -1).slice(0, 7) } })}<select class="sel" data-cal="m" aria-label="Bulan">${C.BULAN.map(
        (b, i) =>
          h`<option value="${i + 1}"${U.at(
            { selected: i + 1 === m })}>${b}</option>`)}</select><select class="sel" data-cal="y" aria-label="Tahun">${Array.from({ length: 14 },
              (_, i) => Y - 9 + i)
            .concat(
            y < Y - 9 || y > Y + 4 ? [y] : [])
          .map(
          (q) => h`<option${U.at({ selected: q === y })}>${q}</option>`)}</select><span class="push"></span>${U.iconBtn('chev-right', 'Bulan berikutnya',
            { act: 'cal', small: true, data: { v: C.addMonths(first, 1).slice(0, 7) } })}</div>
    <table role="grid"><thead><tr>${['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map(
      (x) => h`<th scope="col">${x}</th>`)}</tr></thead><tbody>${Array.from({ length: rows },
        (_, r) =>
          h`<tr>${Array.from({ length: 7 },
            (_, c) => {
              const x = C.addDays(start, r * 7 + c);
              const on = d.range ? x === d.from || x === d.to : x === d.val, mid = d.range && d.from && d.to && x > d.from && x < d.to;
              return h`<td><button type="button" data-act="cal-pick" data-v="${x}" class="${[x.slice(0, 7) !== d.ym ? 'out' : '', x === t ? 'now' : '',
                on ? 'on' : '', mid ? 'mid' : ''].join(
                ' ')
                .trim()}"${U.at(
                { disabled: off(x), 'aria-label': F.day(x), 'aria-pressed': on ? 'true' : null, tabindex: x === (d.focus || d.val || t) ? 0 : -1,
                  autofocus: x === (d.val || t) && !d.range ? true : null })}>${+x.slice(8)}</button></td>`;
            })}</tr>`)}</tbody></table>`;
  };
 const outside=(el,s)=>!C.validDate(s)||Boolean(el.min&&s<el.min||el.max&&s>el.max);
 const clamp=(el,v)=>el.min&&v<el.min?el.min:el.max&&v>el.max?el.max:v;
 openWith('tanggal',(btn)=>{
  const el=btn.closest('.v3-day')?.querySelector('input');
  if(!el||el.disabled||el.readOnly)return;
  const today=C.today(),first=clamp(el,el.value||today);
  const d={val:el.value||null,focus:first,ym:first.slice(0,7)};
  const content=()=>h`<div class="cal">${calendar(d,el)}<div class="row" style="margin-top:8px">
   ${U.btn('Hari ini',{act:'cal-pick',small:true,kind:'t',data:{v:today},disabled:outside(el,today)})}
   ${!el.required&&d.val?h`<span class="push">${U.btn('Hapus',{act:'cal-clear',small:true,kind:'t'})}</span>`:''}
   </div></div>`;
  pop(btn,content(),{title:btn.getAttribute('aria-label'),cls:'v3-calendar'});
  const pane=dropdown.el;
  const focusDay=()=>($('td button[tabindex="0"]:not(:disabled)',pane)||$('td button:not(:disabled,.out)',pane)||$('select',pane))?.focus({preventScroll:true});
  function paint(key=''){
   pane.innerHTML=String(content());Languages.apply(pane);U.place(pane,btn);
   if(key)$('[data-cal="'+key+'"]',pane)?.focus({preventScroll:true});else focusDay()
  }
  function stepTo(ym,k){
   if(!/^\d{4}-\d\d$/.test(ym)||!C.validDate(ym+'-01'))return;
   d.ym=ym;
   const end=C.addDays(C.addMonths(ym+'-01',1),-1),target=ym+'-'+d.focus.slice(-2);
   d.focus=clamp(el,target>end?end:target);
   paint(k)
  }
  pane.addEventListener('change',ev=>{
   const k=ev.target.dataset.cal;if(!k)return;
   const [yy,mm]=d.ym.split('-');
   stepTo(k==='m'?yy+'-'+p2(ev.target.value):ev.target.value+'-'+mm,k)
  });
  pane.addEventListener('keydown',ev=>{
   const b=ev.target.closest('td button[data-act=cal-pick]');if(!b)return;
   const delta={ArrowLeft:-1,ArrowRight:1,ArrowUp:-7,ArrowDown:7,Home:-(C.weekday(b.dataset.v)+6)%7,End:6-(C.weekday(b.dataset.v)+6)%7}[ev.key];
   const x=delta!==undefined?C.addDays(b.dataset.v,delta):['PageDown','PageUp'].includes(ev.key)?C.addMonths(b.dataset.v,ev.key==='PageDown'?1:-1):null;
   if(!x)return;
   ev.preventDefault();ev.stopPropagation();
   if(outside(el,x))return;
   d.focus=x;d.ym=x.slice(0,7);paint()
  });
  pane.addEventListener('click',ev=>{
   const b=ev.target.closest('[data-act]');if(!b||b.disabled)return;
   ev.preventDefault();ev.stopPropagation();
   const {act,v}=b.dataset;
   if(act==='cal')return stepTo(v);
   if((act==='cal-clear'&&el.required)||(act==='cal-pick'&&outside(el,v)))return;
   closePop(true);
   el.value=act==='cal-clear'?'':v;
   el.dispatchEvent(new Event('input',{bubbles:true}));
   el.dispatchEvent(new Event('change',{bubbles:true}));
   if(!btn.isConnected&&el.id)document.getElementById(el.id)?.closest('.v3-day')?.querySelector('button')?.focus({preventScroll:true})
  });
  focusDay()
 });
 return Object.freeze({formatShort:F.short,widget,get:stateOf,set,apply,within:(k,x,fallback)=>C.inPeriod(x,stateOf(k,fallback)),day:C.addDays,period:C.period,valid:C.validDate,days:C.daysBetween})
})();
