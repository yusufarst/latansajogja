import { Upload } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { DateControl } from '@/components/native/calendar';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

const describedBy = (id: string, hint: ReactNode, error?: string): string | undefined => {
    const ids = [hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean);

    return ids.length > 0 ? ids.join(' ') : undefined;
};

function Hint({ id, children }: { id: string; children: ReactNode }) {
    return children ? (
        <p id={`${id}-hint`} className="text-sm text-muted-foreground">
            {children}
        </p>
    ) : null;
}

type FieldBase = { id: string; label: string; error?: string; hint?: ReactNode; className?: string };

/** Label, input, helper text and the error beside the field (VR-05). */
export function TextField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValueChange,
    ...rest
}: FieldBase &
    Omit<ComponentProps<'input'>, 'id' | 'value' | 'onChange'> & {
        value: string;
        onValueChange: (value: string) => void;
    }) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            {rest.type === 'date' ? (
                <DateControl
                    {...rest}
                    id={id}
                    label={label}
                    value={value}
                    onValueChange={onValueChange}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy(id, hint, error)}
                />
            ) : (
                <Input
                    id={id}
                    value={value}
                    onChange={(event) => onValueChange(event.target.value)}
                    className="h-11 md:h-9"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy(id, hint, error)}
                    {...rest}
                />
            )}
            <Hint id={id}>{hint}</Hint>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

export function TextAreaField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValueChange,
    ...rest
}: FieldBase &
    Omit<ComponentProps<'textarea'>, 'id' | 'value' | 'onChange'> & {
        value: string;
        onValueChange: (value: string) => void;
    }) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            <Textarea
                id={id}
                value={value}
                onChange={(event) => onValueChange(event.target.value)}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy(id, hint, error)}
                {...rest}
            />
            <Hint id={id}>{hint}</Hint>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

const NONE = '__none__';

/** A select; with `emptyLabel` the empty value is selectable (sent as an empty string). */
export function SelectField({
    id,
    label,
    error,
    hint,
    className,
    value,
    onValueChange,
    options,
    emptyLabel,
    placeholder,
    disabled,
}: FieldBase & {
    value: string;
    onValueChange: (value: string) => void;
    options: { value: string; label: string }[];
    emptyLabel?: string;
    placeholder?: string;
    disabled?: boolean;
}) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value === '' && emptyLabel ? NONE : value}
                onValueChange={(next) => onValueChange(next === NONE ? '' : next)}
                disabled={disabled}
            >
                <SelectTrigger
                    id={id}
                    className="w-full data-[size=default]:h-11 md:data-[size=default]:h-9"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy(id, hint, error)}
                >
                    <SelectValue placeholder={placeholder ?? 'Pilih'} />
                </SelectTrigger>
                <SelectContent>
                    {emptyLabel && <SelectItem value={NONE}>{emptyLabel}</SelectItem>}
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Hint id={id}>{hint}</Hint>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

/** A checkbox with a 44 px row; the helper and the error sit under it. */
export function CheckField({
    id,
    label,
    error,
    hint,
    className,
    checked,
    onCheckedChange,
    disabled,
}: Omit<FieldBase, 'label'> & {
    /** A string, or markup when the option needs a second line (the delivery scope of a BAST). */
    label: ReactNode;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <div className={cn('grid content-start gap-1', className)}>
            <Label
                htmlFor={id}
                className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md text-sm leading-snug font-normal md:min-h-9"
            >
                <Checkbox
                    id={id}
                    checked={checked}
                    disabled={disabled}
                    onCheckedChange={(next) => onCheckedChange(next === true)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy(id, hint, error)}
                />
                <span className="min-w-0">{label}</span>
            </Label>
            <Hint id={id}>{hint}</Hint>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

/** A file input with its helper and error; the file stays chosen after a validation error. */
export function FileField({
    id,
    label,
    error,
    hint,
    className,
    accept,
    disabled,
    inputKey,
    onFileChange,
}: FieldBase & {
    accept: string;
    disabled?: boolean;
    /** Changing the key clears the chosen file after a successful upload. */
    inputKey?: number;
    onFileChange: (file: File | null) => void;
}) {
    const [choice, setChoice] = useState<{ name: string; key?: number }>();
    const [dragging, setDragging] = useState(false);
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            <div
                className={cn('v3-attach drop', dragging && 'over', disabled && 'is-disabled')}
                onDragEnter={() => !disabled && setDragging(true)}
                onDragLeave={() => setDragging(false)}
                onDrop={() => setDragging(false)}
            >
                <Upload className="i" aria-hidden />
                <span aria-live="polite">
                    {choice?.key === inputKey && choice?.name ? choice.name : 'Pilih atau letakkan berkas di sini'}
                </span>
                <Input
                    key={inputKey}
                    id={id}
                    type="file"
                    accept={accept}
                    disabled={disabled}
                    className="h-11 py-2 md:h-9 md:py-1"
                    onChange={(event) => {
                        const next = event.target.files?.[0] ?? null;
                        setChoice(next ? { name: next.name, key: inputKey } : undefined);
                        onFileChange(next);
                    }}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy(id, hint, error)}
                />
            </div>
            <Hint id={id}>{hint}</Hint>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
