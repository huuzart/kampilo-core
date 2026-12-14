import { Button } from '@kampilo/ui/components/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@kampilo/ui/components/dropdown-menu';
import { ChevronDown } from 'lucide-react';
import { useId } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { catalogSelect } from './catalog-fields';

export type CatalogTab = { id: string; label: string };
export function CatalogTabs({
    tabs,
    selected,
    onSelect,
    children,
}: {
    tabs: CatalogTab[];
    selected: string;
    onSelect: (id: string) => void;
    children: ReactNode;
}) {
    const id = useId();
    const active = tabs.find((tab) => tab.id === selected) ?? tabs[0];
    const first = tabs.slice(0, 4);
    const extra = tabs.slice(4);
    const activeExtra = extra.find((tab) => tab.id === active.id);
    const visible = activeExtra ? [...first, activeExtra] : first;
    function keyboard(event: KeyboardEvent<HTMLButtonElement>, index: number) {
        const next =
            event.key === 'ArrowRight'
                ? (index + 1) % visible.length
                : event.key === 'ArrowLeft'
                  ? (index + visible.length - 1) % visible.length
                  : event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                      ? visible.length - 1
                      : null;
        if (next === null) return;
        event.preventDefault();
        onSelect(visible[next].id);
        document.getElementById(`${id}-${visible[next].id}`)?.focus();
    }
    return (
        <div className="space-y-5">
            <div className="space-y-2 md:hidden">
                <label
                    htmlFor={`${id}-mobile`}
                    className="text-sm font-semibold"
                >
                    Onderdeel van de fiche
                </label>
                <select
                    id={`${id}-mobile`}
                    value={active.id}
                    onChange={(event) => onSelect(event.target.value)}
                    className={catalogSelect}
                >
                    {tabs.map((tab) => (
                        <option key={tab.id} value={tab.id}>
                            {tab.label}
                        </option>
                    ))}
                </select>
            </div>
            <div className="hidden items-center gap-2 border-b border-border pb-3 md:flex">
                <div
                    role="tablist"
                    aria-label="Onderdelen van de contactfiche"
                    className="flex min-w-0 flex-wrap gap-2"
                >
                    {visible.map((tab, index) => (
                        <button
                            type="button"
                            role="tab"
                            key={tab.id}
                            id={`${id}-${tab.id}`}
                            aria-selected={active.id === tab.id}
                            aria-controls={`${id}-panel`}
                            tabIndex={active.id === tab.id ? 0 : -1}
                            onClick={() => onSelect(tab.id)}
                            onKeyDown={(event) => keyboard(event, index)}
                            className={`min-h-11 rounded-xl px-4 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${active.id === tab.id ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-accent hover:text-foreground'}`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>
                {extra.length > 0 && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" className="min-h-11">
                                Meer{' '}
                                <ChevronDown
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            {extra.map((tab) => (
                                <DropdownMenuItem
                                    key={tab.id}
                                    onSelect={() => onSelect(tab.id)}
                                >
                                    {tab.label}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <section
                id={`${id}-panel`}
                role="tabpanel"
                aria-label={active.label}
                tabIndex={0}
                className="space-y-5 focus-visible:outline-2 focus-visible:outline-ring"
            >
                {children}
            </section>
        </div>
    );
}
