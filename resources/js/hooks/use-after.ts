import { useEffect, useState } from 'react';

/** True once `flag` has stayed on for `ms`: the skeleton of a slow load appears after 300 ms, never as a flash. */
export function useAfter(flag: boolean, ms = 300): boolean {
    const [late, setLate] = useState(false);

    useEffect(() => {
        if (!flag) {
            return;
        }
        const timer = setTimeout(() => setLate(true), ms);

        return () => {
            clearTimeout(timer);
            setLate(false);
        };
    }, [flag, ms]);

    return flag && late;
}
