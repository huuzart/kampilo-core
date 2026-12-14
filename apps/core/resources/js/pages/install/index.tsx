import { Head, Link, useForm } from '@inertiajs/react';
import { FieldError, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { KeyRound, LockKeyhole, ShieldCheck } from 'lucide-react';
import OnboardingLayout from '@/components/onboarding/onboarding-layout';

type InstallationState =
    | 'locked'
    | 'prepared'
    | 'expired'
    | 'interrupted'
    | 'installed'
    | 'unavailable';

type Props = {
    installation: { state: InstallationState; expiresAt?: string | null };
    status?: string;
};

const states: Record<
    InstallationState,
    { label: string; title: string; description: string; next: string }
> = {
    prepared: {
        label: 'Lokaal voorbereid',
        title: 'Je Core veilig inrichten',
        description:
            'De lokale voorbereiding is beschikbaar. Bewijs eerst bezit van de installatie met het eenmalige bootstrapgeheim.',
        next: 'Het eerste account beheert de installatie. Toegang tot een organisatie wordt afzonderlijk toegekend.',
    },
    locked: {
        label: 'Vergrendeld',
        title: 'Installatie is nog niet geopend',
        description:
            'De installer is standaard gesloten. Een lokaal voorbereide bootstrap is nodig voordat je een eerste account kunt maken.',
        next: 'Laat de installatiebeheerder de CLI-voorbereiding op het bevestigde doel uitvoeren en het eenmalige geheim veilig aanleveren.',
    },
    expired: {
        label: 'Voorbereiding verlopen',
        title: 'Nieuwe lokale voorbereiding nodig',
        description:
            'Het tijdvenster voor deze bootstrap is verlopen. Er kan nu geen eerste account worden aangemaakt.',
        next: 'Laat de installatiebeheerder de toestand lokaal controleren en een nieuwe voorbereiding uitvoeren.',
    },
    interrupted: {
        label: 'Herstel nodig',
        title: 'De installatie vraagt een lokale controle',
        description:
            'Een eerdere inrichting is niet veilig afgerond. De webinstaller herinitialiseert deze omgeving niet.',
        next: 'Laat de installatiebeheerder het installatiejournaal en de bestaande toestand controleren vóór hervatten.',
    },
    installed: {
        label: 'Geïnstalleerd',
        title: 'Core is al ingericht',
        description:
            'Deze omgeving heeft een bestaande installatie. Een tweede bootstrap wordt geweigerd, ook als een lokaal lockbestand ontbreekt.',
        next: 'Meld je aan met je bestaande account. Account- en MFA-herstel lopen via de afzonderlijke beveiligingsprocedures.',
    },
    unavailable: {
        label: 'Niet beschikbaar',
        title: 'Installatiecontrole is niet beschikbaar',
        description:
            'De installer kan de toestand van deze omgeving niet veilig vaststellen. Er worden geen installatieacties uitgevoerd.',
        next: 'Laat de installatiebeheerder de lokale configuratie en bereikbaarheid controleren. Je hoeft hier geen credentials opnieuw in te voeren.',
    },
};

function expiryLabel(expiresAt?: string | null): string | null {
    if (!expiresAt) return null;
    const date = new Date(expiresAt);
    if (Number.isNaN(date.getTime())) return null;
    return new Intl.DateTimeFormat('nl-BE', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'UTC',
    }).format(date);
}

