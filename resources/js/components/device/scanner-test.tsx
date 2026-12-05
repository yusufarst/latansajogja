import { useRef, useState } from 'react';
import { ScanField } from '@/components/scan/scan-field';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import { useIgnoredScan, useScanNotice } from '@/hooks/use-scan-notice';
import { useScanner } from '@/hooks/use-scanner';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { lastRunGaps, nearGapLimit, suggestGap } from '@/lib/scanner-diagnostics';
import type { BurstInfo } from '@/lib/scanner';

/** The 3 consistent scans of A-DEV-02 after which the scanner counts as ready. */
const READY_AFTER = 3;

// The catalogue holds these as one text: "Scanner siap dipakai. after 3 consistent scans." and, in `failure`, the
// typed-input message followed by "Another suffix or none: …".
const readyText = `${actions['A-DEV-02'].success.split('. ')[0]}.`;
const [typedText, suffixText] = actions['A-DEV-02'].failure.split(' Another suffix or none: ');

type Reading = {
    code: string;
    length: number;
    minGapMs: number;
    maxGapMs: number;
    suffix: BurstInfo['suffix'];
    double: boolean;
};

type Outcome = 'none' | 'typed' | 'suffix';

/**
 * S-75 *Uji pemindai* (A-DEV-02, IS-23): the one scan field of the screen shows the code as read, its length, the
 * smallest and largest gap, the suffix and whether a double read was held back. The test stores and sends nothing.
 */
export function ScannerTest({ gapMs }: { gapMs: number }) {
    const { scannerAttached } = useDeviceSettings();
    const [text, setText] = useState('');
    const [reading, setReading] = useState<Reading | null>(null);
    const [consistent, setConsistent] = useState(0);
    const consistentRef = useRef(0);
    const [outcome, setOutcome] = useState<Outcome>('none');
    const [suggestion, setSuggestion] = useState<string | null>(null);
    const keyTimes = useRef<number[]>([]);
    const { notice, announce } = useScanNotice();
    const ignored = useIgnoredScan();

    useScanner({
        gapMs: () => gapMs,
        onIgnored: ignored,
        onBurst: (info, double) => {
            setReading({
                code: info.raw,
                length: info.length,
                minGapMs: info.minGapMs,
                maxGapMs: info.maxGapMs,
                suffix: info.suffix,
                double,
            });
            if (double) {
                return;
            }
            const tight = nearGapLimit(info.maxGapMs, gapMs);
            setSuggestion(
                tight
                    ? `Jeda terbesar ${Math.round(info.maxGapMs)} ms mendekati batas ${gapMs} ms. Naikkan jeda ke ${Math.min(80, Math.ceil(info.maxGapMs * 1.2))} ms agar bacaan stabil.`
                    : null,
            );
            if (info.suffix === 'Enter') {
                const next = consistentRef.current + 1;
                consistentRef.current = next;
                setConsistent(next);
                setOutcome('none');
                if (next >= READY_AFTER) {
                    announce(readyText, 'success');
                } else {
                    announce(`Terbaca ${info.raw} (${info.length} karakter)`, 'success');
                }
            } else {
                // A scan that ended by silence: the scanner does not send Enter (IS-02).
                consistentRef.current = 0;
                setConsistent(0);
                setOutcome('suffix');
                announce(suffixText, 'warning');
            }
        },
    });

    /** Text that ended with Enter without being a burst is plain typing. */
    const typed = () => {
        consistentRef.current = 0;
        setConsistent(0);
        setOutcome('typed');
        const gaps = lastRunGaps(keyTimes.current);
        keyTimes.current = [];
        const largest = gaps.length > 0 ? Math.max(...gaps) : null;
        const better = largest === null ? null : suggestGap(largest, gapMs);
        setSuggestion(
            better === null
                ? null
                : `Jeda terbesar antar karakter ${Math.round(largest ?? 0)} ms. Naikkan jeda ke ${better} ms agar terbaca sebagai pemindai.`,
        );
        announce(typedText, 'error');
        setText('');
    };

    const ready = outcome === 'none' && consistent >= READY_AFTER;

    return (
        <section aria-labelledby="scanner-test-title" className="grid gap-3" data-test="scanner-test">
            <h2 id="scanner-test-title" className="text-lg font-semibold">
                {actions['A-DEV-02'].label}
            </h2>
            <div
                onKeyDownCapture={(event) => {
                    if (event.key.length === 1) {
                        keyTimes.current.push(event.timeStamp);
                    }
                }}
            >
                <ScanField
                    id="scanner-test-input"
                    value={text}
                    onValueChange={setText}
                    hint="Pindai barcode apa saja di kotak ini. Tidak ada yang disimpan atau dikirim."
                    notice={notice}
                    onCode={(_code, source) => {
                        if (source === 'manual') {
                            typed();
                        } else {
                            // A scan was read: clear the box for the next one.
                            keyTimes.current = [];
                            setText('');
                        }
                    }}
                    onInvalid={(message) => announce(message, 'error')}
                />
            </div>
            <div
                className="grid gap-1 rounded-md border border-border bg-muted/40 p-3 text-sm"
                data-test="scanner-diagnostics"
            >
                {reading ? (
                    <>
                        <p data-test="scanner-read">
                            Terbaca <span className="font-mono break-all">{reading.code}</span> ({reading.length}{' '}
                            karakter)
                        </p>
                        <p data-test="scanner-gaps">
                            {fillCopy('Jeda {min}–{max} ms · akhiran {akhiran}', {
                                min: Math.round(reading.minGapMs),
                                max: Math.round(reading.maxGapMs),
                                akhiran: reading.suffix === 'Enter' ? 'Enter' : 'tidak ada',
                            })}
                        </p>
                        <p data-test="scanner-double">Bacaan ganda: {reading.double ? 'ditahan' : 'tidak ada'}</p>
                    </>
                ) : (
                    <p className="text-muted-foreground">
                        Belum ada bacaan.
                        {scannerAttached ? ' Keyboard layar disembunyikan; pakai Ketik bila perlu mengetik.' : ''}
                    </p>
                )}
                {ready && (
                    <p className="font-medium text-success" data-test="scanner-ready">
                        ✓ {readyText}
                    </p>
                )}
                {suggestion && (
                    <p className="text-warning" data-test="scanner-suggestion">
                        {suggestion}
                    </p>
                )}
            </div>
        </section>
    );
}
