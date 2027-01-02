// Native interface language engine, limited to the local product vocabulary.
(function (w) {
  'use strict';
  const doc = w.document, KEY = baseKey+'language';
  const LIST = [{ id: 'id', name: 'Bahasa Indonesia', short: 'ID' }, { id: 'en', name: 'English', short: 'EN' }];
  const books = {}, ATTR = ['aria-label', 'placeholder', 'title', 'data-tip', 'data-l', 'alt'];
  let now = 'id', book = null, cache = new Map(), names = null, namesRev = null, tails = [], split = [];
  const L = (w.Languages = { LIST, KEY, missed: null });

  /* ------------------------------------------------------ the word lists */
  const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  /** key: text with {0}, {1} for the parts that vary. A value that starts with # only applies when every part is a number. */
  function compile(list) {
    const exact = new Map(), index = new Map(), loose = [];
    for (const [k, v] of Object.entries(list)) {
      if (!/\{\d+\}/.test(k)) { exact.set(k, v); continue; }
      const bits = k.split(/(\{\d+\})/), order = [], num = v.startsWith('#'); let src = '^', size = 0; const words = [];
      bits.forEach((b, i) => {
        const m = /^\{(\d+)\}$/.exec(b); if (m) { order.push(+m[1]); src += i >= bits.length - 2 && !bits.slice(i + 1).join('') ? '([\\s\\S]+)' : '([\\s\\S]+?)'; return; } if (!b) return;
        src += esc(b);
          size += b.replace(/[^\p{L}]/gu, '').length;
          for (const x of b.matchAll(
            /\p{L}{2,}/gu)) if ((x.index > 0 || i === 0) && (x.index + x[0].length < b.length || i === bits.length - 1)) words.push(x[0]);
      });
      /* The part that decides between [one|many] has to be a number: "Hasil (2 baris)" is not "Hasil (2" rows. */
      const cnt = [...v.matchAll(/\[[^|\]]*\|[^|\]]*\]/g)].map(
        (m) => { const at = [...v.matchAll(/\{(\d+)\}/g)], b = at.filter((x) => x.index < m.index).pop() || at[0]; return b && +b[1]; })
        .filter(
        (n) => n !== undefined);
      const p = { re: new RegExp(`${src}$`, 'u'), order, out: num ? v.slice(1) : v, num, size, cnt };
        const key = words.sort((a, b) => b.length - a.length)[0];
        if (key) { if (!index.has(key)) index.set(key, []); index.get(key).push(p); } else loose.push(p);
    }
    return { exact, index, loose };
  }
  L.add = function (id, list) { books[id] = Object.assign({},books[id]||{},list); };


  const FILE = /\.(pdf|docx|xlsx|zip|jpe?g|png|json|webp)$/i;
  // Keep the application, staff and business names in the source language.
  function known(){return names||(names=new Set([brand,user.name]))}
  L.protect=rows=>{names=new Set([brand,user.name,...rows.filter(Boolean)]);cache.clear()};
  const BULAN = { Januari: 'January', Februari: 'February', Maret: 'March', April: 'April', Mei: 'May', Juni: 'June', Juli: 'July', Agustus: 'August',
    September: 'September', Oktober: 'October', November: 'November', Desember: 'December', Jan: 'Jan', Feb: 'Feb', Mar: 'Mar', Apr: 'Apr', Jun: 'Jun',
    Jul: 'Jul', Agt: 'Aug', Agu: 'Aug', Sep: 'Sep', Okt: 'Oct', Nov: 'Nov', Des: 'Dec'
  };
  const HARI = { Senin: 'Monday', Selasa: 'Tuesday', Rabu: 'Wednesday', Kamis: 'Thursday', Jumat: 'Friday', Sabtu: 'Saturday', Minggu: 'Sunday' }, UANG = { jt: 'm', M: 'bn', rb: 'k', T: 'tn' };
  const bln = Object.keys(BULAN).join('|');
  const dates = (s) =>
    s.replace(new RegExp(`\\b(\\d{1,2}) (${bln})\\b`, 'g'), (m, d, b) => `${d} ${BULAN[b]}`).replace(new RegExp(`\\b(${bln}) (\\d{4})\\b`, 'g'),
      (m, b, y) => `${BULAN[b]} ${y}`)
      .replace(
      /\b(Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu), (?=\d)/g, (m, d) => `${HARI[d]}, `)
      .replace(
      /(Rp[\d.,]+) (jt|M|rb|T)\b/g, (m, n, u) => `${n} ${UANG[u]}`);
  /* A date alone gets its English month; a sentence somebody typed keeps the month it was typed with. */
  const WHEN = new RegExp(`\\b(\\d{1,2} )?(${bln})\\b( \\d{4})?|\\b(Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu), (?=\\d)|Rp[\\d.,]+ (jt|M|rb|T)\\b`, 'g');
  const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1), low = (s) => (/^(I\b|[A-Z]{2}|[A-Z][a-z]+ [A-Z])/.test(s) ? s : s.charAt(0).toLowerCase() + s.slice(1));
  const worth = (s) => /\p{L}{2}/u.test(s);
  const nums = (s) => { const m = /-?[\d.]+(?:,\d+)?/.exec(String(s)); return m ? Number(m[0].replace(/\./g, '').replace(',', '.')) : NaN; };
  /** [one|many] takes its form from the number before it, or from the first number after it. */
  function fill(out, parts) {
    const at = [];
      let s = out.replace(/\{(\d+)\}/g, (m, i, pos) => { at.push([pos, i]); return m; });
      s = s.replace(/\[([^|\]]*)\|([^|\]]*)\]/g,
        (m, one, many, pos) => {
          const b = at.filter((x) => x[0] < pos).pop() || at.find((x) => x[0] > pos);
          return b && nums(parts.raw[b[1]]) === 1 ? one : many;
        });
    return s.replace(/\{(\d+)\}/g, (m, i) => parts.out[i] ?? '');
  }
  function word(s) {
    const x = book.exact;
    if (x.has(s)) return x.get(s);
    const c = cap(s);
    if (c !== s && x.has(c)) return low(x.get(c));
    const e = /[.:…*?!]$/.exec(s);
    if (e && x.has(s.slice(0, -1))) return x.get(s.slice(0, -1)) + e[0];
    if (x.has(`${s}.`)) return x.get(`${s}.`).replace(/\.$/, '');
    const l = low(s);
    if (l !== s && x.has(l)) return cap(x.get(l));
    return undefined;
  }
  /** A part that may stay as it is inside a translated sentence: a number, a code, a name. Anything else is something a person typed. */
  const proper = (s) =>
    !worth(s) || known().has(s) || FILE.test(s) || /^[\d.,]+ \p{Ll}+( [\uE000-\uE0FF])?$/u.test(s)
      || tails.some((n) => s.endsWith(` ${n}`) && /^[\d.,]+ \p{Ll}+$/u.test(s.slice(0, -n.length - 1)))
      || s.split(' ').every((q) => !/^\p{Ll}/u.test(q) || /^(dan|di|ke|dari|ayat|ls|m|gsm|cm|mm|inci|x)$/.test(q));
  function find(s, deep) {
    const a = word(s); if (a !== undefined) return a; if (known().has(s) || deep > 5 || (/ [\uE000-\uE0FF]$/.test(s) && known().has(s.slice(0, -2)))) return s;
    /* A name with "dan", "di" or a comma in it is held aside, so no sentence pattern can take it apart. */
    if (!deep) {
      const held = [];
      let t = s;
      for (const n of split) if (t.includes(n)) { t = t.split(n).join(String.fromCharCode(0xE000 + held.length)); held.push(n); }
      if (held.length) return find(t, 1).replace(/[\uE000-\uE0FF]/g, (c) => held[c.charCodeAt(0) - 0xE000]);
    }
    if (s.includes('; ')) { const q = s.split('; '), r = q.map((x) => find(x, deep + 1)); if (q.length < 9 && r.every((x, i) => x !== q[i])) return r.join('; '); }
    const tail = /^(.+) ([A-Z]{2,4}-\d{4}-\d{2,4})$/.exec(s), t0 = tail && word(tail[1]); if (t0) return `${t0} ${tail[2]}`;
    const lead = /^([,;] )(.+)$/.exec(s); if (lead) return lead[1] + find(lead[2], deep + 1); const wrap = /^\((.+)\)$/.exec(s); if (wrap) return `(${find(wrap[1], deep + 1)})`;
    const seen = new Set(), l = [...book.loose];
      for (const t of s.match(/\p{L}{2,}/gu)
        || []) for (const v of [t, cap(t)]) if (!seen.has(v)) { seen.add(v); const p = book.index.get(v); if (p) l.push(...p); }
      l.sort((x, y) => y.size - x.size);
    /* First a sentence whose parts are all names or numbers, then any other: "Berikutnya Surat pesanan" is a next paper, not an order. */
    for (const sure of [true,
      false]) for (const v of [s,
        cap(
          s)]) for (const p of l) {
            const m = p.re.exec(v);
            if (!m || (sure && !m.slice(1).every((x) => !worth(x) || known().has(x)))) continue;
            const raw = {}, out = {};
            p.order.forEach((n, i) => { raw[n] = m[i + 1]; });
            if (p.cnt.some((n) => !/\d/.test(raw[n]) || /\p{L}{2}|[()]/u.test(raw[n]))) continue;
            if (p.num && Object.values(raw).some((x) => !/^[-–]?[\d.,%/]+$/.test(x))) continue;
            for (const n in raw) out[n] = worth(raw[n]) ? find(raw[n], deep + 1) : raw[n];
            if (p.size <= 12 && Object.keys(raw).some((n) => out[n] === raw[n] && !proper(raw[n]) && word(raw[n]) === undefined)) continue;
            const r = fill(p.out, { raw, out });
            return v === s ? r : low(r);
          }
    const nb = /^([\d.,]+) (\p{Ll}.+)$/u.exec(s), nw = nb && !known().has(nb[2]) && word(nb[2]); if (nw) return `${nb[1]} ${nw}`;
    for (const sep of ['. ', ': ', ', ',
      '; ']) {
        const i = s.indexOf(sep);
        if (i <= 0) continue;
        const q = s.split(sep);
        if (q.length > 12) continue;
        const r = q.map((x, n) => (worth(x) ? find(sep === '. ' && n < q.length - 1 ? `${x}.` : x, deep + 1) : sep === '. ' && n < q.length - 1 ? `${x}.` : x));
        const was = q.map((x, n) => (sep === '. ' && n < q.length - 1 ? `${x}.` : x));
        if (r.some((x, n) => x !== was[n])) return r.join(sep === '. ' ? ' ' : sep);
      }
    if (/ [\uE000-\uE0FF]$/.test(s)) { const a = s.slice(0, -2), b = find(a, deep + 1); if (b !== a) return b + s.slice(-2); }
    for (const n of tails) if (s.endsWith(` ${n}`)) { const a = s.slice(0, -n.length - 1), b = find(a, deep + 1); if (b !== a) return `${b} ${n}`; break; }
    /* A label followed by its message, or an action followed by its goods: both halves have to be words of the interface. */
    if (deep < 3) for (let i = s.lastIndexOf(' '),
      n = 0; i > 0
        && n < 14; i = s.lastIndexOf(' ', i - 1),
          n++) {
            const a = word(s.slice(0, i));
            if (!a) continue;
            const q = s.slice(i + 1);
            if (/^[\d.,]+$/.test(q)) return `${a} ${q}`;
            if (!/^[\p{Lu}\d]/u.test(q)) continue;
            const b = word(q) === undefined ? find(q, deep + 3) : low(word(q));
            if (b !== q && b !== dates(q)) return `${a} ${b}`;
          }
    const br = /^(.+) \((.+)\)$/.exec(s); if (br) { const x = [find(br[1], deep + 1), find(br[2], deep + 1)]; if (x[0] !== br[1] || x[1] !== br[2]) return `${x[0]} (${x[1]})`; }
    if (/[^.]\.$/.test(s)) { const a = s.slice(0, -1), b = find(a, deep + 1); if (b !== a) return `${b}.`; }
    const d = worth(s.replace(WHEN, '')) ? s : dates(s); if (d === s && !deep && L.missed) L.missed.add(s); return d;
  }
  L.text = function (s) {
    if (now === 'id' || typeof s !== 'string' || !worth(s)) return s; const m = /^(\s*)([\s\S]*?)(\s*)$/.exec(s), k = m[2].replace(/\s+/g, ' '); let r = cache.get(k);
    /* A typed note with the lines of the interface below it: each line on its own. */
    if (r === undefined && /\S\n\S/.test(m[2]) && word(k) === undefined) return m[1] + m[2].split('\n').map(L.text).join('\n') + m[3];
    if (r === undefined) { r = find(k, 0); if (cache.size > 6000) cache.clear(); cache.set(k, r); } return m[1] + r + m[3];
  };
  /** The English word for a fixed label, or nothing. Lets a search find a page or a status under the name on the screen. */
  L.also = (s) => (now === 'id' || typeof s !== 'string' ? '' : word(s) || '');

  /* -------------------------------------------------------- the language */
  Object.defineProperty(L, 'now', { get: () => now });
  /** The choice of the person, else of this device, else Indonesian. */
  L.use = function (id) {
    const v = LIST.some((x) => x.id === id) && (id === 'id' || books[id]) ? id : 'id';
    if (v !== now
      || !doc.documentElement.lang) {
        now = v;
        cache = new Map();
        names = null;
        book = v === 'id' ? null : books[v].__made || Object.defineProperty(books[v], '__made', { value: compile(books[v]) }).__made;
      }
    doc.documentElement.lang = v;
    return v;
  };
  L.device = () => { try { return w.localStorage.getItem(KEY) || 'id'; } catch (e) { return 'id'; } };
  L.keep = (id) => { try { w.localStorage.setItem(KEY, id); } catch (e) { /* a private window forgets it */ } };
})(window);
