import { PageHelp } from '@/components/page-help';
import { KampiloBrand, ReleaseVersion } from '@kampilo/ui';
import type { ReleaseMetadata } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { usePage } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';

const themes: { value: Appearance; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Licht', icon: Sun },
    { value: 'dark', label: 'Donker', icon: Moon },
    { value: 'system', label: 'Systeem', icon: Monitor },
];

export default function OnboardingLayout({
    children,
    detail,
}: {
    children: ReactNode;
    detail: string;
}) {
    const { appearance, updateAppearance } = useAppearance();
    const { release } = usePage<{ release?: ReleaseMetadata }>().props;

    return (
        <div className="min-h-svh bg-background px-4 py-8 text-foreground sm:px-6 sm:py-12">
            <div className="mx-auto w-full max-w-2xl">
                <header className="mb-8 flex flex-wrap items-start justify-between gap-5">
                    <KampiloBrand detail={detail} />
                    <div
                        role="group"
                        aria-label="Kleurthema"
                        className="flex max-w-full flex-wrap gap-1 rounded-lg border border-border bg-card p-1"
                    >
                        {themes.map(({ value, label, icon: Icon }) => (
                            <Button
                                key={value}
                                type="button"
                                variant={
                                    appearance === value ? 'secondary' : 'ghost'
                                }
                                size="sm"
                                className="min-h-11 px-3"
                                aria-pressed={appearance === value}
                                onClick={() => updateAppearance(value)}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                {label}
                            </Button>
                        ))}
                    </div>
                </header>
                <main className="space-y-6 rounded-xl border border-border bg-card p-5 sm:p-8">
                    {children}
                </main>
                <div className="mt-6">
                    <PageHelp />
                </div>
                <footer className="mt-6 space-y-3 text-sm leading-relaxed text-muted-foreground">
                    <p>Besloten omgeving. Publieke registratie staat uit.</p>
                    {release && <ReleaseVersion release={release} />}
                </footer>
            </div>
        </div>
    );
}
