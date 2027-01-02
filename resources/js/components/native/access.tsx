import type { CSSProperties, ReactNode } from 'react';
import paper0 from './paper-0.svg';
import paper1 from './paper-1.svg';
import paper2 from './paper-2.svg';
import paper3 from './paper-3.svg';

const papers = [paper0, paper1, paper2, paper3];
const brand = 'Latansa Jogja';
const tagline = 'Proyek dan dokumen pemasok';

/** Approved access shell and document fan. The host supplies only its real Fortify form. */
export function Access({
    title,
    description,
    children,
}: {
    title?: string;
    description?: string;
    children?: ReactNode;
}) {
    const mark =
        typeof document === 'undefined'
            ? undefined
            : document.querySelector<HTMLMetaElement>('meta[name="latansa-mark-color"]')?.content;
    return (
        <div className="auth">
            <main className="auth-f" id="main" tabIndex={-1}>
                <div className="auth-in">
                    <div className="auth-b">
                        {mark && <img src={mark} alt="" width="46" height="47" />}
                        <span>
                            <b>{brand}</b>
                            <small>{tagline}</small>
                        </span>
                    </div>
                    <div className="stack-s">
                        <h1>{title}</h1>
                        {description && <p className="muted">{description}</p>}
                    </div>
                    {children}
                </div>
            </main>
            <aside className="auth-v" aria-hidden="true">
                <div className="fan">
                    {papers.map((src, index) => (
                        <div key={src} className="sheet1" style={{ '--k': index } as CSSProperties}>
                            <svg viewBox="0 0 368 520" focusable="false">
                                <image href={src} width="368" height="520" />
                            </svg>
                            {mark && <img src={mark} alt="" />}
                        </div>
                    ))}
                </div>
                <p>{tagline}</p>
            </aside>
        </div>
    );
}
