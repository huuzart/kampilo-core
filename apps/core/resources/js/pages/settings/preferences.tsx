import { Head, Link } from '@inertiajs/react';
import { EmptyState, WebPushAvailability } from '@kampilo/ui';
import { ChevronRight, Mail } from 'lucide-react';
import AppearanceTabs, { PalettePicker } from '@/components/appearance-tabs';
import { PrivacyLinks } from '@/components/cookie-banner';
import PwaInstallSettings from '@/components/pwa-install-settings';

type Props = {
    organisationPreferences: { id: string; name: string; href: string }[];
    push: {
        available: false;
        enabled: false;
        code: 'WEB_PUSH_NOT_IMPLEMENTED';
    };
};
export default function Preferences({ organisationPreferences }: Props) {
    return (
        <>
            <Head title="Voorkeuren · Mijn account" />
            <h1 className="sr-only">Mijn voorkeuren</h1>
            <div className="space-y-8">
                <section
                    aria-labelledby="appearance-heading"
                    className="space-y-4"
                >
                    <div className="space-y-2">
                        <h2
                            id="appearance-heading"
                            className="text-xl font-semibold"
                        >
                            Weergave
                        </h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Kies licht, donker of de instelling van je apparaat.
                            Je kunt licht en donker met elk palet combineren.
                        </p>
                    </div>
                    <AppearanceTabs aria-label="Kleurthema" />
                    <PalettePicker />
                </section>
                <section aria-labelledby="privacy-heading" className="space-y-2">
                    <h2 id="privacy-heading" className="text-xl font-semibold">Privacy en cookies</h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Bekijk je rechten en bepaal welke voorkeuren deze browser mag onthouden.
                    </p>
                    <PrivacyLinks />
                </section>
                <section
                    aria-labelledby="organisation-preferences-heading"
                    className="space-y-4"
                >
                    <div className="space-y-2">
                        <h2
                            id="organisation-preferences-heading"
                            className="text-xl font-semibold"
                        >
                            Meldingen per organisatie
                        </h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Je inbox en optionele e-mailvoorkeuren hebben een
                            organisatiecontext. Open de juiste organisatie om je
                            voorkeuren voor beschikbare categorieën te bekijken.
                        </p>
                    </div>
                    {organisationPreferences.length === 0 ? (
                        <EmptyState title="Geen meldingsvoorkeuren beschikbaar">
                            Je hebt op dit moment geen organisatietoegang met
                            het benodigde meldingsrecht. Vraag de bevoegde
                            beheerder om toegang.
                        </EmptyState>
                    ) : (
                        <ul className="space-y-3">
                            {organisationPreferences.map((organisation) => (
                                <li key={organisation.id}>
                                    <Link
                                        href={organisation.href}
                                        className="flex min-h-14 items-center gap-3 rounded-lg border border-border p-4 text-sm font-semibold transition-colors hover:border-primary hover:text-primary-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        <Mail
                                            className="size-5 shrink-0 text-primary-text"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 break-words">
                                            {organisation.name}
                                        </span>
                                        <ChevronRight
                                            className="ml-auto size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span className="sr-only">
                                            : meldingsvoorkeuren openen
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Een e-mailvoorkeur vraagt bezorging aan. Ontvangst hangt
                        af van het geconfigureerde en geteste mailtransport.
                    </p>
                </section>
                <PwaInstallSettings />
                <WebPushAvailability />
            </div>
        </>
    );
}
Preferences.layout = {
    breadcrumbs: [
        { title: 'Mijn account', href: '/settings/profile' },
        { title: 'Voorkeuren', href: '/settings/preferences' },
    ],
};
