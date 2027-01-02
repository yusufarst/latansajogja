import { useState, type ComponentProps } from 'react';
import { Icon } from './icon';

/** The language choice is local to the public sign-in steps. Never persist form contents. */
export function useAccessLanguage() {
    const [english, setEnglish] = useState(() => {
        try {
            return sessionStorage.getItem('access.language') === 'en';
        } catch {
            return false;
        }
    });
    function choose(en: boolean) {
        setEnglish(en);
        try {
            sessionStorage.setItem('access.language', en ? 'en' : 'id');
        } catch {
            /* Private window */
        }
    }
    const languages = (
        <div>
            <div className="segc" role="group" aria-label="Bahasa / Language" translate="no">
                <button type="button" lang="id" aria-pressed={!english} onClick={() => choose(false)}>
                    Bahasa Indonesia
                </button>
                <button type="button" lang="en" aria-pressed={english} onClick={() => choose(true)}>
                    English
                </button>
            </div>
        </div>
    );
    return { english, languages };
}

type FieldProps = Omit<ComponentProps<'input'>, 'id' | 'name'> & {
    name: string;
    label: string;
    error?: string;
    english?: boolean;
};
/** Keep the supplied field markup. The password reveal affordance is specific to real accounts. */
export function AccessField({ name, label, type, error, english, ...props }: FieldProps) {
    const [show, setShow] = useState(false);
    const input = (
        <input
            {...props}
            type={show ? 'text' : type}
            id={name}
            name={name}
            data-field={name}
            className="in"
            aria-invalid={error ? true : undefined}
            aria-describedby={error ? name + '-error' : undefined}
        />
    );
    const toggle = english
        ? show
            ? 'Hide password'
            : 'Show password'
        : show
          ? 'Sembunyikan kata sandi'
          : 'Tampilkan kata sandi';
    return (
        <div className="fld">
            <label className="flab" htmlFor={name}>
                <span>{label}</span>
            </label>
            {type === 'password' ? (
                <div className="affix">
                    {input}
                    <button
                        className="ib ib-s"
                        type="button"
                        aria-pressed={show}
                        aria-label={toggle}
                        title={toggle}
                        onClick={() => setShow(!show)}
                    >
                        <Icon name={show ? 'eye-off' : 'eye'} />
                    </button>
                </div>
            ) : (
                input
            )}
            {error && (
                <p className="err" id={name + '-error'} role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}
