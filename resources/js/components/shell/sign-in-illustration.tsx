/** Sign-in context: one project producing a set of documents, without text (docs/04-UI-UX.md §11.1). */
export function SignInIllustration({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 400 320" className={className} role="presentation" aria-hidden="true" focusable="false">
            <g fill="none" strokeLinecap="round" strokeLinejoin="round">
                {/* the project folder */}
                <path
                    d="M40 120h70l14 16h86v120a8 8 0 0 1-8 8H48a8 8 0 0 1-8-8z"
                    fill="#203b52"
                    stroke="#7a95af"
                    strokeWidth="3"
                />
                <path d="M40 150h170" stroke="#7a95af" strokeWidth="3" />
                <circle cx="70" cy="190" r="6" fill="#e8f0f7" />
                <path d="M86 190h90M70 214h106M70 236h70" stroke="#7a95af" strokeWidth="6" />
                {/* flow from the project to the documents */}
                <path
                    d="M222 196c26 0 30-70 56-70M222 206c26 0 30 4 56 4M222 216c26 0 30 70 56 70"
                    stroke="#e4edf4"
                    strokeWidth="3"
                    strokeDasharray="2 8"
                />
                {/* the documents */}
                {[
                    { y: 82, accent: '#e8f0f7' },
                    { y: 168, accent: '#e4edf4' },
                    { y: 254, accent: '#e8f0f7' },
                ].map((d, i) => (
                    <g key={i} transform={`translate(282 ${d.y - 42})`}>
                        <path
                            d="M0 6a6 6 0 0 1 6-6h58l18 18v60a6 6 0 0 1-6 6H6a6 6 0 0 1-6-6z"
                            fill="#ffffff"
                            stroke={d.accent}
                            strokeWidth="3"
                        />
                        <path d="M64 0v18h18" stroke="#7a95af" strokeWidth="3" />
                        <path d="M14 30h40M14 44h54M14 58h30" stroke="#7a95af" strokeWidth="5" />
                        <circle cx="62" cy="66" r="8" fill="#294a66" />
                        <path d="m58 66 3 3 5-6" stroke="#ffffff" strokeWidth="2.5" />
                    </g>
                ))}
            </g>
        </svg>
    );
}
