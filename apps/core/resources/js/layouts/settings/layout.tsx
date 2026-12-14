import { Link } from '@inertiajs/react';
import { AccountTabs, type AccountTab } from '@kampilo/ui';
import {
    CreditCard,
    LockKeyhole,
    SlidersHorizontal,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
const accountTabs: AccountTab[] = [
    { label: 'Algemene gegevens', href: '/settings/profile', icon: UserRound },
    { label: 'Bank', href: '/settings/bank', icon: CreditCard },
    { label: 'Beveiliging', href: '/settings/security', icon: LockKeyhole },
    { label: 'Rechten', href: '/settings/rights', icon: ShieldCheck },
    {
        label: 'Voorkeuren',
        href: '/settings/preferences',
        icon: SlidersHorizontal,
    },
];
export default function SettingsLayout({ children }: PropsWithChildren) {
    const { currentUrl } = useCurrentUrl();
    return (
        <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:p-8">
            <Link
                href="/dashboard"
                className="inline-flex min-h-11 items-center text-sm font-semibold text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                Terug naar mijn werkruimte
            </Link>
            <header className="space-y-2">
                <p className="text-xs font-semibold tracking-widest text-primary-text uppercase">
                    Jouw Kampilo-account
                </p>
                <h2 className="text-3xl leading-tight font-extrabold tracking-tight">
                    Mijn account
                </h2>
                <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Je persoonlijke gegevens, beveiliging en toegang, duidelijk
                    bij elkaar.
                </p>
            </header>
            <AccountTabs
                items={accountTabs}
                currentPath={currentUrl}
                renderLink={(props) => <Link {...props} />}
            />
            <div className="rounded-lg border border-border bg-card p-5 sm:p-8">
                <section className="max-w-3xl space-y-10">{children}</section>
            </div>
        </div>
    );
}
