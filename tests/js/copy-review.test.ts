import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { actions } from '@/lib/actions';
import { mainNav, accountNav, destinationTabs } from '@/lib/navigation';

/*
| T-UI-01 copy review (S14): the visible text of the whole interface is read against docs/04-UI-UX.md §12. The terms to
| avoid are read from the table of that section itself, so a term added to the document is checked at once. Strings are
| taken from the TypeScript sources (string literals and JSX text), the Indonesian language files and the document
| views; comments, identifiers and class names are not copy.
*/

const root = join(__dirname, '../..');

function walk(dir: string, pattern: RegExp, skip: string[] = [], out: string[] = []): string[] {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        const rel = relative(root, path).replaceAll('\\', '/');
        if (skip.some((s) => rel === s || rel.startsWith(`${s}/`))) {
            continue;
        }
        if (statSync(path).isDirectory()) {
            walk(path, pattern, skip, out);
        } else if (pattern.test(name)) {
            out.push(path);
        }
    }

    return out;
}

// The generated route helpers and the generated catalogue are not hand-written copy (the catalogue comes from the contracts).
const generated = [
    'resources/js/routes',
    'resources/js/actions',
    'resources/js/wayfinder',
    'resources/js/lib/actions.ts',
];

type Source = { path: string; strings: string[] };

/** String literals and JSX text of a TypeScript source, without comments. */
function tsStrings(src: string): string[] {
    const code = src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
    const found: string[] = [];
    for (const m of code.matchAll(/'((?:[^'\\\n]|\\.)*)'|"((?:[^"\\\n]|\\.)*)"|`((?:[^`\\]|\\.)*)`/g)) {
        found.push(m[1] ?? m[2] ?? m[3] ?? '');
    }
    for (const m of code.matchAll(/>([^<>{}\n]*[A-Za-z][^<>{}\n]*)</g)) {
        found.push((m[1] ?? '').trim());
    }

    return found;
}

/** String literals of a PHP language file or view (the text of a Blade view outside its tags and echoes). */
function phpStrings(src: string, blade: boolean): string[] {
    const found: string[] = [];
    if (blade) {
        const text = src
            .replace(/\{\{--[\s\S]*?--\}\}/g, '')
            .replace(/\{!![\s\S]*?!!\}|\{\{[\s\S]*?\}\}/g, ' ')
            .replace(/@php[\s\S]*?@endphp/g, ' ');
        for (const m of text.matchAll(/>([^<>\n]*[A-Za-z][^<>\n]*)</g)) {
            found.push((m[1] ?? '').trim());
        }
    } else {
        const code = src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*(\/\/|#).*$/gm, '');
        for (const m of code.matchAll(/'((?:[^'\\\n]|\\.)*)'|"((?:[^"\\\n]|\\.)*)"/g)) {
            found.push(m[1] ?? m[2] ?? '');
        }
    }

    return found;
}

const ts: Source[] = walk(join(root, 'resources/js'), /\.tsx?$/, generated).map((path) => ({
    path: relative(root, path).replaceAll('\\', '/'),
    strings: tsStrings(readFileSync(path, 'utf8')),
}));
// lang/id/actions.php is generated from the contracts and also holds their descriptive fields (effect, success, recovery:
// specification prose, never shown); the text a user sees from it (label, confirmation, reason) is taken from the catalogue.
const lang: Source[] = walk(join(root, 'lang/id'), /\.php$/)
    .filter((path) => relative(root, path).replaceAll('\\', '/') !== 'lang/id/actions.php')
    .map((path) => ({
        path: relative(root, path).replaceAll('\\', '/'),
        strings: phpStrings(readFileSync(path, 'utf8'), false),
    }));
const catalogue: Source = {
    path: 'contracts/actions.json (label, confirmation, disabled reason)',
    strings: Object.entries(actions).flatMap(([, a]) =>
        [a.label, a.confirmation?.text ?? '', a.confirmation?.button ?? '', a.disabled_reason ?? ''].filter(Boolean),
    ),
};
const views: Source[] = walk(join(root, 'resources/views'), /\.blade\.php$/).map((path) => ({
    path: relative(root, path).replaceAll('\\', '/'),
    strings: phpStrings(readFileSync(path, 'utf8'), true),
}));
const every = [...ts, ...lang, ...views, catalogue];

/** Strings that read as text: a word that starts with a capital letter (a code, a class list or a path does not). */
const isCopy = (s: string) => /[A-Z][a-z]/.test(s) && !/^[\w./:#@-]+$/.test(s);

function hits(sources: Source[], pattern: RegExp, allowed: RegExp | null = null): string[] {
    const found: string[] = [];
    for (const { path, strings } of sources) {
        for (const s of strings) {
            if (isCopy(s) && pattern.test(s) && !(allowed && allowed.test(s))) {
                found.push(`${path}: ${s.slice(0, 100)}`);
            }
        }
    }

    return found;
}

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/** The table of docs/04 §12 as rows of what to use and what to avoid (with the qualifier in brackets, if any). */
function avoidTable(): { concept: string; use: string; avoid: { term: string; qualifier: string | null }[] }[] {
    const doc = readFileSync(join(root, 'docs/04-UI-UX.md'), 'utf8');
    const section = doc.slice(doc.indexOf('## 12. Copy and terminology'), doc.indexOf('## 13. Accessibility'));
    const rows: { concept: string; use: string; avoid: { term: string; qualifier: string | null }[] }[] = [];
    for (const line of section.split('\n')) {
        const cells = line.split('|').map((c) => c.trim());
        if (cells.length !== 5 || cells[1] === 'Concept' || /^-+$/.test(cells[1] ?? '')) {
            continue;
        }
        const avoid = (cells[3] ?? '')
            .replace(/\(([^)]*)\)/g, (_m, q: string) => `§${q}§`)
            .split(',')
            .map((part) => part.trim())
            .filter(Boolean)
            .map((part) => {
                const q = part.match(/§(.*)§/);

                return {
                    term: part.replace(/§.*§/, '').trim().replace(/;.*$/, '').trim(),
                    qualifier: q ? (q[1] ?? null) : null,
                };
            });
        rows.push({ concept: cells[1] ?? '', use: cells[2] ?? '', avoid });
    }

    return rows;
}

