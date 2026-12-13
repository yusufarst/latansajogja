import { Form, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import SettingsLayout from '@/layouts/settings-layout';
import { actions } from '@/lib/actions';

/** S-73 Profil & keamanan › Profil; A-AUTH-08 Simpan profil. */
export default function Profile() {
    const { auth } = usePage().props;

    return (
        <SettingsLayout>
            <Form
                {...ProfileController.update.form()}
                options={{ preserveScroll: true }}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">Nama</Label>
                            <Input
                                id="name"
                                name="name"
                                className="max-md:h-11"
                                defaultValue={auth.user.name}
                                required
                                autoComplete="name"
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                className="max-md:h-11"
                                defaultValue={auth.user.email}
                                required
                                autoComplete="username"
                                aria-describedby="email-hint"
                            />
                            <p id="email-hint" className="text-sm text-muted-foreground">
                                Email dipakai untuk masuk. Menggantinya meminta konfirmasi kata sandi.
                            </p>
                            <InputError message={errors.email} />
                        </div>
                        <div>
                            <Button type="submit" disabled={processing} data-action="A-AUTH-08">
                                {processing && <Spinner />}
                                {processing ? 'Menyimpan…' : actions['A-AUTH-08'].label}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </SettingsLayout>
    );
}
