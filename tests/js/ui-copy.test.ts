import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { actions } from '@/lib/actions';

const root = join(__dirname, '../..');
const sourceDir = join(root, 'resources/js');
// Generated route helpers and the generated catalogue are not hand-written UI.
const skip = ['resources/js/routes', 'resources/js/actions', 'resources/js/wayfinder', 'resources/js/lib/actions.ts'];

function files(dir: string, out: string[] = []): string[] {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        const rel = relative(root, path).replaceAll('\\', '/');
        if (skip.some((s) => rel === s || rel.startsWith(`${s}/`))) {
            continue;
        }
        if (statSync(path).isDirectory()) {
            files(path, out);
        } else if (/\.tsx?$/.test(name)) {
            out.push(path);
        }
    }

    return out;
}

/** Visible English strings of the Laravel React starter kit (labels, headings, buttons, aria and sr-only text). */
const kitStrings = [
    'Log in',
    'Log out',
    'Sign up',
    'Register',
    'Remember me',
    'Forgot your password',
    'Email address',
    'Password',
    'Confirm password',
    'Current password',
    'New password',
    'Save',
    'Saved',
    'Settings',
    'Profile',
    'Dashboard',
    'Appearance',
    'Delete account',
    'Two-factor',
    'Recovery code',
    'Authentication code',
    'Continue',
    'Repository',
    'Documentation',
    'Platform',
    'Toggle Sidebar',
    'Toggle sidebar',
    'Close',
    'Loading',
    'Something went wrong',
    'Show password',
    'Hide password',
    'Enable 2FA',
    'Disable 2FA',
];

describe('T-UI-01 Indonesian copy and the generated catalogue', () => {
    const sources = files(sourceDir).map((path) => ({
        path: relative(root, path).replaceAll('\\', '/'),
        src: readFileSync(path, 'utf8'),
    }));

    test('T-UI-01 no English string from the starter kit remains', () => {
        const found: string[] = [];
        for (const { path, src } of sources) {
            const code = src.replace(/^\s*(\/\/|\*|\/\*).*$/gm, '');
            for (const s of kitStrings) {
                const escaped = s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                // As JSX text (>Save<), or as a quoted string ('Save', "Save").
                const pattern = new RegExp(`>\\s*${escaped}\\b[^<]*<|['"\`]${escaped}\\b[^'"\`]*['"\`]`);
                if (pattern.test(code)) {
                    found.push(`${path}: ${s}`);
                }
            }
        }
        expect(found).toEqual([]);
    });

    test('T-UI-01 every control with a data-action uses the label from the catalogue', () => {
        const problems: string[] = [];
        for (const { path, src } of sources) {
            for (const m of src.matchAll(/data-action="(A-[A-Z]+-\d+)"/g)) {
                const id = m[1] as keyof typeof actions;
                if (!(id in actions)) {
                    problems.push(`${path}: unknown action ${id}`);
                } else if (!src.includes(`actions['${id}']`)) {
                    problems.push(`${path}: ${id} does not take its label from the catalogue`);
                }
            }
        }
        expect(problems).toEqual([]);
    });

    test('T-UI-01 confirmation buttons repeat the consequence, never Ya or OK', () => {
        const weak = Object.entries(actions)
            .filter(([, a]) => a.confirmation?.button && /^(ya|ok|oke|yes)$/i.test(a.confirmation.button.trim()))
            .map(([id]) => id);
        expect(weak).toEqual([]);
    });

    test('T-UI-01 terminology avoids the words of docs/04-UI-UX.md §12', () => {
        const avoid = [/\bTerbitkan\b/, /\bInventori\b/, /\bEntitas\b/, /\bTenant\b/, /\bGambar barang\b/];
        const found: string[] = [];
        for (const { path, src } of sources) {
            for (const re of avoid) {
                if (re.test(src)) {
                    found.push(`${path}: ${re.source}`);
                }
            }
        }
        expect(found).toEqual([]);
    });
});
