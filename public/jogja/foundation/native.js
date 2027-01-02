(function(w){
'use strict';
const doc=document,$=(s,r=doc)=>r.querySelector(s),$$=(s,r=doc)=>Array.from(r.querySelectorAll(s));
const U={},A={compact:()=>true,narrow:()=>w.innerWidth<=760,mem:(k,init)=>lens[k]??=init()},lens={};
const C={esc:v=>String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),cmp:(a,b)=>String(a).localeCompare(String(b),'id')};
const F={initials:s=>s.trim().split(/\s+/).slice(0,2).map(v=>v[0]).join('').toUpperCase(),low:x=>String(x).toLowerCase(),num:n=>n.toLocaleString('id-ID'),rel:n=>n};
  class Html { constructor(s) { this.s = s; } toString() { return this.s; } }
  const out = (v) => (v === null || v === undefined || v === false || v === true ? '' : v instanceof Html ? v.s : Array.isArray(v) ? v.map(out).join('') : C.esc(v));
  const h = U.h = (s, ...v) => { let r = s[0]; for (let i = 0; i < v.length; i++) r += out(v[i]) + s[i + 1]; return new Html(r); };
  const raw = U.raw = (s) => new Html(String(s));
  U.Html = Html;
  const at = U.at = (o) => raw(Object.entries(o || {}).map(([k, v]) => (v === null || v === undefined || v === false ? '' : v === true ? ` ${k}` : ` ${k}="${C.esc(v)}"`)).join(''));
  const data = (d) =>
    Object.fromEntries(
      Object.entries(d || {}).filter(([k]) => k !== 'act' && k !== 'pop' && k !== 'tip').map(
        ([k, v]) => [`data-${k.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)}`, v === undefined ? null : v]));
  U.id = (s) => String(s).replace(/[^\w-]+/g, '-');
  U.LEN = { side: 30, head: 48, item: 60, chat: 42, peek: 55, note: 48, sub: 60, fact: 32, pick: 40, act: 24 };
  const seg = w.Intl && w.Intl.Segmenter ? new w.Intl.Segmenter('id', { granularity: 'grapheme' }) : null, signs = (s) => (seg ? [...seg.segment(s)].map((x) => x.segment) : [...s]);
  U.short = function (s, n, tail) {
    const t = String(s ?? '').replace(/\s+/g, ' ').trim(); if (t.length <= n) return t; const g = signs(t); if (g.length <= n) return t; const trim = (x) => x.replace(/[\s,.;:(–-]+$/u, '');
    if (tail) { const b = Math.floor(n * 0.42); return `${trim(g.slice(0, n - 1 - b).join(''))}…${g.slice(-b).join('').trimStart()}`; }
      const c = g.slice(0, n - 1).join(''), at = c.lastIndexOf(' ');
      return `${trim(at > n * 0.6 ? c.slice(0, at) : c)}…`;
  };
  U.shorts = (list, n) => { const l = list.map((s) => U.short(s, n)); return l.map((s, i) => (l.some((x, j) => j !== i && x === s && list[j] !== list[i]) ? U.short(list[i], n, true) : s)); };
const LANG=null;
  U.text = function (s, kind, short) {
    const own = String(s ?? '').trim(), full = LANG && LANG.now !== 'id' ? LANG.text(own) || own : own;
    if (kind && typeof kind === 'object' && kind.fit) return h`<span class="clip-fit" data-full="${full}" title="${full}">${full}</span>`;
    const t = short ?? U.short(full, U.LEN[kind] || kind);
    return t === full ? h`<span class="clip" data-full="${full}">${full}</span>`
      : h`<span class="clip" data-full="${full}" title="${full}"><span aria-hidden="true">${t}</span><span class="sr">${full}</span></span>`;
  };
  const icon = U.icon = (n, cls = '') => raw(`<svg class="i ${cls}" aria-hidden="true"><use href="#ic-${n}"/></svg>`);
  const KIND = { p: 'btn-p', t: 'btn-t', d: 'btn-d', dp: 'btn-dp' };
  U.btn = function (label, o = {}) {
    const a = {
      class: `btn ${KIND[o.kind]
        || ''} ${o.small ? 'btn-s' : ''} ${o.wide ? 'btn-w' : ''} ${o.quiet && true ? 'btn-q' : ''} ${o.cls || ''}`.replace(
        /\s+/g, ' ')
        .trim(),
      id: o.id,
      'data-act': o.act, 'data-pop': o.pop, 'aria-haspopup': o.pop ? 'dialog' : null, 'aria-expanded': o.pop ? 'false' : null, title: o.title,
      'aria-label': o.aria, autofocus: o.focus, form: o.form, ...data(o.data)
    };
    const inner = h`${o.icon ? icon(o.icon) : ''}<span>${label}</span>${o.n ? h`<span class="cnt" aria-hidden="true">${o.n}</span>` : ''}${o.end ? icon(o.end, 'i-s') : ''}`;
    return o.href && !o.disabled ? h`<a${at({ ...a, href: o.href })}>${inner}</a>` : h`<button${at({ ...a, type: o.type || 'button', disabled: o.disabled })}>${inner}</button>`;
  };
const DEL_ACTS=new Set();U.actionTip=(k,n,o)=>o.tip||n;
  U.iconBtn = function (ic, label, o = {}) {
    const tipText = U.actionTip(ic, label, o);
    const del = !!(o.danger || ic === 'trash' || (o.act && DEL_ACTS.has(o.act)));
    const more = [del ? 'ib-del' : '', o.cls || ''].filter(Boolean).join(' ');
    const a = { class: `ib ${o.small ? 'ib-s' : ''} ${more}`.trim(), id: o.id,
      'aria-label': o.n ? `${label}, ${o.n} ${o.nWord || 'belum dibaca'}` : label, 'data-tip': tipText, 'data-act': o.act, 'data-pop': o.pop,
      'aria-haspopup': o.pop ? 'dialog' : null, 'aria-expanded': o.pop ? 'false' : o.expanded === undefined ? null : String(!!o.expanded),
      'aria-controls': o.controls || null, 'aria-pressed': o.pressed === undefined ? null : String(!!o.pressed),
      'data-face': o.face && true ? o.face : null, ...data(o.data)
    };
    const inner = h`${ic instanceof Html ? ic : icon(ic)}${o.n ? h`<span class="n" aria-hidden="true">${o.n > 99 ? '99+' : o.n}</span>` : ''}`;
    return o.href ? h`<a${at({ ...a, href: o.href })}>${inner}</a>` : h`<button${at({ ...a, type: o.type || 'button', disabled: o.disabled })}>${inner}</button>`;
  };
  U.docTitle = (name, code, o = {}) => {
const rawName=String(name||""),badge=code||"",shown=rawName;
    const lbl = o.fit ? U.text(shown, { fit: true }) : o.text ? U.text(shown, o.text) : h`<span class="clip" title="${rawName}">${shown}</span>`;
    return badge
      ? h`<span class="doc-lbl" title="${rawName}">${lbl} <span class="doc-code num" aria-label="Kode ${badge}">${badge}</span></span>`
      : lbl;
  };
  U.st = (label, tone = 'netral') => h`<span class="st ${tone}">${label}</span>`;
  U.tag = (label, tone = '', ic) => h`<span class="tag ${tone}">${ic ? icon(ic) : ''}${label}</span>`;
  U.cnt = (n, hot) => (n ? h`<span class="cnt ${hot ? 'hot' : ''}">${n}</span>` : '');
  const avTone = (key) => {
    const s = String(key || '');
    let n = 0;
    for (let i = 0; i < s.length; i++) n = ((n * 31) + s.charCodeAt(i)) >>> 0;
    return n % 6;
  };
  U.avatar = (name, o) => {
    const opt = typeof o === 'object' && o ? o : { big: !!o };
    const key = opt.id || name || '';
    const tone = avTone(key);
    const shape = opt.kind === 'org' ? 'av-org' : '';
    return h`<span class="av av-t${tone} ${opt.big ? 'av-l' : ''} ${shape}" data-av-key="${key}" aria-hidden="true">${F.initials(name || '?')}</span>`;
  };
  U.card = (title, body, o = {}) =>
    h`<section class="card ${o.cls
      || ''}"${at(
        { id: o.id, 'aria-label': typeof title === 'string' ? title : null })}>${title
          ? h`<header class="card-h"><h2>${title}</h2>${o.note ? h`<span class="muted small">${o.note}</span>`
            : ''}<div class="push row">${o.acts || ''}</div></header>`
          : ''}${o.flush ? body : h`<div class="card-b">${body}</div>`}${o.foot ? h`<footer class="card-f">${o.foot}</footer>` : ''}</section>`;
  const TONE = { info: 'info', warn: 'triangle-alert', bad: 'alert', ok: 'check-circle' };
  U.banner = (tone, title, text, acts, o = {}) =>
    h`<div class="bnr ${tone}"${at(
      { role: o.live ? 'alert' : null, id: o.id })}>${icon(
        TONE[tone] || 'info')}<div>${title ? h`<b>${title}</b>`
          : ''}${text ? h`<div>${text}</div>` : ''}</div>${acts ? h`<div class="act">${acts}</div>` : ''}</div>`;
  U.empty = (title, text, act, ic = 'inbox') => h`<div class="empty">${icon(ic)}<b>${title}</b>${text ? h`<p>${text}</p>` : ''}${act || ''}</div>`;
  U.facts = (list, cols) =>
    h`<dl class="${cols ? 'facts-c'
      : 'facts'}">${list.filter(Boolean).map(
        ([k, v]) =>
          (cols ? h`<div><dt>${k}</dt><dd>${v === null || v === undefined || v === '' ? '–' : v}</dd></div>`
            : h`<dt>${k}</dt><dd>${v === null || v === undefined || v === '' ? '–' : v}</dd>`))}</dl>`;
  U.head = (title, o = {}) => {
    const tabs = o.tabs ? U.tabs(...o.tabs) : '', titleStr = String(title ?? '').trim();
    let back = null, trail = null;
    if (o.crumb && Array.isArray(o.crumb.list)) {
      const items = o.crumb.list.map(([l, to]) => [l, to]);
      back = [...items].reverse().find(([, href]) => !!href) || null;
      const shown = items.slice();
      if (shown.length > 1 && !shown[shown.length - 1][1]
        && String(shown[shown.length - 1][0] ?? '').trim().toLowerCase() === titleStr.toLowerCase()) shown.pop();
      if (shown.length) {
        trail = h`<nav class="crumb ph-cr" aria-label="Letak halaman">${shown.map(([l, href], i) => h`${i
          ? icon('chev-right', 'i-s') : ''}${href ? h`<a href="${href}">${l}</a>`
          : h`<span class="clip" aria-current="page">${l}</span>`}`)}</nav>`;
      }
    } else if (o.crumb) {
      trail = o.crumb;
    }
    const sub = trail || o.text ? h`<div class="ph-c">${trail || ''}${trail && o.text
      ? h`<span class="ph-dot" aria-hidden="true">·</span>` : ''}${o.text
      ? (trail ? h`<span class="ph-sub">${o.text}</span>` : h`<p class="ph-sub">${o.text}</p>`) : ''}</div>` : '';
    const right = o.pick || o.acts ? h`<div class="row-w">${o.pick || ''}${o.acts || ''}</div>` : '';
    return h`<header class="ph ${tabs ? 'has-tabs' : ''} ${back ? 'has-back' : ''} ${titleStr.length > 28 ? 'long'
      : ''}"><div class="ph-t"><div class="ph-l">${back ? h`<a class="ib ph-back" data-face="utility" href="${back[1]}" aria-label="Kembali ke ${back[0]}" data-tip="Kembali">${icon(
      'arrow-left')}</a>` : ''}<div class="ph-g"><div class="ph-n"><h1 class="clip" title="${titleStr}">${title}</h1>${o.menu
      || ''}</div>${sub}</div></div>${right}</div>${tabs}</header>`;
  };
  U.crumb = (list) => {
    const out = h`<nav class="crumb" aria-label="Letak halaman">${list.map(([l, to]) => [l, to]).map(
      ([l, href], i) =>
        h`${i ? icon('chev-right', 'i-s')
          : ''}${href ? h`<a href="${href}">${i === 0 ? icon('chev-left', 'i-s') : ''}${l}</a>`
            : h`<span class="clip" aria-current="page">${l}</span>`}`)}</nav>`;
    out.list = list;
    return out;
  };
  U.tabs = (list, label, o = {}) => {
    const l = list.filter(Boolean);
    if (l.length < 2) return '';
    const id = U.id(`bagian-${o.id || label}`), nav = l.some((t) => t.href),
      inner = (t) => h`${t.label}${U.cnt(t.n, t.hot)}${t.flag ? h`<i class="flag" aria-hidden="true"></i><span class="sr">, ${t.flag}</span>` : ''}`;
    return h`<div class="tabr ${o.cls
      || ''}" data-key="${id}">${nav
        ? h`<nav class="tabs" id="${id}" aria-label="${label}">${l.map(
          (t) => h`<a href="${t.href}"${at({ 'aria-current': t.on ? 'page' : null, class: t.cls })}>${inner(t)}</a>`)}</nav>`
        : h`<div class="tabs" id="${id}" role="tablist" aria-label="${label}">${l.map(
          (t) =>
            h`<button type="button" role="tab" id="${id}-${t.v}" data-act="${o.act}" data-v="${t.v}"${at(
              { class: t.cls, 'aria-selected': String(!!t.on), 'aria-controls': o.panel ? `${id}-isi` : null, tabindex: t.on ? 0 : -1 })}>${inner(
                t)}</button>`)}</div>`}<button type="button" class="ib ib-s tabs-all" data-pop="bagian" data-id="${id}" aria-haspopup="dialog" aria-expanded="false" aria-label="${label}: semua bagian" data-tip="Semua bagian">${icon(
          'chev-down')}</button></div>`;
    };
U.PAGE=1000;
  U.sorted = function (rows, cols, by, keyFn) {
    const [sk, sd] = (by || '').split('.'), sc = cols.find((c) => c.k === sk && c.sort);
      return !sc ? rows
        : [...rows].sort(
          (a, b) => {
            const x = sc.sort(a), y = sc.sort(b);
            const e = (x === null || x === undefined || x === '') - (y === null || y === undefined || y === '');
            const d = e || (typeof x === 'number' && typeof y === 'number' ? x - y : C.cmp(x, y)) * (sd === 'z' ? -1 : 1);
            if (d) return d;
            const ka = keyFn ? keyFn(a) : (a && a.id) || '', kb = keyFn ? keyFn(b) : (b && b.id) || '';
            return C.cmp(ka, kb);
          });
  };
  U.columnRole = (c) => {
    if (c.kind) return c.kind;
    if (c.acts) return 'action';
    if (c.stat) return 'state';
    const label = `${c.k || ''} ${c.label || ''}`.toLowerCase();
    if (/\b(?:tanggal|tgl|waktu|jam|batas|tempo|diajukan|terbit|hingga|jadwal|periode|tahun|sejak|wib|at|date)\b/.test(label)) return 'date';
    if (/\b(?:jumlah|nilai|total|rupiah|harga|biaya|sisa|anggaran|pagu|saldo|stok|nominal|bayar|qty|amount)\b/.test(label)) return 'amount';
    if (/\b(?:nomor|no|nip|kode|nup|nib|npwp|number)\b/.test(label)) return 'number';
    if (/\b(?:state|status|tahap|keadaan)\b/.test(label)) return 'state';
    return 'summary';
  };
  U.table = function (o) {
    const A = {q:()=>""}, pre = o.id ? `${o.id}.` : '', q = (k) => (o.plain ? '' : A.q(pre + k)), [sk, sd] = (q('urut') || o.sort || '').split('.');
      const rows = U.sorted(o.rows, o.cols, q('urut') || o.sort, o.key);
      const sc = o.cols.find((c) => c.k === sk && c.sort);
    const groups = o.groups ? o.groups.map((g) => ({ ...g, all: U.sorted(g.rows, o.cols, q('urut') || o.sort, o.key) })) : null;
    const size = groups ? rows.length : o.size || U.PAGE, pages = o.plain || groups ? 1 : Math.max(1, Math.ceil(rows.length / size)), page = Math.min(Math.max(1, +q('hal') || 1), pages),
      from = o.plain ? 0 : (page - 1) * size, view = o.plain ? rows : rows.slice(from, from + size);
      if (!rows.length) return o.empty || U.empty('Belum ada data');
      if (o.calm) o = { ...o, no: false };
       if (o.one) o = { ...o, cols: o.cols.filter((c) => !c.stat) };
      const named = (v) => (typeof v !== 'string' ? v : o.fit ? U.text(v, { fit: true }) : v.length > U.LEN.item ? U.text(v, 'item') : v);
    const sel = o.select,
      cell = (c, r, i) => {
        const v = c.cell(r, i), kind = U.columnRole(c), display = kind === 'summary' ? named : (value) => value;
        return h`<td data-value="${kind}" class="${[c.head ? 'head' : '', c.stat && o.one ? 'm0' : c.m !== undefined ? `m${c.m}` : '', c.stat && !o.one ? 'stc' : '',
          c.acts ? 'acts' : '', String(v) === '–' ? 'nil' : '', c.r ? 'r' : '', c.p ? `p${c.p}` : '', c.bare ? 'bare' : '', c.cls || ''].filter(
          Boolean)
          .join(
          ' ')}" data-l="${c.label
            || ''}">${c.head && o.href && o.href(r)
              ? h`<a class="nm" href="${o.href(r)}">${display(v)}</a>${c.sub ? h`<span class="sub">${c.sub(r)}</span>` : ''}`
              : h`${c.head ? display(v) : v}${c.sub ? h`<span class="sub">${c.sub(r)}</span>` : ''}`}</td>`;
      };
    let seq = from;
    const spanN = o.cols.length + (o.no === false ? 0 : 1) + (sel ? 1 : 0);
    return h`<div class="tw"><table class="tb ${o.calm ? 'calm'
      : ''} ${o.cls || ''}"><caption class="sr">${o.caption
        || 'Daftar'}</caption><thead><tr>${sel
          ? h`<th class="sel1"><input type="checkbox" aria-label="Pilih semua di halaman ini" data-act="sel-all" data-sel="${sel.id}" data-keys="${view.map(
            o.key)
            .join(
            '|')}"${at({ checked: view.length && view.every((r) => sel.has(o.key(r))) })}></th>`
          : ''}${o.no === false ? ''
            : h`<th class="no" scope="col">No.</th>`}${o.cols.map(
              (c) =>
                h`<th scope="col" class="${[c.r ? 'r' : '', c.p ? `p${c.p}` : '', c.acts ? 'acts' : ''].filter(Boolean).join(
                  ' ')}"${at(
                    { style: c.w ? `width:${c.w}` : null, 'aria-sort': sc === c ? (sd === 'z' ? 'descending' : 'ascending') : null })}>${c.sort && !o.plain
                      ? h`<button type="button" data-act="sort" data-k="${pre}urut" data-v="${c.k}.${sc === c && sd !== 'z' ? 'z'
                        : 'a'}">${c.label}${sc === c ? icon(sd === 'z' ? 'arrow-down' : 'arrow-up', 'i-s') : ''}</button>`
                      : c.label ? c.label : h`<span class="sr">Tindakan</span>`}</th>`)}</tr></thead>${groups ? ''
                        : h`<tbody>`}${(groups || [null]).map(
                          (g) => {
                            const gRows = g ? (g.open ? (g.more ? g.all : g.all.slice(0, 15)) : []) : view;
                            const base = (o.continuousNo && g ? seq : from) + Number(o.offset || 0);
                            if (o.continuousNo && g) seq += gRows.length;
                            const gHead = g
                              ? (g.static
                                ? h`<tr class="tg-h tg-s"><th scope="rowgroup" colspan="${spanN}"><div class="tg-hd"><b>${g.label}</b><span class="cnt">${F.num(
                                  g.all.length)}</span></div></th></tr>`
                                : h`<tr class="tg-h"><th scope="rowgroup" colspan="${spanN}"><button type="button" data-act="grup" data-k="${g.key}" aria-expanded="${String(
                                  !!g.open)}">${icon('chev-right', 'i-s')}<b>${g.label}</b><span class="num">${F.num(g.all.length)} ${o.noun || 'baris'}</span></button></th></tr>`)
                              : '';
                            return h`${g ? h`<tbody class="tg" data-key="tg-${g.key}">${gHead}` : ''}${gRows.map(
                (r, i) =>
                  h`<tr data-key="${o.key ? o.key(r)
                    : i}"${at(
                      { 'data-href': o.href ? o.href(r) : null, class: (sel && sel.has(o.key(r))) || (o.on && o.on(r)) ? 'on' : null })}>${sel
                        ? h`<td class="sel1"><input type="checkbox" aria-label="Pilih ${o.name ? o.name(r)
                          : 'baris'}" data-act="sel-one" data-sel="${sel.id}" data-key="${o.key(r)}"${at({ checked: sel.has(o.key(r)) })}></td>`
                        : ''}${o.no === false ? '' : h`<td class="no">${base + i + 1}</td>`}${o.cols.map((c) => cell(c, r, base + i))}</tr>`)}${g && g.open
                          && !g.more && g.all.length > 15
                          ? h`<tr class="tg-m"><td colspan="${spanN}">${U.btn(
                            `Tampilkan ${g.all.length - 15} lainnya`, { act: 'grup-lagi', small: true, data: { k: g.key } })}</td></tr>`
                          : ''}${g ? h`</tbody>` : ''}`;
                          })}${groups
                          ? '' : h`</tbody>`}${o.foot
                  ? h`<tfoot>${o.foot}</tfoot>`
                  : ''}</table>${pages > 1
                    ? h`<div class="pgr"><span class="num">${from + 1}–${from + view.length} dari ${F.num(
                      rows.length)}</span><div class="push row">${U.iconBtn('chev-left', 'Halaman sebelumnya',
                        { act: 'page', face: 'utility', data: { k: `${pre}hal`, v: page - 1 },
                          disabled: page < 2 })}<span class="num">Halaman ${page} dari ${pages}</span>${U.iconBtn(
                          'chev-right', 'Halaman berikutnya', { act: 'page', face: 'utility', data: { k: `${pre}hal`, v: page + 1 }, disabled: page >= pages })}</div></div>`
                    : ''}</div>`;
  };
  U.stat = (o) => {
    const long = String(o.value).replace(/<[^>]+>/g, '').length,
      inner = h`${o.icon && true ? h`<i class="stat-i" aria-hidden="true">${icon(o.icon)}</i>` : ''}<span class="stat-l">${o.label}</span><b class="stat-v ${long > 14 ? 'l2'
        : long > 10 ? 'l1' : ''}">${o.value}</b>${o.note ? h`<span class="stat-n ${o.tone || ''}">${o.note}</span>` : ''}`;
    return o.href ? h`<a class="stat" href="${o.href}">${inner}</a>` : h`<div class="stat">${inner}</div>`;
  };
  U.rows = (...rows) => rows.map((r) => ({ k: r.k || '', of: (r.of || r).filter((c) => c && String(c)) })).filter((r) => r.of.length)
    .map((r) => h`<div class="brs${r.of.length > 1 && r.k ? ` brs-${r.k}` : ''}" data-n="${r.of.length}">${r.of}</div>`);
  U.level = () => {
    for (const r of document.querySelectorAll('main .brs')) {
      const kids = [...r.children].map((c) => (c.matches('form') ? c.firstElementChild : c));
      r.removeAttribute('data-live-rata');
      if (kids.length < 2 || r.querySelector('.editing')) continue;
      if (true && kids.some((c) => c.querySelector(':scope > .tl, :scope > .tw .tb.calm'))) continue;
      const b = kids.map((c) => c.getBoundingClientRect()), hi = Math.max(...b.map((x) => x.height)), lo = Math.min(...b.map((x) => x.height));
      if (Math.abs(b[0].top - b[b.length - 1].top) < 2 && hi - lo <= Math.max(72, hi * 0.34)) r.setAttribute('data-live-rata', '');
    }
  };
  U.formFoot = (main, ...rest) => (true ? h`${rest}${main}` : h`${main}${rest}`);
  const RING = '<circle class="sg-c" cx="9" cy="9" r="7.6"/>';
  const GLYPH = {
    ok: '<path class="sg-g" d="m5.6 9.3 2.3 2.3 4.5-4.9"/>',
    wait: '<path class="sg-g" d="M9 5.2v4.5M9 12.5v.1"/>',
    bad: '<path class="sg-g" d="m6.4 6.4 5.2 5.2M11.6 6.4l-5.2 5.2"/>',
    todo: '<circle class="sg-d" cx="9" cy="9" r="3.3"/>',
    work: '<path class="sg-a" d="M9 1.4A7.6 7.6 0 0 1 16.6 9"/>',
    lock: '<path class="sg-l" d="M6.7 8.6V7.3a2.3 2.3 0 0 1 4.6 0v1.3"/><rect class="sg-k" x="5.6" y="8.4" width="6.8" height="4.6" rx="1.1"/>',
    skip: '<path class="sg-g" d="M5.8 9h6.4"/>',
    info: '<path class="sg-g" d="M9 8.4v4.2M9 5.5v.1"/>',
    none: '',
  };
  U.sign = (k, o = {}) => raw(`<span class="sg sg-${k}${o.now ? ' sg-now' : ''}" aria-hidden="true"><svg viewBox="0 0 18 18">${RING}${GLYPH[k]}</svg></span>`);
  U.percent = (n, of) => (!of ? 0 : n >= of ? 100 : n > 0 ? Math.max(1, Math.floor((n / of) * 100)) : 0);
  U.meter = (n, of) => {
    const p = U.percent(n, of);
    return raw(`<span class="mtr" role="img" aria-label="${p}%"><svg viewBox="0 0 40 40" aria-hidden="true"><circle class="a" cx="20" cy="20" r="16.5"/>`
      + `<circle class="b" cx="20" cy="20" r="16.5" pathLength="100" stroke-dasharray="${p} 100" transform="rotate(-90 20 20)"${p ? ''
        : ' opacity="0"'}/></svg><b aria-hidden="true">${p}%</b></span>`);
  };
  U.toastText = (t) => {
    const s = String(t.text), i = s.indexOf('. '), [a, b] = i > 0 && i < s.length - 2 ? [s.slice(0, i + 1), s.slice(i + 2)] : [s, ''];
    return h`${U.sign(t.tone === 'bad' ? 'bad' : t.tone === 'warn' ? 'wait' : 'ok')}<span class="grow"><b>${a}</b>${b ? h` <small>${b}</small>` : ''}</span>`;
  };
  function edge(n) {
    const r = n.parentElement; if (!r || !r.classList.contains('tabr') || !n.clientWidth) return; const over = n.scrollWidth > r.clientWidth + 1; r.toggleAttribute('data-live-over', over);
    const a = $('[aria-current=page], [aria-selected=true]', n), key = a ? [a.getAttribute('href') || a.id,n.clientWidth,n.scrollWidth,a.offsetLeft,a.offsetWidth].join('|') : '';
    if(!over)n.__tab=null;
      if (over && a
        && n.__tab !== key) {
          n.__tab = key;
          const l = a.getBoundingClientRect().left - n.getBoundingClientRect().left + n.scrollLeft;
          if (l < n.scrollLeft + 24
            || l + a.offsetWidth > n.scrollLeft + n.clientWidth - 40) n.scrollLeft = Math.max(0, l - (n.clientWidth - a.offsetWidth) / 2);
        }
    r.toggleAttribute('data-live-l', over && n.scrollLeft > 2); r.toggleAttribute('data-live-r', over && n.scrollLeft + n.clientWidth < n.scrollWidth - 2);
  }
  const strip = w.ResizeObserver ? new w.ResizeObserver((l) => l.forEach((e) => $$('.tabs', e.target).forEach(edge))) : null;
  const seat = w.ResizeObserver ? new w.ResizeObserver(() => beside(doc)) : null;
  function beside(root) {
    const s = $('.shell', root), b = s && $('.top .bn-b', s), v = b && b.offsetWidth ? `${b.offsetWidth + 8}px` : '0px';
    if (!s) return;
    if (s.style.getPropertyValue('--bn') !== v) s.style.setProperty('--bn', v);
    if (seat && b && !b.__seen) { b.__seen = true; seat.observe(b); }
  }
  const tabState = new MutationObserver(records=>{
    const tabs=new Set(records.map(rec=>(rec.target.nodeType===1?rec.target:rec.target.parentElement)?.closest('.tabs')));
    for(const node of tabs)if(node?.isConnected)edge(node)
  });
  // Font substitution and localized captions can change the scroll extent without resizing the container.
  doc.fonts?.addEventListener('loadingdone',()=>requestAnimationFrame(()=>$$('.tabs').forEach(edge)));
  function strips(root) {
    tabState.disconnect();
    for (const n of $$('.tabr > .tabs',
      root)) {
        tabState.observe(n,{subtree:true,attributes:true,attributeFilter:['aria-current','aria-selected'],childList:true,characterData:true});
      if (n.__seen) continue;
        n.__seen = true;
        n.addEventListener('scroll', () => edge(n), { passive: true });
        if (strip) strip.observe(n.parentElement);
      }
  }
  let seen = null;
    function barTitle() {
      if (seen) seen.disconnect();
      const h1 = $('.main .ph h1'), t = $('.top .h'), bar = $('.top');
      if (!h1 || !t || !w.IntersectionObserver) return;
      const bare = bar.classList.contains('bare');
      seen = new w.IntersectionObserver(
        ([e]) => { t.classList.toggle('off', e.isIntersecting); bar.toggleAttribute('data-live-solid', bare && !e.isIntersecting); },
        { rootMargin: bare ? '-14px 0px 0px 0px' : '-54px 0px 0px 0px' });
      seen.observe(h1);
    }
  function place(el, tr, align = 'start', side = '') {
    if (w.innerWidth <= 640 && !el.classList.contains('keep')) {
      for (const key of ['left','top','max-height']) el.style.removeProperty(key);
      return;
    }
      el.style.maxHeight = 'none';
      const r = (tr.closest('[data-box]') || tr).getBoundingClientRect(), g = 6, m = A.compact() ? 16 : 8, W = el.offsetWidth,
        H = el.querySelector('.rng') ? el.offsetHeight : Math.min(620, el.offsetHeight),
        vw = doc.documentElement.clientWidth, vh = Math.min(w.innerHeight, w.visualViewport?.height || w.innerHeight);
    if (side === 'end') {
      const railHost = tr.closest('.rail > .side');
      const anchorRight = railHost ? Math.max(r.right, railHost.getBoundingClientRect().right) : r.right;
      const rightX = anchorRight + g + 2;
      const x = rightX + W <= vw - m ? rightX : Math.max(m, Math.min(r.left - g - W, vw - W - m));
      const y = Math.max(m, Math.min(r.bottom - H, vh - H - m));
      el.style.left = `${Math.round(x)}px`;
      el.style.top = `${Math.round(y)}px`;
      el.style.maxHeight = `${Math.max(160, Math.min(620, vh - 2 * m))}px`;
      el.style.setProperty('--ox', '0px');
      el.style.setProperty('--oy', '100%');
      return;
    }
    let x = align === 'end' ? r.right - W : align === 'center' ? r.left + r.width / 2 - W / 2 : r.left;
      x = Math.max(m, Math.min(x, vw - W - m));
      const below = vh - r.bottom - g - m, above = r.top - g - m;
      const up = (side === 'above' && above > 0) || (H > below && above > below);
      const y = up ? Math.max(m, r.top - g - H) : Math.max(m, Math.min(r.bottom + g, vh - H - m));
    el.style.left = `${Math.round(x)}px`;
      el.style.top = `${Math.round(y)}px`;
      el.style.maxHeight = `${Math.max(0, Math.min(620, vh - 2 * m, up ? above : Math.max(below, H > below ? vh - 2 * m : below)))}px`;
      el.style.setProperty('--ox', `${Math.round(Math.max(0, Math.min(W, r.left + r.width / 2 - x)))}px`);
      el.style.setProperty('--oy', up ? '100%' : '0');
  }
