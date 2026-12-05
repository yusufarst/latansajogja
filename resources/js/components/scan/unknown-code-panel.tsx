import { useState } from 'react';
import { ProductLinkPicker } from '@/components/scan/product-link-picker';
import { Button } from '@/components/ui/button';
import { actions } from '@/lib/actions';
import type { ProductResult } from '@/lib/product-api';

/**
 * IS-11 Unknown code: the panel names the code and offers, by permission, *Tambah barang baru* (A-MD-07 prefilled with
 * the code), *Tautkan ke barang* (A-MD-10), *Cari manual* and *Tutup*. The code stays visible until resolved or
 * closed; nothing is created automatically.
 */
export function UnknownCodePanel({
    code,
    message,
    canManage,
    onAddNew,
    onLinked,
    onManual,
    onClose,
}: {
    code: string;
    /** *Kode {kode} tidak dikenal.* or, on the S-53 list, *Tidak ada hasil untuk "{kode}"*. */
    message: string;
    canManage: boolean;
    onAddNew: (code: string) => void;
    onLinked: (code: string, message: string, product: ProductResult) => void;
    onManual: () => void;
    onClose: () => void;
}) {
    const [linking, setLinking] = useState(false);

    return (
        <section
            aria-label="Kode tidak dikenal"
            data-test="unknown-code-panel"
            data-code={code}
            className="grid gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground"
        >
            <div className="grid gap-1">
                <p className="font-medium break-words">{message}</p>
                <p className="text-sm text-muted-foreground">Tidak ada yang dibuat otomatis.</p>
            </div>
            <div className="flex flex-wrap gap-2">
                {canManage && (
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        data-test="unknown-add"
                        onClick={() => onAddNew(code)}
                    >
                        Tambah barang baru
                    </Button>
                )}
                {canManage && (
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        aria-expanded={linking}
                        data-test="unknown-link"
                        onClick={() => setLinking((open) => !open)}
                    >
                        {actions['A-MD-10'].label}
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    data-test="unknown-manual"
                    onClick={onManual}
                >
                    Cari manual
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11 md:min-h-9"
                    data-test="unknown-close"
                    onClick={onClose}
                >
                    Tutup
                </Button>
            </div>
            {linking && canManage && (
                <ProductLinkPicker code={code} onLinked={(text, product) => onLinked(code, text, product)} />
            )}
        </section>
    );
}
