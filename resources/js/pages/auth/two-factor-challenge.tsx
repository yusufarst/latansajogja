import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { AccessField, useAccessLanguage } from '@/components/native/access-fields';
import { Spinner } from '@/components/ui/spinner';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import AuthLayout from '@/layouts/auth-layout';
import { actions } from '@/lib/actions';
import { store } from '@/routes/two-factor/login';

/** S-02, the server verifies either a time-based code or one unused recovery code. */
export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const { english, languages } = useAccessLanguage();
    const labels = english
        ? ['Authenticator code', 'Recovery code', 'Use authenticator code', 'Use recovery code']
        : ['Kode autentikator', 'Kode pemulihan', 'Pakai kode autentikator', 'Pakai kode pemulihan'];
    return (
        <AuthLayout
            title={english ? 'Two-factor authentication' : 'Verifikasi dua langkah'}
            description={
                recovery
                    ? english
                        ? 'Enter one of your saved recovery codes.'
                        : 'Masukkan salah satu kode pemulihan yang Anda simpan saat mengaktifkan verifikasi dua langkah.'
                    : english
                      ? 'Enter the 6 digits from your authenticator app.'
                      : 'Masukkan 6 digit kode dari aplikasi autentikator Anda.'
            }
        >
            <Form {...store.form()} id="entry" className="stack" resetOnError lang={english ? 'en' : 'id'}>
                {({ errors, processing, clearErrors }) => (
                    <>
                        {recovery ? (
                            <AccessField
                                key="recovery_code"
                                label={labels[1]}
                                name="recovery_code"
                                type="text"
                                autoComplete="one-time-code"
                                autoFocus
                                required
                                disabled={processing}
                                error={errors.recovery_code}
                            />
                        ) : (
                            <AccessField
                                key="code"
                                label={labels[0]}
                                name="code"
                                type="text"
                                maxLength={OTP_MAX_LENGTH}
                                pattern="[0-9]{6}"
                                autoComplete="one-time-code"
                                inputMode="numeric"
                                autoFocus
                                required
                                disabled={processing}
                                error={errors.code}
                            />
                        )}
                        <button
                            type="button"
                            className="btn"
                            disabled={processing}
                            onClick={() => {
                                setRecovery(!recovery);
                                clearErrors();
                            }}
                        >
                            <span>{recovery ? labels[2] : labels[3]}</span>
                        </button>
                        <button type="submit" className="btn btn-p" disabled={processing} data-action="A-AUTH-02">
                            {processing && <Spinner />}
                            <span>{english ? 'Verify' : actions['A-AUTH-02'].label}</span>
                        </button>
                    </>
                )}
            </Form>
            {languages}
        </AuthLayout>
    );
}
