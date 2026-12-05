import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { store } from '@/routes/password/confirm';

/** Password confirmation before a sensitive step (15-minute window, COMMON-STANDARD §11). */
export default function ConfirmPassword() {
    return (
        <AuthLayout title="Konfirmasi kata sandi" description="Masukkan kata sandi Anda sekali lagi untuk melanjutkan.">
            <Form {...store.form()} resetOnSuccess={['password']} className="flex flex-col gap-5">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="current-password"
                                autoFocus
                                required
                            />
                            <InputError message={errors.password} />
                        </div>
                        <Button type="submit" size="lg" className="w-full" disabled={processing}>
                            {processing && <Spinner />}
                            Konfirmasi
                        </Button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
