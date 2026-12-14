import { router } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useId } from 'react';
import type { InputHTMLAttributes, ReactNode } from 'react';

export const catalogPanel =
    'rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7';
export const catalogSelect =
    'min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export function catalogMfaConfirmationUrl(pathname: string) {
    const uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
    const contactPath = new RegExp(
        `^/organisations/${uuid}/contacts(?:/${uuid})?$`,
        'i',
    );
    const base = '/settings/mfa/confirm';
    return contactPath.test(pathname)
        ? `${base}?return_to=${encodeURIComponent(pathname)}`
        : base;
}

export function CatalogField({
    label,
    error,
    ...input
}: InputHTMLAttributes<HTMLInputElement> & {
    label: string;
    error?: string;
}) {
    const id = useId();
    return (
        <div className="min-w-0 space-y-2">
            <Label htmlFor={id}>
                {label}
                {input.required ? ' *' : ''}
            </Label>
            <Input
                {...input}
                id={id}
                className="min-h-11"
                aria-invalid={Boolean(error)}
                aria-describedby={error ? `${id}-error` : undefined}
            />
            {error && (
                <p id={`${id}-error`} className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export function CatalogFeedback({
    errors,
    children,
}: {
    errors: Record<string, string>;
    children?: ReactNode;
}) {
    const messages = [...new Set(Object.values(errors))];
    if (messages.length === 0 && !children) return null;
    const conflict =
        Object.keys(errors).some((key) => /version|conflict/i.test(key)) ||
        messages.some((message) =>
            /versi[eon]|conflict|gewijzigd|intussen aangepast/i.test(message),
        );
    return (
        <div
            role="alert"
            className="space-y-2 rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm"
        >
            {messages.map((message) => (
                <p key={message}>{message}</p>
            ))}
            {errors.mfa && (
                <p>
                    <a
                        href={catalogMfaConfirmationUrl(
                            typeof window === 'undefined'
                                ? ''
                                : window.location.pathname,
                        )}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex min-h-11 items-center font-semibold underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        MFA bevestigen in een nieuw tabblad
                    </a>
                    <span className="block">
                        Keer daarna terug naar dit formulier, controleer je
                        invoer en sla opnieuw op.
                    </span>
                </p>
            )}
            {conflict && (
                <p>
                    Deze gegevens zijn intussen gewijzigd. Je invoer is bewaard.
                    Vergelijk de nieuwste fiche voordat je opnieuw opslaat.
                </p>
            )}
            {children}
        </div>
    );
}

export function CatalogVersion({
    expected,
    current,
    errors,
    latest,
    onUseCurrent,
    changed = false,
}: {
    expected: number | undefined;
    current: number;
    errors: Record<string, string>;
    latest: Record<string, string | null>;
    onUseCurrent: () => void;
    changed?: boolean;
}) {
    const conflict = Object.values(errors).some((message) =>
        /versi[eon]|conflict|gewijzigd|intussen aangepast/i.test(message),
    );
    if (
        expected === undefined ||
        (expected === current && !conflict && !changed)
    )
        return null;
    return (
        <div className="space-y-3 rounded-xl border border-border bg-accent p-4 text-sm">
            <p>
                Vergelijk je invoer met de huidige gegevens. Je invoer blijft
                staan tijdens het vernieuwen.
            </p>
            <Button
                type="button"
                variant="outline"
                className="h-auto min-h-11 max-w-full text-left whitespace-normal"
                onClick={() => router.reload()}
            >
                Huidige gegevens ophalen
            </Button>
            {(expected !== current || changed) && (
                <>
                    <details>
                        <summary className="min-h-11 cursor-pointer py-3 font-semibold">
                            Bekijk de nieuwste gegevens
                        </summary>
                        <dl className="space-y-2">
                            {Object.entries(latest).map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="break-words">
                                        {value || 'Niet ingevuld'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </details>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-auto min-h-11 max-w-full text-left whitespace-normal"
                        onClick={onUseCurrent}
                    >
                        Nieuwe versie gebruiken, mijn invoer behouden
                    </Button>
                    <p>Controleer daarna je formulier en sla het opnieuw op.</p>
                </>
            )}
        </div>
    );
}