describe('T-UI-01 terminology of docs/04 §12', () => {
    const table = avoidTable();

    test('T-UI-01 the table of terms was read', () => {
        expect(table.length).toBeGreaterThanOrEqual(24);
        expect(table.find((r) => r.concept === 'Finalize')?.avoid.map((a) => a.term)).toEqual([
            'Terbitkan',
            'Issue',
            'Submit',
        ]);
    });

    test('T-UI-01 no visible text uses a term the table says to avoid', () => {
        // Qualified terms are checked where the qualifier says: menus below; `Scan` as a verb cannot be told from the noun
        // by a scan of strings, and every button label comes from the generated catalogue (checked in ui-copy.test.ts).
        const terms = table.flatMap((r) => r.avoid).filter((a) => a.qualifier === null || a.qualifier === 'in labels');
        const found: string[] = [];
        for (const { term } of terms) {
            if (term === '#' || term === '' || term === 'Hapus') {
                continue; // The row-number header and the voiding of a document are checked on their own below.
            }
            // Whole words, as typed (the capital letter matters: `Draft` the word is not `draf` or an identifier).
            const pattern = new RegExp(`(^|[^\\p{L}\\p{N}_-])${escape(term)}($|[^\\p{L}\\p{N}_-])`, 'u');
            // The signature and stamp images of a company are not product photos (owner decision Q-08).
            const allowed = term === 'Gambar' ? /Gambar (tanda tangan|stempel)/ : null;
            found.push(...hits(every, pattern, allowed).map((h) => `${term} ← ${h}`));
        }
        expect(found).toEqual([]);
    });

    test('T-UI-01 menus avoid the words the table keeps for other places', () => {
        const menuTerms = table
            .flatMap((r) => r.avoid)
            .filter((a) => a.qualifier !== null && /menu/.test(a.qualifier))
            .map((a) => a.term);
        const menu = [...mainNav, ...destinationTabs, ...accountNav]
            .flatMap((e) => [e.title, 'section' in e ? (e.section ?? '') : ''])
            .filter(Boolean);
        expect(menuTerms).toEqual(['Pekerjaan', 'Persediaan']);
        expect(menu.filter((label) => menuTerms.some((t) => label === t || label.split(/\s+/).includes(t)))).toEqual(
            [],
        );
    });

    test('T-UI-01 voiding is Batalkan and deleting is Hapus: no void action says Hapus', () => {
        // The table avoids Hapus for voiding a final record; Hapus is right for a draft, an upload, a cost or a count.
        const voids = Object.entries(actions).filter(([, a]) => /^Batalkan\b/.test(a.label));
        expect(voids.length).toBeGreaterThanOrEqual(10);
        expect(
            voids.filter(([, a]) => /\bHapus\b/.test(`${a.label} ${a.confirmation?.button ?? ''}`)).map(([id]) => id),
        ).toEqual([]);
        expect(Object.values(actions).find((a) => a.label === 'Batalkan dokumen')?.confirmation?.button).toMatch(
            /^Batalkan/,
        );
    });

    test('T-UI-01 the row-number column is No., never # or Nomor urut', () => {
        const found: string[] = [];
        for (const { path } of ts) {
            if (!/\.tsx$/.test(path)) {
                continue;
            }
            const src = readFileSync(join(root, path), 'utf8');
            if (/<(TableHead|th)\b[^>]*>\s*#\s*<\//.test(src)) {
                found.push(`${path}: # as a column header`);
            }
        }
        expect(found).toEqual([]);
    });
});

describe('T-UI-01 Indonesian only', () => {
    // Words that are English and not part of the Indonesian vocabulary the admins use (docs/04 §12 keeps Invoice, Supplier,
    // PIC, SKU, HPP). Total, Unit, Email, Filter, Status, Final and Stok are Indonesian usage and are not listed.
    const english =
        /(^|[^\p{L}\p{N}_-])(Cancel|Delete|Remove|Search|Submit|Update|Create|Loading|Error|Warning|Success|Failed|Previous|Next|Back|Add|Confirm|Close|Open|View|Download|Upload|Print|Export|Import|Select|Choose|Please|Try again|Are you sure|No results|Not found|Save|Retry|Apply|Sort|Name|Date|Amount|Price|Quantity|Description|Type|Note|Address|Phone|Yes|Pending)($|[^\p{L}\p{N}_-])/u;
    // A message for a programmer, never shown to a user (thrown by a pure helper whose callers validate first).
    const developerOnly = /must be a finite number/;

    test('T-UI-01 no English word is left in the interface, the language files or the document views', () => {
        expect(hits(every, english, developerOnly)).toEqual([]);
    });

    test('T-UI-01 money is written Rp 12.500 with a non-breaking space, never Rp12.500 or with a plain space', () => {
        const found = hits(every, /\bRp( |(?=\d))\d/);
        expect(found).toEqual([]);
    });

    test('T-UI-01 dates are never written in the English month-first or slash form', () => {
        const found = hits(every, /\b(0?[1-9]|1[0-2])\/(0?[1-9]|[12]\d|3[01])\/\d{4}\b/);
        expect(found).toEqual([]);
    });
});
