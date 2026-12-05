import { Form } from '@inertiajs/react';
import { Check, Copy, Download, Eye, EyeOff, LockKeyhole, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useClipboard } from '@/hooks/use-clipboard';
import { actions } from '@/lib/actions';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
    /** When true (right after enabling), the codes are revealed immediately. */
    revealOnce?: boolean;
};

export default function TwoFactorRecoveryCodes({ recoveryCodesList, fetchRecoveryCodes, errors, revealOnce }: Props) {
    const [manualVisible, setManualVisible] = useState<boolean | null>(null);
    const codesAreVisible = manualVisible ?? revealOnce ?? false;
    const codesSectionRef = useRef<HTMLDivElement | null>(null);
    const [copiedText, copy] = useClipboard();
    const canRegenerateCodes = recoveryCodesList.length > 0 && codesAreVisible;
    const allCodes = recoveryCodesList.join('\n');
    const copied = recoveryCodesList.length > 0 && copiedText === allCodes;

    const toggleCodesVisibility = useCallback(async () => {
        if (!codesAreVisible && !recoveryCodesList.length) {
            await fetchRecoveryCodes();
        }

        setManualVisible(!codesAreVisible);

        if (!codesAreVisible) {
            setTimeout(() => {
                codesSectionRef.current?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                });
            });
        }
    }, [codesAreVisible, recoveryCodesList.length, fetchRecoveryCodes]);

    useEffect(() => {
        if (!recoveryCodesList.length) {
            void fetchRecoveryCodes();
        }
    }, [recoveryCodesList.length, fetchRecoveryCodes]);

    const downloadCodes = useCallback(() => {
        const blob = new Blob([allCodes + '\n'], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = url;
        link.download = 'kode-pemulihan-latansa-jogja.txt';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }, [allCodes]);

    const RecoveryCodeIconComponent = codesAreVisible ? EyeOff : Eye;

    return (
        <Card className="w-full">
            <CardHeader>
                <CardTitle className="flex gap-3">
                    <LockKeyhole className="size-4" aria-hidden="true" />
                    Kode pemulihan
                </CardTitle>
                <CardDescription>
                    Simpan kode pemulihan di tempat aman. Setiap kode hanya bisa dipakai sekali jika ponsel Anda hilang.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div className="flex flex-col gap-3 select-none sm:flex-row sm:items-center sm:justify-between">
                    <Button
                        type="button"
                        onClick={toggleCodesVisibility}
                        className="w-fit"
                        aria-expanded={codesAreVisible}
                        aria-controls="recovery-codes-section"
                        data-action="A-AUTH-09"
                    >
                        <RecoveryCodeIconComponent className="size-4" aria-hidden="true" />
                        {codesAreVisible ? 'Sembunyikan kode pemulihan' : actions['A-AUTH-09'].label}
                    </Button>

                    {canRegenerateCodes && (
                        <Form
                            {...regenerateRecoveryCodes.form()}
                            options={{ preserveScroll: true }}
                            onSuccess={fetchRecoveryCodes}
                        >
                            {({ processing }) => (
                                <Button variant="secondary" type="submit" disabled={processing}>
                                    <RefreshCw aria-hidden="true" /> Buat kode pemulihan baru
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
                <div
                    id="recovery-codes-section"
                    className={`relative overflow-hidden transition-all duration-300 ${codesAreVisible ? 'h-auto opacity-100' : 'h-0 opacity-0'}`}
                    aria-hidden={!codesAreVisible}
                >
                    <div className="mt-3 space-y-3">
                        {errors?.length ? (
                            <AlertError errors={errors} title="Terjadi kesalahan." />
                        ) : (
                            <>
                                <div
                                    ref={codesSectionRef}
                                    className="grid gap-1 rounded-lg bg-muted p-4 font-mono text-sm"
                                    role="list"
                                    aria-label="Kode pemulihan"
                                >
                                    {recoveryCodesList.length ? (
                                        recoveryCodesList.map((code, index) => (
                                            <div key={index} role="listitem" className="select-text">
                                                {code}
                                            </div>
                                        ))
                                    ) : (
                                        <div className="space-y-2" aria-label="Memuat kode pemulihan">
                                            {Array.from({ length: 8 }, (_, index) => (
                                                <div
                                                    key={index}
                                                    className="h-4 animate-pulse rounded bg-muted-foreground/20"
                                                    aria-hidden="true"
                                                />
                                            ))}
                                        </div>
                                    )}
                                </div>

                                {recoveryCodesList.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="button" variant="outline" onClick={() => void copy(allCodes)}>
                                            {copied ? (
                                                <Check aria-hidden="true" className="text-success" />
                                            ) : (
                                                <Copy aria-hidden="true" />
                                            )}
                                            Salin
                                        </Button>
                                        <Button type="button" variant="outline" onClick={downloadCodes}>
                                            <Download aria-hidden="true" />
                                            Unduh
                                        </Button>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
