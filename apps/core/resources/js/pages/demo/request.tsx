import { PrivacyLinks } from '@/components/cookie-banner';
import { Head, Link, useForm } from '@inertiajs/react';
import { ContextHelp } from '@kampilo/ui';
import { helpTopics } from '@/help/topics';
import { ArrowRight, Heart, Layers, ShieldCheck } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

export default function DemoRequest({
    demoAccepted = false,
    testEnvironment = true,
}: {
    demoAccepted?: boolean;
    testEnvironment?: boolean;
}) {
    const form = useForm({
        request_id: crypto.randomUUID(),
        name: '',
        organisation: '',
        email: '',
        phone: '',
        website: '',
    });
    return (
        <>
            <Head title="Kampilo bouwt op jullie processen en noden" />
            <div className="min-h-screen bg-background text-foreground">
                <header className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-7">
                    <Link href="/" className="flex items-center gap-3">
                        <AppLogoIcon className="size-11" />
                        <span className="text-xl font-extrabold">Kampilo</span>
                    </Link>
                    <Button asChild variant="outline">
                        <Link href="/login">Aanmelden</Link>
                    </Button>
                </header>
                <main className="mx-auto grid max-w-6xl gap-12 px-5 py-10 lg:grid-cols-2 lg:py-20">
                    <section className="space-y-7">
                        <span className="inline-flex rounded-full bg-accent px-4 py-2 text-sm font-semibold text-accent-foreground">
                            Voor verenigingen en de mensen die ze dragen
                        </span>
                        <h1 className="text-4xl leading-tight font-extrabold tracking-tight sm:text-5xl">
                            Jullie werking als vertrekpunt.
                            <br />
                            <span className="text-primary">
                                Meer tijd voor mensen.
                            </span>
                        </h1>
                        <p className="max-w-xl text-lg leading-relaxed text-muted-foreground">
                            Je vereniging draait op betrokken mensen. Hun tijd
                            is kostbaar. Kampilo bouwt op jullie processen en
                            noden, met één doel: een vlottere dagelijkse werking
                            en meer ruimte voor wat jullie samen willen
                            bereiken.
                        </p>
                        <div className="grid gap-4">
                            {[
                                {
                                    icon: Heart,
                                    title: 'Vertrek van wat jullie nodig hebben',
                                    text: 'Waar verliezen jullie tijd? Wat loopt al goed? Samen brengen we jullie werking in kaart en kiezen we wat eerst aandacht verdient.',
                                },
                                {
                                    icon: ShieldCheck,
                                    title: 'Verbind de stappen in jullie werking',
                                    text: 'Van een eerste contact tot de opvolging: we bekijken het hele proces. Wie doet wat, welke informatie is nodig en waar ontstaat dubbel werk?',
                                },
                                {
                                    icon: Layers,
                                    title: 'Bouw aan een werking die blijft',
                                    text: 'Vrijwilligers wisselen, jullie vereniging gaat verder. Daarom staan duidelijke afspraken, overdraagbare kennis en haalbare stappen centraal in onze aanpak.',
                                },
                            ].map((item) => (
                                <div className="flex gap-4" key={item.title}>
                                    <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <item.icon className="size-5" />
                                    </div>
                                    <div>
                                        <h2 className="font-bold">
                                            {item.title}
                                        </h2>
                                        <p className="text-sm leading-relaxed text-muted-foreground">
                                            {item.text}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <p className="max-w-xl leading-relaxed text-muted-foreground">
                            Een nieuwe vrijwilliger verwelkomen, een activiteit
                            voorbereiden of taken doorgeven aan een volgend
                            bestuur? Breng jullie praktijk mee naar de demo.
                            Samen bekijken we hoe Kampilo daarop kan aansluiten.
                        </p>
                    </section>
                    <section
                        aria-labelledby="demo-title"
                        className="h-fit rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8"
                    >
                        <h2 id="demo-title" className="text-2xl font-extrabold">
                            Ontdek wat bij jullie werking past
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                            Vertel ons wie je bent. We plannen een kennismaking
                            en demo rond jullie dagelijkse praktijk, vragen en
                            ambities.
                        </p>
                        {demoAccepted ? (
                            <div
                                role="status"
                                className="mt-6 space-y-3 rounded-xl bg-accent p-5 text-accent-foreground"
                            >
                                <h3 className="font-bold">
                                    Je aanvraag is ontvangen.
                                </h3>
                                <p>
                                    Bedankt voor je interesse. We nemen contact
                                    met je op om kennis te maken en jullie demo
                                    af te spreken.
                                </p>
                                <Button asChild variant="outline">
                                    <Link href="/login">
                                        Al toegang? Aanmelden
                                    </Link>
                                </Button>
                            </div>
                        ) : (
                            <form
                                className="mt-6 space-y-5"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/demo-requests', {
                                        preserveScroll: true,
                                    });
                                }}
                            >
                                {(
                                    [
                                        {
                                            key: 'name',
                                            label: 'Je naam',
                                            type: 'text',
                                            auto: 'name',
                                            max: 120,
                                        },
                                        {
                                            key: 'organisation',
                                            label: 'Organisatie',
                                            type: 'text',
                                            auto: 'organization',
                                            max: 120,
                                        },
                                        {
                                            key: 'email',
                                            label: 'E-mailadres',
                                            type: 'email',
                                            auto: 'email',
                                            max: 255,
                                        },
                                        {
                                            key: 'phone',
                                            label: 'Telefoonnummer',
                                            type: 'tel',
                                            auto: 'tel',
                                            max: 40,
                                        },
                                    ] as const
                                ).map((field) => (
                                    <div key={field.key}>
                                        <Label htmlFor={field.key}>
                                            {field.label} *
                                        </Label>
                                        <Input
                                            id={field.key}
                                            type={field.type}
                                            autoComplete={field.auto}
                                            required
                                            maxLength={field.max}
                                            value={form.data[field.key]}
                                            onChange={(e) =>
                                                form.setData(
                                                    field.key,
                                                    e.target.value,
                                                )
                                            }
                                            className="mt-2 min-h-11"
                                            aria-invalid={
                                                !!form.errors[field.key]
                                            }
                                            aria-describedby={
                                                form.errors[field.key]
                                                    ? field.key + '-error'
                                                    : undefined
                                            }
                                        />
                                        <div id={field.key + '-error'}>
                                            <InputError
                                                message={form.errors[field.key]}
                                            />
                                        </div>
                                    </div>
                                ))}
                                <div hidden aria-hidden="true">
                                    <label htmlFor="website">
                                        Laat dit veld leeg
                                    </label>
                                    <input
                                        id="website"
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={form.data.website}
                                        onChange={(e) =>
                                            form.setData(
                                                'website',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <InputError
                                    message={
                                        (form.errors as Record<string, string>)
                                            .request
                                    }
                                />
                                <Button
                                    disabled={form.processing}
                                    className="min-h-11 w-full"
                                >
                                    {form.processing
                                        ? 'Aanvraag versturen…'
                                        : 'Demo aanvragen'}
                                    <ArrowRight className="size-4" />
                                </Button>
                                <p className="text-xs leading-relaxed text-muted-foreground">
                                    We gebruiken je gegevens alleen om je
                                    demo-aanvraag op te volgen. Je ontvangt
                                    hierdoor geen nieuwsbrieven.{' '}
                                    <a className="underline underline-offset-4" href="/privacy" target="_blank" rel="noopener noreferrer">
                                        Lees hoe we je gegevens gebruiken (nieuw tabblad).
                                    </a>
                                </p>
                            </form>
                        )}
                        <div className="mt-6">
                            <ContextHelp topic={helpTopics['demo/request']} />
                        </div>
                    </section>
                </main>
                <footer className="mx-auto max-w-6xl px-5 py-8 text-sm text-muted-foreground">
                    Kampilo 2 · In ontwikkeling
                    {testEnvironment ? ' · Testomgeving' : ''}. In de demo
                    bespreken we wat al kan en wat nog openstaat. Heb je al
                    toegang?{' '}
                    <Link
                        href="/login"
                        className="underline underline-offset-4"
                    >
                        Meld aan bij jouw werkplek.
                    </Link>
                    <PrivacyLinks />
                </footer>
            </div>
        </>
    );
}
