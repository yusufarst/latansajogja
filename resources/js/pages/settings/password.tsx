import { Form } from '@inertiajs/react';
import { useRef } from 'react';
import PasswordController from '@/actions/App/Http/Controllers/Settings/PasswordController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import SettingsLayout from '@/layouts/settings-layout';
import { actions } from '@/lib/actions';

/** S-73 Profil & keamanan › Kata sandi; A-AUTH-05 Ubah kata sandi. Other sessions end after a change. */
export default function Password({ passwordRules }: { passwordRules: string }) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <SettingsLayout>
            <Form
                {...PasswordController.update.form()}
                options={{ preserveScroll: true }}
                resetOnError={['password', 'password_confirmation', 'current_password']}
                resetOnSuccess
                onError={(errors) => {
                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    } else if (errors.password) {
                        passwordInput.current?.focus();
                    }
                }}
                className="flex flex-col gap-5"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="current_password">Kata sandi saat ini</Label>
                            <PasswordInput
                                id="current_password"
                                ref={currentPasswordInput}
                                name="current_password"
                                autoComplete="current-password"
                            />
                            <InputError message={errors.current_password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi baru</Label>
                            <PasswordInput
                                id="password"
                                ref={passwordInput}
                                name="password"
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                aria-describedby="password-help"
                            />
                            <p id="password-help" className="text-sm text-muted-foreground">
                                Minimal 10 karakter. Sesi Anda di perangkat lain akan diakhiri.
                            </p>
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">Ulangi kata sandi baru</Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                            />
                            <InputError message={errors.password_confirmation} />
                        </div>
                        <div>
                            <Button type="submit" disabled={processing} data-action="A-AUTH-05">
                                {processing && <Spinner />}
                                {processing ? 'Menyimpan…' : actions['A-AUTH-05'].label}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </SettingsLayout>
    );
}
