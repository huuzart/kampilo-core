import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useId, type HTMLAttributes } from 'react';
import type { Appearance, Palette } from '@/hooks/use-appearance';
import { palettes, useAppearance, usePalette } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Licht' },
        { value: 'dark', icon: Moon, label: 'Donker' },
        { value: 'system', icon: Monitor, label: 'Systeem' },
    ];

    return (
        <div
            className={cn(
                'inline-grid max-w-full grid-cols-3 gap-1 rounded-lg border border-border bg-muted p-1',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    type="button"
                    key={value}
                    aria-pressed={appearance === value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'flex min-h-11 min-w-0 flex-col items-center justify-center rounded-md px-1.5 sm:flex-row sm:px-3.5 py-1.5 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        appearance === value
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-card hover:text-foreground',
                    )}
                >
                    <Icon className="sm:-ml-1 h-4 w-4" aria-hidden="true" />
                    <span className="text-xs sm:ml-1.5 sm:text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}

export function PalettePicker() {
    const { palette, updatePalette, unsaved } = usePalette();
    const group = useId();

    return (
        <fieldset className="min-w-0 space-y-3">
            <legend className="font-semibold">Kleurenpalet</legend>
            <div className="grid gap-2 sm:grid-cols-3">
                {(Object.keys(palettes) as Palette[]).map((id) => (
                    <label key={id} className={cn(
                        'flex min-h-14 min-w-0 cursor-pointer items-center gap-3 rounded-xl border bg-card p-3 text-sm font-semibold sm:flex-wrap sm:gap-2',
                        'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                        palette === id ? 'border-primary ring-1 ring-primary' : 'border-border-strong hover:border-primary',
                    )}>
                        <span className="flex h-7 w-20 shrink-0 overflow-hidden rounded-md sm:mb-1 sm:w-full"
                            data-sample={id} aria-hidden="true">
                            <span className="flex-[2] bg-primary" />
                            <span className="flex-1 bg-ochre" />
                            <span className="flex-1 bg-secondary" />
                        </span>
                        <span className="min-w-0 flex-1">{palettes[id]}</span>
                        <input type="radio" name={group} value={id} checked={palette === id}
                            onChange={() => updatePalette(id)} className="size-4 shrink-0 accent-primary" />
                    </label>
                ))}
            </div>
            <p className="text-sm text-muted-foreground" role="status">
                {unsaved
                    ? 'Je browser blokkeert opslag. Dit palet blijft actief tot je de pagina herlaadt.'
                    : 'Je keuze geldt meteen voor alle schermen van Kampilo Core in deze browser.'}
            </p>
        </fieldset>
    );
}
