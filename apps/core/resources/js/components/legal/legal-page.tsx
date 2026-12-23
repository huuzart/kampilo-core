import { Head, Link, usePage } from '@inertiajs/react';
import { ContextHelp, KampiloBrand, SectionHeading, type HelpTopic } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { ArrowLeft, Cookie, ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';

export type LegalProps = {
    legal: {
        operator: string;
        address: string | null;
        retention: boolean;
        contact: string | null;
        sessionMinutes: number;
        closeOnExit: boolean;
        rememberDays: number;
        sessionCookie: string;
    };
};

export const legalLink = 'rounded-sm font-semibold text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export function LegalPage({
    title,
    topic,
    children,
}: {
    title: string;
    topic: HelpTopic;
    children: ReactNode;
}) {
    const { component, props: { auth } } = usePage();
    const path = component === 'legal/cookies' ? '/cookies' : '/privacy';

    return (
        <div className="min-h-svh bg-background text-foreground [overflow-wrap:anywhere]">
            <Head title={title} />
            <header className="border-b border-border bg-card">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 p-3 sm:px-5">
                    <KampiloBrand detail="Voor leden en ouders" />
                    <Button asChild variant="outline" className="min-h-11 print:hidden">
                        <Link href={auth?.user ? '/dashboard' : '/login'}>
                            <ArrowLeft aria-hidden="true" />
                            {auth?.user ? 'Dashboard' : 'Aanmelden'}
                        </Link>
                    </Button>
                </div>
            </header>
            <main className="mx-auto grid max-w-5xl grid-cols-1 gap-3 p-3 sm:gap-4 sm:p-5">
                <div className="flex items-start justify-between gap-2">
                    <SectionHeading eyebrow="Voorlopige informatie" title={title} />
                    <ContextHelp topic={topic} compact className="shrink-0 print:hidden" />
                </div>
                <nav aria-label="Privacy en cookies" className="grid grid-cols-2 gap-1 rounded-xl border border-border-strong bg-card p-1 shadow-xs print:hidden">
                    {[
                        { href: '/privacy', label: 'Privacy', icon: ShieldCheck },
                        { href: '/cookies', label: 'Cookies', icon: Cookie },
                    ].map(({ href, label, icon: Icon }) => (
                        <Link
                            key={href}
                            href={href}
                            aria-current={path === href ? 'page' : undefined}
                            className="flex min-h-11 items-center justify-center gap-2 rounded-lg border-b-2 border-transparent text-sm font-semibold hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current=page]:border-primary aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
                        >
                            <Icon className="size-4 shrink-0" aria-hidden="true" />
                            {label}
                        </Link>
                    ))}
                </nav>
                {children}
            </main>
        </div>
    );
}

export function LegalRow({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="grid min-w-0 gap-1 p-3 text-sm leading-relaxed sm:grid-cols-[minmax(0,1fr)_minmax(0,3fr)] sm:gap-4 sm:p-4 sm:text-base">
            <h3 className="font-semibold">{title}</h3>
            <div className="min-w-0 max-w-prose space-y-2">{children}</div>
        </div>
    );
}
