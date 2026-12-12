/**
 * S-28 Dokumen proyek as pure functions (docs/04-UI-UX.md §8.6, docs/09-DOCUMENTS.md §5 and §7): the selection of
 * *Siap* drafts and the requests of *Finalkan terpilih* (A-DOC-07, at most ten documents each), the pack of *Pilih
 * dokumen* (A-DOC-01) and the form of *Data untuk dokumen* (A-PRJ-06) with its NIP check. Nothing here reads the DOM or
 * the network; the components call it.
 */
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import type {
    BulkResponse,
    BulkResult,
    FactContact,
    FactPerson,
    FactsValues,
    MissingFact,
    PackPreset,
    PackRow,
    PackSelection,
} from '@/types/document-pack';

/** Documents per request of A-DOC-07; a larger selection goes in consecutive requests. */
export const BULK_MAX = 10;

export const PACK_MESSAGES = {
    nipFormat: 'NIP harus 18 angka.',
    nameRequired: 'Nama wajib diisi bila NIP atau jabatan diisi.',
    stopped: 'Berhenti sebelum selesai. Dokumen di bawah ini belum diproses.',
    offline: 'Tidak ada koneksi. Dokumen yang belum diproses masih Draf; coba lagi.',
} as const;

export function chunk<T>(items: readonly T[], size: number = BULK_MAX): T[][] {
    const parts: T[][] = [];
    for (let at = 0; at < items.length; at += size) {
        parts.push(items.slice(at, at + size));
    }

    return parts;
}

// ─── Selection and bulk finalize ─────────────────────────────────────────────────────────────────────────────────────

/** The rows that carry a checkbox: only *Siap* drafts the user may finalize. */
export const selectableRows = (rows: readonly PackRow[]): PackRow[] =>
    rows.filter((row) => row.document?.selectable === true);

/** The selection after a reload: a row that is no longer a *Siap* draft drops out. */
export function pruneSelection(selected: readonly string[], rows: readonly PackRow[]): string[] {
    const allowed = new Set(selectableRows(rows).map((row) => row.key));

    return selected.filter((key) => allowed.has(key));
}

export function toggleKey(selected: readonly string[], key: string, on: boolean): string[] {
    const without = selected.filter((item) => item !== key);

    return on ? [...without, key] : without;
}

/** Every *Siap* draft: *Pilih semua yang siap*. */
export const selectAllReady = (rows: readonly PackRow[]): string[] => selectableRows(rows).map((row) => row.key);

/** The selected rows in list order, which is the order the documents are finalized in. */
export function selectedRows(rows: readonly PackRow[], selected: readonly string[]): PackRow[] {
    const chosen = new Set(selected);

    return selectableRows(rows).filter((row) => chosen.has(row.key));
}

/** The body of A-DOC-07: the document ids with the draft version the user is looking at. */
export const bulkItems = (rows: readonly PackRow[], selected: readonly string[]): { id: number; version: number }[] =>
    selectedRows(rows, selected).flatMap((row) =>
        row.document ? [{ id: row.document.id, version: row.document.version }] : [],
    );

/** `{daftar}` of the confirmation: the titles, a date after a title that appears more than once. */
export function bulkList(rows: readonly PackRow[], selected: readonly string[]): string {
    const chosen = selectedRows(rows, selected);
    const counts = new Map<string, number>();
    chosen.forEach((row) => counts.set(row.label, (counts.get(row.label) ?? 0) + 1));

    return chosen
        .map((row) =>
            (counts.get(row.label) ?? 0) > 1 && row.document ? `${row.label} (${row.document.date})` : row.label,
        )
        .join(', ');
}

export const bulkConfirmText = (rows: readonly PackRow[], selected: readonly string[]): string =>
    fillCopy(actions['A-DOC-07'].confirmation?.text ?? '', {
        n: selectedRows(rows, selected).length,
        daftar: bulkList(rows, selected),
    });

export const bulkButtonLabel = (n: number): string =>
    fillCopy(actions['A-DOC-07'].confirmation?.button ?? 'Finalkan {n} dokumen', { n });

/** *1 dipilih* beside *Pilih semua yang siap*. */
export const selectionCaption = (n: number): string => (n === 0 ? 'Belum ada yang dipilih' : `${n} dipilih`);

export type BulkSummary = {
    results: BulkResult[];
    finalized: number;
    skipped: number;
    failed: number;
    /** Documents of the selection a stopped run never sent. */
    notSent: number;
};

/** One combined result of the consecutive requests, in the order the documents were finalized. */
export function combineBulk(parts: readonly BulkResponse[], notSent = 0): BulkSummary {
    const results = parts.flatMap((part) => part.results);

    return {
        results,
        finalized: results.filter((result) => result.status === 'finalized').length,
        skipped: results.filter((result) => result.status === 'skipped').length,
        failed: results.filter((result) => result.status === 'failed').length,
        notSent,
    };
}

