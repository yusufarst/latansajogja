import { useState } from 'react';

/**
 * The `version` a company form sends. It follows the server only when our own request raised it by exactly one
 * (logo, activation, a saved section); a rejected save with STALE_VERSION adopts the fresh value through `adopt`,
 * keeping the user's input so it can be applied again.
 */
export function useFormVersion(serverVersion: number): [number, (fresh: number) => void] {
    const [known, setKnown] = useState(serverVersion);
    const [version, setVersion] = useState(serverVersion);

    if (serverVersion !== known) {
        setKnown(serverVersion);
        if (serverVersion === known + 1 && version === known) {
            setVersion(serverVersion);
        }
    }

    return [version, setVersion];
}
