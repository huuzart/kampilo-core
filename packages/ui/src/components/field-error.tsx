import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '../lib/utils';
export function FieldError({
    message,
    className,
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            {...props}
            role={props.role ?? 'alert'}
            className={cn(
                'flex items-start gap-2 text-sm leading-relaxed text-destructive',
                className,
            )}
        >
            <CircleAlert
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>{message}</span>
        </p>
    ) : null;
}
