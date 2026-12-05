import { Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { actions } from '@/lib/actions';
import { logout } from '@/routes';
import { update } from '@/actions/App/Http/Controllers/ForcedPasswordChangeController';

/** S-03 Buat kata sandi baru: the only page (besides Keluar) open while a temporary password is in use. A-AUTH-04. */
export default function NewPassword({ passwordRules }: { passwordRules: string }) {
    const form = useForm({ password: '', password_confirmation: '' });
    const ready = form.data.password !== '' && form.data.password_confirmation !== '';

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put(update.url(), {
            onError: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout
            title="Buat kata sandi baru"
            description="Kata sandi sementara harus diganti sebelum melanjutkan. Minimal 10 karakter."
        >
            <form onSubmit={submit} className="flex flex-col gap-5">
                <div className="grid gap-2">
                    <Label htmlFor="password">Kata sandi baru</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        value={form.data.password}
                        onChange={(event) => form.setData('password', event.target.value)}
                        required
                        autoFocus
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        aria-invalid={form.errors.password ? true : undefined}
                        aria-describedby={form.errors.password ? 'password-error' : undefined}
                    />
                    <InputError id="password-error" message={form.errors.password} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password_confirmation">Ulangi kata sandi baru</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        value={form.data.password_confirmation}
                        onChange={(event) => form.setData('password_confirmation', event.target.value)}
                        required
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        aria-invalid={form.errors.password_confirmation ? true : undefined}
                        aria-describedby={form.errors.password_confirmation ? 'password-confirmation-error' : undefined}
                    />
                    <InputError id="password-confirmation-error" message={form.errors.password_confirmation} />
                </div>
                <Button
                    type="submit"
                    size="lg"
                    className="w-full"
                    disabled={!ready || form.processing}
                    data-action="A-AUTH-04"
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-AUTH-04'].label}
                </Button>
            </form>
            <Link
                href={logout()}
                as="button"
                className="inline-flex min-h-11 items-center self-start text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
                data-action="A-AUTH-03"
                onClick={() => router.flushAll()}
            >
                {actions['A-AUTH-03'].label}
            </Link>
        </AuthLayout>
    );
}
