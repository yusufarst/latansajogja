import { Form } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import AuthLayout from '@/layouts/auth-layout';
import { actions } from '@/lib/actions';
import { store } from '@/routes/two-factor/login';

/** S-02 Verifikasi dua langkah: a 6-digit code from the authenticator app or a recovery code. */
export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const [code, setCode] = useState('');

    return (
        <AuthLayout
            title="Verifikasi dua langkah"
            description={
                recovery
                    ? 'Masukkan salah satu kode pemulihan yang Anda simpan saat mengaktifkan verifikasi dua langkah.'
                    : 'Masukkan 6 digit kode dari aplikasi autentikator Anda.'
            }
        >
            <Form {...store.form()} className="flex flex-col gap-5" resetOnError>
                {({ errors, processing, clearErrors }) => (
                    <>
                        {recovery ? (
                            <div className="grid gap-2">
                                <Label htmlFor="recovery_code">Kode pemulihan</Label>
                                <Input
                                    id="recovery_code"
                                    name="recovery_code"
                                    autoComplete="one-time-code"
                                    autoFocus
                                    required
                                />
                                <InputError message={errors.recovery_code} />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="code">Kode autentikator</Label>
                                <InputOTP
                                    id="code"
                                    name="code"
                                    maxLength={OTP_MAX_LENGTH}
                                    value={code}
                                    onChange={setCode}
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoComplete="one-time-code"
                                    inputMode="numeric"
                                    autoFocus
                                >
                                    <InputOTPGroup>
                                        {Array.from({ length: OTP_MAX_LENGTH }, (_, index) => (
                                            <InputOTPSlot key={index} index={index} />
                                        ))}
                                    </InputOTPGroup>
                                </InputOTP>
                                <InputError message={errors.code} />
                            </div>
                        )}
                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-action="A-AUTH-02"
                        >
                            {processing && <Spinner />}
                            {actions['A-AUTH-02'].label}
                        </Button>
                        <Button
                            type="button"
                            variant="link"
                            className="h-auto self-start p-0"
                            onClick={() => {
                                setRecovery(!recovery);
                                setCode('');
                                clearErrors();
                            }}
                        >
                            {recovery ? 'Pakai kode autentikator' : 'Pakai kode pemulihan'}
                        </Button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
