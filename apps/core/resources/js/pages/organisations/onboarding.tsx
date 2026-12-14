import { Head, Link, useForm } from '@inertiajs/react';
import { SectionHeading, StatusPill } from '@kampilo/ui';
import { MultilineField } from '@kampilo/ui/components/multiline-field';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
export default function OrganisationOnboarding({
    organisation,
    license,
    canUpload,
    managedByControl,
    mfaReady,
}: {
    organisation: { id: string; name: string; status: string };
    profile: Record<string, string | null>;
    license: {
        status: string;
        revision: number;
        apps: string[];
        expires_at: number | null;
        grace_until: number | null;
    } | null;
    canUpload: boolean;
    managedByControl: boolean;
    mfaReady: boolean;
}) {
    const form = useForm({ bundle: '' });
    const [fileError, setFileError] = useState('');
    const [saved, setSaved] = useState(false);
    const readVersion = useRef(0);
    const states: Record<string, string> = {
        active: 'Geldig',
        grace: 'Binnen respijt',
        pending: managedByControl
            ? 'In behandeling via Control'
            : 'Wacht op upload',
        pending_license: 'Wacht op licentie',
        license_blocked: 'Appgebruik geblokkeerd',
        revoked: 'Ingetrokken',
        expired: 'Verlopen',
        invalid: 'Ongeldig',
    };
    const errors = form.errors as Record<string, string>;
    return (
        <>
            <Head title={organisation.name + ' · Aan de slag'} />
            <main className="mx-auto w-full max-w-4xl space-y-7 p-4 sm:p-8">
                <SectionHeading
                    eyebrow="Jouw organisatie"
                    title={organisation.name}
                >
                    {managedByControl
                        ? 'Je omgeving staat klaar. Bescherm je account en bekijk de licentiestatus die Kampilo Control automatisch beheert.'
                        : 'Je omgeving staat klaar. Bescherm eerst je account en upload vervolgens de licentie die je van Kampilo hebt ontvangen.'}
                </SectionHeading>
                <section className="space-y-4 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7">
                    <h2 className="text-xl font-bold">
                        1. Beveilig je account
                    </h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {managedByControl
                            ? 'Voor organisatiebeheer is actuele tweestapsverificatie nodig.'
                            : 'Voor organisatiebeheer en licentieactivering is actuele tweestapsverificatie nodig.'}
                    </p>
                    <StatusPill>
                        {mfaReady
                            ? 'MFA bevestigd'
                            : 'MFA inrichten of opnieuw bevestigen'}
                    </StatusPill>
                    <div>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href="/settings/security">
                                Accountbeveiliging openen
                            </Link>
                        </Button>
                    </div>
                </section>
                <section className="space-y-5 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7">
                    <h2 className="text-xl font-bold">
                        {managedByControl
                            ? '2. Bekijk je licentiestatus'
                            : '2. Activeer je licentie'}
                    </h2>
                    <StatusPill>
                        {license
                            ? (states[license.status] ?? 'Nog niet bevestigd')
                            : managedByControl
                              ? 'Nog niet door Control bevestigd'
                              : 'Nog geen licentie geüpload'}
                    </StatusPill>
                    {managedByControl ? (
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Kampilo Control verzorgt de licentie automatisch.
                            Hier zie je de laatst ontvangen status. Zodra je
                            organisatie en licentie actief zijn, kun je je
                            werkruimte openen.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                Upload het ondertekende licentiebestand. Core
                                controleert de afzender, deze organisatie, de
                                installatie, geldigheid en revisie. Een bestand
                                voor een andere organisatie wordt geweigerd.
                            </p>
                            <form
                                className="space-y-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    setSaved(false);
                                    form.post(
                                        '/organisations/' +
                                            organisation.id +
                                            '/license',
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                readVersion.current++;
                                                form.reset();
                                                form.setDefaults({
                                                    bundle: '',
                                                });
                                                setSaved(true);
                                                setFileError('');
                                            },
                                        },
                                    );
                                }}
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor="license-file">
                                        Licentiebestand (JSON, maximaal 64 KB)
                                    </Label>
                                    <Input
                                        id="license-file"
                                        type="file"
                                        accept=".json,application/json"
                                        disabled={!canUpload || form.processing}
                                        className="min-h-11"
                                        onChange={async (e) => {
                                            const revision =
                                                ++readVersion.current;
                                            const file = e.target.files?.[0];
                                            setSaved(false);
                                            setFileError('');
                                            if (!file) return;
                                            if (file.size > 65536) {
                                                form.setData('bundle', '');
                                                setFileError(
                                                    'Het bestand is groter dan 64 KB.',
                                                );
                                                return;
                                            }
                                            try {
                                                const text = await file.text();
                                                if (
                                                    revision !==
                                                    readVersion.current
                                                )
                                                    return;
                                                form.setData('bundle', text);
                                            } catch {
                                                if (
                                                    revision ===
                                                    readVersion.current
                                                )
                                                    setFileError(
                                                        'Het bestand kon niet worden gelezen.',
                                                    );
                                            }
                                        }}
                                    />
                                    <InputError message={fileError} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="license-content">
                                        Of plak de volledige licentie-inhoud
                                    </Label>
                                    <MultilineField
                                        richText={false}
                                        id="license-content"
                                        rows={7}
                                        value={form.data.bundle}
                                        disabled={!canUpload || form.processing}
                                        onChange={(e) => {
                                            readVersion.current++;
                                            form.setData(
                                                'bundle',
                                                e.target.value,
                                            );
                                            setSaved(false);
                                        }}
                                        maxLength={65536}
                                        aria-invalid={!!errors.bundle}
                                        aria-describedby="license-error"
                                        className="w-full min-w-0 rounded-xl border border-input bg-background p-3 font-mono text-sm break-all focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    />
                                    <div id="license-error">
                                        <InputError message={errors.bundle} />
                                    </div>
                                </div>
                                <InputError message={errors.license} />
                                <InputError message={errors.authorization} />
                                <Button
                                    disabled={
                                        !canUpload ||
                                        form.processing ||
                                        !form.data.bundle
                                    }
                                    className="min-h-11"
                                >
                                    {form.processing
                                        ? 'Controleren…'
                                        : 'Licentie controleren en activeren'}
                                </Button>
                                {!canUpload && (
                                    <p
                                        role="status"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Alleen de bevoegde verantwoordelijke met
                                        actuele MFA kan deze licentie activeren.
                                    </p>
                                )}
                                {saved && (
                                    <p
                                        role="status"
                                        className="text-sm font-semibold"
                                    >
                                        De licentie is gecontroleerd en
                                        opgeslagen.
                                    </p>
                                )}
                            </form>
                        </>
                    )}
                </section>
                <section className="space-y-4 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7">
                    <h2 className="text-xl font-bold">3. Open je werkruimte</h2>
                    <p className="text-sm text-muted-foreground">
                        Apps blijven geblokkeerd zolang de licentie ontbreekt,
                        verlopen of ingetrokken is. Een geldige licentie kent
                        geen rechten voor andere organisaties toe.
                    </p>
                    {organisation.status === 'active' ? (
                        <Button asChild className="min-h-11">
                            <Link href={'/organisations/' + organisation.id}>
                                Werkruimte openen
                            </Link>
                        </Button>
                    ) : (
                        <p role="status" className="text-sm">
                            {states[organisation.status] ??
                                'De omgeving is nog niet vrijgegeven'}
                            . Je account en de gegevens blijven behouden.
                        </p>
                    )}
                </section>
            </main>
        </>
    );
}
OrganisationOnboarding.layout = {
    breadcrumbs: [
        { title: 'Jouw organisaties', href: '/dashboard' },
        { title: 'Aan de slag', href: '#' },
    ],
};
