import interfaceCopy from '@/lib/interface-languages.json';
import { Form } from '@inertiajs/react';
import { AccessField, useAccessLanguage } from '@/components/native/access-fields';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { actions } from '@/lib/actions';
import { store } from '@/routes/login';

/** S-01, email-only Fortify sign-in. Password resets remain Owner-controlled. */
export default function Login({ status }: { status?: string }) {
    const { english, languages } = useAccessLanguage();
    const copy = interfaceCopy[english ? 'en' : 'id'];
    const signIn = english ? 'Sign in' : actions['A-AUTH-01'].label;
    return (
        <AuthLayout
            title={signIn}
            description={english ? 'Use your email address and password.' : 'Gunakan email dan kata sandi Anda.'}
        >
            {status && (
                <p role="status" className="banner ok">
                    {status}
                </p>
            )}
            <Form
                {...store.form()}
                id="entry"
                resetOnSuccess={['password']}
                resetOnError={['password']}
                className="stack"
                lang={english ? 'en' : 'id'}
            >
                {({ processing, errors }) => (
                    <>
                        <AccessField
                            label="Email"
                            type="email"
                            name="email"
                            required
                            autoFocus
                            autoComplete="username"
                            inputMode="email"
                            error={errors.email}
                        />
                        <AccessField
                            label={copy.password}
                            english={english}
                            type="password"
                            name="password"
                            required
                            autoComplete="current-password"
                            error={errors.password}
                        />
                        <button className="btn btn-p" type="submit" disabled={processing} data-action="A-AUTH-01">
                            {processing && <Spinner />}
                            <span>{signIn}</span>
                        </button>
                    </>
                )}
            </Form>
            <div lang={english ? 'en' : 'id'}>
                <p className="muted small">{copy.help}</p>
                {languages}
            </div>
        </AuthLayout>
    );
}
