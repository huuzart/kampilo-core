import { Head, Link, useForm } from '@inertiajs/react';
import { SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { ArrowLeft, Building2, ShieldCheck } from 'lucide-react';

export default function CreateOrganisation() {
    const form = useForm(() => ({
        name: '',
        idempotency_key: crypto.randomUUID(),
    })).dontRemember('idempotency_key');

    return (
        <>
            <Head title="Organisatie aanmaken" />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 sm:p-8">
                <div>
                    <Button asChild variant="ghost">
                        <Link href="/dashboard">
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Naar organisaties
                        </Link>
                    </Button>
                </div>
                <SectionHeading
                    eyebrow="Installatiebeheer"
                    title="Een organisatie aanmaken"
                >
                    Maak een nieuwe, afzonderlijke werkruimte binnen deze
                    Core-installatie. Deze actie vraagt een geverifieerd
                    installatiebeheerdersaccount en recente MFA.
                </SectionHeading>
                <div>
                    <StatusPill>Nieuwe organisatie</StatusPill>
                </div>
                <form
                    className="space-y-6 rounded-xl border border-border bg-card p-5 sm:p-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/organisations', { preserveScroll: true });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="organisation-name">
                            Naam van de organisatie
                        </Label>
                        <Input
                            id="organisation-name"
                            name="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            required
                            maxLength={120}
                            autoComplete="off"
                            aria-invalid={!!form.errors.name}
                            aria-describedby="organisation-name-help organisation-name-error"
                        />
                        <p
                            id="organisation-name-help"
                            className="text-sm leading-relaxed text-muted-foreground"
                        >
                            Deze naam verschijnt als zichtbare
                            organisatiecontext in de werkruimte. Maximaal 120
                            tekens.
                        </p>
                        {form.errors.name && (
                            <p
                                id="organisation-name-error"
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {form.errors.name}
                            </p>
                        )}
                    </div>
                    <section
                        aria-labelledby="initial-access-title"
                        className="space-y-3 border-t border-border pt-5"
                    >
                        <h2
                            id="initial-access-title"
                            className="flex items-center gap-2 text-lg font-semibold"
                        >
                            <ShieldCheck
                                className="size-5 text-primary-text"
                                aria-hidden="true"
                            />
                            Beperkte eerste inrichting
                        </h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Je krijgt voor deze nieuwe organisatie een
                            membership met een beperkte Core-beheerdersrol. De
                            rol Lezer is beschikbaar voor latere uitnodigingen.
                        </p>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Core-rechten betreffen apps bekijken/beheren, je
                            meldingen en begrensde uitnodigingen. Businessapps,
                            commerciële rechten en apppermissions worden niet
                            automatisch toegekend. Je krijgt hierdoor geen
                            toegang tot gegevens van andere organisaties.
                        </p>
                    </section>
                    {form.hasErrors && (
                        <p role="alert" className="text-sm text-destructive">
                            De organisatie is niet aangemaakt. Controleer de
                            aangegeven velden. Je invoer blijft behouden voor
                            een nieuwe poging.
                        </p>
                    )}
                    {form.errors.idempotency_key && (
                        <p role="alert" className="text-sm text-destructive">
                            {form.errors.idempotency_key}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-11"
                        >
                            <Building2 className="size-4" aria-hidden="true" />
                            {form.processing
                                ? 'Organisatie aanmaken…'
                                : 'Organisatie aanmaken'}
                        </Button>
                        <Button variant="ghost" asChild>
                            <Link href="/dashboard">Annuleren</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

CreateOrganisation.layout = {
    breadcrumbs: [{ title: 'Organisaties', href: '/dashboard' }],
};
