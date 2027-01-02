import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';

/** A radio group of native inputs in a fieldset: a visible legend, 44 px rows on phones, the error beside the group. */
export function RadioField({
    id,
    legend,
    value,
    onValueChange,
    options,
    error,
    hint,
    disabled,
    className,
}: {
    id: string;
    legend: string;
    value: string;
    onValueChange: (value: string) => void;
    options: { value: string; label: string }[];
    error?: string;
    hint?: ReactNode;
    disabled?: boolean;
    className?: string;
}) {
    const describedBy = [hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(' ');

    return (
        <fieldset className={cn('grid content-start gap-1', className)} aria-describedby={describedBy || undefined}>
            <legend className="mb-1 text-sm leading-none font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-x-6">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex min-h-[44px] min-w-[44px] cursor-pointer items-center gap-2 text-sm md:pointer-fine:min-h-9"
                    >
                        <input
                            type="radio"
                            name={id}
                            value={option.value}
                            checked={value === option.value}
                            disabled={disabled}
                            onChange={() => onValueChange(option.value)}
                            className="size-4 shrink-0 accent-primary focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </fieldset>
    );
}