U.place=place;U.bind=()=>{strip?.disconnect();strips(doc);$$(".tabs").forEach(edge);barTitle();U.level();doc.fonts.ready.then(()=>requestAnimationFrame(()=>$$('.tabs').forEach(edge)))};
  const SAY = { done: 'selesai', now: 'sedang diisi', cek: 'perlu diperiksa', next: 'belum dibuka' };
  U.steps = (o) => {
    const n = o.list.length, s = o.list[o.now], after = o.list[o.now + 1];
    const pass = o.done === undefined ? null : U.percent(o.done, n);
    return h`<section class="card stp">${A.compact() && pass !== null
      ? h`<div class="stp-m"><p><b>Langkah ${o.now + 1} dari ${n}</b><span class="num">${pass}% selesai</span></p><div class="pg" aria-hidden="true"><i style="--v:${pass / 100}"></i></div></div>`
      : ''}<ol class="stp-r" aria-label="Langkah">${o.list.map(
        (x, i) => {
          const k = o.state(i), open = o.act && k !== 'now' && !x.fixed,
            inner = h`<span class="stp-n" aria-hidden="true">${k === 'done' ? U.icon('check')
              : k === 'cek' ? '!' : i + 1}</span><span class="stp-t"><b>${x.label}</b><small>${k === 'cek' ? 'Perlu diperiksa'
                : x.sub || ''}</small></span><span class="sr">, langkah ${i + 1} dari ${n}, ${SAY[k]}</span>`;
          return h`<li class="${k}" data-key="langkah-${i}">${open
            ? h`<button type="button" data-act="${o.act}" data-n="${i}"${U.at(
              Object.fromEntries(Object.entries(o.data || {}).map(([a, v]) => [`data-${a}`, v])))}>${inner}</button>`
            : h`<div${U.at({ 'aria-current': k === 'now' ? 'step' : null })}>${inner}</div>`}</li>`;
        })}</ol>
    <div class="stp-b" data-key="isi-${o.now}"><header class="stp-h${s.title && s.title !== s.label ? ''
      : ' same'}${s.text ? ' txt'
        : ''}"><span class="stp-k">Langkah ${o.now + 1} dari ${n}</span><h2 tabindex="-1">${s.title
          || s.label}</h2>${s.text ? h`<p>${s.text}</p>`
            : ''}${after ? h`<span class="stp-a">Berikutnya ${after.label}</span>` : ''}</header>${o.top || ''}<div class="stp-x">${o.body}</div></div>
    <footer class="stp-f">${o.foot}</footer></section>`; };
  U.workRows = (list) =>
    h`<ul class="rws">${list.map(
      (x) =>
        h`<li><a class="rw" href="${x.href}">${U.icon(
          x.icon)}<span class="grow"><b class="clip">${typeof x.title === 'string' ? U.text(x.title, 'note')
            : x.title}</b><small class="clip">${typeof x.sub === 'string' ? U.text(x.sub, 'sub')
              : x.sub}</small></span><span class="tag ${x.tone
                || ''}">${x.text}</span><time class="muted small">${x.at ? F.rel(x.at) : ''}</time></a></li>`)}</ul>`;
