import { router, usePage } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useEffect, useId, useState } from 'react';
import type { InputHTMLAttributes, ReactNode } from 'react';

export const catalogPanel =
    'min-w-0 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-7';
export const catalogSelect =
    'min-h-11 w-full min-w-0 max-w-full rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export function catalogLocationHeaders(): Record<string, string> {
    const source = new URL(window.location.href);
    const query = new URLSearchParams();
    for (const key of ['search', 'kind', 'status', 'quality', 'cursor', 'returnTo', 'address', 'addressCursor', 'relationCursor']) {
        const value = source.searchParams.get(key);
        if (value) query.set(key, value);
    }
    const location = source.origin + source.pathname + '?' + query.toString();
    return query.size && location.length <= 8192
        ? { 'X-Kampilo-Catalog-Location': location }
        : {};
}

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
    fullRow = false,
    ...input
}: InputHTMLAttributes<HTMLInputElement> & {
    label: string;
    error?: string;
    fullRow?: boolean;
}) {
    const id = useId();
    return (
        <div className={fullRow ? 'col-span-full min-w-0 space-y-2' : 'min-w-0 space-y-2'}>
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

function useCatalogVerification(enabled: boolean) {
    const { component, props } = usePage();
    const until = typeof props.catalogMfaUntil === 'number' ? props.catalogMfaUntil * 1000 : 0;
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        if (!enabled) return;
        const refresh = () => setNow(Date.now());
        refresh();
        const delay = until - Date.now();
        const timer = delay > 0 ? window.setTimeout(refresh, delay + 100) : undefined;
        function onFocus() {
            refresh();
            // The detail page already refreshes all authorisations on focus.
            if (component === 'contacts/catalog-index' && Date.now() >= until) {
                router.reload({ only: ['catalogMfaUntil'] });
            }
        }
        window.addEventListener('focus', onFocus);
        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('focus', onFocus);
        };
    }, [until, component, enabled]);
    return { current: until > now, until };
}

export function CatalogFeedback({
    requireMfa = true,
    errors,
    children,
}: {
    errors: Record<string, string>;
    children?: ReactNode;
    requireMfa?: boolean;
}) {
    const { current, until } = useCatalogVerification(requireMfa);
    const messages = [...new Set(Object.entries(errors)
        .filter(([key]) => key !== 'mfa' || (requireMfa && !current))
        .map(([, message]) => message))];
    if (!requireMfa && messages.length === 0 && !children) return null;
    if (messages.length === 0 && !children && current) {
        return (
            <p role="status" className="text-sm text-muted-foreground">
                {errors.mfa ? 'MFA bevestigd. Controleer je invoer en sla op.' : (
                    <>MFA bevestigd tot {new Intl.DateTimeFormat('nl-BE', {
                        day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit',
                    }).format(until)} in deze sessie.</>
                )}
            </p>
        );
    }
    const conflict =
        Object.keys(errors).some((key) => /version|conflict/i.test(key)) ||
        messages.some((message) =>
            /versi[eon]|conflict|gewijzigd|intussen aangepast/i.test(message),
        );
    return (
        <div
            role={messages.length ? 'alert' : 'status'}
            className={messages.length
                ? 'space-y-2 rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm'
                : 'rounded-xl border p-4 text-sm'}
        >
            {messages.map((message) => (
                <p key={message}>{message}</p>
            ))}
            {requireMfa && !current && (
                <p>
                    {!errors.mfa && <span className="block">Bevestig je identiteit voor je opslaat. Je invoer blijft hier staan.</span>}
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