/** The headline of the result: what became final, then what did not. */
export function bulkHeadline(summary: BulkSummary): string {
    const parts: string[] = [];
    if (summary.finalized > 0) {
        parts.push(`${summary.finalized} dokumen difinalkan.`);
    }
    if (summary.skipped > 0) {
        parts.push(`${summary.skipped} sudah final, dilewati.`);
    }
    if (summary.failed > 0) {
        parts.push(`${summary.failed} gagal.`);
    }
    if (summary.notSent > 0) {
        parts.push(`${summary.notSent} belum diproses.`);
    }

    return parts.length > 0 ? parts.join(' ') : 'Tidak ada dokumen yang difinalkan.';
}

export const bulkStatusLabel = (status: BulkResult['status']): string =>
    status === 'finalized' ? 'Final' : status === 'skipped' ? 'Dilewati' : 'Gagal';

// ─── The pack: Pilih dokumen ─────────────────────────────────────────────────────────────────────────────────────────

/** A value ticked or unticked in a list kept in catalogue order, once each. */
export function toggleValue(list: readonly string[], value: string, on: boolean, order: readonly string[]): string[] {
    const next = new Set(list);
    if (on) {
        next.add(value);
    } else {
        next.delete(value);
    }

    return order.filter((item) => next.has(item));
}

const sameSet = (a: readonly string[], b: readonly string[]): boolean =>
    a.length === b.length && a.every((item) => b.includes(item));

export const sameSelection = (
    a: Pick<PackSelection, 'types' | 'uploads'>,
    b: Pick<PackSelection, 'types' | 'uploads'>,
): boolean => sameSet(a.types, b.types) && sameSet(a.uploads, b.uploads);

/** A preset fills the ticks; the user may change them afterwards. */
export const applyPreset = (preset: PackPreset): PackSelection => ({
    types: [...preset.types],
    uploads: [...preset.uploads],
    preset: preset.id,
});

/** The preset the ticks equal exactly, else null (a changed pack is shown as *Pilihan sendiri*). */
export const matchingPreset = (
    presets: readonly PackPreset[],
    selection: Pick<PackSelection, 'types' | 'uploads'>,
): string | null => presets.find((preset) => sameSelection(preset, selection))?.id ?? null;

/** A-DOC-01 is enabled when the selection changed; a pack never saved can always be saved. */
export const packChanged = (
    saved: boolean,
    current: Pick<PackSelection, 'types' | 'uploads'>,
    draft: Pick<PackSelection, 'types' | 'uploads'>,
): boolean => !saved || !sameSelection(current, draft);

/** Where the ticks came from, for the line under the title of the sheet. */
export const packSourceText = (source: 'project' | 'client' | 'suggested'): string =>
    source === 'project'
        ? 'Pilihan proyek ini.'
        : source === 'client'
          ? 'Mengikuti pilihan proyek terakhir klien ini.'
          : 'Saran untuk proyek ini; belum disimpan.';

// ─── Data untuk dokumen ──────────────────────────────────────────────────────────────────────────────────────────────

export type PersonForm = { name: string; nip: string; position: string };

export type FactsForm = {
    location: string;
    funding_source: string;
    fiscal_year: string;
    account_code: string;
    delivery_period: string;
    siplah_code: string;
    siplah_va: string;
    request_number: string;
    request_date: string;
    ppk: PersonForm;
    treasurer: PersonForm;
    receiver: PersonForm;
    team: PersonForm[];
};

export const PERSON_KEYS = ['ppk', 'treasurer', 'receiver'] as const;
export type PersonKey = (typeof PERSON_KEYS)[number];

export const emptyPerson = (): PersonForm => ({ name: '', nip: '', position: '' });

const personForm = (person: FactPerson | null): PersonForm =>
    person ? { name: person.name, nip: person.nip ?? '', position: person.position ?? '' } : emptyPerson();

export function factsToForm(values: FactsValues): FactsForm {
    return {
        location: values.location ?? '',
        funding_source: values.funding_source ?? '',
        fiscal_year: values.fiscal_year ?? '',
        account_code: values.account_code ?? '',
        delivery_period: values.delivery_period ?? '',
        siplah_code: values.siplah_code ?? '',
        siplah_va: values.siplah_va ?? '',
        request_number: values.request_ref?.number ?? '',
        request_date: values.request_ref?.date ?? '',
        ppk: personForm(values.ppk),
        treasurer: personForm(values.treasurer),
        receiver: personForm(values.receiver),
        team: values.inspection_team.map(personForm),
    };
}

const text = (value: string): string | null => (value.trim() === '' ? null : value.trim());

/** A NIP as typed may carry spaces; the server stores 18 digits. */
export const compactNip = (nip: string): string => nip.replace(/\s+/g, '');

const personBlank = (person: PersonForm): boolean =>
    person.name.trim() === '' && person.nip.trim() === '' && person.position.trim() === '';

export type PersonPayload = { name: string | null; nip: string | null; position: string | null };

