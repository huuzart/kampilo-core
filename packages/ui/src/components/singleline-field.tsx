import { useId } from 'react';
import type { ComponentProps } from 'react';
import { Input } from './input';
import { Label } from './label';
import { FieldError } from './field-error';

export type SinglelineFieldProps = ComponentProps<'input'> & {
    label?: string;
    description?: string;
    error?: string;
};
export function SinglelineField({
    id,
    label,
    description,
    error,
    ...props
}: SinglelineFieldProps) {
    const generatedId = useId();
    const fieldId = id ?? generatedId;
    const describedBy =
        [
            props['aria-describedby'],
            description && `${fieldId}-help`,
            error && `${fieldId}-error`,
        ]
            .filter(Boolean)
            .join(' ') || undefined;
    return (
        <div data-slot="singleline-field" className="space-y-2">
            {label && <Label htmlFor={fieldId}>{label}</Label>}
            <Input
                {...props}
                id={fieldId}
                aria-invalid={!!error || props['aria-invalid']}
                aria-describedby={describedBy}
            />
            {description && (
                <p
                    id={`${fieldId}-help`}
                    className="text-sm text-muted-foreground"
                >
                    {description}
                </p>
            )}
            <FieldError id={`${fieldId}-error`} message={error} />
        </div>
    );
}
