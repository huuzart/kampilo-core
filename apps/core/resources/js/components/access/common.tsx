import { Head, Link, useForm } from '@inertiajs/react';
import { SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@kampilo/ui/components/dialog';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { useCatalogRecheck } from '@/components/contacts/catalog-recheck';
import type { EmployeeStatus, Organisation } from './types';

export const panel =
    'space-y-5 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7';
export function AccessShell({
    organisation,
    section,
    title,
    children,
    action,
}: {
    organisation: Organisation;
    section: 'employees' | 'groups';
    title: string;
    children: ReactNode;
    action?: ReactNode;
}) {
    return (
        <>
            <Head title={`${title} · ${organisation.name}`} />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-5">
                    <SectionHeading eyebrow={organisation.name} title={title}>
                        {section === 'employees'
                            ? 'Beheer de gebruikers en hun toegang binnen deze organisatie.'
                            : 'Verdeel toegang met groepen die bij de taken van je team passen.'}
                    </SectionHeading>
                    {action}
                </div>
                {children}
            </div>
        </>
    );
}
export function Status({ status }: { status: EmployeeStatus }) {
    const labels = {
        invited: 'Uitgenodigd',
        active: 'Actief',
        suspended: 'Geschorst',
        archived: 'Gearchiveerd',
    };
    return (
        <StatusPill
            tone={
                status === 'active'
                    ? 'success'
                    : status === 'suspended'
                      ? 'warning'
                      : 'neutral'
            }
        >
            {labels[status]}
        </StatusPill>
    );
}
export function date(value: string | null | undefined) {
    if (!value) return 'Nog niet geregistreerd';
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) return 'Niet beschikbaar';
    return new Intl.DateTimeFormat('nl-BE', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(parsed);
}
export function Errors({ errors }: { errors: Record<string, string> }) {
    return (
        <div aria-live="polite">
            {Object.entries(errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
        </div>
    );
}
export function SecurityNote() {
    return (
        <p className="flex items-start gap-2 rounded-lg bg-accent p-4 text-sm text-accent-foreground">
            <ShieldCheck
                className="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>
                Je kunt het overzicht met je toegekende rechten bekijken.
                Uitnodigen en wijzigingen opslaan vragen een actuele
                MFA-controle.{' '}
                <Link
                    href="/settings/security"
                    className="font-semibold underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    Mijn account beveiligen
                </Link>
            </span>
        </p>
    );
}
export function DetailTabs({
    labels,
    children,
    ids,
}: {
    labels: readonly string[];
    ids?: readonly string[];
    children: (selected: number) => ReactNode;
}) {
    const [selected, setSelected] = useState(() => {
        if (!ids || typeof window === 'undefined') return 0;
        return Math.max(0, ids.indexOf(window.location.hash.slice(1)));
    });
    const id = useId();
    useEffect(() => {
        if (!ids) return;
        const update = () =>
            setSelected(
                Math.max(0, ids.indexOf(window.location.hash.slice(1))),
            );
        window.addEventListener('hashchange', update);
        update();
        return () => window.removeEventListener('hashchange', update);
    }, [ids]);
    function select(index: number) {
        setSelected(index);
        if (ids?.[index])
            window.history.replaceState(
                window.history.state,
                '',
                window.location.pathname +
                    window.location.search +
                    '#' +
                    ids[index],
            );
    }
    function keyboard(event: KeyboardEvent<HTMLButtonElement>, index: number) {
        const next =
            event.key === 'ArrowRight'
                ? (index + 1) % labels.length
                : event.key === 'ArrowLeft'
                  ? (index + labels.length - 1) % labels.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? labels.length - 1
                      : null;
        if (next === null) return;
        event.preventDefault();
        select(next);
        document.getElementById(`${id}-tab-${next}`)?.focus();
    }
    return (
        <div className="space-y-3">
            <div
                role="tablist"
                aria-label="Onderdelen"
                className="flex flex-wrap gap-1 rounded-xl border bg-card p-1"
            >
                {labels.map((label, index) => (
                    <button
                        key={label}
                        id={`${id}-tab-${index}`}
                        type="button"
                        role="tab"
                        aria-selected={selected === index}
                        aria-controls={`${id}-panel-${index}`}
                        tabIndex={selected === index ? 0 : -1}
                        onClick={() => select(index)}
                        onKeyDown={(event) => keyboard(event, index)}
                        className={`min-h-11 min-w-0 flex-auto rounded-lg border-b-2 px-2 py-2 text-sm font-semibold [overflow-wrap:anywhere] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${selected === index ? 'border-primary bg-primary-subtle text-primary-text' : 'border-transparent text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>
            <section
                id={`${id}-panel-${selected}`}
                role="tabpanel"
                aria-labelledby={`${id}-tab-${selected}`}
                tabIndex={0}
                className="space-y-5 focus-visible:outline-2 focus-visible:outline-ring"
            >
                {children(selected)}
            </section>
        </div>
    );
}
export function ConfirmAction({
    label,
    title,
    description,
    url,
    method = 'post',
    payload,
    disabled = false,
    disabledReason,
    destructive = false,
}: {
    label: string;
    title: string;
    description: string;
    url: string;
    method?: 'post' | 'put' | 'patch' | 'delete';
    payload: Record<string, string | number | string[] | null>;
    disabled?: boolean;
    disabledReason?: string;
    destructive?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const { blocked, confirmedRead } = useCatalogRecheck();
    const [openedRead, setOpenedRead] = useState(confirmedRead);
    const [failure, setFailure] = useState<string | null>(null);
    const submitting = useRef(false);
    const mounted = useRef(true);
    const form = useForm({ ...payload, idempotencyKey: crypto.randomUUID() });
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    function fail(message: string, description?: string) {
        toast.error(message, description ? { description } : undefined);
        if (mounted.current) setFailure(message);
    }
    return (
        <div className="space-y-2">
            <Button
                type="button"
                variant={destructive ? 'destructive' : 'outline'}
                className="min-h-11"
                disabled={blocked || disabled || form.processing}
                onClick={() => {
                    if (blocked || disabled || form.processing) return;
                    setOpenedRead(confirmedRead);
                    form.clearErrors();
                    setFailure(null);
                    setOpen(true);
                }}
            >
                {label}
            </Button>
            <Dialog
                open={open && !blocked && openedRead === confirmedRead}
                onOpenChange={(value) => {
                    if (!form.processing) setOpen(value);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <SecurityNote />
                    {disabled && disabledReason && (
                        <p
                            role="alert"
                            className="text-sm text-muted-foreground"
                        >
                            {disabledReason}
                        </p>
                    )}
                    <Errors errors={form.errors} />
                    {failure && (
                        <p role="alert" className="text-sm text-destructive">
                            {failure}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setOpen(false)}
                        >
                            Annuleren
                        </Button>
                        <Button
                            type="button"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={
                                blocked ||
                                disabled ||
                                form.processing ||
                                openedRead !== confirmedRead
                            }
                            onClick={() => {
                                if (
                                    blocked ||
                                    disabled ||
                                    submitting.current ||
                                    openedRead !== confirmedRead
                                )
                                    return;
                                submitting.current = true;
                                setFailure(null);
                                form.transform(() => ({
                                    ...payload,
                                    idempotencyKey: form.data.idempotencyKey,
                                }));
                                form.submit(method, url, {
                                    preserveScroll: true,
                                    onSuccess: (page) => {
                                        if (
                                            page.component ===
                                                'settings/security' ||
                                            page.component === 'auth/login'
                                        ) {
                                            fail(
                                                'De wijziging is niet opgeslagen. Bevestig eerst je MFA of meld je opnieuw aan.',
                                            );
                                            return;
                                        }
                                        toast.success(
                                            'De wijziging is opgeslagen.',
                                        );
                                        if (mounted.current) {
                                            setOpen(false);
                                            form.setData(
                                                'idempotencyKey',
                                                crypto.randomUUID(),
                                            );
                                        }
                                    },
                                    onError: (errors) => {
                                        const description = Object.values(
                                            errors,
                                        )
                                            .filter(
                                                (message): message is string =>
                                                    typeof message ===
                                                        'string' &&
                                                    message.trim().length > 0 &&
                                                    message.length <= 240,
                                            )
                                            .map((message) => message.trim())
                                            .slice(0, 2)
                                            .join('\n');
                                        fail(
                                            'De wijziging kon niet worden opgeslagen. Controleer de gemelde invoerfouten en je actuele toegang.',
                                            description || undefined,
                                        );
                                    },
                                    onNetworkError: () => {
                                        fail(
                                            'De verbinding is onderbroken. De opslag is niet bevestigd. Probeer opnieuw; dezelfde aanvraag wordt veilig herhaald.',
                                        );
                                        return false;
                                    },
                                    onHttpException: (response) => {
                                        fail(
                                            response.status === 401 ||
                                                response.status === 419
                                                ? 'Je sessie is verlopen. Meld je opnieuw aan en controleer de actuele gegevens vóór je de wijziging herhaalt.'
                                                : response.status === 409 ||
                                                    response.status === 412
                                                  ? 'De gegevens zijn intussen gewijzigd. Vernieuw de pagina en controleer de actuele gegevens vóór je opnieuw opslaat.'
                                                  : response.status === 403
                                                    ? 'Deze wijziging is niet toegestaan. Controleer je MFA en je actuele rechten.'
                                                    : 'Het opslaan is niet bevestigd door de server. Probeer opnieuw; dezelfde aanvraag wordt veilig herhaald.',
                                        );
                                        return false;
                                    },
                                    onFinish: () => {
                                        submitting.current = false;
                                    },
                                });
                            }}
                        >
                            {form.processing ? 'Opslaan…' : 'Bevestigen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
