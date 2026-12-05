import { Button } from '@/components/ui/button';
import type { Readiness } from '@/types/document';

/** The form control that completes a missing item, by the `field` the server names. */
const FIELD_CONTROL: Record<string, string> = { document_date: 'doc-date', signatory_id: 'doc-signatory' };

/**
 * *Kelengkapan* (BR-36): every required item with ✓ (met) or ✕ (missing), then the warnings (!), which never block.
 * Status is a symbol plus text, never colour alone (§11.2).
 */
export function ReadinessList({ readiness, editable }: { readiness: Readiness; editable: boolean }) {
    const focusControl = (id: string) => document.getElementById(id)?.focus();

    return (
        <section aria-labelledby="kelengkapan-heading" className="grid gap-2" data-test="readiness">
            <h2 id="kelengkapan-heading" className="text-sm font-semibold">
                Kelengkapan
            </h2>
            <ul className="grid gap-1 text-sm">
                {readiness.checks.map((check) => {
                    const control = check.field ? FIELD_CONTROL[check.field] : undefined;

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
