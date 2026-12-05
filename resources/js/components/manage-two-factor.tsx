import { Form, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { actions } from '@/lib/actions';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export default function ManageTwoFactor(props: Props) {
    const requiresConfirmation = props.requiresConfirmation ?? false;
    const twoFactorEnabled = props.twoFactorEnabled ?? false;

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);
    const [showDisableDialog, setShowDisableDialog] = useState<boolean>(false);
    const [justEnabled, setJustEnabled] = useState<boolean>(false);
    const prevTwoFactorEnabled = useRef(twoFactorEnabled);

    useEffect(() => {
        if (prevTwoFactorEnabled.current && !twoFactorEnabled) {
            clearTwoFactorAuthData();
            setJustEnabled(false);
        }

        prevTwoFactorEnabled.current = twoFactorEnabled;
    }, [twoFactorEnabled, clearTwoFactorAuthData]);

    const disableAction = actions['A-AUTH-07'];
    const isOwner = usePage().props.auth.user.role === 'owner';

    return (
        <section className="space-y-6" aria-labelledby="two-factor-heading">
            <div className="space-y-1">
                <h2 id="two-factor-heading" className="text-base font-medium">
                    Verifikasi dua langkah
                </h2>
                <p className="text-sm text-muted-foreground">
                    {twoFactorEnabled
                        ? 'Verifikasi dua langkah aktif. Saat masuk, Anda diminta kode dari aplikasi autentikator di ponsel.'
                        : 'Verifikasi dua langkah belum aktif. Aktifkan agar akun tidak hanya dilindungi kata sandi.'}
                </p>
            </div>

            {twoFactorEnabled ? (
                <div className="flex flex-col items-start justify-start space-y-4">
                    {isOwner ? (
                        <div className="space-y-2">
                            <Button
                                type="button"
                                variant="destructive"
                                data-action="A-AUTH-07"
                                disabled
                                aria-describedby="disable-two-factor-reason"
                            >
                                {disableAction.label}
                            </Button>
                            <p id="disable-two-factor-reason" className="text-sm text-muted-foreground">
                                {disableAction.disabled_reason}
                            </p>
                        </div>
                    ) : (
                        <Button
                            type="button"
                            variant="destructive"
                            data-action="A-AUTH-07"
                            onClick={() => setShowDisableDialog(true)}
                        >
                            {disableAction.label}
                        </Button>
                    )}

                    <Dialog open={showDisableDialog && !isOwner} onOpenChange={setShowDisableDialog}>
                        <DialogContent className="sm:max-w-md">
                            <Form {...disable.form()} onSuccess={() => setShowDisableDialog(false)}>
                                {({ processing }) => (
                                    <>
                                        <DialogHeader>
                                            <DialogTitle>{disableAction.label}</DialogTitle>
                                            <DialogDescription>{disableAction.confirmation.text}</DialogDescription>
                                        </DialogHeader>
                                        <DialogFooter className="mt-4">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => setShowDisableDialog(false)}
                                                disabled={processing}
                                            >
                                                Batal
                                            </Button>
                                            <Button type="submit" variant="destructive" disabled={processing}>
                                                {processing ? 'Memproses…' : disableAction.confirmation.button}
                                            </Button>
                                        </DialogFooter>
                                    </>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>

                    <TwoFactorRecoveryCodes
                        recoveryCodesList={recoveryCodesList}
                        fetchRecoveryCodes={fetchRecoveryCodes}
                        errors={errors}
                        revealOnce={justEnabled}
                    />
                </div>
            ) : (
                <div>
                    {hasSetupData ? (
                        <Button type="button" data-action="A-AUTH-06" onClick={() => setShowSetupModal(true)}>
                            <ShieldCheck aria-hidden="true" />
                            {actions['A-AUTH-06'].label}
                        </Button>
                    ) : (
                        <Form {...enable.form()} onSuccess={() => setShowSetupModal(true)}>
                            {({ processing }) => (
                                <Button type="submit" data-action="A-AUTH-06" disabled={processing}>
                                    {processing ? 'Memproses…' : actions['A-AUTH-06'].label}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            )}

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                onEnabled={() => setJustEnabled(true)}
                requiresConfirmation={requiresConfirmation}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
        </section>
    );
}
