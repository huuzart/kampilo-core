import { Link } from '@inertiajs/react';
import { Button } from '@kampilo/ui/components/button';
import { Component, useEffect, useRef, useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import { loadContactExtension } from '@/lib/contact-extensions';
import type {
    ContactExtensionDescriptor,
    ContactExtensionProps,
    ContactExtensionResult,
} from '@/lib/contact-extensions';
import { catalogPanel } from './catalog-fields';

class ExtensionBoundary extends Component<
    { children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };
    static getDerivedStateFromError() {
        return { failed: true };
    }
    render() {
        return this.state.failed ? (
            <p
                role="alert"
                className="rounded-xl border border-destructive/30 p-5"
            >
                Dit app-onderdeel kan niet worden getoond. De contactfiche
                blijft beschikbaar.
            </p>
        ) : (
            this.props.children
        );
    }
}

export function localExtensionUrl(value: string) {
    for (let index = 0; index < value.length; index++) {
        const code = value.charCodeAt(index);
        if (code <= 32 || code === 127 || value[index] === '\\') return false;
    }
    return value.startsWith('/') && !value.startsWith('//');
}

export function validateExtensionResult(
    value: unknown,
    extensionId: string,
    contactId: string,
    organisationId: string,
): ContactExtensionResult {
    if (value === null || typeof value !== 'object' || Array.isArray(value))
        throw new Error('De app gaf geen geldige contactgegevens terug.');
    const data = value as ContactExtensionResult;
    if (
        data.extensionId !== extensionId ||
        data.contactId !== contactId ||
        !data.data ||
        Array.isArray(data.data) ||
        typeof data.data !== 'object' ||
        (data.count !== null &&
            (!Number.isSafeInteger(data.count) || data.count < 0)) ||
        (data.href !== null &&
            (typeof data.href !== 'string' ||
                !localExtensionUrl(data.href) ||
                !data.href.startsWith(`/organisations/${organisationId}/`)))
    )
        throw new Error('De app gaf geen geldige contactgegevens terug.');
    return data;
}

export function CatalogExtension({
    descriptor,
    contactId,
    organisationId,
    epoch,
    onUnavailable,
}: {
    descriptor: ContactExtensionDescriptor;
    contactId: string;
    organisationId: string;
    epoch: number;
    onUnavailable: (id: string) => void;
}) {
    const [loaded, setLoaded] = useState<{
        data: ContactExtensionResult;
        view: ComponentType<ContactExtensionProps>;
        scope: string;
    } | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [retry, setRetry] = useState(0);
    const sequence = useRef(0);
    const unavailable = useRef(onUnavailable);
    unavailable.current = onUnavailable;
    const scope = `${organisationId}:${contactId}:${descriptor.id}:${descriptor.dataUrl}:${epoch}:${retry}`;
    useEffect(() => {
        const current = ++sequence.current;
        const controller = new AbortController();
        setLoaded(null);
        setFailure(null);
        async function read() {
            try {
                if (
                    descriptor.dataUrl !==
                    `/organisations/${organisationId}/contacts/${contactId}/extensions/${descriptor.id}`
                )
                    throw new Error(
                        'Dit app-onderdeel heeft geen geldige gegevensbron.',
                    );
                const module = loadContactExtension(descriptor.id);
                if (!module)
                    throw new Error(
                        'Dit app-onderdeel is niet beschikbaar in deze installatie.',
                    );
                const [view, response] = await Promise.all([
                    module,
                    fetch(descriptor.dataUrl, {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        cache: 'no-store',
                        signal: controller.signal,
                    }),
                ]);
                if (current !== sequence.current || controller.signal.aborted)
                    return;
                if (
                    response.status === 403 ||
                    response.status === 404 ||
                    response.status === 401
                ) {
                    unavailable.current(descriptor.id);
                    return;
                }
                if (!response.ok)
                    throw new Error(
                        'De gegevens konden niet worden geladen. Probeer opnieuw.',
                    );
                const data = validateExtensionResult(
                    await response.json(),
                    descriptor.id,
                    contactId,
                    organisationId,
                );
                if (current === sequence.current && !controller.signal.aborted)
                    setLoaded({ data, view: view.default, scope });
            } catch {
                if (current === sequence.current && !controller.signal.aborted)
                    setFailure(
                        'Het app-onderdeel is tijdelijk niet beschikbaar. Controleer je verbinding en probeer opnieuw.',
                    );
            }
        }
        void read();
        return () => {
            sequence.current++;
            controller.abort();
        };
    }, [contactId, organisationId, descriptor.id, descriptor.dataUrl, scope]);
    const active = loaded?.scope === scope ? loaded : null;
    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl font-bold">{descriptor.label}</h2>
                {active?.data.href && (
                    <Button asChild variant="outline">
                        <Link href={active.data.href}>
                            Open overzicht
                            {active.data.count !== null
                                ? ` (${active.data.count})`
                                : ''}
                        </Link>
                    </Button>
                )}
            </div>
            {failure ? (
                <div role="alert" className={`${catalogPanel} space-y-4`}>
                    <p>{failure}</p>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setRetry((value) => value + 1)}
                    >
                        Opnieuw proberen
                    </Button>
                </div>
            ) : !active ? (
                <p
                    role="status"
                    className={`${catalogPanel} text-muted-foreground`}
                >
                    App-gegevens laden…
                </p>
            ) : (
                <ExtensionBoundary key={scope}>
                    <active.view
                        data={active.data.data}
                        contactId={contactId}
                        organisationId={organisationId}
                    />
                </ExtensionBoundary>
            )}
        </div>
    );
}