export type FactsPayload = {
    location: string | null;
    funding_source: string | null;
    fiscal_year: string | null;
    account_code: string | null;
    delivery_period: string | null;
    siplah_code: string | null;
    siplah_va: string | null;
    request_ref: { number: string | null; date: string | null } | null;
    ppk: PersonPayload | null;
    treasurer: PersonPayload | null;
    receiver: PersonPayload | null;
    inspection_team: PersonPayload[];
};

const personPayload = (person: PersonForm): PersonPayload | null =>
    personBlank(person)
        ? null
        : { name: text(person.name), nip: text(compactNip(person.nip)), position: text(person.position) };

/** The `facts` of A-PRJ-06: strings trimmed, blanks null, a blank person null, blank team members left out. */
export function formToFacts(form: FactsForm): FactsPayload {
    const number = text(form.request_number);
    const date = text(form.request_date);

    return {
        location: text(form.location),
        funding_source: text(form.funding_source),
        fiscal_year: text(form.fiscal_year),
        account_code: text(form.account_code),
        delivery_period: text(form.delivery_period),
        siplah_code: text(form.siplah_code),
        siplah_va: text(form.siplah_va),
        request_ref: number === null && date === null ? null : { number, date },
        ppk: personPayload(form.ppk),
        treasurer: personPayload(form.treasurer),
        receiver: personPayload(form.receiver),
        inspection_team: form.team.flatMap((member) => {
            const person = personPayload(member);

            return person === null ? [] : [person];
        }),
    };
}

/** Whether the form differs from what is saved: compared as the payload the server would receive. */
export const factsChanged = (saved: FactsForm, now: FactsForm): boolean =>
    JSON.stringify(formToFacts(saved)) !== JSON.stringify(formToFacts(now));

/** *NIP harus 18 angka.* when a NIP is filled and is not 18 digits once spaces are removed. */
export function nipProblem(nip: string): string | null {
    const compact = compactNip(nip);

    return compact === '' || /^[0-9]{18}$/.test(compact) ? null : PACK_MESSAGES.nipFormat;
}

/** The errors the browser can see before sending, keyed like the server's (`facts.receiver.nip`, `facts.inspection_team.0.name`). */
export function factsProblems(form: FactsForm): Record<string, string> {
    const problems: Record<string, string> = {};
    const check = (path: string, person: PersonForm) => {
        const nip = nipProblem(person.nip);
        if (nip) {
            problems[`${path}.nip`] = nip;
        }
        if (person.name.trim() === '' && (person.nip.trim() !== '' || person.position.trim() !== '')) {
            problems[`${path}.name`] = PACK_MESSAGES.nameRequired;
        }
    };
    PERSON_KEYS.forEach((key) => check(`facts.${key}`, form[key]));
    form.team.forEach((member, index) => check(`facts.inspection_team.${index}`, member));
    if (form.fiscal_year.trim() !== '' && !/^\d{4}$/.test(form.fiscal_year.trim())) {
        problems['facts.fiscal_year'] = 'Tahun anggaran terdiri dari 4 angka.';
    }

    return problems;
}

/** A contact fills a person: name, NIP and position. */
export const personFromContact = (contact: FactContact): PersonForm => ({
    name: contact.name,
    nip: contact.nip ?? '',
    position: contact.position ?? '',
});

/** The contacts of the role first, then the rest; each in name order. */
export function contactsFor(contacts: readonly FactContact[], role: string | null): FactContact[] {
    const byName = (a: FactContact, b: FactContact) => a.name.localeCompare(b.name, 'id');
    const withRole = contacts.filter((contact) => role !== null && (contact.roles ?? []).includes(role)).sort(byName);
    const others = contacts.filter((contact) => !withRole.includes(contact)).sort(byName);

    return [...withRole, ...others];
}

/** *Dipakai di: Surat Jalan, Berita Acara Serah Terima*, in the order of the field's documents. */
export function usedByText(usedBy: readonly string[], labels: Record<string, string>): string {
    return `Dipakai di: ${usedBy.map((code) => labels[code] ?? code).join(', ')}`;
}

const lowerFirst = (value: string): string => (value === '' ? value : value.charAt(0).toLowerCase() + value.slice(1));

/** *3 data belum diisi: pejabat penerima, tim pemeriksa*; null when nothing is missing. */
export function missingBanner(missing: readonly MissingFact[]): string | null {
    return missing.length === 0
        ? null
        : `${missing.length} data belum diisi: ${missing.map((fact) => lowerFirst(fact.label)).join(', ')}`;
}

/** *Paket belum lengkap: …* — the gaps of the saved pack, the same ones *Selesaikan proyek* names; null when none. */
export function packMissingLine(missing: readonly { label: string }[]): string | null {
    return missing.length === 0
        ? null
        : `Paket belum lengkap (${missing.length}): ${missing.map((m) => m.label).join(', ')}.`;
}

/** The fact keys the form shows first: the ones a document of the project is still waiting for. */
export const missingKeys = (missing: readonly MissingFact[]): string[] => missing.map((fact) => fact.key);
