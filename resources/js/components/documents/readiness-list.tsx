import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Readiness } from '@/types/document';

/** The form control that completes a missing item, by the `field` the server names. */
const FIELD_CONTROL: Record<string, string> = {
    document_date: 'doc-date',
    signatory_id: 'doc-signatory',
    scope: 'doc-scope',
    result: 'doc-result',
    result_note: 'doc-result-note',
    payer: 'doc-payer',
};

/** Items of an invoice document that are set on the invoice itself, in *Tagihan & Pembayaran*. */
const INVOICE_FIELDS = ['bank', 'lines', 'total'];

/**
 * *Kelengkapan* (BR-36): every required item with ✓ (met) or ✕ (missing), then the warnings (!), which never block.
 * Status is a symbol plus text, never colour alone (§11.2).
 */
export function ReadinessList({
    readiness,
    editable,
    factsHref = null,
    orderHref = null,
    billingHref = null,
    onFocusControl,
}: {
    readiness: Readiness;
    editable: boolean;
    /** Where the shared facts (`facts.*` items) are entered: *Data untuk dokumen* of the project. */
    factsHref?: string | null;
    /** Where the client's order is recorded (the *Pesanan klien* item). */
    orderHref?: string | null;
    /** Where the draft invoice is edited (its bank account and amounts): the stage *Tagihan & Pembayaran*. */
    billingHref?: string | null;
    onFocusControl?: (id: string) => void;
}) {
    const focusControl = onFocusControl ?? ((id: string) => document.getElementById(id)?.focus());

    return (
        <section aria-labelledby="kelengkapan-heading" className="grid gap-2" data-test="readiness">
            <h2 id="kelengkapan-heading" className="text-sm font-semibold">
                Kelengkapan
            </h2>
            <ul className="grid gap-1 text-sm">
                {readiness.checks.map((check) => {
                    const control = check.field ? FIELD_CONTROL[check.field] : undefined;
                    // Facts are entered once for the whole project, not on the document (input once, generate many).
                    const link =
                        check.ok || !editable
                            ? null
                            : check.field?.startsWith('facts.') && factsHref
                              ? { href: factsHref, text: 'Isi di Data untuk dokumen', test: 'readiness-facts-link' }
                              : check.field === 'order' && orderHref
                                ? { href: orderHref, text: 'Catat pesanan klien', test: 'readiness-order-link' }
                                : check.field && INVOICE_FIELDS.includes(check.field) && billingHref
                                  ? { href: billingHref, text: 'Ubah di Tagihan', test: 'readiness-billing-link' }
                                  : null;

                    return (
                        <li
                            key={check.key}
                            className="flex min-h-7 flex-wrap items-center gap-x-2"
                            data-test="readiness-item"
                            data-ok={check.ok ? 'true' : 'false'}
                        >
                            <span
                                className={
                                    check.ok ? 'w-4 text-center text-success' : 'w-4 text-center text-destructive'
                                }
                                aria-hidden="true"
                            >
                                {check.ok ? '✓' : '✕'}
                            </span>
                            <span className="sr-only">{check.ok ? 'Lengkap:' : 'Belum lengkap:'}</span>
                            <span className="min-w-0 break-words">{check.label}</span>
                            {link && (
                                <Link
                                    href={link.href}
                                    className="inline-flex min-h-11 items-center text-sm underline underline-offset-4 md:min-h-0"
                                    data-test={link.test}
                                    aria-label={`${link.text}: ${check.label}`}
                                >
                                    {link.text}
                                </Link>
                            )}
                            {!check.ok && control && editable && (
                                <Button
                                    type="button"
                                    variant="link"
                                    className="h-auto min-h-11 p-0 md:min-h-0"
                                    onClick={() => focusControl(control)}
                                    aria-label={`Isi ${check.label}`}
                                >
                                    Isi
                                </Button>
                            )}
                        </li>
                    );
                })}
                {readiness.warnings.map((warning) => (
                    <li key={warning.key} className="flex items-start gap-2 text-warning" data-test="readiness-warning">
                        <span className="w-4 text-center" aria-hidden="true">
                            !
                        </span>
                        <span className="sr-only">Peringatan:</span>
                        <span className="min-w-0 break-words">{warning.label}</span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
