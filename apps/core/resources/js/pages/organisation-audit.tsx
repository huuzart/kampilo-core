import { Head, Link } from '@inertiajs/react';
import { ContextHelp, SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@kampilo/ui/components/dialog';
import { ModulePanel, ModuleTotals } from '@kampilo/ui/components/module-overview';
import { ChevronLeft, ChevronRight, ListChecks, LockKeyhole, Pencil, Search, SlidersHorizontal } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Organisation = { id: string; name: string };
type Entry = {
    id: string; time_utc: string; actor: string | null; channel: string;
    operation: string; kind: string; outcome: string; occurrences: number;
};
type Details = Entry & { client: string | null; request: string; member: string | null; version?: number | null };
type Result = { page: number; page_size: number; total: number; snapshot: string | null; data: Entry[] };
const empty = { operation: '', from: '', until: '', channel: '', kind: '', outcome: '', actor: '' };
type Filters = typeof empty;
const choices: Record<'channel' | 'kind' | 'outcome', Record<string, string>> = {
    channel: { web: 'Website', api: 'API', job: 'Achtergrondtaak' },
    kind: { mutation: 'Wijziging', read: 'Inzage', output: 'Uitvoer', request: 'Verzoek', review: 'Logboekinzage' },
    outcome: { committed: 'Opgeslagen', released: 'Vrijgegeven', accepted: 'Aanvaard', redirected: 'Doorgestuurd',
        denied: 'Geweigerd', unavailable: 'Onbeschikbaar', throttled: 'Begrensd', invalid: 'Ongeldig', failed: 'Mislukt' },
};
const field = 'min-h-11 w-full min-w-0 max-w-full rounded-lg border border-input bg-card px-3 text-base focus-visible:outline-2 focus-visible:outline-ring';
const focus = 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring';
const describe = (options: Record<string, string>, code: string) => options[code] ?? code;

export default function OrganisationAudit({ organisation }: { organisation: Organisation }) {
    return <Audit key={organisation.id} organisation={organisation} />;
}

function Audit({ organisation }: { organisation: Organisation }) {
    const base = '/organisations/' + organisation.id;
    const endpoint = base + '/audit';
    const [result, setResult] = useState<Result | null>(null);
    const [detail, setDetail] = useState<Details | null>(null);
    const [criteria, setCriteria] = useState(empty);
    const [draft, setDraft] = useState(empty);
    const [operation, setOperation] = useState('');
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [scope, setScope] = useState(0);
    const [busy, setBusy] = useState(true);
    const [error, setError] = useState('');
    const [mfa, setMfa] = useState(false);
    const active = useRef<AbortController | null>(null);
    const trigger = useRef<HTMLButtonElement | null>(null);

    function clear() {
        active.current?.abort();
        setDetail(null);
        setResult(null);
        setFiltersOpen(false);
        setCriteria(empty);
        setDraft(empty);
        setOperation('');
        setScope(0);
        setBusy(false);
        setMfa(false);
    }

    async function fetchEvents(filters: Filters, page = 1, snapshot: string | null = null, event?: string) {
        active.current?.abort();
        const controller = new AbortController();
        active.current = controller;
        setBusy(true);
        setError('');
        setMfa(false);
        if (!event) {
            setResult(null);
            setScope(0);
            setCriteria(filters);
            setOperation(filters.operation);
        }
        try {
            const token = document.cookie.split(';').map(part => part.trim())
                .find(part => part.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length);
            const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
            const response = await fetch(endpoint, {
                method: 'POST', credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: controller.signal, referrerPolicy: 'no-referrer',
                headers: {
                    'Content-Type': 'application/json', Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                },
                body: JSON.stringify(event ? { event } : { ...params, page, ...(snapshot ? { snapshot } : {}) }),
            });
            const payload = await response.json().catch(() => null);
            if (controller.signal.aborted) return;
            if (!response.ok) {
                clear();
                const confirm = response.status === 403 && payload?.code === 'recent_mfa_required';
                setMfa(confirm);
                setError(confirm ? 'Bevestig je identiteit om het logboek te bekijken.'
                    : response.status === 403 ? 'Je hebt geen toegang tot dit logboek.'
                    : response.status === 422 ? 'Controleer de periode en de ingevoerde codes.'
                    : response.status === 404 ? 'Deze selectie is niet meer beschikbaar.'
                    : response.status === 419 ? 'Je sessie is verlopen. Herlaad de pagina.'
                    : 'Het logboek is tijdelijk niet beschikbaar.');
                return;
            }
            if (event) {
                if (payload?.event?.id !== event) throw new Error();
                setDetail(payload.event);
            } else {
                if (!Array.isArray(payload?.data) || payload.page !== page || payload.page_size !== 6) throw new Error();
                setResult(payload);
            }
        } catch {
            if (controller.signal.aborted) return;
            clear();
            setError('Het logboek kon niet worden opgehaald. Probeer het opnieuw.');
        } finally {
            if (!controller.signal.aborted) setBusy(false);
        }
    }

    useEffect(() => {
        const start = window.setTimeout(() => void fetchEvents(empty), 0);
        const conceal = () => {
            window.clearTimeout(start);
            clear();
            setError('Open het logboek opnieuw om je toegang te controleren.');
        };
        window.addEventListener('pagehide', conceal);
        return () => {
            window.clearTimeout(start);
            active.current?.abort();
            window.removeEventListener('pagehide', conceal);
        };
    }, [endpoint]);

    const rows = result?.data ?? [];
    const groups = [rows, rows.filter(row => row.outcome === 'denied'), rows.filter(row => row.kind === 'mutation')];
    const visible = groups[scope];
    const selected = [
        criteria.operation, criteria.from && 'Vanaf ' + criteria.from, criteria.until && 'Tot en met ' + criteria.until,
        criteria.actor && 'Actor ' + criteria.actor, choices.channel[criteria.channel],
        choices.kind[criteria.kind], choices.outcome[criteria.outcome],
    ].filter(Boolean).join(' · ');
    const reset = () => void fetchEvents(empty);
    const offset = result ? (result.page - 1) * result.page_size : 0;

    return (
        <main className="mx-auto grid w-full min-w-0 max-w-5xl grid-cols-1 gap-3 p-3 [overflow-wrap:anywhere] sm:gap-4 sm:p-5 print:hidden">
            <Head title="Auditlogboek" />
            <div className="flex items-start justify-between gap-2">
                <SectionHeading eyebrow={organisation.name} title="Auditlogboek" />
                <ContextHelp compact topic={{
                    title: 'Een gebeurtenis onderzoeken',
                    description: 'Dit logboek toont de geregistreerde handelingen van deze organisatie, met de nieuwste eerst.',
                    steps: [
                        'Zoek op de exacte actiecode of filter op periode, actorcode, kanaal, soort of resultaat.',
                        'De tijden staan in UTC. De totalen beperken de zes regels op de huidige pagina.',
                        'Open een regel voor gegevens. Ook je eigen inzage wordt geregistreerd.',
                    ],
                    access: 'Alleen tenantbeheerders van deze organisatie met een recente extra aanmeldcontrole.',
                }} />
            </div>
            <Link href={base + '/settings'} className={'inline-flex min-h-11 w-fit items-center gap-1 font-medium text-primary-text underline ' + focus}>
                <ChevronLeft className="size-4" aria-hidden="true" />Instellingen
            </Link>
            {error ? (
                <ModulePanel title="Logboek">
                    <div className="grid gap-3 p-3">
                        <p role="alert">{error}</p>
                        {mfa ? <Button asChild><a href={'/settings/mfa/confirm?return_to=' + encodeURIComponent(endpoint)}>Identiteit bevestigen</a></Button>
                            : <Button onClick={reset}>Opnieuw laden</Button>}
                    </div>
                </ModulePanel>
            ) : <>
                <form className="flex min-w-0 flex-wrap items-end gap-2" autoComplete="off"
                    onSubmit={e => { e.preventDefault(); void fetchEvents({ ...criteria, operation: operation.trim() }); }}>
                    <label className="grid min-w-0 flex-1 gap-1 text-sm font-medium">
                        Actiecode
                        <input type="search" value={operation} className={field} maxLength={100} pattern="[a-z][a-z0-9._\-]{1,99}"
                            placeholder="Exacte code" onChange={e => setOperation(e.target.value)} />
                    </label>
                    <Button disabled={busy} type="submit" className="size-11" aria-label="Zoeken"><Search /></Button>
                    <Dialog open={filtersOpen} onOpenChange={open => {
                        if (open) setDraft({ ...criteria, operation: operation.trim() });
                        setFiltersOpen(open);
                    }}>
                        <DialogTrigger asChild><Button disabled={busy} type="button" className="min-h-11" variant="outline"><SlidersHorizontal />Filters</Button></DialogTrigger>
                        <DialogContent className="max-h-[90dvh] min-w-0 overflow-y-auto p-4 sm:p-6">
                            <DialogTitle>Logboek filteren</DialogTitle>
                            <DialogDescription>Periode in UTC, inclusief beide dagen. Lege velden beperken de lijst niet.</DialogDescription>
                            <form autoComplete="off" className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2" onSubmit={e => {
                                e.preventDefault(); e.stopPropagation(); setFiltersOpen(false); void fetchEvents(draft);
                            }}>
                                <label className="grid min-w-0 gap-1">Vanaf<input className={field} type="date" value={draft.from} max={draft.until || undefined}
                                    onChange={e => setDraft({ ...draft, from: e.target.value })} /></label>
                                <label className="grid min-w-0 gap-1">Tot en met<input className={field} type="date" value={draft.until} min={draft.from || undefined}
                                    onChange={e => setDraft({ ...draft, until: e.target.value })} /></label>
                                <label className="grid min-w-0 gap-1 sm:col-span-2">Actorcode
                                    <input className={field} value={draft.actor} maxLength={32} pattern="[a-f0-9]{32}" placeholder="32 tekens uit Gegevens"
                                        onChange={e => setDraft({ ...draft, actor: e.target.value.trim().toLowerCase() })} />
                                </label>
                                {(['channel', 'kind', 'outcome'] as const).map((key, index) => (
                                    <label key={key} className="grid min-w-0 gap-1">{['Kanaal', 'Soort', 'Resultaat'][index]}
                                        <select className={field} value={draft[key]} onChange={e => setDraft({ ...draft, [key]: e.target.value })}>
                                            <option value="">Alles</option>
                                            {Object.entries(choices[key]).map(([code, label]) => <option key={code} value={code}>{label}</option>)}
                                        </select>
                                    </label>
                                ))}
                                <Button type="submit" className="min-h-11 self-end">Toepassen</Button>
                            </form>
                        </DialogContent>
                    </Dialog>
                </form>
                <p className="text-sm font-medium text-muted-foreground">Logregels op deze pagina</p>
                <ModuleTotals label="Logregels op deze pagina" totals={[
                    { label: 'Alle regels', icon: ListChecks, value: result ? rows.length : null, tone: 'primary', selected: scope === 0, onSelect: () => setScope(0) },
                    { label: 'Geweigerd', icon: LockKeyhole, value: result ? groups[1].length : null, tone: 'attention', selected: scope === 1, onSelect: () => setScope(1) },
                    { label: 'Wijzigingen', icon: Pencil, value: result ? groups[2].length : null, tone: 'ready', selected: scope === 2, onSelect: () => setScope(2) },
                ]} />
                {busy && <p role="status">Logboek laden…</p>}
                {result && <>
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span role="status">{selected && selected + ' · '}{visible.length} van {rows.length} op deze pagina</span>
                        {(selected || scope !== 0) && <Button variant="outline" type="button" onClick={reset} disabled={busy}>Toon alles</Button>}
                    </div>
                    <ModulePanel title="Gebeurtenissen" actions={<Button disabled={busy} onClick={() => void fetchEvents(criteria)}>Vernieuwen</Button>}>
                        <nav aria-label="Logboekpagina’s" className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>{rows.length ? (offset + 1) + '–' + (offset + rows.length) : '0'} van {result.total} · UTC</span>
                            <div className="flex gap-2">
                                <Button className="size-11" variant="outline" aria-label="Vorige pagina" disabled={busy || result.page <= 1}
                                    onClick={() => void fetchEvents(criteria, result.page - 1, result.snapshot)}><ChevronLeft /></Button>
                                <Button className="size-11" variant="outline" aria-label="Volgende pagina" disabled={busy || result.page >= 1000 || offset + rows.length >= result.total}
                                    onClick={() => void fetchEvents(criteria, result.page + 1, result.snapshot)}><ChevronRight /></Button>
                            </div>
                        </nav>
                        {visible.length === 0 && <p className="p-3 text-sm">{!selected && !scope ? 'Nog geen gebeurtenissen.' : 'Geen regels voor deze selectie.'}</p>}
                        {visible.map(row => (
                            <button type="button" key={row.id} aria-haspopup="dialog" disabled={busy}
                                className={'grid min-h-11 min-w-0 gap-1 p-3 text-left text-sm hover:bg-muted sm:grid-cols-[1fr_auto] ' + focus}
                                onClick={e => { trigger.current = e.currentTarget; void fetchEvents(criteria, 1, null, row.id); }}>
                                <strong>{row.operation}</strong>
                                <span>{describe(choices.outcome, row.outcome)} · {row.occurrences}×</span>
                                <span>{row.time_utc} · {describe(choices.channel, row.channel)} · {describe(choices.kind, row.kind)}</span>
                                <span>{row.actor ? 'Actor ' + row.actor.slice(0, 8) + '…' : 'Geen actorcode'}</span>
                            </button>
                        ))}
                    </ModulePanel>
                </>}
                <Dialog open={!!detail} onOpenChange={open => { if (!open) setDetail(null); }}>
                    <DialogContent className="max-h-[90dvh] min-w-0 overflow-y-auto p-4 [overflow-wrap:anywhere] sm:p-6"
                        onCloseAutoFocus={e => { e.preventDefault(); trigger.current?.focus(); }}>
                        <DialogTitle>Gegevens</DialogTitle>
                        <DialogDescription>Codes zijn afgeschermd per organisatie.</DialogDescription>
                        {detail && <dl className="grid min-w-0 gap-2 text-sm">
                            {Object.entries({
                                Actie: detail.operation, 'Tijd in UTC': detail.time_utc, Resultaat: describe(choices.outcome, detail.outcome),
                                Soort: describe(choices.kind, detail.kind), Kanaal: describe(choices.channel, detail.channel),
                                Aantal: detail.occurrences, Actorcode: detail.actor, Lidcode: detail.member,
                                Cliëntcode: detail.client, Verzoekcode: detail.request, Versie: detail.version,
                            }).map(([label, value]) => value != null && <div key={label}><dt className="font-semibold">{label}</dt><dd>{value}</dd></div>)}
                        </dl>}
                    </DialogContent>
                </Dialog>
            </>}
        </main>
    );
}
