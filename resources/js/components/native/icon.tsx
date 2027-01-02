/** Local, immutable sprite from the approved Jogja entry. No external URL or HTML injection. */
export function Icon({ name, small = false, className = '' }: { name: string; small?: boolean; className?: string }) {
    return (
        <svg
            className={['i', small ? 'i-s' : '', className].filter(Boolean).join(' ')}
            aria-hidden="true"
            focusable="false"
            viewBox="0 0 24 24"
        >
            <use href={'#ic-' + name} />
        </svg>
    );
}
