import { describe, expect, test } from 'vitest';
import { SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';
import {
    canOpenShortcutHelp,
    findActiveTabFormSubmit,
    isEditableTarget,
    isShortcutHelpKey,
    SHORTCUT_ITEMS,
} from '@/lib/shortcuts';
import type { FormScopeElementLike, FormSearchScopeLike } from '@/lib/shortcuts';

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

    test('T-UI-04 findActiveTabFormSubmit resolves enabled inside or form-linked submit buttons and skips hidden/disabled forms', () => {
        const makeForm = ({
            id = '',
            hidden = false,
            insideButton = null,
        }: {
            id?: string;
            hidden?: boolean;
            insideButton?: { disabled: boolean } | null;
        }): FormScopeElementLike => ({
            id,
            closest: (selector: string) => (hidden && selector === '[hidden]' ? {} : null),
            querySelector: () => insideButton,
        });

        const hiddenForm = makeForm({ hidden: true, insideButton: { disabled: false } });
        const disabledForm = makeForm({ insideButton: { disabled: true } });
        const externalButton = { disabled: false };
        const linkedForm = makeForm({ id: 'company-identity-form' });
        const insideButton = { disabled: false };
        const internalForm = makeForm({ insideButton });

        const makeScope = (
            forms: FormScopeElementLike[],
            externalButtons: Record<string, { disabled: boolean }> = {},
        ): FormSearchScopeLike => ({
            querySelectorAll: () => forms,
            querySelector: (selector: string) => externalButtons[selector] ?? null,
        });

        expect(findActiveTabFormSubmit(null)).toBeNull();
        expect(findActiveTabFormSubmit(makeScope([hiddenForm, disabledForm]))).toBeNull();

        const linkedScope = makeScope([hiddenForm, disabledForm, linkedForm], {
            'button[type="submit"][form="company-identity-form"]': externalButton,
        });
        const linkedMatch = findActiveTabFormSubmit(linkedScope);
        expect(linkedMatch?.form).toBe(linkedForm);
        expect(linkedMatch?.submitButton).toBe(externalButton);

        const disabledScope = makeScope([linkedForm], {
            'button[type="submit"][form="company-identity-form"]': { disabled: true },
        });
        expect(findActiveTabFormSubmit(disabledScope)).toBeNull();

        const internalMatch = findActiveTabFormSubmit(makeScope([internalForm]));
        expect(internalMatch?.form).toBe(internalForm);
        expect(internalMatch?.submitButton).toBe(insideButton);
    });
});
