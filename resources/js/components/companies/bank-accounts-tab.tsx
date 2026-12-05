import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CompanyBankAccountController from '@/actions/App/Http/Controllers/Settings/CompanyBankAccountController';
import { CheckField, TextField } from '@/components/companies/fields';
import type { BankAccount } from '@/components/companies/types';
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
import { actions } from '@/lib/actions';

type DialogState = { kind: 'create' } | { kind: 'edit'; accountId: number } | null;

/** Rekening bank: A-CO-04 Simpan rekening bank. Accounts are deactivated, never deleted. */
export function BankAccountsTab({ companyId, accounts }: { companyId: number; accounts: BankAccount[] }) {
    const [dialog, setDialog] = useState<DialogState>(null);
    const editing =
        dialog?.kind === 'edit' ? (accounts.find((account) => account.id === dialog.accountId) ?? null) : null;

    return (
        <div className="grid gap-4">
            <div className="flex justify-end">
                <Button type="button" className="min-h-11 md:min-h-9" onClick={() => setDialog({ kind: 'create' })}>
                    <Plus aria-hidden="true" />
                    {actions['A-CO-04'].label}
                </Button>
            </div>

            {accounts.length === 0 ? (
                <p className="text-sm text-muted-foreground" data-test="bank-accounts">
                    Belum ada rekening bank.
                </p>
            ) : (
                <ul data-test="bank-accounts" className="divide-y divide-border border-y border-border">
                    {accounts.map((account) => (
                        <li
                            key={account.id}
                            data-test={`bank-account-${account.id}`}
                            className="flex items-start gap-3 py-3"
                        >
                            <div className="grid min-w-0 flex-1 gap-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium break-words">{account.bank_name}</span>
                                    {account.is_default && (
                                        <Badge className="border-transparent bg-success-tint text-success">Utama</Badge>
                                    )}
                                    {!account.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                </div>
                                <div className="text-sm break-all">{account.account_number}</div>
                                <div className="text-sm break-words text-muted-foreground">
                                    {account.account_holder}
                                    {account.branch && ` · ${account.branch}`}
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 shrink-0 md:min-h-9"
                                onClick={() => setDialog({ kind: 'edit', accountId: account.id })}
                                aria-label={`${actions['A-CO-04'].label}: rekening ${account.bank_name} ${account.account_number}`}
                            >
                                {actions['A-CO-04'].label}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <Dialog
                open={dialog?.kind === 'create' || (dialog?.kind === 'edit' && editing !== null)}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent className={sheetClass}>
                    {dialog && (
                        <BankAccountForm
                            key={editing?.id ?? 'new'}
                            companyId={companyId}
                            account={editing}
                            onDone={() => setDialog(null)}
                            onCancel={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}

function BankAccountForm({
    companyId,
    account,
    onDone,
    onCancel,
}: {
    companyId: number;
    account: BankAccount | null;
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({
        bank_name: account?.bank_name ?? '',
        account_number: account?.account_number ?? '',
        account_holder: account?.account_holder ?? '',
        branch: account?.branch ?? '',
        is_default: account?.is_default ?? false,
        is_active: account?.is_active ?? true,
    });
    const errors: Partial<Record<string, string>> = form.errors;

    // Only an existing account carries `is_active`; a new account is always active.
    form.transform(({ is_active, ...rest }) => (account ? { ...rest, is_active } : rest));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (account) {
            form.patch(CompanyBankAccountController.update.url({ company: companyId, account: account.id }), options);
        } else {
            form.post(CompanyBankAccountController.store.url(companyId), options);
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <DialogHeader>
                <DialogTitle>{actions['A-CO-04'].label}</DialogTitle>
                <DialogDescription>
                    Rekening tidak dihapus; nonaktifkan bila tidak dipakai lagi. Satu rekening aktif menjadi rekening
                    utama.
                </DialogDescription>
            </DialogHeader>
            <TextField
                id="bank-name"
                label="Bank"
                name="bank_name"
                value={form.data.bank_name}
                onValueChange={(value) => form.setData('bank_name', value)}
                error={errors.bank_name}
                required
                autoComplete="off"
            />
            <TextField
                id="bank-account-number"
                label="Nomor rekening"
                name="account_number"
                inputMode="numeric"
                value={form.data.account_number}
                onValueChange={(value) => form.setData('account_number', value)}
                error={errors.account_number}
                required
                autoComplete="off"
            />
            <TextField
                id="bank-account-holder"
                label="Atas nama"
                name="account_holder"
                value={form.data.account_holder}
                onValueChange={(value) => form.setData('account_holder', value)}
                error={errors.account_holder}
                required
                autoComplete="off"
            />
            <TextField
                id="bank-branch"
                label="Cabang (opsional)"
                name="branch"
                value={form.data.branch}
                onValueChange={(value) => form.setData('branch', value)}
                error={errors.branch}
                autoComplete="off"
            />
            <div className="grid gap-1">
                <CheckField
                    id="bank-is-default"
                    label="Jadikan rekening utama"
                    checked={form.data.is_default}
                    onCheckedChange={(checked) => form.setData('is_default', checked)}
                    error={errors.is_default}
                />
                {account && (
                    <CheckField
                        id="bank-is-active"
                        label="Aktif"
                        checked={form.data.is_active}
                        onCheckedChange={(checked) => form.setData('is_active', checked)}
                        error={errors.is_active}
                    />
                )}
            </div>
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
                <Button type="submit" className="min-h-11 md:min-h-9" disabled={form.processing} data-action="A-CO-04">
                    {form.processing && <Spinner />}
                    {form.processing ? 'Menyimpan…' : actions['A-CO-04'].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
