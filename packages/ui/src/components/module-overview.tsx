import { ChevronLeft, ChevronRight, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';

const tones = {
    primary: 'border-primary/50 bg-primary-subtle text-primary-text',
    attention: 'border-warning/65 bg-ochre-subtle text-warning-text',
    ready: 'border-success/55 bg-accent text-success-text',
};

type Total = {
    label: string;
    value: number | null;
    icon: LucideIcon;
    tone: keyof typeof tones;
    onSelect: () => void;
    selected?: boolean;
    dialog?: boolean;
};

/** Count only the supplied scope. Unknown values never masquerade as zero. */
export function ModuleTotals({ label, totals }: { label: string; totals: Total[] }) {
    return (
        <div role="group" aria-label={label} className={'grid min-w-0 gap-1.5 sm:gap-3 print:hidden ' + (totals.length === 2 ? 'grid-cols-2' : 'grid-cols-3')}>
            {totals.map(({ label: name, value, icon: Icon, tone, onSelect, selected, dialog }) => (
                <button key={name} type="button" onClick={onSelect}
                    aria-pressed={selected} aria-haspopup={dialog ? 'dialog' : undefined}
                    aria-label={name + ' · ' + (value ?? 'onbekend')}
                    className={'flex min-h-[4.5rem] min-w-0 items-center gap-1 rounded-xl border p-2 text-left transition hover:brightness-95 dark:hover:brightness-110 focus-visible:outline-2 focus-visible:outline-ring aria-pressed:ring-2 aria-pressed:ring-current aria-pressed:ring-inset focus-visible:outline-offset-2 sm:min-h-16 sm:gap-3 sm:p-4 ' + tones[tone]}>
                    <Icon className="hidden size-6 shrink-0 sm:block" aria-hidden="true" />
                    <span className="grid min-w-0 flex-1 gap-1">
                        <strong className="text-xl leading-none tabular-nums sm:text-2xl">{value ?? '—'}</strong>
                        <span className="text-xs leading-tight font-semibold [overflow-wrap:anywhere] sm:text-sm">{name}</span>
                    </span>
                    <ChevronRight className="hidden size-4 shrink-0 min-[390px]:block" aria-hidden="true" />
                </button>
            ))}
        </div>
    );
}

export function ModuleTasks({ label, tasks }: {
    label: string;
    tasks: { label: string; icon: LucideIcon; active: boolean; select: () => void }[];
}) {
    return (
        <div role="group" aria-label={label} className="flex min-w-0 rounded-xl border border-border-strong bg-card p-1 shadow-xs print:hidden">
            {tasks.map(({ label: name, icon: Icon, active, select }) => (
                <button type="button" key={name} aria-pressed={active} onClick={select}
                    className="flex min-h-11 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-lg border-b-2 border-transparent p-1 text-xs font-semibold [overflow-wrap:anywhere] hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground aria-pressed:shadow-xs sm:flex-row sm:gap-2 sm:text-sm">
                    <Icon aria-hidden="true" className="size-4 shrink-0" />{name}
                </button>
            ))}
        </div>
    );
}

/** Shared frame for a task's results, actions and pagination. */
export function ModulePanel({ title, actions, children, level = 2 }: {
    title: string; actions?: ReactNode; children: ReactNode; level?: 2 | 3;
}) {
    const Heading = level === 3 ? 'h3' : 'h2';
    return (
        <section aria-label={title} className="min-w-0 rounded-xl border border-border-strong bg-card shadow-xs">
            <header className="flex min-h-16 flex-wrap items-center justify-between gap-2 rounded-t-xl border-b bg-muted px-3 py-2">
                <Heading className="min-w-0 text-base font-bold [overflow-wrap:anywhere]">{title}</Heading>
                {actions && <div className="flex min-w-0 flex-wrap items-center gap-2">{actions}</div>}
            </header>
            <div className="grid min-w-0 grid-cols-1 divide-y [&>nav]:px-3 [&>nav]:py-1">{children}</div>
        </section>
    );
}

/** Client-side pages for an already authorised list. Keep selection in the parent. */
export function ModulePages<T>({ items, label, size = 6, children }: {
    items: T[]; label: string; size?: number; children: (rows: T[]) => ReactNode;
}) {
    const [page, setPage] = useState(0);
    const last = Math.max(0, Math.ceil(items.length / size) - 1);
    const current = Math.min(page, last);
    const offset = current * size;
    const nav = last > 0 && (
        <nav className="flex flex-wrap items-center justify-between gap-2 text-sm print:hidden" aria-label={label}>
            <span aria-live="polite" className="tabular-nums">{offset + 1}–{Math.min(offset + size, items.length)} van {items.length}</span>
            <div className="flex gap-2">
                {[false, true].map((forward) => {
                    const Icon = forward ? ChevronRight : ChevronLeft;
                    const name = forward ? 'Volgende' : 'Vorige';
                    return <button type="button" key={name} className="flex min-h-11 min-w-11 items-center justify-center rounded-lg border bg-card hover:bg-muted disabled:opacity-40"
                        aria-label={name + ' · ' + label} disabled={current === (forward ? last : 0)}
                        onClick={() => setPage(current + (forward ? 1 : -1))}><Icon className="size-4" aria-hidden="true" /></button>;
                })}
            </div>
        </nav>
    );
    return <>{nav}{children(items.slice(offset, offset + size))}</>;
}

/** A local drill-down never claims to count records outside the current page. */
export function ModuleList<T>({ label, all, attention, ready, items, children, size = 6, search, panel, controls, summary, resetFilters, filterKey, totalCount = items.length }: {
    label: string;
    all: { name: string; icon: LucideIcon };
    panel?: { title: string; actions?: ReactNode };
    controls?: ReactNode;
    summary?: string;
    resetFilters?: () => void;
    filterKey?: string;
    /** Original number of rows on this page before any external filters. */
    totalCount?: number;
    search?: { placeholder: string; label?: string; text: (item: T) => string };
    attention: { name: string; icon: LucideIcon; matches: (item: T) => boolean };
    ready: { name: string; icon: LucideIcon; matches: (item: T) => boolean };
    items: T[];
    children: (rows: T[]) => ReactNode;
    size?: number;
}) {
    const [scope, setScope] = useState(0);
    const [query, setQuery] = useState('');
    const term = query.trim().toLocaleLowerCase('nl');
    const matches = search && term
        ? items.filter((item) => search.text(item).toLocaleLowerCase('nl').includes(term))
        : items;
    const groups = [
        { ...all, rows: matches, tone: 'primary' },
        { ...attention, rows: matches.filter(attention.matches), tone: 'attention' },
        { ...ready, rows: matches.filter(ready.matches), tone: 'ready' },
    ] as const;
    const selected = groups[scope];
    const visible = selected.rows;
    const reset = () => { setScope(0); setQuery(''); resetFilters?.(); };
    const results = visible.length === 0 ? (
        <div role="status" className="rounded-xl bg-card p-4 text-sm">
            Geen resultaten voor ‘{selected.name}’.
            <button className="ml-2 min-h-11 font-semibold text-primary-text underline" type="button" onClick={reset}>Toon alles</button>
        </div>
    ) : (
        <ModulePages key={JSON.stringify([scope, term, filterKey])} items={visible} size={size} label={label + ' · ' + selected.name}>
            {children}
        </ModulePages>
    );

    return (
        <div className="grid min-w-0 grid-cols-1 gap-2 sm:gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-medium text-muted-foreground">{label}</p>
                <div className="flex min-w-0 flex-wrap items-center gap-2 max-sm:w-full">
                    {search && <input type="search" className="min-h-11 min-w-0 flex-1 rounded-lg border border-input bg-card px-3 text-base sm:w-72 sm:flex-none sm:text-sm"
                        placeholder={search.placeholder} aria-label={(search.label ?? search.placeholder) + ' · ' + label}
                        value={query} onChange={(event) => setQuery(event.target.value)} />}
                    {controls}
                </div>
            </div>
            <ModuleTotals label={label} totals={groups.map((group, i) => ({
                label: group.name, icon: group.icon, value: group.rows.length,
                tone: group.tone, selected: scope === i, onSelect: () => setScope(i),
            }))} />
            {(term || summary) && <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <span role="status">{summary && summary + ' · '}{visible.length} van {totalCount} gevonden</span>
                {visible.length > 0 && <button type="button" onClick={reset} className="font-semibold text-primary-text underline">Toon alles</button>}
            </div>}
            {panel ? <ModulePanel {...panel}>{results}</ModulePanel> : results}
        </div>
    );
}
