import { Head, Link, useForm } from '@inertiajs/react';
import { SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Check, ShieldCheck } from 'lucide-react';
import { PrivacyLinks } from '@/components/cookie-banner';
import OnboardingLayout from '@/components/onboarding/onboarding-layout';

type Props = {
    invitation: {
        id: string;
        organisation: { id: string; name: string };
        role: { id: number; name: string };
        expiresAt: string;
    };
    acceptUrl: string;
};

function expiryLabel(value: string): string {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Onbekend';
    return new Intl.DateTimeFormat('nl-BE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'UTC',
    }).format(date);
}

export default function AcceptInvitation({ invitation, acceptUrl }: Props) {
    const form = useForm({});

    return (
        <OnboardingLayout detail="Core · toegang tot een organisatie">
            <Head title="Uitnodiging accepteren" />
            <SectionHeading eyebrow="Uitnodiging" title="Je bent uitgenodigd">
                <p>
                    Controleer de organisatie en de voorgestelde rol voordat je
                    de toegang accepteert.
                </p>
            </SectionHeading>
            <StatusPill>Eenmalige, tijdgebonden toegang</StatusPill>
            <dl className="space-y-5 rounded-lg border border-border bg-muted p-4 sm:p-5">
                <div>
                    <dt className="text-sm text-muted-foreground">
                        Organisatie
                    </dt>
                    <dd className="mt-1 text-xl font-semibold break-words">
                        {invitation.organisation.name}
                    </dd>
                </div>
                <div>
                    <dt className="text-sm text-muted-foreground">
                        Voorgestelde rol
                    </dt>
                    <dd className="mt-1 font-medium break-words">
                        {invitation.role.name}
                    </dd>
                </div>
                <div>
                    <dt className="text-sm text-muted-foreground">
                        Geldig tot
                    </dt>
                    <dd className="mt-1 text-sm">
                        {expiryLabel(invitation.expiresAt)} UTC
                    </dd>
                </div>
            </dl>
            <div className="flex items-start gap-3 text-sm leading-relaxed text-muted-foreground">
                <ShieldCheck
                    className="mt-0.5 size-5 shrink-0"
                    aria-hidden="true"
                />
                <p>
                    Je accepteert met je huidige, geverifieerde account. Het
                    e-mailadres moet overeenkomen met de bedoelde ontvanger. De
                    actuele rechten van de uitnodigende beheerder worden opnieuw
                    gecontroleerd.
                </p>
            </div>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(acceptUrl, { preserveScroll: true });
                }}
                className="space-y-4"
            >
                {form.hasErrors && (
                    <p role="alert" className="text-sm text-destructive">
                        De uitnodiging kon niet worden geaccepteerd. Vraag de
                        organisatiebeheerder de uitnodiging en je toegang te
                        controleren.
                    </p>
                )}
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Bij aanvaarding koppelen we je account aan {invitation.organisation.name}.
                    Vraag de vereniging waarvoor ze je gegevens gebruikt en met wie ze die deelt.
                </p>
                <PrivacyLinks />
                <div className="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="min-h-11"
                    >
                        <Check className="size-4" aria-hidden="true" />
                        {form.processing
                            ? 'Accepteren…'
                            : 'Uitnodiging accepteren'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href="/dashboard">Nu niet</Link>
                    </Button>
                </div>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Deze actie wijzigt alleen je toegang tot de hierboven
                    genoemde organisatie. Toegang tot andere organisaties
                    verandert niet.
                </p>
            </form>
        </OnboardingLayout>
    );
}
