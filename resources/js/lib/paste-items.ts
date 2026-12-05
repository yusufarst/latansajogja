/**
 * A-PRJ-05 *Tempel dari Excel*: the clipboard of a spreadsheet (tab-separated rows) is split into a table, the user maps
 * each column, and the mapped cells are parsed with Indonesian separators. Nothing is guessed silently: columns start
 * unmapped, a header row is only offered, and every bad cell is reported before anything is inserted.
 */
import { parseRupiah } from '@/lib/format';
import { toQuantity } from '@/lib/project-money';

export type PasteField = 'name' | 'specification' | 'quantity' | 'unit' | 'unit_price';

/** One entry per pasted column: a field, `ignore`, or null while the user has not chosen yet. */
export type ColumnChoice = PasteField | 'ignore' | null;
export type ColumnMapping = ColumnChoice[];

export const pasteFieldLabels: Record<PasteField, string> = {
    name: 'Nama',
    specification: 'Spesifikasi',
    quantity: 'Qty',
    unit: 'Satuan',
    unit_price: 'Harga satuan',
};

export const IGNORE_LABEL = 'Abaikan';

/** The longest values the server accepts (ProjectItemsController). */
const LIMITS = { name: 500, specification: 5000, unit: 32, unit_price: 999_999_999_999 } as const;

/**
 * Splits spreadsheet text into rows and cells. Cells that hold tabs or line breaks arrive in double quotes (`""` is a
 * quote); lines that are entirely empty are dropped.
 */
export function splitClipboard(text: string): string[][] {
    const rows: string[][] = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;
    let cellStart = true;
    const input = text.replace(/\r\n?/g, '\n');

    const endCell = () => {
        row.push(cell);
        cell = '';
        cellStart = true;
    };
    const endRow = () => {
        endCell();
        if (row.some((c) => c.trim() !== '')) {
            rows.push(row.map((c) => c.trim()));
        }
        row = [];
    };

    for (let i = 0; i < input.length; i++) {
        const ch = input[i];
        if (quoted) {
            if (ch === '"' && input[i + 1] === '"') {
                cell += '"';
                i++;
            } else if (ch === '"') {
                quoted = false;
            } else {
                cell += ch;
            }
        } else if (ch === '"' && cellStart) {
            quoted = true;
            cellStart = false;
        } else if (ch === '\t') {
            endCell();
        } else if (ch === '\n') {
            endRow();
        } else {
            cell += ch;
            cellStart = false;
        }
    }
    if (cell !== '' || row.length > 0) {
        endRow();
    }

    return rows;
}

/** True when the clipboard holds a table: a tab, or at least two filled lines. Plain text pastes as usual. */
export function looksLikeTable(text: string): boolean {
    if (text.includes('\t')) {
        return splitClipboard(text).length > 0;
    }

    return splitClipboard(text).length >= 2;
}

const HEADER_NAMES: Record<string, ColumnChoice> = {
    nama: 'name',
    'nama barang': 'name',
    'nama barang/jasa': 'name',
    'barang/jasa': 'name',
    'barang / jasa': 'name',
    'nama barang / jasa': 'name',
    barang: 'name',
    item: 'name',
    uraian: 'name',
    deskripsi: 'name',
    produk: 'name',
    spesifikasi: 'specification',
    spek: 'specification',
    keterangan: 'specification',
    qty: 'quantity',
    kuantitas: 'quantity',
    volume: 'quantity',
    banyaknya: 'quantity',
    satuan: 'unit',
    sat: 'unit',
    unit: 'unit',
    harga: 'unit_price',
    'harga satuan': 'unit_price',
    'harga/satuan': 'unit_price',
    'harga satuan (rp)': 'unit_price',
    'harga jual': 'unit_price',
    price: 'unit_price',
    no: 'ignore',
    'no.': 'ignore',
    nomor: 'ignore',
    jumlah: 'ignore',
    total: 'ignore',
    'jumlah harga': 'ignore',
};

/**
 * A first row of column titles (Nama, Qty, Satuan …) as a mapping; null when it does not look like titles. The caller
 * offers it, the user decides: a title nobody recognises stays unmapped, and the same field is never mapped twice.
 */