export default function Installation({ installation, status }: Props) {
    const current = states[installation.state];
    const expiry = expiryLabel(installation.expiresAt);
    const form = useForm({
        bootstrap_secret: '',
        name: '',
        first_name: '',
        address_street: '',
        address_number: '',
        address_postal_code: '',
        address_city: '',
        address_country: '',
        phone: '',
        email: '',
        password: '',
        password_confirmation: '',
    }).dontRemember('bootstrap_secret', 'password', 'password_confirmation');

    return (
        <OnboardingLayout detail="Core · besloten installatie">
            <Head title="Core installeren" />
            <SectionHeading eyebrow="Installatiebeheer" title={current.title}>
                <p>{current.description}</p>
            </SectionHeading>
            <div className="flex flex-wrap items-center gap-3">
                <StatusPill>{current.label}</StatusPill>
                {installation.state === 'prepared' && expiry && (
                    <p className="text-sm text-muted-foreground">
                        Voorbereiding geldig tot {expiry} UTC.
                    </p>
                )}
            </div>
            <div className="flex items-start gap-3 rounded-lg border border-border bg-muted p-4">
                <ShieldCheck
                    className="mt-0.5 size-5 shrink-0 text-primary-text"
                    aria-hidden="true"
                />
                <p className="text-sm leading-relaxed">{current.next}</p>
            </div>
            {status && (
                <p role="status" className="text-sm leading-relaxed">
                    {status}
                </p>
            )}
            {installation.state === 'prepared' ? (
                <form
                    className="space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/install', {
                            preserveScroll: true,
                            onFinish: () =>
                                form.reset(
                                    'bootstrap_secret',
                                    'password',
                                    'password_confirmation',
                                ),
                        });
                    }}
                >
                    <section
                        aria-labelledby="bootstrap-title"
                        className="space-y-4"
                    >
                        <h2
                            id="bootstrap-title"
                            className="flex items-center gap-2 text-lg font-semibold"
                        >
                            <KeyRound
                                className="size-5 text-primary-text"
                                aria-hidden="true"
                            />
                            Eenmalig bezitbewijs
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="bootstrap-secret">
                                Bootstrapgeheim
                                <span
                                    className="text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="bootstrap-secret"
                                type="password"
                                name="bootstrap_secret"
                                value={form.data.bootstrap_secret}
                                onChange={(event) =>
                                    form.setData(
                                        'bootstrap_secret',
                                        event.target.value,
                                    )
                                }
                                required
                                autoComplete="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                maxLength={256}
                                aria-invalid={!!form.errors.bootstrap_secret}
                                aria-describedby="bootstrap-help bootstrap-error"
                            />
                            <p
                                id="bootstrap-help"
                                className="text-sm leading-relaxed text-muted-foreground"
                            >
                                Plak het geheim uit de lokale voorbereiding. Zet
                                het niet in een URL of bericht. Na elke
                                inzending wordt dit veld leeggemaakt.
                            </p>
                            <FieldError
                                id="bootstrap-error"
                                message={form.errors.bootstrap_secret}
                            />
                        </div>
                    </section>
                    <section
                        aria-labelledby="account-title"
                        className="space-y-4 border-t border-border pt-6"
                    >
                        <h2
                            id="account-title"
                            className="text-lg font-semibold"
                        >
                            Eerste installatiebeheerder
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="install-name">
                                Achternaam
                                <span
                                    className="text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="install-name"
                                name="name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                required
                                maxLength={120}
                                autoComplete="family-name"
                                aria-invalid={!!form.errors.name}
                                aria-describedby="name-error"
                            />
                            <FieldError
                                id="name-error"
                                message={form.errors.name}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Alle persoonsgegevens zijn verplicht. Het adres is
                            onderdeel van je eigen accountprofiel.
                        </p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {(
                                [
                                    {
                                        key: 'first_name',
                                        label: 'Voornaam',
                                        autoComplete: 'given-name',
                                        max: 120,
                                    },
                                    {
                                        key: 'phone',
                                        label: 'Telefoonnummer',
                                        autoComplete: 'tel',
                                        max: 40,
                                    },
                                    {
                                        key: 'address_street',
                                        label: 'Straat',
                                        autoComplete: 'address-line1',
                                        max: 160,
                                    },
                                    {
                                        key: 'address_number',
                                        label: 'Huisnummer en bus',
                                        autoComplete: 'address-line2',
                                        max: 30,
                                    },
                                    {
                                        key: 'address_postal_code',
                                        label: 'Postcode',
                                        autoComplete: 'postal-code',
                                        max: 30,
                                    },
                                    {
                                        key: 'address_city',
                                        label: 'Plaats',
                                        autoComplete: 'address-level2',
                                        max: 120,
                                    },
                                    {
                                        key: 'address_country',
                                        label: 'Land',
                                        autoComplete: 'country-name',
                                        max: 80,
                                    },
                                ] as const
                            ).map((field) => (
                                <div
                                    key={field.key}
                                    className="grid content-start gap-2"
                                >
                                    <Label htmlFor={'install-' + field.key}>
                                        {field.label}
                                        <span
                                            className="text-destructive"
                                            aria-hidden="true"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id={'install-' + field.key}
                                        name={field.key}
                                        type={
                                            field.key === 'phone'
                                                ? 'tel'
                                                : 'text'
                                        }
                                        value={form.data[field.key]}
                                        onChange={(event) =>
                                            form.setData(
                                                field.key,
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={field.max}
                                        autoComplete={field.autoComplete}
                                        aria-invalid={!!form.errors[field.key]}
                                        aria-describedby={field.key + '-error'}
                                    />
                                    <FieldError
                                        id={field.key + '-error'}
                                        message={form.errors[field.key]}
                                    />
                                </div>
                            ))}
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="install-email">
                                E-mailadres
                                <span
                                    className="text-destructive"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="install-email"
                                type="email"
                                name="email"
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                                required
                                maxLength={254}
                                autoComplete="email"
                                aria-invalid={!!form.errors.email}
                                aria-describedby="email-error"
                            />
                            <FieldError
                                id="email-error"
                                message={form.errors.email}
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid content-start gap-2">
                                <Label htmlFor="install-password">
                                    Wachtwoord
                                    <span
                                        className="text-destructive"
                                        aria-hidden="true"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="install-password"
                                    type="password"
                                    name="password"
                                    value={form.data.password}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    minLength={12}
                                    autoComplete="new-password"
                                    aria-invalid={!!form.errors.password}
                                    aria-describedby="password-help password-error"
                                />
                                <p
                                    id="password-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Minimaal 12 tekens. Gebruik gerust een
                                    wachtwoordmanager.
                                </p>
                                <FieldError
                                    id="password-error"
                                    message={form.errors.password}
                                />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="install-password-confirmation">
                                    Herhaal wachtwoord
                                    <span
                                        className="text-destructive"
                                        aria-hidden="true"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="install-password-confirmation"
                                    type="password"
                                    name="password_confirmation"
                                    value={form.data.password_confirmation}
                                    onChange={(event) =>
                                        form.setData(
                                            'password_confirmation',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    minLength={12}
                                    autoComplete="new-password"
                                    aria-invalid={
                                        !!form.errors.password_confirmation
                                    }
                                    aria-describedby="password-confirmation-error"
                                />
                                <FieldError
                                    id="password-confirmation-error"
                                    message={form.errors.password_confirmation}
                                />
                            </div>
                        </div>
                    </section>
                    <div className="space-y-4 border-t border-border pt-6">
                        <div className="flex items-start gap-3 text-sm leading-relaxed text-muted-foreground">
                            <LockKeyhole
                                className="mt-0.5 size-5 shrink-0"
                                aria-hidden="true"
                            />
                            <p>
                                Na inrichting meld je je aan en stel je MFA in
                                vóór verhoogd beheer. Organisaties, apps en
                                mailbezorging worden niet automatisch ingericht.
                            </p>
                        </div>
                        {form.hasErrors && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                De installatie is niet afgerond. Controleer de
                                aangegeven velden en voer het geheim en de
                                wachtwoorden opnieuw in.
                            </p>
                        )}
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-11 w-full sm:w-auto"
                        >
                            {form.processing
                                ? 'Core inrichten…'
                                : 'Core veilig inrichten'}
                        </Button>
                    </div>
                </form>
            ) : installation.state === 'installed' ? (
                <Button asChild className="min-h-11">
                    <Link href="/login">Naar aanmelden</Link>
                </Button>
            ) : null}
        </OnboardingLayout>
    );
}
