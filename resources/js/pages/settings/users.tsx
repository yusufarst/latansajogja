import { router, useForm, usePage } from '@inertiajs/react';
import { EllipsisVertical, UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import UserActivationController from '@/actions/App/Http/Controllers/Settings/UserActivationController';
import UserController from '@/actions/App/Http/Controllers/Settings/UserController';
import UserPasswordResetController from '@/actions/App/Http/Controllers/Settings/UserPasswordResetController';
import UserTwoFactorResetController from '@/actions/App/Http/Controllers/Settings/UserTwoFactorResetController';
import InputError from '@/components/input-error';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { CompanyChecklist, ToggleChecklist, defaultToggles } from '@/components/users/access-fields';
import type { AccessCompany, ToggleField } from '@/components/users/access-fields';
import { sheetClass } from '@/components/users/sheet-class';
import { TemporaryPasswordDialog } from '@/components/users/temporary-password-dialog';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { actions, roles } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { TemporaryPasswordFlash } from '@/types/auth';

type RowActionId = 'A-USR-02' | 'A-USR-03' | 'A-USR-04' | 'A-USR-05' | 'A-USR-06';
type ConfirmActionId = 'A-USR-03' | 'A-USR-04' | 'A-USR-05';
type Availability = { visible: boolean; enabled: boolean; reason: string | null };

type ManagedUser = {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    is_active: boolean;
    must_change_password: boolean;
    two_factor_enabled: boolean;
    last_sign_in_at: string | null;
    company_ids: number[];
    toggles: Record<ToggleField, boolean>;
    version: number;
    updated_by_name: string | null;
    availability: Record<RowActionId, Availability>;
};

type DialogState =
    | { kind: 'create' }
    | { kind: 'access'; userId: number }
    | { kind: 'confirm'; action: ConfirmActionId; userId: number }
    | null;

const rowActionOrder: RowActionId[] = ['A-USR-02', 'A-USR-03', 'A-USR-04', 'A-USR-05', 'A-USR-06'];
const adminRoleLabel = roles.find((role) => role.id === 'admin')?.label ?? 'Admin Operasional';

const commandUrl = (action: Exclude<RowActionId, 'A-USR-02'>, userId: number): string => {
    switch (action) {
        case 'A-USR-03':
            return UserPasswordResetController.store.url(userId);
        case 'A-USR-04':
            return UserTwoFactorResetController.store.url(userId);
        case 'A-USR-05':
            return UserActivationController.destroy.url(userId);
        case 'A-USR-06':
            return UserActivationController.store.url(userId);
    }
};

/** S-72 Pengguna (Owner): users, their companies and toggles, password and 2FA resets, (de)activation. */
export default function Users({ users, companies }: { users: ManagedUser[]; companies: AccessCompany[] }) {
    const isTable = useMediaQuery('(min-width: 768px)');
    const flash = usePage().flash.temporary_password ?? null;
    const [dismissed, setDismissed] = useState<TemporaryPasswordFlash | null>(null);
    const [dialog, setDialog] = useState<DialogState>(null);
    const [busy, setBusy] = useState(false);

    const revealed = flash && flash !== dismissed ? flash : null;
    const companyCodes = new Map(companies.map((company) => [company.id, company.code]));
    const target = dialog && 'userId' in dialog ? (users.find((user) => user.id === dialog.userId) ?? null) : null;

    const run = (action: Exclude<RowActionId, 'A-USR-02'>, user: ManagedUser, after?: () => void) => {
        router.post(
            commandUrl(action, user.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onSuccess: () => after?.(),
                onFinish: () => setBusy(false),
            },
        );
    };

    const onAction = (action: RowActionId, user: ManagedUser) => {
        if (action === 'A-USR-02') {
            setDialog({ kind: 'access', userId: user.id });
        } else if (action === 'A-USR-06') {
            run(action, user);
        } else {
            setDialog({ kind: 'confirm', action, userId: user.id });
        }
    };

    const rowProps = { companyCodes, busy, onAction };

    return (
        <AppLayout
            title="Pengguna"
            context="Pengaturan"
            actions={
                <Button
                    type="button"
                    className="min-h-11 md:min-h-9"
                    data-test="add-user"
                    data-action="A-USR-01"
                    onClick={() => setDialog({ kind: 'create' })}
                >
                    <UserPlus aria-hidden="true" />
                    {actions['A-USR-01'].label}
                </Button>
            }
        >
            <div data-test="users-table">
                {isTable ? (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead>Pengguna</TableHead>
                                <TableHead>Peran</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>2FA</TableHead>
                                <TableHead>Perusahaan</TableHead>
                                <TableHead>Masuk terakhir</TableHead>
                                <TableHead className="w-12">
                                    <span className="sr-only">Aksi</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {users.map((user) => (
                                <UserTableRow key={user.id} user={user} {...rowProps} />
                            ))}
                        </TableBody>
                    </Table>
                ) : (
                    <ul className="divide-y divide-border border-y border-border">
                        {users.map((user) => (
                            <UserListItem key={user.id} user={user} {...rowProps} />
                        ))}
                    </ul>
                )}
            </div>

            <Dialog open={dialog?.kind === 'create'} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent className={sheetClass}>
                    <CreateUserForm
                        companies={companies}
                        onDone={() => setDialog(null)}
                        onCancel={() => setDialog(null)}
                    />
                </DialogContent>
            </Dialog>

            <Dialog
                open={dialog?.kind === 'access' && target !== null}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog?.kind === 'access' && target && (
                        <AccessForm
                            user={target}
                            companies={companies}
                            onDone={() => setDialog(null)}
                            onCancel={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={dialog?.kind === 'confirm' && target !== null}
                onOpenChange={(open) => !open && !busy && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog?.kind === 'confirm' && target && (
                        <ConfirmCommand
                            action={dialog.action}
                            user={target}
                            busy={busy}
                            onCancel={() => setDialog(null)}
                            onConfirm={() => run(dialog.action, target, () => setDialog(null))}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <TemporaryPasswordDialog flash={revealed} onClose={() => setDismissed(flash)} />
        </AppLayout>
    );
}

type RowProps = {
    user: ManagedUser;
    companyCodes: Map<number, string>;
    busy: boolean;
    onAction: (action: RowActionId, user: ManagedUser) => void;
};

function companyLabel(user: ManagedUser, codes: Map<number, string>): string {
    if (user.role === 'owner') {
        return 'Semua perusahaan';
    }

    return (
        user.company_ids
            .map((id) => codes.get(id))
            .filter(Boolean)
            .join(', ') || 'Belum ada'
    );
}

function StatusBadge({ active }: { active: boolean }) {
    return active ? (
        <Badge className="border-transparent bg-success-tint text-success">Aktif</Badge>
    ) : (
        <Badge variant="secondary">Nonaktif</Badge>
    );
}

function TwoFactorText({ enabled }: { enabled: boolean }) {
    return (
        <span className={cn('text-sm', enabled ? 'text-foreground' : 'text-warning')}>
            {enabled ? '2FA aktif' : '2FA belum aktif'}
        </span>
    );
}

function Identity({ user }: { user: ManagedUser }) {
    return (
        <div className="min-w-0">
            <div className="font-medium break-words">{user.name}</div>
            <div className="text-sm break-all text-muted-foreground">{user.email}</div>
            {user.must_change_password && <div className="mt-0.5 text-xs text-warning">Wajib ganti kata sandi</div>}
        </div>
    );
}

function lastSignIn(user: ManagedUser): string {
    return user.last_sign_in_at ? formatDateTime(user.last_sign_in_at) : 'Belum pernah masuk';
}

function UserTableRow({ user, companyCodes, busy, onAction }: RowProps) {
    return (
        <TableRow data-test={`user-row-${user.id}`}>
            <TableCell className="max-w-64">
                <Identity user={user} />
            </TableCell>
            <TableCell>
                <Badge variant="secondary">{user.role_label}</Badge>
            </TableCell>
            <TableCell>
                <StatusBadge active={user.is_active} />
            </TableCell>
            <TableCell>
                <TwoFactorText enabled={user.two_factor_enabled} />
            </TableCell>
            <TableCell className="max-w-40 text-sm break-words">{companyLabel(user, companyCodes)}</TableCell>
            <TableCell className="text-sm">{lastSignIn(user)}</TableCell>
            <TableCell>
                <RowActions user={user} busy={busy} onAction={onAction} />
            </TableCell>
        </TableRow>
    );
}

function UserListItem({ user, companyCodes, busy, onAction }: RowProps) {
    return (
        <li data-test={`user-row-${user.id}`} className="flex items-start gap-2 py-3">
            <div className="grid min-w-0 flex-1 gap-1.5">
                <Identity user={user} />
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <Badge variant="secondary">{user.role_label}</Badge>
                    <StatusBadge active={user.is_active} />
                    <TwoFactorText enabled={user.two_factor_enabled} />
                </div>
                <div className="text-sm text-muted-foreground">
                    <span>{companyLabel(user, companyCodes)}</span>
                    <span aria-hidden="true"> · </span>
                    <span>{lastSignIn(user)}</span>
                </div>
            </div>
            <RowActions user={user} busy={busy} onAction={onAction} />
        </li>
    );
}

/** Row actions: hidden when not visible; disabled with the reason as text when not enabled (VR-01, VR-02). */
function RowActions({ user, busy, onAction }: Pick<RowProps, 'user' | 'busy' | 'onAction'>) {
    const visible = rowActionOrder.filter((action) => user.availability[action]?.visible);

    if (visible.length === 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0 md:size-9"
                    aria-label={`Aksi untuk ${user.name}`}
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72 max-w-[calc(100vw-2rem)]">
                {visible.map((action) => {
                    const availability = user.availability[action];

                    return (
                        <DropdownMenuItem
                            key={action}
                            data-action={action}
                            disabled={!availability.enabled || busy}
                            onSelect={() => onAction(action, user)}
                            className="min-h-11 items-start py-2 data-[disabled]:opacity-100 md:min-h-0"
                        >
                            <span className="grid gap-0.5">
                                <span className={cn(!availability.enabled && 'text-muted-foreground')}>
                                    {actions[action].label}
                                </span>
                                {!availability.enabled && availability.reason && (
                                    <span className="text-xs whitespace-normal text-muted-foreground">
                                        {availability.reason}
                                    </span>
                                )}
                            </span>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

const firstError = (errors: Partial<Record<string, string>>, key: string): string | undefined =>
    errors[key] ?? Object.entries(errors).find(([name]) => name.startsWith(`${key}.`))?.[1];

/** A-USR-01 Tambah pengguna. The role is always Admin Operasional. */
function CreateUserForm({
    companies,
    onDone,
    onCancel,
}: {
    companies: AccessCompany[];
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ name: '', email: '', company_ids: [] as number[], ...defaultToggles() });
    const errors: Partial<Record<string, string>> = form.errors;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(UserController.store.url(), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <DialogHeader>
                <DialogTitle>{actions['A-USR-01'].label}</DialogTitle>
                <DialogDescription>
                    Peran: {adminRoleLabel}. Kata sandi sementara dibuat otomatis dan ditampilkan sekali.
                </DialogDescription>
            </DialogHeader>
            <div className="grid gap-2">
                <Label htmlFor="create-name">Nama</Label>
                <Input
                    id="create-name"
                    name="name"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    required
                    autoComplete="off"
                    aria-invalid={errors.name ? true : undefined}
                    aria-describedby={errors.name ? 'create-name-error' : undefined}
                />
                <InputError id="create-name-error" message={errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="create-email">Email</Label>
                <Input
                    id="create-email"
                    name="email"
                    type="email"
                    inputMode="email"
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.target.value)}
                    required
                    autoComplete="off"
                    aria-invalid={errors.email ? true : undefined}
                    aria-describedby={errors.email ? 'create-email-error' : undefined}
                />
                <InputError id="create-email-error" message={errors.email} />
            </div>
            <CompanyChecklist
                idPrefix="create"
                companies={companies.filter((company) => company.is_active)}
                value={form.data.company_ids}
                onChange={(next) => form.setData('company_ids', next)}
                error={firstError(errors, 'company_ids')}
            />
            <ToggleChecklist
                idPrefix="create"
                value={form.data}
                onChange={(field, next) => form.setData(field, next)}
                errors={errors}
            />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-USR-01">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-USR-01'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** A-USR-02 Simpan akses: companies and toggles; `version` guards against a parallel edit (409 keeps the input). */
function AccessForm({
    user,
    companies,
    onDone,
    onCancel,
}: {
    user: ManagedUser;
    companies: AccessCompany[];
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ company_ids: user.company_ids, ...user.toggles, version: user.version });
    const errors: Partial<Record<string, string>> = form.errors;
    const listed = companies.filter((company) => company.is_active || user.company_ids.includes(company.id));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(UserController.update.url(user.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.flash?.toast?.type === 'error') {
                    // Someone else saved first: the toast says so; keep the input and carry the fresh version.
                    const fresh = (page.props.users as ManagedUser[] | undefined)?.find((row) => row.id === user.id);
                    if (fresh) {
                        form.setData('version', fresh.version);
                    }

                    return;
                }
                onDone();
            },
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <DialogHeader>
                <DialogTitle>{actions['A-USR-02'].label}</DialogTitle>
                <DialogDescription>
                    {user.name} · {user.email}. Peran: {adminRoleLabel}.
                    {user.updated_by_name && ` Terakhir diubah oleh ${user.updated_by_name}.`}
                </DialogDescription>
            </DialogHeader>
            <CompanyChecklist
                idPrefix={`access-${user.id}`}
                companies={listed}
                value={form.data.company_ids}
                onChange={(next) => form.setData('company_ids', next)}
                error={firstError(errors, 'company_ids')}
            />
            <ToggleChecklist
                idPrefix={`access-${user.id}`}
                value={form.data}
                onChange={(field, next) => form.setData(field, next)}
                errors={errors}
            />
            <InputError message={errors.version} />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-USR-02">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-USR-02'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}

/** Confirmation of A-USR-03, A-USR-04 and A-USR-05: text and button come from the catalogue. */
function ConfirmCommand({
    action,
    user,
    busy,
    onCancel,
    onConfirm,
}: {
    action: ConfirmActionId;
    user: ManagedUser;
    busy: boolean;
    onCancel: () => void;
    onConfirm: () => void;
}) {
    const definition = actions[action];

    return (
        <>
            <DialogHeader>
                <DialogTitle>{definition.label}</DialogTitle>
                <DialogDescription>{fillCopy(definition.confirmation.text, { nama: user.name })}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onCancel}
                    disabled={busy}
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    variant={action === 'A-USR-05' ? 'destructive' : 'default'}
                    className="min-h-11 md:min-h-9"
                    disabled={busy}
                    data-action={action}
                    onClick={onConfirm}
                >
                    {busy && <Spinner />}
                    {busy ? 'Memproses…' : definition.confirmation.button}
                </Button>
            </DialogFooter>
        </>
    );
}
