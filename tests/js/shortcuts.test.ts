import { describe, expect, test } from 'vitest';
import { SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';
import { canOpenShortcutHelp, isEditableTarget, isShortcutHelpKey, SHORTCUT_ITEMS } from '@/lib/shortcuts';

describe('T-UI-04 keyboard shortcut help rules (JOGJA-F17-301)', () => {
    test('T-UI-04 shortcut help list includes ? and Ctrl+S entries', () => {
        expect(SHORTCUT_ITEMS.some((item) => item.keys === '?')).toBe(true);
        expect(SHORTCUT_ITEMS.some((item) => item.keys.includes('Ctrl+S'))).toBe(true);
    });

    test('T-UI-04 isShortcutHelpKey matches unmodified ? only', () => {
        expect(isShortcutHelpKey({ key: '?', ctrlKey: false, metaKey: false, altKey: false })).toBe(true);
        expect(isShortcutHelpKey({ key: '?', ctrlKey: true, metaKey: false, altKey: false })).toBe(false);
        expect(isShortcutHelpKey({ key: '?', ctrlKey: false, metaKey: true, altKey: false })).toBe(false);
        expect(isShortcutHelpKey({ key: '?', ctrlKey: false, metaKey: false, altKey: true })).toBe(false);
        expect(isShortcutHelpKey({ key: '/', ctrlKey: false, metaKey: false, altKey: false })).toBe(false);
    });

    test('T-UI-04 isEditableTarget ignores text inputs, textareas, selects, contenteditable, and scan fields', () => {
        const mockTarget = (tagName: string, attrs: Record<string, string | null> = {}, contentEditable = false) =>
            ({
                tagName,
                isContentEditable: contentEditable,
                hasAttribute: (name: string) => Object.prototype.hasOwnProperty.call(attrs, name),
                getAttribute: (name: string) => attrs[name] ?? null,
                closest: () => null,
            }) as unknown as EventTarget;

        expect(isEditableTarget(null)).toBe(false);
        expect(isEditableTarget(mockTarget('INPUT'))).toBe(true);
        expect(isEditableTarget(mockTarget('TEXTAREA'))).toBe(true);
        expect(isEditableTarget(mockTarget('SELECT'))).toBe(true);
        expect(isEditableTarget(mockTarget('DIV', {}, true))).toBe(true);
        expect(isEditableTarget(mockTarget('INPUT', { [SCAN_FIELD_ATTRIBUTE]: '1' }))).toBe(true);
        expect(isEditableTarget(mockTarget('BUTTON', { [SCAN_FIELD_ATTRIBUTE]: '1' }))).toBe(true);
        expect(isEditableTarget(mockTarget('BUTTON'))).toBe(false);
        expect(isEditableTarget(mockTarget('BODY'))).toBe(false);
    });

    test('T-UI-04 canOpenShortcutHelp requires desktop width with no open dialog, commit, or editable target', () => {
        expect(
            canOpenShortcutHelp({
                shortcutWidth: true,
                dialogOpen: false,
                commitInFlight: false,
                editableTarget: false,
            }),
        ).toBe(true);
        expect(
            canOpenShortcutHelp({
                shortcutWidth: false,
                dialogOpen: false,
                commitInFlight: false,
                editableTarget: false,
            }),
        ).toBe(false);
        expect(
            canOpenShortcutHelp({
                shortcutWidth: true,
                dialogOpen: true,
                commitInFlight: false,
                editableTarget: false,
            }),
        ).toBe(false);
        expect(
            canOpenShortcutHelp({
                shortcutWidth: true,
                dialogOpen: false,
                commitInFlight: true,
                editableTarget: false,
            }),
        ).toBe(false);
        expect(
            canOpenShortcutHelp({
                shortcutWidth: true,
                dialogOpen: false,
                commitInFlight: false,
                editableTarget: true,
            }),
        ).toBe(false);
    });
});
