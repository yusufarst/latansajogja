import type { UploadView } from '@/lib/backup-api';

/** The props of S-76 Backup & Pemulihan (app/Backup/BackupPage.php). The server sends public data only: never a private key. */
export type BackupPackageRow = {
    id: number;
    kind: string;
    kindLabel: string;
    state: 'created' | 'verified';
    fileName: string;
    sizeBytes: number | null;
    sha256: string | null;
    createdAt: string;
    verifiedAt: string | null;
    keyFingerprint: string | null;
    copyState: 'none' | 'written' | 'matched' | 'confirmed';
    copyMethod: 'stream' | 'file' | null;
    copyMatchedAt: string | null;
    copyConfirmedAt: string | null;
    offsiteAt: string | null;
    filePresent: boolean;
    counts: Record<string, number> | null;
};

export type BackupRecoveryRow = {
    id: string;
    mode: 'recovery' | 'rehearsal';
    status: string;
    statusLabel: string;
    phase: string | null;
    steps: { phase: string; label: string; at: string }[];
    createdAt: string | null;
    finishedAt: string | null;
    packageCreatedAt: string | null;
    safetyPackage: string | null;
    error: { code: string; message: string; phase: string | null } | null;
    warnings: string[];
    result: Record<string, unknown> | null;
    previousDatabase: string | null;
};

export type BackupRunning = {
    id: number;
    kind: string;
    status: 'queued' | 'running';
    progress: {
        kind: string;
        steps: string[];
        current: number;
        step: string | null;
        note: string | null;
        at: string;
    } | null;
    startedAt: string | null;
    recovery: string | null;
};

export type BackupRun = { ok: boolean; finishedAt: string | null; message: string | null };

export type BackupsPageProps = {
    health: {
        level: 'healthy' | 'attention' | 'failed';
        label: string;
        reasons: { key: string; level: string; text: string }[];
    };
    recipient: { fingerprint: string; createdAt: string } | null;
    packages: BackupPackageRow[];
    running: BackupRunning | null;
    lastBackup: BackupRun | null;
    offsite: { configured: boolean; last: BackupRun | null };
    externalCopy: {
        state: 'none' | 'never' | 'old' | 'ok';
        lastConfirmedAt: string | null;
        daysAgo: number | null;
        stale: boolean;
    };
    disk: { freeBytes: number; totalBytes: number; freePercent: number; low: boolean };
    recoveries: BackupRecoveryRow[];
    uploads: UploadView[];
    maintenance: boolean;
    schedule: { time: string; zone: string };
    limits: { chunkBytes: number; downloadMinutes: number; passwordMinutes: number };
    passwordConfirmedUntil: number | null;
};