export function detectHeader(row: string[]): ColumnMapping | null {
    const mapping: ColumnMapping = [];
    const used = new Set<ColumnChoice>();
    let recognised = 0;
    for (const cell of row) {
        const choice = HEADER_NAMES[cell.trim().toLowerCase().replace(/\s+/g, ' ')] ?? null;
        if (choice === null) {
            mapping.push(null);

            continue;
        }
        recognised++;
        if (choice !== 'ignore' && used.has(choice)) {
            mapping.push(null);

            continue;
        }
        used.add(choice);
        mapping.push(choice);
    }

    return recognised >= 2 && mapping.includes('name') ? mapping : null;
}

/** Sets one column; a field can sit on one column only, so choosing it again frees the other column. */
export function setColumn(mapping: ColumnMapping, index: number, choice: ColumnChoice): ColumnMapping {
    return mapping.map((current, i) => {
        if (i === index) {
            return choice;
        }

        return choice !== null && choice !== 'ignore' && current === choice ? null : current;
    });
}

/** The unit price and quantity of an inserted row need Nama and Qty; Satuan and Harga satuan can be filled in the grid. */
export function mappingReady(mapping: ColumnMapping): boolean {
    return mapping.includes('name') && mapping.includes('quantity');
}

export type PastedValues = {
    name: string;
    specification: string;
    /** The canonical quantity the server takes: "2.5". */
    quantity: string;
    unit: string;
    /** Integer rupiah; null when the price column is not mapped or its cell is empty (the grid asks for it). */
    unit_price: number | null;
};

export type ParsedRow = {
    /** 1-based position among the pasted rows (the header row, when skipped, is not counted). */
    line: number;
    /** The cell text per column as pasted. */
    cells: string[];
    /** The problem of a mapped cell by column index. */
    problems: Record<number, string>;
    /** The row's values when every mapped cell is fine; null otherwise. */
    values: PastedValues | null;
};

function parseCell(field: PasteField, text: string): { value?: string | number | null; problem?: string } {
    switch (field) {
        case 'name':
            if (text === '') {
                return { problem: 'Nama kosong.' };
            }

            return text.length > LIMITS.name
                ? { problem: `Nama terlalu panjang (paling banyak ${LIMITS.name}).` }
                : { value: text };
        case 'specification':
            return text.length > LIMITS.specification ? { problem: 'Spesifikasi terlalu panjang.' } : { value: text };
        case 'quantity': {
            const quantity = toQuantity(text);

            return quantity === null
                ? { problem: 'Qty bukan angka lebih dari 0 (paling banyak 3 desimal).' }
                : { value: quantity };
        }
        case 'unit':
            return text.length > LIMITS.unit
                ? { problem: `Satuan terlalu panjang (paling banyak ${LIMITS.unit}).` }
                : { value: text };
        case 'unit_price': {
            if (text === '') {
                return { value: null };
            }
            const price = parseRupiah(text);

            return price === null || price > LIMITS.unit_price
                ? { problem: 'Harga bukan angka rupiah yang sah.' }
                : { value: price };
        }
    }
}

/** Parses the pasted rows with the chosen mapping; `skipFirst` leaves out a title row. */
export function parsePasted(rows: string[][], mapping: ColumnMapping, skipFirst: boolean): ParsedRow[] {
    const body = skipFirst ? rows.slice(1) : rows;

    return body.map((cells, index) => {
        const problems: Record<number, string> = {};
        const values: Record<string, string | number | null> = {
            name: '',
            specification: '',
            quantity: '',
            unit: '',
            unit_price: null,
        };
        mapping.forEach((choice, column) => {
            if (choice === null || choice === 'ignore') {
                return;
            }
            const parsed = parseCell(choice, cells[column] ?? '');
            if (parsed.problem) {
                problems[column] = parsed.problem;
            } else if (parsed.value !== undefined) {
                values[choice] = parsed.value;
            }
        });

        return {
            line: index + 1,
            cells,
            problems,
            values: Object.keys(problems).length === 0 ? (values as unknown as PastedValues) : null,
        };
    });
}
