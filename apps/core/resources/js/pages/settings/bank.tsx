import { Head } from '@inertiajs/react';
import { EmptyState } from '@kampilo/ui';
import { CreditCard } from 'lucide-react';
export default function Bank() {
    return (
        <>
            <Head title="Bank · Mijn account" />
            <h1 className="sr-only">Bank</h1>
            <div className="space-y-5">
                <div className="flex items-start gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                        <CreditCard className="size-5" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 className="text-xl font-semibold">Bankgegevens</h2>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Financiële gegevens horen bij een expliciete
                            organisatie en een duidelijk gebruiksdoel.
                        </p>
                    </div>
                </div>
                <EmptyState title="Nog geen bankfunctie beschikbaar">
                    Bankrekeningbeheer is nog niet gebouwd. Je kunt hier daarom
                    geen rekeningnummer invoeren of opslaan. Zodra deze functie
                    beschikbaar is, bepalen je organisatierechten welke gegevens
                    je kunt bekijken en wijzigen.
                </EmptyState>
            </div>
        </>
    );
}
Bank.layout = {
    breadcrumbs: [
        { title: 'Mijn account', href: '/settings/profile' },
        { title: 'Bank', href: '/settings/bank' },
    ],
};