let ctrl, cur = {};
const nOf=(k,u)=>ctrl.counts[k]||0;
C.pref=()=>ctrl.preferences;C.project=id=>ctrl.projects.find(p=>p.id===id);
C.canSee=(user,p)=>ctrl.projects.includes(p);
C.myNotifs=()=>ctrl.notes;C.unitName=()=>ctrl.meta;
A.navOf=()=>ctrl.items;A.panels=()=>ctrl.actions;
  const mark = (rail, inDrawer) => {
    const say = inDrawer ? 'Tutup menu' : rail ? 'Lebarkan sidebar' : 'Ciutkan sidebar', img = h`<img src="${document.querySelector('meta[name="latansa-mark"]')?.content || '' }" alt="">`, shut = rail && !inDrawer;
    const b = h`<button type="button" class="ib fold"${U.at(
      { 'data-act': inDrawer ? 'drawer-close' : 'rail', 'data-tip': inDrawer ? null : say, 'data-tip-side': 'right', 'aria-label': say,
        'aria-expanded': String(!shut), 'aria-keyshortcuts': inDrawer ? null : 'Control+B' })}>${shut
        ? img : U.icon(inDrawer ? 'x' : 'panel-left')}</button>`;
    return h`<div class="brand mark">${shut ? b : h`${img}<b>${ctrl.brand}</b>${b}`}</div>`;
  };
  const head = (rail, inDrawer) => mark(rail, inDrawer);
  const meBtn = (u, rail, inDrawer) =>
    h`<button type="button" class="me" data-pop="akun" aria-haspopup="dialog" aria-expanded="false"${U.at(
      { 'data-tip': rail && !inDrawer ? 'Akun' : null, 'data-tip-side': rail && !inDrawer ? 'right' : null,
 'aria-label': rail && !inDrawer ? `Akun ${F.initials(u.name)} ${u.name} ${u.job}` : null })}><span class="sr">Akun </span>${U.avatar(
      u.name, { id: u.id })}<span class="grow"><b class="clip">${u.name}</b><small class="clip">${u.job}</small></span>${A.mark && A.mark()
        ? h`<span class="me-m">${A.mark()}</span>` : ''}${U.icon('chev-up')}</button>`;
  function side(u, rail, inDrawer) {
    const items = A.navOf(u), f = C.pref(u);
      const act = cur.navKey;
      const seen = new Set();
      const pj = (id) => { const p = C.project(id); return p && C.canSee(u, p) && !seen.has(id) && seen.add(id) ? p : null; };
    const pins = f.pins.map(pj).filter(Boolean), rec = f.recents.map((r) => pj(r.id)).filter(Boolean).slice(0, 4);
    const near = [...pins, ...rec], brief = U.shorts(near.map((p) => p.name), U.LEN.side), side = Object.fromEntries(near.map((p, i) => [p.id, brief[i]])),
      pl = (p) =>
        h`<a class="pj" href="${AppData.project?.resumeUrl(p)||`#proyek/${p.id}`}" title="${p.name}"${U.at(
          { 'aria-current': cur.project === p.id ? 'page' : null })}><span aria-hidden="true">${p.name}</span><span class="sr">${p.name}</span></a>`;
    if (cur.view && cur.view.nav && !inDrawer) return h`<div class="side">${head(rail, false)}${cur.view.nav(rail)}${meBtn(u, rail, false)}</div>`;
    return h`<div class="side">${head(rail, inDrawer)}
      ${inDrawer ? h`<div class="nav"><button type="button" class="cmd-d" data-act="palette">${U.icon('search')}Cari di ${ctrl.brand}</button></div>`
        : ''}<nav class="nav" aria-label="Menu utama">${ctrl.company||""}${items.filter((n) => !n.can || n.can(u)).map(
          (n) =>
            h`${n.part && A.compact(u) ? h`<div class="sep" role="separator"></div>` : ''}<a href="${n.href}"${U.at(
              { 'aria-current': act === n.key && !(cur.project && pins.concat(rec).some((p) => p.id === cur.project) && !rail) ? 'page' : null,
                'data-tip': rail && !inDrawer ? n.label : null, 'data-tip-side': 'right' })}>${U.icon(
                n.icon)}<span>${n.label}</span>${U.cnt(nOf(n.key, u))}</a>`)}
      ${pins.length ? h`<h2>Disematkan</h2>${pins.map(pl)}` : ''}${rec.length ? h`<h2>Terakhir dibuka</h2>${rec.map(pl)}` : ''}</nav>
      ${meBtn(u, rail, inDrawer)}</div>`;
  }
  function top(u, view, P) {
    const n = C.myNotifs().filter((x) => !x.readAt).length; const p = cur.project ? C.project(cur.project) : null, own = String(view.body).includes('<h1'), t = view.section || view.title;
    const find = cur.path === 'beranda';
      return h`<header class="top ${find ? 'finds'
        : ''} ${own && !p && !find && !view.bones ? 'bare'
          : ''}"${U.at(
            { inert: P && P.open && P.mode === 'lembar' })}><div class="top-l">${U.iconBtn('summary', 'Buka menu',
              { act: 'drawer', cls: 'burger' })}${view.bones === 'proyek' ? h`<div class="pt">${U.sk('260px', 18)}${U.sk('168px', 11)}</div>` : p && A.projectTitle ? A.projectTitle(p, own)
                : own ? h`<span class="h clip off">${t}</span>` : h`<h1 class="h clip">${t}</h1>`}</div>
      ${find
        ? h`<button type="button" class="cmd" data-act="palette" aria-label="Cari di ${ctrl.brand}" aria-keyshortcuts="Control+K">${U.icon(
          'search')}<span>Cari di ${ctrl.brand}</span><kbd>Ctrl K</kbd></button>`
        : ''}
      <div class="top-r">${(p || (view.presenceProject && C.project(view.presenceProject))) && A.presence
        ? A.presence.header(p || C.project(view.presenceProject), u) : ''}${A.helpBtn && !view.bones && !view.wait && !view.shut ? A.helpBtn(u)
        : ''}${p && A.panels ? A.panels(p, u)
          : ''}${A.panelBtn ? A.panelBtn(P) : ''}${U.iconBtn('bell', 'Pemberitahuan', { pop: 'lonceng', n, face: 'utility' })}</div></header>`;
  }
  A.projectTitle = (p, own) => {
    const b = h`<button type="button" class="pt-b" data-pop="proyek" data-id="${p.id}" data-at="judul" aria-haspopup="dialog" aria-expanded="false" title="${p.name}"><b>${U.text(p.name, {fit:true})}</b>${U.icon('chev-down', 'i-s')}</button>`;
    if (A.compact()) return h`<div class="pt" data-box>${own ? b
      : h`<h1>${b}</h1>`}<small class="pt-s"><span class="num">${p.id}</span><span class="clip">${C.unitName(p.unitId)}</span></small></div>`;
  };
  function card(x, mode, tab, link) {
    return h`${mode === 'lembar' ? h`<div class="wp-b" data-act="panel"></div>`
      : ''}<aside class="wp wp-${mode}" id="panel-kerja" data-key="panel"${U.at(
        { role: 'dialog', 'aria-modal': mode === 'lembar' ? 'true' : null, 'aria-label': 'Panel kerja' })}>
      <header class="wk-h"><div class="grow"><h2>Panel kerja</h2>${x.no ? h`<p>${x.no}</p>`
        : ''}</div>${x.meter ? x.meter() : ''}${U.iconBtn('x', 'Tutup panel kerja', { act: 'panel', small: true, face: 'utility' })}</header>
      ${x.tabs.length > 1 ? U.tabs(x.tabs.map((t) => ({ label: t.label, href: link(t.k), on: t === tab })), 'Isi panel kerja') : ''}<div class="wp-c" data-key="${tab.k}">${tab.body()}</div></aside>`;
  }
  A.panelBtn = (P) =>
    (P
      ? U.iconBtn('panel-right', P.open ? 'Tutup panel kerja' : `Buka panel kerja${P.hot ? ', ada yang perlu diperbaiki' : ''}`,
        { act: 'panel', face: 'utility', cls: `pk ${P.open ? 'on' : ''} ${P.hot && !P.open ? 'hot' : ''}`, expanded: P.open, controls: P.open ? 'panel-kerja' : null })
      : '');
U.workPanel=card;
U.layout = (data,v,P)=>{ctrl=data;cur={view:v.accountNav?{nav:v.accountNav}:null,navKey:v.nav,project:v.project,path:v.route};const u=data.user,rail=!!data.preferences.rail;return h`<a class="btn btn-p skip" href="#/" data-act="skip">Lewati ke isi</a><div class="shell ${rail ? 'rail'
          : ''}">${side(u,
            rail)}<div class="pgw ${P && P.open ? `pgw-${P.mode}`
              : ''}">${top(u, v,
                P)}<main class="main ${v.cls
                  || ''}" id="main" tabindex="-1"${U.at(
                    { inert: P && P.open && P.mode === 'lembar', 'aria-busy': v.wait ? 'true' : null,
                      'data-segar': A.loading && A.loading() === 'refresh' ? '' : null })}>${v.body}</main>${P
                      ? P.html : ''}</div></div>`;};
U.drawer=()=>side(ctrl.user,false,true);
U.sectionNav = (s,key,actions)=>h`<div class="pj-t">${U.tabs(s.map(t=>({...t,on:t.key===key})),"Bagian proyek")}${actions?h`<div class="row-w">${actions}</div>`:""}</div>`;
U.adminHome=(figures,work,trend,run,act)=>h`<div class="stack"><div class="tiles">${figures}</div>${U.rows({ k: '75', of: [work, trend] }, { k: '75', of: [run, act] })}</div>`;
  U.documentFan=(cash)=>{
  const bar = (x, y, W, c = '#c3cdd7', H = 5) => `<rect x="${x}" y="${y}" width="${W}" height="${H}" rx="1.5" fill="${c}"/>`;
  const heading = () =>
    `${bar(118, 34, 132, '#8b9aa8',
      5)}${bar(104, 45, 160, '#5b6d7e',
        7)}${bar(124, 58, 120, '#b1bdc8',
          4)}<path d="M34 78h300" stroke="#344d67" stroke-width="2.4"/><path d="M34 82h300" stroke="#344d67" stroke-width=".8"/>`;
  const para = (y, n, last = 170) => Array.from({ length: n }, (_, i) => bar(40, y + i * 12, i === n - 1 ? last : 286 - ((i * 23) % 17))).join('');
  const grid = (y, rows, cols, H = 18) => {
    const X = [40, ...cols, 328];
    return `<rect x="40" y="${y}" width="288" height="${H}" fill="#e4ebf1"/>${Array.from({ length: rows + 2 },
      (_, r) => `<path d="M40 ${y + r * H}h288" stroke="#aebcc9"/>`)
      .join(
      '')}${X.map((x) => `<path d="M${x} ${y}v${(rows + 1) * H}" stroke="#aebcc9"/>`).join(
        '')}${Array.from({ length: rows },
          (_, r) =>
            X.slice(0, -1).map((x, c) => bar(x + 6, y + (r + 1) * H + 7, Math.max(8, (X[c + 1] - x) * (c === 1 ? 0.7 - (r % 3) * 0.12 : 0.45)), '#ccd5dd', 4))
              .join(
              ''))
          .join(
          '')}`;
  };
  const paper = (body) => `<svg viewBox="0 0 368 520" xmlns="http://www.w3.org/2000/svg">${heading()}${body}</svg>`;
const papers=[
 paper(bar(116,101,138,'#596773',7)+grid(143,13,[72,183,253],20)),
 paper(para(104,3)+grid(160,7,[78,215,273],20)+para(350,3)),
 paper(bar(114,110,140,'#596773',7)+para(145,4)+grid(220,6,[70,198,272])+para(377,4)),
 paper(bar(114,102,140,'#596773',7)+bar(140,118,88)+para(148,2)+grid(188,cash?9:6,[67,192,238,284],19)+bar(222,cash?394:342,104,'#8495a5',6)+para(cash?428:385,2))
];
  return h`<div class="fan">${papers.map((p, i) => h`<div class="sheet1" style="--k:${i}">${U.raw(p)}<img src="${document.querySelector('meta[name="latansa-mark-color"]')?.content || '' }" alt=""></div>`)}</div>`;
};
U.access = (title, text, inner, brand, tagline, art, news) =>
    h`<div class="auth"><main class="auth-f" id="main" tabindex="-1"><div class="auth-in"><div class="auth-b"><img src="${document.querySelector('meta[name="latansa-mark-color"]')?.content || '' }" alt=""><span><b>${brand}</b><small>${tagline}</small></span></div><div class="stack-s"><h1>${title}</h1>${text
      ? h`<p class="muted">${text}</p>`
      : ''}</div>${inner}<div>${news}</div></div></main><aside class="auth-v" aria-hidden="true">${art}<p>${tagline}</p></aside></div>`;
const D={isian:{}},I=D.isian,MIN=320,MAX=640,SHEET=420,held=()=>U.split,width=()=>U.split.width;
U.split={off:false,width:400};U.focusGap=(id,x)=>{A.mem('kosong:'+id,()=>({n:0})).k=x};
  const spot = (o) => { const m = A.mem(`kosong:${o.fid}`, () => ({ k: null, n: 0 })), i = o.steps.findIndex((s) => s.key === m.k); return i >= 0 ? (m.n = i) : Math.min(m.n, o.steps.length - 1); };
  const gapBar = (o) => {
    if (!o.steps || !o.steps.length) return '';
    const n = o.steps.length, i = spot(o), s = o.steps[i], to = (j) => ({ f: o.fid, x: o.steps[(j + n) % n].key });
    return h`<div class="ins-g" role="group" aria-label="Isian yang belum terisi"><button type="button" class="ins-t" data-act="isian-ke" data-f="${o.fid}" data-x="${s.key}" data-tip="Buka isian ini">${U.icon(
      'alert',
      'i-s')}<span><b>${s.name}</b><small>${[s.item, F.low(s.why)].filter(Boolean).join(', ')}</small></span></button>${n > 1 ? h`<span class="row">${U.iconBtn('chev-up', 'Isian kosong sebelumnya',
        { act: 'isian-ke', face: 'utility', small: true,
          data: to(i - 1) })}<span class="num small" aria-label="Isian kosong ${i + 1} dari ${n}">${i + 1}/${n}</span>${U.iconBtn(
          'chev-down', 'Isian kosong berikutnya',
          { act: 'isian-ke', face: 'utility', small: true, data: to(i + 1) })}</span>` : ''}</div>`;
  };
  I.frame = (o, tab) => {
    const off = held().off && !A.narrow(), v = width(),
      s = o.need === null || o.need === undefined ? ''
        : o.need
          ? h`<span class="ins-n warn-t"${U.at(
            { 'data-tip': o.kinds && o.kinds < o.need ? `${o.need} tempat dari ${o.kinds} jenis isian` : null })}>${o.need} belum terisi</span>`
          : h`<span class="ins-n">${U.icon('check-circle', 'i-s ok')}Lengkap</span>`;
    return h`<div class="doc-g ${off ? 'no-isi' : ''}" style="--isi:${v}px">${off
      ? h`<div class="ins-r">${U.iconBtn('panel-left', `Tampilkan ${o.title.toLowerCase()}`,
        { act: 'isian-off', face: 'utility', small: true, expanded: false })}${o.need ? h`<span class="cnt hot" aria-label="${o.need} belum terisi">${o.need}</span>`
          : ''}</div>`
        : ''}
      <div class="doc-l ins"${tab}><div class="ins-h"><h2>${o.title}</h2><span class="push">${s}</span>${A.narrow() ? ''
        : U.iconBtn('panel-left', `Sembunyikan ${o.title.toLowerCase()}`,
          { act: 'isian-off', face: 'utility', small: true, expanded: true })}</div>${gapBar(o)}<div class="ins-b">${o.left}</div></div>
      ${off ? ''
        : h`<div class="ins-s" role="separator" tabindex="0" aria-orientation="vertical" aria-label="Lebar panel isian"
          aria-valuemin="${MIN}" aria-valuemax="${MAX}" aria-valuenow="${v}" data-tip="Ubah lebar panel" data-tip-at="pointer"></div>`}${o.right}</div>`;
  };
U.gapBar=gapBar;U.docFrame=(o)=>{
    const side = o.side || 'isi', [l, r] = o.sides || ['Isian', 'Pratinjau'],
      id = U.id('bagian-Tampilan dokumen'),
      row = o.tabs
        || [[{ v: 'isi', label: l, flag: o.flag }, { v: 'lembar', label: r }].map((t) => ({ ...t, on: t.v === side })), 'Tampilan dokumen', { act: 'side' }],
      pn = (v, body, cls) =>
        h`<div class="${cls}"${U.at(
          { role: 'tabpanel', 'aria-labelledby': o.tabs ? null : `${id}-${v}`, 'aria-label': o.tabs ? (v === 'isi' ? l : r) : null })}>${body}</div>`;
    return h`<div class="doc ${side === 'lembar' ? 'to-sheet'
      : ''} ${o.tabs ? 'tabbed'
        : ''} ${o.read ? 'read'
          : ''}"><header class="doc-h"><a class="ib"${U.at({ 'data-face': A.compact() ? 'utility' : null })} href="${o.back[1]}" aria-label="Kembali ke ${o.back[0]}" data-tip="Kembali">${U.icon(
            'arrow-left')}</a><div class="doc-n"><h1 class="clip" title="${o.name}">${o.code ? U.docTitle(o.name, o.code) : o.name}</h1><div class="row">${o.state}</div></div>
      <div class="doc-a">${o.step
        || ''}${o.two || o.go ? h`<span class="go row">${o.two || ''}${o.go || ''}</span>`
          : ''}${o.menu
            || ''}</div>${o.skip ? '' : h`<div class="doc-t">${U.tabs(...row)}${o.go && !o.two ? h`<span class="go row">${o.go}</span>` : ''}</div>`}</header>
      ${o.skip ? h`<div class="doc-skip">${o.skip}</div>`
        : h`${A.compact() && D.isian && !o.tabs
          ? D.isian.frame({ title: o.read ? 'Keterangan dokumen' : 'Isian dokumen', left: o.left, right: o.right, need: o.need, steps: o.steps, kinds: o.kinds, fid: o.fid },
            U.at({ role: 'tabpanel', 'aria-labelledby': `${id}-isi` }))
          : h`<div class="doc-g">${pn('isi', o.left, 'doc-l')}${o.right}</div>`}${o.two ? h`<div class="doc-bb">${o.two}${o.go || ''}</div>` : ''}`}</div>`;
  };
let selection=null;
Object.defineProperty(U,'v3DocSelection',{get:()=>selection,set:v=>{selection=v}});
U.group=(p,s,open)=>{const flat=false,pick=selection?.active,full=s.total>0&&s.done===s.total;
                return h`<section class="dl-s" data-key="${s.key}" id="tahap-${s.key}"><h2><button type="button" data-act="stage" data-p="${p.id}" data-k="${s.key}" data-o="${open
                  ? 1
                  : ''}" aria-expanded="${String(
                    open)}"${U.at(
                      { disabled: flat || !!pick })}>${U.icon('chev-right',
                        'i-s')}<span>${s.label}</span><span class="push num">${!s.total && s.skipped ? h`<span class="muted">Dilewati</span>`
                          : h`${full ? U.icon('check', 'i-s ok')
                            : ''}<span aria-hidden="true">${s.done}/${s.total}${s.extra ? ` (+${s.extra})` : ''}</span>`}<span class="sr">${s.done} dari ${s.total} selesai${s.extra
                            ? `, ${s.extra} tambahan` : ''}${s.skipped
                            ? `, ${s.skipped} dilewati`
                            : ''}</span></span></button></h2>${open
                              ? h`<ol>${s.show.map((e) => e)}</ol>` : ''}</section>`;
};
U.docRow=(e)=>{const rec=selection?.next===e.key,a=e.action,pick=selection?.active?selection.selected:null;
      return h`<li class="dr ${pick && pick.has(e.key) ? 'on'
        : ''} ${rec && !pick ? 'rec'
          : ''}" data-key="${e.key}">${pick
            ? h`<span class="no"><input type="checkbox" aria-label="Pilih ${e.name}" data-act="v3-check" data-id="${e.key}" data-key="${e.key}"${U.at(
              { checked: pick.has(e.key), disabled:selection.can?!selection.can(e.key):false })}></span>`
            : ''}<div class="dr-t"><a class="nm" href="${e.href}">${U.docTitle(e.name, e.code, { text: 'item' })}</a><span class="sub">${e.why}</span></div>
      <div class="dr-s">${U.st(e.label, e.tone)}</div>
      <div class="dr-a">${a}</div>${pick ? '' : e.menu}</li>`;
};
U.progress=(p,f,hide)=>{const n=f.count,left=n.total-n.done;
    return h`<section class="wk-p" aria-label="Kemajuan dokumen"><p><b>${n.done} dari ${n.total} dokumen selesai</b>${left ? h`<span class="num">${left} tersisa</span>` : ''}</p>
      <div class="pg" aria-hidden="true"><i style="--v:${n.done / n.total}"></i></div>${f.first ? '' : h`<p class="wk-0">${f.message}</p>`}
      <label class="wk-f"><span>Sembunyikan yang selesai</span><input type="checkbox" role="switch" data-act="wk-hide" data-p="${p.id}"${U.at({ checked: hide })}></label></section>`;
  }
const closed=t=>t.done,stageSign=s=>[s.state,s.description],go=(p,t)=>t.href;
A.taskSign=t=>[t.state,t.why];
  function task(p, t, role, o) {
    const [k, say] = A.taskSign(t, role, o.first), name = t.key ? t.short : t.title, on = !!o.at && t.key === o.at, now = t === o.first, to = go(p, t, role);
    const inner = h`<span class="wk-n">${name}</span><span class="sr">. ${say}</span>${U.sign(k, { now })}`, tip = `${t.title}\n${say}`;
    return h`<li data-key="${t.id}" class="${now ? 'now'
      : ''}">${to ? h`<a class="wk-t" href="${to}"${U.at({ 'data-tip': tip, 'data-tip-side': 'left', 'aria-current': on ? 'true' : null })}>${inner}</a>`
        : h`<span class="wk-t"${U.at({ 'data-tip': tip, 'data-tip-side': 'left' })}>${inner}</span>`}</li>`;
  }
  function stage(p, s, role, o) {
    const [k, say] = stageSign(s, role, o.first), id = `tahapan-${s.key}`, rows = o.hide ? s.tasks.filter((t) => !closed(t, o.first)) : s.tasks, on = o.open(s.key) && rows.length > 0;
    const none = !s.total && s.skipped, count = none ? 'Dilewati' : s.total ? `${s.done}/${s.total}` : '', full = s.total ? `. ${s.done} dari ${s.total} dokumen wajib selesai` : '';
    const head = h`${U.sign(
      k)}<span class="wk-n">${s.label}</span><span class="sr">. ${say}${full}</span><span class="num" aria-hidden="true">${count}</span>${rows.length
        ? U.icon('chev-down', 'i-s') : h`<i class="i-s"></i>`}`;
    const more = { 'data-tip': `${say}${s.skipped && !none ? `\n${s.skipped} dilewati` : ''}`, 'data-tip-side': 'left' };
    return h`<li class="wk-s ${on ? 'on'
      : ''}" data-key="${s.key}">${rows.length
        ? h`<button type="button" class="wk-b" data-act="wk-open" data-p="${p.id}" data-k="${s.key}" data-o="${on ? 1
          : ''}"${U.at(
            { 'aria-expanded': String(on), 'aria-controls': on ? id : null, 'aria-current': o.first && o.first.stage === s.key ? 'step' : null,
              ...more })}>${head}</button>`
        : h`<div class="wk-b">${head}</div>`}
      ${on ? h`<ul id="${id}">${rows.map((t) => task(p, t, role, o))}</ul>` : ''}</li>`;
  }
U.stage=stage;
U.qtyControl=(k,label,unit,max,field)=>{
 const q={f:{id:'sale'},qty:()=>field},o={unit,max};
    return h`<div class="wh-step">${U.iconBtn('minus', `Kurangi ${label}`,
      { act: 'wh-step', data: { f: q.f.id, k, d: -1, max: o.max ?? '' } })}${q.qty(k, label,
        { bare: true, decimal: false })}${U.iconBtn('plus', `Tambah ${label}`,
          { act: 'wh-step', data: { f: q.f.id, k, d: 1, max: o.max ?? '' } })}<span class="muted">${o.unit}</span></div>`;
};
U.stockCard=(i,free,k,photo,caption,choose)=>{
 const low=free<=0;
                  return h`<li data-key="${i.id}" class="${k >= 0 ? 'on'
                    : ''}"><div class="wh-pic">${photo}</div><div class="wh-card"><b class="clip-2">${i.name}</b>${i.salePrice}<small class="${low ? 'warn-t'
                        : 'muted'}">${caption}</small></div>${choose}</li>`;
};
U.stockShell=(tools,list,cart)=>h`<div class="wh-shop"><div class="stack-l"><div class="bare">${tools}</div>${list}</div>${cart}</div>`;
      U.orderPanel=(n,content)=> h`<section class="card wh-cart" aria-label="Barang yang dipilih"><header class="card-h"><h2>Keranjang</h2><span class="muted small">${n
        ? `${n} jenis` : ''}</span></header>${content}</section>`;
