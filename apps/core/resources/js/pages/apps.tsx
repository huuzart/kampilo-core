import { ModuleList } from '@kampilo/ui/components/module-overview';
import { LayoutGrid as ListIcon, CirclePause as AttentionIcon, CircleCheck as ReadyIcon } from 'lucide-react';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState, SectionHeading, StatusPill } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@kampilo/ui/components/card';
import { Boxes } from 'lucide-react';

type InstalledApp = {
    id: string;
    name: string;
    activationVersion: number;
    installed: boolean;
    enabled: boolean;
    entitled: boolean;
};

function AppCard({
    app,
    organisationId,
    canManage,
    canManageRights,
}: {
    app: InstalledApp;
    organisationId: string;
    canManage: boolean;
    canManageRights: boolean;
}) {
    const form = useForm({
        enabled: !app.enabled,
        activationVersion: app.activationVersion,
    });
    const grant = useForm({
        permissionsHash: '',
        idempotencyKey: crypto.randomUUID(),
    });
    const [preview, setPreview] = useState<{
        permissions: { key: string; label: string; sensitive: boolean }[];
        permissionsHash: string;
        available: boolean;
    } | null>(null);
    const [previewError, setPreviewError] = useState('');
    const [loadingPreview, setLoadingPreview] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const managementUrl = `/organisations/${organisationId}/apps/${app.id}/management-grant`;

    async function prepareManagement() {
        setLoadingPreview(true);
        setPreviewError('');
        try {
            const response = await fetch(managementUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok)
                throw new Error(
                    'Beheer voorbereiden is niet toegestaan of tijdelijk niet beschikbaar. Controleer je bevoegdheden en de App-status.',
                );
            const result = await response.json();
            setPreview(result);
            grant.setData('permissionsHash', result.permissionsHash);
            setConfirmed(false);
        } catch (error) {
            setPreviewError(
                error instanceof Error
                    ? error.message
                    : 'Voorbereiden mislukt.',
            );
        } finally {
            setLoadingPreview(false);
        }
    }

    return (
        <Card className="min-w-0">
            <CardHeader>
                <div className="flex items-start gap-3">
                    <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-text">
                        <Boxes className="size-6" aria-hidden="true" />
                    </div>
                    <div className="min-w-0">
                        <CardTitle className="text-lg break-words">
                            {app.name}
                        </CardTitle>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-5">
                <dl className="space-y-3 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <dt className="text-muted-foreground">
                            Code op deze installatie
                        </dt>
                        <dd>
                            <StatusPill>
                                {app.installed
                                    ? 'Geïnstalleerd'
                                    : 'Niet geïnstalleerd'}
                            </StatusPill>
                        </dd>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <dt className="text-muted-foreground">Gebruiksrecht</dt>
                        <dd>
                            <StatusPill>
                                {app.entitled
                                    ? 'Beschikbaar'
                                    : 'Niet toegekend'}
                            </StatusPill>
                        </dd>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <dt className="text-muted-foreground">
                            In deze organisatie
                        </dt>
                        <dd>
                            <StatusPill>
                                {app.enabled ? 'Actief' : 'Uitgeschakeld'}
                            </StatusPill>
                        </dd>
                    </div>
                </dl>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Activering verandert alleen deze organisatie.
                    Gebruikersrechten worden afzonderlijk toegekend.
                </p>
                {canManage &&
                    app.installed &&
                    (app.entitled || app.enabled) && (
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.transform(() => ({
                                    enabled: !app.enabled,
                                    activationVersion: app.activationVersion,
                                }));
                                form.post(
                                    `/organisations/${organisationId}/apps/${app.id}`,
                                    { preserveScroll: true },
                                );
                            }}
                        >
                            <Button
                                variant={app.enabled ? 'outline' : 'default'}
                                disabled={form.processing}
                            >
                                {form.processing
                                    ? 'Verwerken…'
                                    : app.enabled
                                      ? 'App uitschakelen'
                                      : 'App activeren'}
                            </Button>
                            {(form.errors.enabled ||
                                form.errors.activationVersion) && (
                                <p
                                    role="alert"
                                    className="mt-3 text-sm text-destructive"
                                >
                                    {form.errors.activationVersion ||
                                        form.errors.enabled}
                                </p>
                            )}
                        </form>
                    )}
                {canManageRights && app.enabled && app.entitled && (
                    <section
                        className="space-y-3 border-t pt-4"
                        aria-label={`Beheerrechten voor ${app.name}`}
                    >
                        <h3 className="font-semibold">App-beheerrechten</h3>
                        <p className="text-sm text-muted-foreground">
                            Een bevoegde rechtenbeheerder kan het eerste
                            App-beheer expliciet aan zichzelf toekennen. Bekijk
                            eerst de exacte rechten. Activeren en licenseren
                            kennen geen rechten toe; volgende App-versies
                            breiden deze toekenning niet automatisch uit.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={prepareManagement}
                            disabled={loadingPreview}
                        >
                            {loadingPreview
                                ? 'Voorbereiden…'
                                : 'Beheerrechten bekijken'}
                        </Button>
                        {previewError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {previewError}
                            </p>
                        )}
                        {preview && (
                            <form
                                className="space-y-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    if (confirmed && preview.available)
                                        grant.post(managementUrl, {
                                            preserveScroll: true,
                                        });
                                }}
                            >
                                <ul className="space-y-2 text-sm">
                                    {preview.permissions.map((permission) => (
                                        <li key={permission.key}>
                                            <strong>{permission.label}</strong>
                                            {permission.sensitive
                                                ? ' · Gevoelig recht'
                                                : ''}
                                            <span className="block text-xs break-all text-muted-foreground">
                                                {permission.key}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                {!preview.available ? (
                                    <p className="text-sm text-muted-foreground">
                                        Het eerste beheer is al ingesteld of er
                                        bestaan delegatierechten. Gebruik
                                        Groepen voor verdere toekenning.
                                        Ingetrokken beheer wordt hier niet
                                        hersteld.
                                    </p>
                                ) : (
                                    <>
                                        <label className="flex items-start gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={confirmed}
                                                onChange={(event) =>
                                                    setConfirmed(
                                                        event.target.checked,
                                                    )
                                                }
                                                className="mt-1 size-4"
                                            />
                                            Ik bevestig deze rechten en hun
                                            delegatie aan mijn account binnen
                                            deze organisatie.
                                        </label>
                                        <Button
                                            disabled={
                                                !confirmed || grant.processing
                                            }
                                        >
                                            {grant.processing
                                                ? 'Toekennen…'
                                                : 'Beheerrechten aan mij toekennen'}
                                        </Button>
                                    </>
                                )}
                                {Object.values(grant.errors).map((error) => (
                                    <p
                                        key={error}
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {error}
                                    </p>
                                ))}
                            </form>
                        )}
                    </section>
                )}{' '}
                {!canManage && (
                    <p className="text-sm text-muted-foreground">
                        Een bevoegde beheerder kan de activering wijzigen.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export default function Apps({
    organisation,
    apps,
    canManage,
    canManageRights,
}: {
    organisation: { id: string; name: string };
    apps: InstalledApp[];
    canManage: boolean;
    canManageRights: boolean;
}) {
    return (
        <>
            <Head title={`Apps · ${organisation.name}`} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <SectionHeading eyebrow={organisation.name} title="Apps">
                    Bekijk de aanwezige software, gebruiksrechten en activering
                    voor deze organisatie. Appcode en upgrades worden via een
                    gecontroleerde samengestelde release geplaatst.
                </SectionHeading>
                {apps.length === 0 ? (
                    <EmptyState title="Een Core zonder businessapps">
                        <p>
                            Op deze installatie is nog geen businessapp
                            aanwezig. De werkruimte en je account blijven
                            beschikbaar.
                        </p>
                        <Link
                            href={`/organisations/${organisation.id}`}
                            className="mt-4 inline-flex min-h-10 items-center font-medium text-primary-text underline underline-offset-4"
                        >
                            Naar de werkruimte
                        </Link>
                    </EmptyState>
                ) : (
                    <ModuleList key={JSON.stringify([organisation.id])} items={apps}
                        label="Apps · op deze pagina"
                        search={{ placeholder: 'Zoek een app', text: (r) => r.name }}
                        all={{ name: 'Apps', icon: ListIcon }}
                        attention={{ name: 'Uitgeschakeld', icon: AttentionIcon, matches: (r) => !r.enabled }}
                        ready={{ name: 'Actief', icon: ReadyIcon, matches: (r) => r.enabled }}>
                        {(pageRows) => (
                            <div className="grid gap-4 lg:grid-cols-2">
                                {pageRows.map((app) => (
                                    <AppCard
                                        key={app.id}
                                        app={app}
                                        organisationId={organisation.id}
                                        canManage={canManage}
                                        canManageRights={canManageRights}
                                    />
                                ))}
                            </div>
                        )}
                    </ModuleList>
                )}
            </div>
        </>
    );
}

Apps.layout = { breadcrumbs: [{ title: 'Organisaties', href: '/dashboard' }] };
