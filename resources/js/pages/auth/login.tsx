import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { actions } from '@/lib/actions';
import { store } from '@/routes/login';

/** S-01 Masuk. No registration and no password-reset link: the Owner resets passwords. */
export default function Login({ status }: { status?: string }) {
    return (
        <AuthLayout title="Masuk" description="Masuk dengan email dan kata sandi akun Anda.">
            {status && (
                <p role="status" className="rounded-md bg-success-tint px-3 py-2 text-sm text-success">
                    {status}
                </p>
            )}
            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                resetOnError={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="username"
                                inputMode="email"
                                className="max-md:h-11"
                                aria-invalid={errors.email ? true : undefined}
                                aria-describedby={errors.email ? 'email-error' : undefined}
                            />
                            <InputError id="email-error" message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                aria-invalid={errors.password ? true : undefined}
                                aria-describedby={errors.password ? 'password-error' : undefined}
                            />
                            <InputError id="password-error" message={errors.password} />
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            className="w-full"
                            disabled={processing}
                            data-action="A-AUTH-01"
                        >
                            {processing && <Spinner />}
                            {actions['A-AUTH-01'].label}
                        </Button>
                        <p className="text-sm text-muted-foreground">
                            Lupa kata sandi? Minta Owner mengatur ulang kata sandi Anda.
                        </p>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
