import { router, usePage } from '@inertiajs/react';
import type { ClipboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import ProjectItemsController from '@/actions/App/Http/Controllers/ProjectItemsController';
import { GridTable, cellId, rowDomId } from '@/components/projects/item-grid/grid-table';
import { ItemList, ItemSheet } from '@/components/projects/item-grid/item-list';
import { PasteDialog } from '@/components/projects/item-grid/paste-dialog';
import { SaveBar } from '@/components/projects/item-grid/save-bar';
import { ScanAdd } from '@/components/projects/item-grid/scan-add';
import { TaxTotals } from '@/components/projects/item-grid/tax-totals';
import { useItemGrid, useLeaveGuard } from '@/components/projects/item-grid/use-item-grid';
import { Button } from '@/components/ui/button';
import { UNDO_TOAST_MS } from '@/hooks/use-flash-toast';
import { useLatest } from '@/hooks/use-latest';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import {
    addBlankRow,
    addFreeText,
    allIssues,
    applyScan,
    discardChanges,
    editRow,
    findRowByCode,
    gridTotals,
    incrementRow,
    insertPasted,
    isBlank,
    isDirty,
    mapServerErrors,
    removeRow,
    restoreRow,
    setTaxMode,
    toPayloadItems,
} from '@/lib/item-grid';
import type { CellField, EditPatch, GridRow, RowIssues, ScanProduct } from '@/lib/item-grid';
import { looksLikeTable, splitClipboard } from '@/lib/paste-items';
import type { PastedValues } from '@/lib/paste-items';
import type { TaxMode } from '@/lib/project-money';
import type { Availability } from '@/components/companies/types';
import type { ProjectDetail, ServerItem, TaxView } from '@/types/project';

/**
 * S-23 Barang & Harga (A-PRJ-04, A-PRJ-05): the grid from 768 px, a list with an edit sheet below. Edits stay in the
 * browser (draft) until **Simpan**; a scan adds a line or raises its quantity, and a scan or Enter never saves.
 */
export function ItemGrid({
    project,
    items,
    tax,
    availability,
}: {
    project: ProjectDetail;
    items: ServerItem[];
    tax: TaxView;
    availability: Availability;
}) {
    const { auth } = usePage().props;
    const desktop = useMediaQuery('(min-width: 768px)');
    const editable = availability.visible && availability.enabled;
    const grid = useItemGrid(project.id, items, project.tax_mode, project.version);
    const { state, update, latest, dirty } = grid;
    const [errors, setErrors] = useState<Record<string, RowIssues>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [editing, setEditing] = useState<string | null>(null);
    const [pasted, setPasted] = useState<string[][] | null>(null);
    const scanRef = useRef<HTMLInputElement>(null);
    const pendingFocus = useRef<{ key: string; field: CellField } | null>(null);
    const pendingScroll = useRef<string | null>(null);

    useLeaveGuard(dirty);

    // After a render that added a row: focus the cell the user continues in, or bring the new row into view.
    useEffect(() => {
        if (pendingFocus.current) {
            const { key, field } = pendingFocus.current;
            const element = document.getElementById(cellId(key, field));
            if (element) {
                pendingFocus.current = null;
                element.focus();
            }
        }
        if (pendingScroll.current) {
            const element = document.getElementById(rowDomId(pendingScroll.current));
            if (element) {
                pendingScroll.current = null;
                element.scrollIntoView({ block: 'nearest' });
            }
        }
    });

    const edit = (key: string, patch: EditPatch) => {
        update((s) => editRow(s, key, patch));
        // A cell that is being corrected no longer carries its message.
        setErrors((current) => {
            if (!current[key]) {
                return current;
            }
            const next: RowIssues = { ...current[key] };
            if ('name' in patch) delete next.name;
            if ('quantity' in patch) delete next.quantity;
            if ('unit' in patch) delete next.unit;
            if ('unit_price' in patch) delete next.unit_price;

            return { ...current, [key]: next };
        });
    };

    const remove = (key: string) => {
        const removed = removeRow(latest.current, key);
        if (!removed) {
            return;
        }
        update((s) => removeRow(s, key)?.state ?? s);
        setEditing(null);
        const name =
            removed.row.name.trim() === '' ? `${removed.index + 1}` : `"${removed.row.name.trim().slice(0, 40)}"`;
        toast(`Baris ${name} dihapus.`, {
            duration: UNDO_TOAST_MS,
            action: { label: 'Urungkan', onClick: () => update((s) => restoreRow(s, removed.row, removed.index)) },
        });
    };

    const onEnter = (key: string, field: CellField) => {
        const rows = latest.current.rows;
        const index = rows.findIndex((row) => row.key === key);
        if (index < 0) {
            return;
        }
        if (index < rows.length - 1) {
            document.getElementById(cellId(rows[index + 1].key, field))?.focus();

            return;
        }
        if (isBlank(rows[index])) {
            scanRef.current?.focus();

            return;
        }
        // Enter on the last row starts a new row.
        const added = addBlankRow(latest.current);
        update((s) => addBlankRow(s).state);
        pendingFocus.current = { key: added.row.key, field: 'name' };
    };

    const findByCode = (code: string, quantity: string) => {
        const row = findRowByCode(latest.current.rows, code);
        const outcome = row ? incrementRow(latest.current, row.key, quantity) : null;
        if (!outcome || !row) {
            return null;
        }
        update((s) => incrementRow(s, row.key, quantity)?.state ?? s);
        pendingScroll.current = row.key;

        return outcome;
    };

    const addProduct = (product: ScanProduct, quantity: string) => {
        const outcome = applyScan(latest.current, product, quantity);
        if (!outcome) {
            return null;
        }
        update((s) => applyScan(s, product, quantity)?.state ?? s);
        pendingScroll.current = outcome.row.key;

        return outcome;
    };

    const addFree = (name: string): GridRow => {
        const outcome = addFreeText(latest.current, name);
        update((s) => addFreeText(s, name).state);
        if (desktop) {
            pendingFocus.current = { key: outcome.row.key, field: 'unit' };
        } else {
            setEditing(outcome.row.key);
        }

        return outcome.row;
    };

    const insert = (values: PastedValues[]) => {
        update((s) => insertPasted(s, values));
        setPasted(null);
        toast.success(actions['A-PRJ-05'].success?.replace('{n}', String(values.length)) ?? '');
    };

    const focusFirstProblem = (issues: Record<string, RowIssues>) => {
        const rows = latest.current.rows;
        const first = rows.find((row) => issues[row.key]);
        const field = first
            ? (['name', 'quantity', 'unit', 'unit_price'] as const).find((f) => issues[first.key]?.[f])
            : undefined;
        if (first && field) {
            requestAnimationFrame(() => document.getElementById(cellId(first.key, field))?.focus());
            if (!desktop) {
                setEditing(first.key);
            }
        }
    };

    const save = () => {
        const current = latest.current;
        if (!editable || saving || !isDirty(current)) {
            return;
        }
        const issues = allIssues(current.rows);
        if (Object.keys(issues).length > 0) {
            setErrors(issues);
            setMessage('Periksa baris yang ditandai, lalu simpan lagi.');
            focusFirstProblem(issues);

            return;
        }
        setErrors({});
        setMessage(null);
        router.put(
            ProjectItemsController.update.url(project.id),
            { version: current.baseVersion, tax_mode: current.taxMode, items: toPayloadItems(current.rows) },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (serverErrors) => {
                    const mapped = mapServerErrors(serverErrors, current.rows);
                    setErrors(mapped.byKey);
                    setMessage(
                        mapped.general ??
                            (Object.keys(mapped.byKey).length > 0
                                ? 'Periksa baris yang ditandai, lalu simpan lagi.'
                                : (Object.values(serverErrors)[0] ?? null)),
                    );
                    focusFirstProblem(mapped.byKey);
                },
                onSuccess: (page) => {
                    // A stale version comes back as an error toast: the edits and the draft stay to be re-applied.
                    if (page.flash?.toast?.type !== 'error') {
                        grid.dismissRestored();
                    }
                },
            },
        );
    };

    // Ctrl+S saves from any cell (the grid has no other commit); Enter never does.
    const saveRef = useLatest(save);
    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveRef.current();
            }
        };
        document.addEventListener('keydown', listener);

        return () => document.removeEventListener('keydown', listener);
    }, [saveRef]);

    const discard = () => {
        update((s) => discardChanges(s));
        setErrors({});
        setMessage(null);
        grid.dismissRestored();
    };

    const handlePaste = (event: ClipboardEvent<HTMLElement>) => {
        if (!desktop || !editable || (event.target as HTMLElement).tagName === 'TEXTAREA') {
            return;
        }
        const text = event.clipboardData.getData('text/plain');
        if (looksLikeTable(text)) {
            event.preventDefault();
            setPasted(splitClipboard(text));
        }
    };

    const totals = gridTotals(state.rows, state.taxMode, tax.settings);
    const scan = editable ? (
        <ScanAdd
            projectId={project.id}
            desktop={desktop}
            canAddProduct={auth.capabilities.includes('masterdata.manage')}
            inputRef={scanRef}
            onFindByCode={findByCode}
            onAddProduct={addProduct}
            onAddFree={addFree}
        />
    ) : null;
    const editingRow = state.rows.find((row) => row.key === editing) ?? null;

    return (
        <div className="card native-item-grid" onPaste={handlePaste} data-test="item-grid-screen">
            {grid.restored && (
                <div
                    role="status"
                    data-test="draft-restored"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"
                >
                    <p>
                        <span className="font-medium">Draf dipulihkan</span>. Perubahan dari sesi sebelumnya belum
                        disimpan.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={discard}
                        data-test="discard-changes"
                    >
                        Buang perubahan
                    </Button>
                </div>
            )}
            {!editable && availability.visible && availability.reason && (
                <p className="text-sm text-muted-foreground">{availability.reason}</p>
            )}

            {!desktop && scan}

            {desktop ? (
                <GridTable
                    rows={state.rows}
                    errors={errors}
                    readOnly={!editable}
                    addRow={scan}
                    onEdit={edit}
                    onRemove={remove}
                    onEnter={onEnter}
                />
            ) : (
                <ItemList rows={state.rows} errors={errors} readOnly={!editable} onOpen={setEditing} />
            )}

            {state.rows.length === 0 && desktop && !editable && (
                <p className="text-sm text-muted-foreground">Belum ada barang.</p>
            )}

            <TaxTotals
                modes={tax.modes}
                taxMode={state.taxMode}
                settings={tax.settings}
                totals={totals}
                readOnly={!editable}
                desktop={desktop}
                onChange={(mode: TaxMode) => update((s) => setTaxMode(s, mode))}
            />

            {editable && (dirty || saving) && (
                <SaveBar
                    saving={saving}
                    conflict={state.conflict}
                    message={message}
                    showDiscard={!grid.restored}
                    onSave={save}
                    onDiscard={discard}
                />
            )}

            <ItemSheet
                row={desktop ? null : editingRow}
                index={editingRow ? state.rows.indexOf(editingRow) : 0}
                errors={editingRow ? errors[editingRow.key] : undefined}
                onEdit={edit}
                onRemove={remove}
                onClose={() => setEditing(null)}
            />
            <PasteDialog rows={pasted} onInsert={insert} onClose={() => setPasted(null)} />
        </div>
    );
}
