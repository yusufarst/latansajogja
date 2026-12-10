import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    DatabaseBackup,
    FileSearch,
    HardDriveDownload,
    KeyRound,
    RotateCcw,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { CheckFileDialog } from '@/components/backup/check-file-dialog';
import { KeyDialog } from '@/components/backup/key-dialog';
import { usePasswordGate } from '@/components/backup/password-gate';
import { RecoveryDialog } from '@/components/backup/recovery-dialog';
import { SaveExternalDialog } from '@/components/backup/save-external-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { useBackupPolling } from '@/hooks/use-backup-polling';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { closeRecovery, startBackup } from '@/lib/backup-api';
import { copyLabel, formatBytes } from '@/lib/backup';
import { fillCopy } from '@/lib/copy';
import { formatAuditTimestamp, formatDateTimeSeconds } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import { cn } from '@/lib/utils';
import type { BackupPackageRow, BackupRecoveryRow, BackupsPageProps } from '@/types/backups';

/** S-76 Backup & Pemulihan (docs/10 §6): status, recovery key, actions, progress, history and recoveries. Owner only. */
export default function Backups(props: BackupsPageProps) {
    const {
        health,
        recipient,
        packages,
        running,
        lastBackup,
        offsite,
        externalCopy,
        disk,
        recoveries,
        uploads,
        maintenance,
        schedule,
        limits,
    } = props;
    const gate = usePasswordGate(limits.passwordMinutes);
    const [keyMode, setKeyMode] = useState<null | 'create' | 'replace'>(null);
    const [savingId, setSavingId] = useState<number | null>(null);
    const [checking, setChecking] = useState(false);
    const [recovering, setRecovering] = useState(false);
    const [closing, setClosing] = useState<BackupRecoveryRow | null>(null);
    const [starting, setStarting] = useState(false);

    const recoveryBusy = recoveries.some((r) => ['queued', 'running'].includes(r.status));
    useBackupPolling(running !== null || maintenance || recoveryBusy);

    const saving = packages.find((p) => p.id === savingId) ?? null;
    const verified = packages.filter((p) => p.state === 'verified');
    const lastAutomatic = verified.find((p) => ['daily', 'weekly', 'monthly'].includes(p.kind)) ?? null;
    const canBackup = recipient !== null && running === null && !maintenance;
    const backupBlocked =
        recipient === null
            ? actions['A-BAK-03'].disabled_reason
            : running !== null
              ? 'Proses lain sedang berjalan.'
              : maintenance
                ? 'Aplikasi sedang dipulihkan.'
                : null;

    const backupNow = async () => {
        if (!canBackup || starting) {
            return;
        }
        setStarting(true);
        const result = await startBackup(newUuid());
        setStarting(false);
        if (result.ok) {
            toast.success(actions['A-BAK-03'].success ?? 'Cadangan dimulai.');
            router.reload({ only: ['running', 'health'] });
        } else {
            toast.error(result.message);
        }
    };

    return (
        <AppLayout title="Backup & Pemulihan" context="Pengaturan · hanya Owner">
            <div className="grid max-w-4xl gap-8" data-test="backups-page">
                {maintenance && (
                    <div
                        role="status"
                        className="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
                        data-test="maintenance-banner"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                        <span>
                            Aplikasi sedang dipulihkan dari cadangan. Halaman lain ditutup sementara; halaman ini
                            menampilkan kemajuannya.
                        </span>
                    </div>
                )}

                <Status
                    health={health}
                    lastAutomatic={lastAutomatic}
                    lastFailed={lastBackup !== null && !lastBackup.ok ? lastBackup : null}
                    externalCopy={externalCopy}
                    disk={disk}
                    offsite={offsite}
                    schedule={schedule}
                />

                <section aria-labelledby="key-title" className="grid gap-3" data-test="backup-key">
                    <h2 id="key-title" className="text-lg font-semibold">
                        Kunci pemulihan
                    </h2>
                    {recipient === null ? (
                        <>
                            <p
                                className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm"
                                data-test="no-key"
                            >
                                Belum ada kunci pemulihan. Tanpa kunci tidak ada cadangan yang dibuat, jadi buat kunci
                                lebih dulu. Kunci dibuat di perangkat ini; server hanya menyimpan kunci publiknya.
                            </p>
                            <div>
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    onClick={() => setKeyMode('create')}
                                    data-action="A-BAK-01"
                                    data-test="key-create"
                                    disabled={maintenance}
                                >
                                    <KeyRound />
                                    {actions['A-BAK-01'].label}
                                </Button>
                            </div>
                        </>
                    ) : (
                        <>
                            <p className="text-sm" data-test="key-active">
                                Kunci aktif dengan sidik jari{' '}
                                <span className="font-mono font-medium">{recipient.fingerprint}</span>, dibuat{' '}
                                {formatDateTimeSeconds(recipient.createdAt)}. Kunci pribadinya ada pada Anda, bukan di
                                server.
                            </p>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 md:min-h-9"
                                    onClick={() => setKeyMode('replace')}
                                    data-action="A-BAK-02"
                                    data-test="key-replace"
                                    disabled={maintenance}
                                >
                                    <KeyRound />
                                    {actions['A-BAK-02'].label}
                                </Button>
                            </div>
                        </>
                    )}
                </section>

                <section aria-labelledby="actions-title" className="grid gap-3">
                    <h2 id="actions-title" className="text-lg font-semibold">
                        Tindakan
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!canBackup || starting}
                            onClick={() => void backupNow()}
                            data-action="A-BAK-03"
                            data-test="backup-now"
                        >
                            {starting ? <Spinner /> : <DatabaseBackup />}
                            {actions['A-BAK-03'].label}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => setChecking(true)}
                            data-action="A-BAK-08"
                            data-test="check-file"
                        >
                            <FileSearch />
                            {actions['A-BAK-08'].label}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={maintenance || recoveryBusy}
                            onClick={() => setRecovering(true)}
                            data-action="A-BAK-14"
                            data-test="recover-open"
                        >
                            <RotateCcw />
                            {actions['A-BAK-14'].label}
                        </Button>
                    </div>
                    {backupBlocked && (
                        <p className="text-sm text-muted-foreground" data-test="backup-blocked">
                            {backupBlocked}
                        </p>
                    )}
                </section>

                {running && <Progress running={running} />}

                <section aria-labelledby="history-title" className="grid gap-3" data-test="backup-history">
                    <h2 id="history-title" className="text-lg font-semibold">
                        Riwayat cadangan
                    </h2>
                    {packages.length === 0 ? (
                        <p className="text-sm text-muted-foreground" data-test="history-empty">
                            Belum ada cadangan.{' '}
                            {recipient === null
                                ? 'Buat kunci pemulihan, lalu pilih Cadangkan sekarang.'
                                : `Cadangan otomatis berjalan setiap hari pukul ${schedule.time} ${schedule.zone}; atau pilih Cadangkan sekarang.`}
                        </p>
                    ) : (
                        <ol className="grid divide-y divide-border rounded-lg border border-border">
                            {packages.map((p, index) => (
                                <HistoryRow key={p.id} number={index + 1} pkg={p} onSave={() => setSavingId(p.id)} />
                            ))}
                        </ol>
                    )}
                </section>

                {recoveries.length > 0 && (
                    <section aria-labelledby="recoveries-title" className="grid gap-3" data-test="recoveries">
                        <h2 id="recoveries-title" className="text-lg font-semibold">
                            Pemulihan
                        </h2>
                        <ol className="grid divide-y divide-border rounded-lg border border-border">
                            {recoveries.slice(0, 5).map((r) => (
                                <RecoveryRow key={r.id} recovery={r} onClose={() => setClosing(r)} />
                            ))}
                        </ol>
                    </section>
                )}
            </div>

            <KeyDialog
                mode={keyMode ?? 'create'}
                open={keyMode !== null}
                guard={gate.guarded}
                onClose={() => setKeyMode(null)}
                onDone={() => {
                    const mode = keyMode;
                    setKeyMode(null);
                    toast.success(actions[mode === 'replace' ? 'A-BAK-02' : 'A-BAK-01'].success ?? 'Kunci dipasang.');
                    router.reload({ only: ['recipient', 'health'] });
                }}
            />
            <SaveExternalDialog
                pkg={saving}
                allPackages={packages}
                guard={gate.guarded}
                onClose={() => setSavingId(null)}
            />
            <CheckFileDialog open={checking} packages={packages} onClose={() => setChecking(false)} />
            <RecoveryDialog
                open={recovering}
                uploads={uploads}
                chunkBytes={limits.chunkBytes}
                guard={gate.guarded}
                onClose={() => setRecovering(false)}
            />
            <CloseRecoveryDialog recovery={closing} onClose={() => setClosing(null)} />
            {gate.dialog}
        </AppLayout>
    );
}

