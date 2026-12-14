import type { ComponentProps } from 'react';
import { cn } from '../lib/utils';

type SwitchProps = Omit<
    ComponentProps<'input'>,
    'type' | 'role' | 'checked' | 'onChange'
> & {
    checked: boolean;
    onCheckedChange?: (checked: boolean) => void;
};

/** Native checkbox behaviour with an accessible sliding switch presentation. */
function Switch({
    className,
    checked,
    disabled,
    onCheckedChange,
    ...props
}: SwitchProps) {
    return (
        <span
            data-slot="switch"
            className={cn(
                'relative inline-flex size-11 shrink-0 items-center',
                className,
            )}
        >
            <input
                {...props}
                type="checkbox"
                role="switch"
                checked={checked}
                aria-checked={checked}
                disabled={disabled}
                onChange={(event) => onCheckedChange?.(event.target.checked)}
                className="peer absolute inset-0 z-10 size-full cursor-pointer opacity-0 disabled:cursor-not-allowed"
            />
            <span
                aria-hidden="true"
                data-slot="switch-track"
                className="pointer-events-none relative h-6 w-11 rounded-full border border-input bg-muted-foreground/30 transition-colors peer-checked:border-primary peer-checked:bg-primary peer-focus-visible:outline-2 peer-focus-visible:outline-offset-4 peer-focus-visible:outline-ring peer-disabled:opacity-50 motion-reduce:transition-none"
            />
            <span
                aria-hidden="true"
                data-slot="switch-thumb"
                className="pointer-events-none absolute left-1 size-4 rounded-full bg-card shadow-sm transition-transform peer-checked:translate-x-5 peer-disabled:opacity-50 motion-reduce:transition-none"
            />
        </span>
    );
}

export { Switch };
