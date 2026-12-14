import { Head, useForm } from '@inertiajs/react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { MultilineField } from '@kampilo/ui/components/multiline-field';
import { FileCheck2, KeyRound } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type License = {
    organisation_id: string;
    organisation_name: string;
    revision: number;
    status: 'active' | 'grace' | 'expired' | 'revoked' | 'invalid';
    apps: string[];
    app_scope: 'all_approved' | 'literal' | 'unknown';
    expires_at: number | null;
    grace_until: number | null;
    imported_at: string;
};
const states = {
    active: 'Geldig',
    grace: 'Binnen respijt',
    expired: 'Verlopen',
    revoked: 'Ingetrokken',
    invalid: 'Niet verifieerbaar',
};
function activeAppScope(apps: string[]) {
    return (
        apps.filter((app) => app !== 'kampilo.hello').join(', ') ||
        'Geen aanvullende Apps'
    );
}

function dateLabel(value: string | number | null) {
    if (value === null) return 'Niet ingesteld';
    const date = new Date(
        typeof value === 'number'
            ? value * 1000
            : /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)
              ? value.replace(' ', 'T') + 'Z'
              : value,
    );
    return Number.isNaN(date.getTime())
        ? 'Onbekend tijdstip'
        : new Intl.DateTimeFormat('nl-BE', {
              dateStyle: 'medium',
              timeStyle: 'short',
              timeZone: 'UTC',
          }).format(date) + ' UTC';
}
export default function InstallationLicenses({
    instance_id,
    environment,
    licenses,
    trust_configured,
}: {
    instance_id: string;
    environment: string;
    licenses: License[];
    trust_configured: boolean;
}) {
    const form = useForm({ bundle: '', allow_provisioning: false });
    const [fileError, setFileError] = useState('');
    const [saved, setSaved] = useState(false);
    const fileReadVersion = useRef(0);
    return (
        <>
            <Head title="Licenties" />
            <main className="mx-auto w-full max-w-5xl space-y-7 p-4 sm:p-8">
                <SectionHeading
                    eyebrow="Installatiebeheer"
                    title="Rechten met een duidelijke herkomst"
                >
                    Importeer een ondertekende Control-bundel voor deze
                    installatie. Core controleert de afzender, bestemming,
                    geldigheid en revisie vóór toepassing.
                </SectionHeading>
                <section className="space-y-4 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7">
                    <h2 className="flex items-center gap-2 text-xl font-bold">
                        <KeyRound aria-hidden className="size-5 text-primary" />
                        Deze Core-installatie
                    </h2>
                    <dl className="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">
                                Installatie-ID
                            </dt>
                            <dd className="mt-1 font-mono break-all select-all">
                                {instance_id}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Omgeving</dt>
                            <dd className="mt-1">{environment}</dd>
                        </div>
                    </dl>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Neem deze ID en omgeving over in Control. Een bundel
                        voor een andere installatie wordt geweigerd.
                    </p>
                </section>
                <section
                    aria-labelledby="import-heading"
                    className="space-y-5 rounded-xl border border-border bg-card p-5 shadow-sm sm:p-7"
                >
                    <h2 id="import-heading" className="text-xl font-bold">
                        Ondertekende bundel importeren
                    </h2>
                    <form
                        className="space-y-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            setSaved(false);
                            form.post('/installation/licenses/import', {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setSaved(true);
                                    form.setData({
                                        bundle: '',
                                        allow_provisioning: false,
                                    });
                                    form.setDefaults({
                                        bundle: '',
                                        allow_provisioning: false,
                                    });
                                },
                            });
                        }}
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="license-file">
                                Bundelbestand uit Control
                            </Label>
                            <Input
                                id="license-file"
                                type="file"
                                accept="application/json,.json"
                                className="min-h-11"
                                disabled={form.processing}
                                onChange={async (event) => {
                                    const version = ++fileReadVersion.current;
                                    const file = event.target.files?.[0];
                                    form.setData('bundle', '');
                                    setSaved(false);
                                    setFileError('');
                                    if (!file) return;
                                    if (file.size > 65536) {
                                        setFileError(
                                            'Kies een bundel van maximaal 64 KB.',
                                        );
                                        form.setData('bundle', '');
                                        return;
                                    }
                                    try {
                                        const contents = await file.text();
                                        if (version === fileReadVersion.current)
                                            form.setData('bundle', contents);
                                    } catch {
                                        if (version !== fileReadVersion.current)
                                            return;
                                        form.setData('bundle', '');
                                        setFileError(
                                            'Het bestand kon niet worden gelezen. Kies het opnieuw.',
                                        );
                                    }
                                }}
                            />
                            <InputError message={fileError} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="license-bundle">
                                Ondertekende JSON-bundel *
                            </Label>
                            <MultilineField
                                richText={false}
                                id="license-bundle"
                                value={form.data.bundle}
                                onChange={(event) => {
                                    fileReadVersion.current++;
                                    form.setData('bundle', event.target.value);
                                    setFileError('');
                                    setSaved(false);
                                }}
                                required
                                disabled={form.processing}
                                maxLength={65536}
                                rows={6}
                                spellCheck={false}
                                className="w-full rounded-xl border border-input bg-background p-3 font-mono text-xs leading-relaxed focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                aria-invalid={!!form.errors.bundle}
                                aria-describedby="license-bundle-error"
                            />
                            <div id="license-bundle-error">
                                <InputError message={form.errors.bundle} />
                            </div>
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                Je kunt het bestand kiezen of de JSON hier
                                plakken. De bundel blijft alleen in dit geopende
                                formulier totdat je haar importeert.
                            </p>
                        </div>
                        <label className="flex items-start gap-3 rounded-xl border border-primary/25 bg-primary/5 p-4 text-sm leading-relaxed">
                            <input
                                type="checkbox"
                                checked={form.data.allow_provisioning}
                                disabled={form.processing}
                                onChange={(event) =>
                                    form.setData(
                                        'allow_provisioning',
                                        event.target.checked,
                                    )
                                }
                                className="mt-1 size-4 shrink-0 accent-primary"
                            />
                            <span>
                                <span className="font-semibold">
                                    Ik keur de afzonderlijke organisatieopdracht
                                    goed
                                </span>
                                <br />
                                Alleen wanneer deze bundel een geldige opdracht
                                bevat, mag Core de genoemde nieuwe organisatie
                                aanmaken. De licentie kent geen appactivatie of
                                gebruikersrechten toe. Organisatieaanmaak richt
                                alleen het beperkte initiële beheer in.
                            </span>
                        </label>
                        <InputError message={form.errors.allow_provisioning} />
                        <InputError
                            message={
                                (form.errors as Record<string, string>).license
                            }
                        />
                        {!trust_configured && (
                            <p
                                role="status"
                                className="rounded-xl border border-border bg-muted p-4 text-sm"
                            >
                                Een vertrouwde publieke licentiesleutel is nog
                                niet lokaal ingesteld. Importeren is geblokkeerd
                                totdat de sleutel buiten de repository is
                                geconfigureerd.
                            </p>
                        )}
                        {saved && (
                            <p
                                role="status"
                                className="flex items-center gap-2 rounded-xl bg-accent p-4 text-sm font-semibold text-accent-foreground"
                            >
                                <FileCheck2 aria-hidden className="size-5" />
                                De gecontroleerde bundel is verwerkt.
                            </p>
                        )}
                        <Button
                            disabled={
                                form.processing ||
                                !trust_configured ||
                                !!fileError
                            }
                            className="min-h-11"
                        >
                            {form.processing
                                ? 'Verifiëren en verwerken…'
                                : 'Bundel verifiëren en importeren'}
                        </Button>
                    </form>
                </section>
                <section
                    aria-labelledby="licenses-heading"
                    className="space-y-4"
                >
                    <h2 id="licenses-heading" className="text-2xl font-bold">
                        Lokaal geverifieerde licenties
                    </h2>
                    {licenses.length === 0 ? (
                        <EmptyState title="Nog geen ondertekende licentie geïmporteerd">
                            Uitgifte in Control verandert deze installatie pas
                            na een gecontroleerde import.
                        </EmptyState>
                    ) : (
                        <div className="grid gap-4 lg:grid-cols-2">
                            {licenses.map((license) => (
                                <article
                                    key={license.organisation_id}
                                    className="min-w-0 rounded-xl border border-border bg-card p-5 shadow-sm"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <h3 className="text-lg font-semibold break-words">
                                            {license.organisation_name}
                                        </h3>
                                        <StatusPill
                                            tone={
                                                license.status === 'active'
                                                    ? 'success'
                                                    : 'warning'
                                            }
                                        >
                                            {states[license.status] ??
                                                'Onbekend'}
                                        </StatusPill>
                                    </div>
                                    <p className="mt-2 font-mono text-xs break-all text-muted-foreground">
                                        {license.organisation_id}
                                    </p>
                                    <dl className="mt-4 space-y-2 text-sm">
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Revisie
                                            </dt>
                                            <dd>{license.revision}</dd>
                                        </div>
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Geldig tot
                                            </dt>
                                            <dd>
                                                {dateLabel(license.expires_at)}
                                            </dd>
                                        </div>
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Respijt tot
                                            </dt>
                                            <dd>
                                                {dateLabel(license.grace_until)}
                                            </dd>
                                        </div>
                                        <div className="flex flex-wrap justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Licentiebereik
                                            </dt>
                                            <dd>
                                                {license.app_scope ===
                                                'all_approved'
                                                    ? 'Alle goedgekeurde Apps (all-in)'
                                                    : license.app_scope ===
                                                        'literal'
                                                      ? activeAppScope(
                                                            license.apps,
                                                        )
                                                      : 'Bereik niet verifieerbaar'}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p className="mt-4 text-xs text-muted-foreground">
                                        Appactivatie en gebruikersrechten worden
                                        afzonderlijk beheerd. Geïmporteerd{' '}
                                        {dateLabel(license.imported_at)}.
                                        Geldige gecachte rechten vereisen geen
                                        voortdurend bereikbaar Control.
                                    </p>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
InstallationLicenses.layout = {
    breadcrumbs: [{ title: 'Licenties', href: '/installation/licenses' }],
};
