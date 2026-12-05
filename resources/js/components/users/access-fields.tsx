import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { toggles } from '@/lib/actions';

export type ToggleId = (typeof toggles)[number]['id'];
type FieldOf<T> = T extends `toggle.${infer Rest}` ? `can_${Rest}` : never;
/** The form field of a toggle: `toggle.purchases` is sent as `can_purchases`. */
export type ToggleField = FieldOf<ToggleId>;

export type AccessCompany = { id: number; code: string; legal_name: string; is_active: boolean };

export const toggleField = (id: ToggleId): ToggleField => id.replace('toggle.', 'can_') as ToggleField;

export const defaultToggles = (): Record<ToggleField, boolean> =>
    Object.fromEntries(toggles.map((toggle) => [toggleField(toggle.id), toggle.default])) as Record<
        ToggleField,
        boolean
    >;

const row =
    'flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-2 text-sm font-normal leading-snug hover:bg-muted/60';

/** Company grants as a checkbox list (A-USR-01, A-USR-02); only active companies can be granted. */
export function CompanyChecklist({
    idPrefix,
    companies,
    value,
    onChange,
    error,
}: {
    idPrefix: string;
    companies: AccessCompany[];
    value: number[];
    onChange: (next: number[]) => void;
    error?: string;
}) {
    const errorId = `${idPrefix}-companies-error`;

    return (
        <fieldset className="grid gap-1" aria-describedby={error ? errorId : undefined}>
            <legend className="mb-1 text-sm leading-none font-medium">Perusahaan</legend>
            {companies.map((company) => {
                const id = `${idPrefix}-company-${company.id}`;
                const inactive = !company.is_active && !value.includes(company.id);

                return (
                    <Label key={company.id} htmlFor={id} className={row}>
                        <Checkbox
                            id={id}
                            checked={value.includes(company.id)}
                            disabled={!company.is_active && !value.includes(company.id)}
                            onCheckedChange={(checked) =>
                                onChange(
                                    checked === true
                                        ? [...value, company.id].sort((a, b) => a - b)
                                        : value.filter((existing) => existing !== company.id),
                                )
                            }
                            data-test={`company-${company.code}`}
                        />
                        <span className="min-w-0">
                            <span className="font-medium">{company.code}</span> · {company.legal_name}
                            {inactive && <span className="text-muted-foreground"> (tidak aktif)</span>}
                        </span>
                    </Label>
                );
            })}
            {error && (
                <p id={errorId} className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </fieldset>
    );
}

/** The per-user access toggles (S-72), labelled from the contract catalogue. */
export function ToggleChecklist({
    idPrefix,
    value,
    onChange,
    errors,
}: {
    idPrefix: string;
    value: Record<ToggleField, boolean>;
    onChange: (field: ToggleField, next: boolean) => void;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <fieldset className="grid gap-1">
            <legend className="mb-1 text-sm leading-none font-medium">Akses tambahan</legend>
            {toggles.map((toggle) => {
                const field = toggleField(toggle.id);
                const id = `${idPrefix}-${field}`;

                return (
                    <div key={toggle.id}>
                        <Label htmlFor={id} className={row}>
                            <Checkbox
                                id={id}
                                checked={value[field]}
                                onCheckedChange={(checked) => onChange(field, checked === true)}
                                data-test={toggle.id}
                            />
                            <span>{toggle.label}</span>
                        </Label>
                        {errors[field] && <p className="px-2 text-sm text-destructive">{errors[field]}</p>}
                    </div>
                );
            })}
        </fieldset>
    );
}