const HEALTH_STYLE: Record<BackupsPageProps['health']['level'], { icon: typeof CheckCircle2; className: string }> = {
    healthy: { icon: CheckCircle2, className: 'border-emerald-300 bg-emerald-50 text-emerald-900' },
    attention: { icon: AlertTriangle, className: 'border-amber-300 bg-amber-50 text-amber-900' },
    failed: { icon: XCircle, className: 'border-red-300 bg-red-50 text-red-900' },
};

function Status({
    health,
    lastAutomatic,
    lastFailed,
    externalCopy,
    disk,
    offsite,
    schedule,
}: {
    health: BackupsPageProps['health'];
    lastAutomatic: BackupPackageRow | null;
    lastFailed: BackupsPageProps['lastBackup'];
    externalCopy: BackupsPageProps['externalCopy'];
    disk: BackupsPageProps['disk'];
    offsite: BackupsPageProps['offsite'];
    schedule: BackupsPageProps['schedule'];
}) {
    const style = HEALTH_STYLE[health.level];
    const Icon = style.icon;
    const copy =
        externalCopy.state === 'ok' || externalCopy.state === 'old'
            ? externalCopy.daysAgo === 0
                ? 'hari ini'
                : `${externalCopy.daysAgo} hari lalu`
            : externalCopy.state === 'never'
              ? 'belum ada'
              : 'belum ada cadangan untuk disalin';

    return (
        <section aria-labelledby="status-title" className="grid gap-4" data-test="backup-status">
            <h2 id="status-title" className="sr-only">
                Status
            </h2>
            <div
                className={cn('flex gap-3 rounded-lg border p-4', style.className)}
                data-test="backup-health"
                data-level={health.level}
            >
                <Icon className="mt-0.5 size-5 shrink-0" aria-hidden />
                <div className="grid gap-1">
                    <p className="font-semibold">{health.label}</p>
                    {health.reasons.length === 0 ? (
                        <p className="text-sm">Cadangan berjalan sesuai jadwal dan salinan eksternal masih baru.</p>
                    ) : (
                        <ul className="grid gap-0.5 text-sm" data-test="health-reasons">
                            {health.reasons.map((reason) => (
                                <li key={reason.key}>{reason.text}</li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
            <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <Fact label="Cadangan otomatis terakhir" testId="fact-last-backup">
                    {lastAutomatic ? formatDateTimeSeconds(lastAutomatic.createdAt) : 'Belum ada'}
                    {lastFailed && (
                        <span className="block text-destructive">
                            Percobaan terakhir gagal{lastFailed.message ? `: ${lastFailed.message}` : '.'}
                        </span>
                    )}
                </Fact>
                <Fact label="Salinan eksternal terakhir" testId="fact-external-copy">
                    <span className={externalCopy.stale ? 'font-medium text-amber-800' : undefined}>{copy}</span>
                </Fact>
                <Fact label="Jadwal otomatis" testId="fact-schedule">
                    Setiap hari pukul {schedule.time} {schedule.zone}
                </Fact>
                <Fact label="Ruang disk cadangan" testId="fact-disk">
                    <span className={disk.low ? 'font-medium text-amber-800' : undefined}>
                        {formatBytes(disk.freeBytes)} bebas ({disk.freePercent.toLocaleString('id-ID')}%)
                    </span>
                </Fact>
                <Fact label="Salinan otomatis ke penyimpanan lain" testId="fact-offsite" wide>
                    {offsite.configured ? (
                        <>
                            Aktif.{' '}
                            {offsite.last
                                ? offsite.last.ok
                                    ? `Terakhir berhasil ${offsite.last.finishedAt ? formatDateTimeSeconds(offsite.last.finishedAt.replace(' ', 'T') + 'Z') : ''}.`
                                    : 'Percobaan terakhir gagal.'
                                : 'Belum ada unggahan.'}
                        </>
                    ) : (
                        'Belum diatur, jadi tidak ada yang diunggah ke luar server. Simpan salinan eksternal Anda sendiri dengan Simpan ke penyimpanan eksternal.'
                    )}
                </Fact>
            </dl>
        </section>
    );
}

function Fact({
    label,
    testId,
    wide = false,
    children,
}: {
    label: string;
    testId: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('grid gap-0.5', wide && 'sm:col-span-2')} data-test={testId}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd>{children}</dd>
        </div>
    );
}

function Progress({ running }: { running: NonNullable<BackupsPageProps['running']> }) {
    const progress = running.progress;
    const steps = progress?.steps ?? [];
    const title =
        running.kind === 'recovery'
            ? 'Pemulihan sedang berjalan'
            : running.kind === 'migrate'
              ? 'Migrasi sedang berjalan'
              : 'Cadangan sedang berjalan';

    return (
        <section
            aria-labelledby="progress-title"
            className="grid gap-3 rounded-lg border border-border p-4"
            role="status"
            data-test="backup-progress"
        >
            <h2 id="progress-title" className="flex items-center gap-2 text-lg font-semibold">
                <Spinner /> {title}
            </h2>
            {running.status === 'queued' && !progress && (
                <p className="text-sm text-muted-foreground">
                    Menunggu giliran. Cadangan dimulai dalam beberapa detik.
                </p>
            )}
            {steps.length > 0 && (
                <ol className="grid gap-1 text-sm">
                    {steps.map((step, index) => {
                        const done = progress !== null && index < progress.current;
                        const current = progress !== null && index === progress.current;

                        return (
                            <li
                                key={step}
                                className={cn(
                                    'flex items-center gap-2',
                                    current
                                        ? 'font-medium'
                                        : done
                                          ? 'text-muted-foreground'
                                          : 'text-muted-foreground/70',
                                )}
                                data-state={done ? 'done' : current ? 'current' : 'next'}
                            >
                                {done ? (
                                    <CheckCircle2 className="size-4 text-emerald-600" aria-hidden />
                                ) : current ? (
                                    <Spinner className="size-4" />
                                ) : (
                                    <span className="size-4 rounded-full border border-border" aria-hidden />
                                )}
                                {step}
                            </li>
                        );
                    })}
                </ol>
            )}
            {progress?.note && <p className="text-sm text-muted-foreground">{progress.note}</p>}
        </section>
    );
}

function HistoryRow({ number, pkg, onSave }: { number: number; pkg: BackupPackageRow; onSave: () => void }) {
    return (
        <li
            className="grid grid-cols-[1.5rem_minmax(0,1fr)] gap-x-3 gap-y-2 p-3 sm:p-4"
            data-test={`backup-row-${pkg.id}`}
            data-kind={pkg.kind}
        >
            <span className="pt-0.5 text-sm text-muted-foreground tabular-nums" data-test="list-row-number">
                {number}
            </span>
            <div className="grid min-w-0 gap-2">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <Badge variant={pkg.kind === 'manual' ? 'secondary' : 'outline'}>{pkg.kindLabel}</Badge>
                    <span className="text-sm font-medium tabular-nums" data-test="row-date">
                        {formatDateTimeSeconds(pkg.createdAt)}
                    </span>
                    <span className="text-sm text-muted-foreground tabular-nums" data-test="row-size">
                        {pkg.sizeBytes === null ? '' : formatBytes(pkg.sizeBytes)}
                    </span>
                </div>
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    <span
                        data-test="row-verified"
                        className={pkg.state === 'verified' ? 'text-emerald-700' : 'text-muted-foreground'}
                    >
                        {pkg.state === 'verified' ? 'Terverifikasi' : 'Dibuat, belum terverifikasi'}
                    </span>
                    <span data-test="row-copy" data-copy={pkg.copyState}>
                        {copyLabel(pkg.copyState)}
                    </span>
                    {pkg.offsiteAt && <span className="text-muted-foreground">Ada di penyimpanan lain</span>}
                    {!pkg.filePresent && pkg.state === 'verified' && (
                        <span className="text-destructive">File tidak ditemukan di server</span>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {pkg.state === 'verified' && pkg.filePresent && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="min-h-11 md:min-h-8"
                            onClick={onSave}
                            data-action="A-BAK-04"
                            data-test={`save-${pkg.id}`}
                        >
                            <HardDriveDownload />
                            {actions['A-BAK-04'].label}
                        </Button>
                    )}
                </div>
                <details className="text-sm">
                    <summary className="cursor-pointer text-muted-foreground">Rincian</summary>
                    <dl className="mt-2 grid gap-1">
                        <div>
                            <dt className="inline text-muted-foreground">Dibuat: </dt>
                            <dd className="inline">{formatAuditTimestamp(pkg.createdAt)}</dd>
                        </div>
                        <div>
                            <dt className="inline text-muted-foreground">Nama file: </dt>
                            <dd className="inline font-mono text-xs break-all" data-test="row-file-name">
                                {pkg.fileName}
                            </dd>
                        </div>
                        {pkg.sha256 && (
                            <div>
                                <dt className="inline text-muted-foreground">SHA-256: </dt>
                                <dd className="inline font-mono text-xs break-all" data-test="row-sha256">
                                    {pkg.sha256}
                                </dd>
                            </div>
                        )}
                        {pkg.keyFingerprint && (
                            <div>
                                <dt className="inline text-muted-foreground">Kunci: </dt>
                                <dd className="inline font-mono text-xs">{pkg.keyFingerprint}</dd>
                            </div>
                        )}
                        {pkg.copyConfirmedAt && (
                            <div>
                                <dt className="inline text-muted-foreground">Salinan dikonfirmasi: </dt>
                                <dd className="inline">{formatAuditTimestamp(pkg.copyConfirmedAt)}</dd>
                            </div>
                        )}
                    </dl>
                </details>
            </div>
        </li>
    );
}

function RecoveryRow({ recovery, onClose }: { recovery: BackupRecoveryRow; onClose: () => void }) {
    const done = recovery.status === 'awaiting_close';
    const bad = ['failed', 'rolled_back', 'attention'].includes(recovery.status);

    return (
        <li className="grid gap-2 p-3 sm:p-4" data-test={`recovery-row-${recovery.id}`} data-status={recovery.status}>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <Badge variant={recovery.mode === 'rehearsal' ? 'secondary' : 'outline'}>
                    {recovery.mode === 'rehearsal' ? 'Latihan pemulihan' : 'Pemulihan'}
                </Badge>
                <span className="text-sm tabular-nums">
                    {recovery.createdAt ? formatDateTimeSeconds(recovery.createdAt) : ''}
                </span>
                <span
                    className={cn('text-sm font-medium', bad && 'text-destructive', done && 'text-amber-800')}
                    data-test="recovery-status"
                >
                    {recovery.statusLabel}
                </span>
            </div>
            {['queued', 'running'].includes(recovery.status) && recovery.steps.length > 0 && (
                <p className="text-sm text-muted-foreground" data-test="recovery-phase">
                    Langkah: {recovery.steps[recovery.steps.length - 1].label}
                </p>
            )}
            {recovery.error && (
                <p className="text-sm text-destructive" role="alert" data-test="recovery-failure">
                    {recovery.error.message}
                </p>
            )}
            {recovery.warnings.length > 0 && (
                <ul className="list-disc pl-5 text-sm text-amber-800">
                    {recovery.warnings.map((warning) => (
                        <li key={warning}>{warning}</li>
                    ))}
                </ul>
            )}
            {done && (
                <div className="grid gap-2">
                    <p className="text-sm">
                        {actions['A-BAK-14'].success} Basis data sebelumnya
                        {recovery.previousDatabase ? ` (${recovery.previousDatabase})` : ''} dan cadangan pengaman tetap
                        tersimpan; aplikasi tidak menghapusnya.
                    </p>
                    <div>
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            onClick={onClose}
                            data-action="A-BAK-15"
                            data-test="recovery-close"
                        >
                            {actions['A-BAK-15'].label}
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}

function CloseRecoveryDialog({ recovery, onClose }: { recovery: BackupRecoveryRow | null; onClose: () => void }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const confirmation = actions['A-BAK-15'].confirmation;

    const close = async () => {
        if (!recovery) {
            return;
        }
        setBusy(true);
        setError(null);
        const result = await closeRecovery(recovery.id);
        setBusy(false);
        if (result.ok) {
            toast.success(actions['A-BAK-15'].success ?? 'Pemulihan ditutup.');
            onClose();
            router.reload({ only: ['recoveries', 'health', 'running'] });
        } else {
            setError(result.message);
        }
    };

    return (
        <Dialog open={recovery !== null} onOpenChange={(next) => !next && !busy && onClose()}>
            <DialogContent className={sheetClass} data-test="close-recovery-dialog">
                <DialogHeader>
                    <DialogTitle>{actions['A-BAK-15'].label}</DialogTitle>
                    <DialogDescription>{fillCopy(confirmation?.text ?? '', {})}</DialogDescription>
                </DialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        disabled={busy}
                        onClick={onClose}
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        className="min-h-11 md:min-h-9"
                        disabled={busy}
                        onClick={() => void close()}
                        data-test="close-recovery-confirm"
                    >
                        {busy && <Spinner />}
                        {confirmation?.button ?? 'Tutup pemulihan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
