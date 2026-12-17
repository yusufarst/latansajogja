import { SCAN_FIELD_ATTRIBUTE } from '@/lib/scanner';

export type ShortcutHelpItem = {
    keys: string;
    where: string;
    does: string;
};

export const SHORTCUT_ITEMS: readonly ShortcutHelpItem[] = [
    {
        keys: 'Esc',
        where: 'Dialog, laci, menu, hasil pencarian',
        does: 'Menutup panel aktif; tidak berlaku saat penyimpanan sedang berjalan',
    },
    {
        keys: 'Ctrl+Enter (⌘+Enter)',
        where: 'Dialog dan formulir input',
        does: 'Menjalankan aksi simpan atau kirim utama',
    },
    {
        keys: 'Ctrl+S (⌘+S)',
        where: 'Kisi barang, Editor dokumen, Surat jalan, Pembelian, Pengaturan perusahaan',
        does: 'Menyimpan perubahan yang sedang disunting',
    },
    {
        keys: '/',
        where: 'Halaman daftar',
        does: 'Memfokuskan kotak pencarian daftar',
    },
    {
        keys: 'F2',
        where: 'Layar pemindai',
        does: 'Memfokuskan kolom pindai',
    },
    {
        keys: 'Ctrl+K (⌘+K)',
        where: 'Semua halaman masuk (mulai 768 px)',
        does: 'Membuka Pencarian cepat',
    },
    {
        keys: '?',
        where: 'Semua halaman masuk (desktop)',
        does: 'Menampilkan daftar pintasan papan ketik ini',
    },
    {
        keys: 'n*',
        where: 'Kolom pindai',
        does: 'Menentukan jumlah untuk pindaian berikutnya; Esc menghapusnya',
    },
    {
        keys: '↑ / ↓, Enter',
        where: 'Hasil pencarian dan daftar pilihan',
        does: 'Memindahkan sorotan dan memilih entri',
    },
    {
        keys: 'Tab / Shift+Tab, Enter',
        where: 'Kisi barang proyek',
        does: 'Berpindah antarsel; Enter turun ke baris berikutnya atau menambah baris baru',
    },
    {
        keys: 'Ctrl+V (⌘+V)',
        where: 'Kisi barang proyek (mulai 768 px)',
        does: 'Menempel baris dari Excel ke pratinjau pemetaan kolom',
    },
];

export type ShortcutHelpContext = {
    shortcutWidth: boolean;
    dialogOpen: boolean;
    commitInFlight: boolean;
    editableTarget: boolean;
};

/** Returns true when the key press is an unmodified `?` shortcut trigger. */
export function isShortcutHelpKey(event: Pick<KeyboardEvent, 'key' | 'ctrlKey' | 'metaKey' | 'altKey'>): boolean {
    return !event.ctrlKey && !event.metaKey && !event.altKey && event.key === '?';
}

/** Returns true when focus/target is inside a text input, editable area, or scan field. */
export function isEditableTarget(target: EventTarget | null): boolean {
    if (target === null || typeof target !== 'object') {
        return false;
    }

    const element = target as {
        tagName?: unknown;
        isContentEditable?: unknown;
        hasAttribute?: (name: string) => boolean;
        getAttribute?: (name: string) => string | null;
        closest?: (selector: string) => unknown;
    };

    const tag = typeof element.tagName === 'string' ? element.tagName.toUpperCase() : '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
        return true;
    }

    if (element.hasAttribute?.(SCAN_FIELD_ATTRIBUTE)) {
        return true;
    }

    const editableAttr = element.getAttribute?.('contenteditable');
    if (element.isContentEditable === true || editableAttr === '' || editableAttr === 'true') {
        return true;
    }

    const ancestor = element.closest?.(`[contenteditable="true"], [contenteditable=""], [${SCAN_FIELD_ATTRIBUTE}]`);

    return ancestor !== null && ancestor !== undefined;
}

/** Opens the shortcut help dialog only on desktop when no dialog, commit, or text entry is active. */
export function canOpenShortcutHelp(context: ShortcutHelpContext): boolean {
    return context.shortcutWidth && !context.dialogOpen && !context.commitInFlight && !context.editableTarget;
}

export type SubmitButtonLike = {
    disabled?: boolean;
};

export type FormScopeElementLike = {
    id?: string;
    closest(selector: string): unknown;
    querySelector(selector: string): unknown;
};

export type FormSearchScopeLike<TForm extends FormScopeElementLike = FormScopeElementLike> = {
    querySelectorAll(selector: string): Iterable<TForm>;
    querySelector(selector: string): unknown;
};

const isEnabledSubmitButton = (button: unknown): button is SubmitButtonLike =>
    typeof button === 'object' && button !== null && (button as { disabled?: unknown }).disabled !== true;

/**
 * Finds the first visible form inside `scope` (open dialog or `#konten`) whose inside or `form="..."`-linked
 * submit button is enabled, returning both so Ctrl+S submits without bypassing normal form validation.
 */
export function findActiveTabFormSubmit<TForm extends FormScopeElementLike>(
    scope: FormSearchScopeLike<TForm> | null,
): { form: TForm; submitButton: SubmitButtonLike } | null {
    if (scope === null) {
        return null;
    }

    const findSubmitButton = (candidate: TForm): unknown => {
        const inside = candidate.querySelector('button[type="submit"]');
        if (inside !== null && inside !== undefined) {
            return inside;
        }
        if (!candidate.id) {
            return null;
        }

        return scope.querySelector(`button[type="submit"][form="${candidate.id}"]`);
    };

    for (const candidate of scope.querySelectorAll('form')) {
        const hidden = candidate.closest('[hidden]');
        if (hidden !== null && hidden !== undefined) {
            continue;
        }
        const submitButton = findSubmitButton(candidate);
        if (isEnabledSubmitButton(submitButton)) {
            return { form: candidate, submitButton };
        }
    }

    return null;
}
