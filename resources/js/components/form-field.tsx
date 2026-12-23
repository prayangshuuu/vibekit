import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { type ReactNode } from 'react';

interface ControlProps {
    id: string;
    'aria-invalid': true | undefined;
    'aria-describedby': string | undefined;
}

interface FormFieldProps {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    /** Shown at the end of the label's line. */
    aside?: ReactNode;
    children: (control: ControlProps) => ReactNode;
}

/** Links a control to its label, hint and error for sighted and screen reader users alike. */
export function FormField({ id, label, hint, error, aside, children }: FormFieldProps) {
    const describedBy = [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ') || undefined;

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <Label htmlFor={id}>{label}</Label>
                {aside}
            </div>
            {children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': describedBy })}
            {hint && (
                <p id={`${id}-hint`} className="text-muted-foreground text-xs">
                    {hint}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

interface CheckboxGroupProps {
    legend: string;
    options: readonly string[];
    selected: string[];
    onChange: (selected: string[]) => void;
    error?: string;
}

export function CheckboxGroup({ legend, options, selected, onChange, error }: CheckboxGroupProps) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">{legend}</legend>
            {options.map((option) => (
                <label key={option} className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="accent-primary size-4"
                        checked={selected.includes(option)}
                        onChange={() => onChange(selected.includes(option) ? selected.filter((item) => item !== option) : [...selected, option])}
                    />
                    <span className="font-mono text-xs">{option}</span>
                </label>
            ))}
            <InputError message={error} />
        </fieldset>
    );
}