U.floatCart=(n,amount)=>h`<div class="wh-float" role="region" aria-label="Ringkasan pesanan"><div class="wh-float-in"><span class="wh-float-m"><b>${amount}</b><small>${n
                  } jenis dipilih</small></span>${U.btn('Keranjang', { act:'wh-cart', kind: 'p', icon: 'package' })}</div></div>`;
  U.SERIES = ['var(--s-1, #3a74b0)', 'var(--s-2, #c4882a)', 'var(--s-3, #7a68b5)', 'var(--s-4, #2f9a72)'];
  U.columns = function (o) {
    const s = o.series || [o.name || 'Jumlah'], f = o.fmt || F.num, max = Math.max(1, ...o.data.flatMap((d) => d.v.map((n) => n || 0))); const show = o.data.length * s.length <= 16;
    return h`<figure class="chart">${s.length > 1 && o.legend !== false
      ? h`<div class="legend">${s.map((n, i) => h`<span><i style="--c:${U.SERIES[i]}"></i>${n}</span>`)}</div>`
      : ''}<div class="cols" style="height:${o.height
        || 150}px">${show ? ''
          : h`<span class="peak num" aria-hidden="true">${(o.cap || f)(max)}</span>`}${o.data.map(
            (d) => {
              const tip = `${d.full || d.label}: ${s.map((n, i) => (s.length > 1 ? `${n.toLowerCase()} ` : '') + f(d.v[i] || 0)).join(', ')}`;
              return h`<div class="col" tabindex="0" role="img" aria-label="${tip}" data-tip="${tip}"><div class="bars">${d.v.map(
                (n, i) =>
                  h`<div class="barv" style="--h:${((n || 0) / max) * 100}%;--c:${U.SERIES[(o.offset || 0) + i]}">${show && n ? h`<b>${(o.cap || f)(n)}</b>`
                    : ''}<i></i></div>`)}</div><span>${d.label}</span></div>`;
            })}</div></figure>`;
  };
U.menuMark=mark;w.NativeUI = Object.freeze(U);
})(window);
