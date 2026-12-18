import { ModuleList } from '@kampilo/ui/components/module-overview';
import { UsersRound as ListIcon, CirclePause as AttentionIcon, CircleCheck as ReadyIcon } from 'lucide-react';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ContextHelp,
    FieldError,
    SectionHeading,
    StatusPill,
} from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { Card, CardContent } from '@kampilo/ui/components/card';
import { helpTopics } from '@/help/topics';

type Kind = 'user' | 'group';
type Subject = {
    id: string;
    label: string;
    kind: Kind;
    enabled: boolean;
    version: number;
};
type App = { id: string; name: string; available: boolean };
type Opening = {
    permission: string;
    label: string | null;
    projectRoles: string | null;
};
type OpeningStatus =
    | 'allowed'
    | 'denied'
    | 'inactive'
    | 'unavailable'
    | 'unregistered'
    | 'missing';

function AccessRow({
    subject,
    app,
    path,
}: {
    subject: Subject;
    app: App;
    path: string;
}) {
    const form = useForm({
        app: app.id,
        kind: subject.kind,
        subject: subject.id,
        enabled: !subject.enabled,
        version: subject.version,
    });
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
                <h2 className="font-medium">{subject.label}</h2>
                <p className="text-sm text-muted-foreground">
                    {subject.enabled
                        ? 'Rechtstreeks toegelaten'
                        : 'Geen rechtstreekse toelating'}
                </p>
            </div>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(path, { preserveScroll: true });
                }}
            >
                <Button
                    type="submit"
                    variant={subject.enabled ? 'outline' : 'default'}
                    disabled={
                        form.processing || (!subject.enabled && !app.available)
                    }
                >
                    {subject.enabled ? 'Toegang intrekken' : 'Toegang geven'}
                </Button>
                <FieldError
                    message={form.errors.version ?? form.errors.subject}
                />
            </form>
        </li>
    );
}

export default function OrganisationAppAccess({
    organisation,
    apps,
    selectedApp,
    kind,
    items,
    next,
    opening,
    focusedSubject,
    openingStatus,
    accessStatus,
}: {
    organisation: { id: string; name: string };
    apps: App[];
    selectedApp: string | null;
    kind: Kind;
    items: Subject[];
    next: string | null;
    opening: Opening | null;
    focusedSubject: string | null;
    openingStatus: OpeningStatus | null;
    accessStatus: 'confirm' | 'granted' | 'revoked' | 'already' | null;
}) {
    const base = `/organisations/${organisation.id}/settings`;
    const path = `${base}/app-access`;
    const selected = apps.find((item) => item.id === selectedApp);
    function url(app: string, subjectKind: Kind, after?: string) {
        const query = new URLSearchParams({ app, kind: subjectKind });
        if (after) query.set('after', after);
        return `${path}?${query}`;
    }
    return (
        <div className="mx-auto flex w-full max-w-5xl flex-col gap-4 p-3 sm:p-5">
            <Head title="App-toegang" />
            <Button className="self-start" variant="ghost" asChild>
                <Link href={base}>Instellingen</Link>
            </Button>
            <div className="flex flex-wrap justify-between gap-3">
                <SectionHeading
                    eyebrow={`${organisation.name} · Gebruikers & groepen`}
                    title="App-toegang"
                />
                <ContextHelp
                    compact
                    topic={helpTopics['organisation-app-access']}
                />
            </div>
            {accessStatus && (
                <p role="status" className="text-sm">
                    {accessStatus === 'confirm'
                        ? 'MFA bevestigd. Controleer de huidige toegang en bevestig hieronder de wijziging.'
                        : accessStatus === 'already'
                          ? 'De gewenste toegang was al ingesteld.'
                          : accessStatus === 'granted'
                            ? 'Rechtstreekse toelating opgeslagen.'
                            : 'Rechtstreekse toelating ingetrokken.'}
                </p>
            )}
            {apps.length === 0 ? (
                <p>
                    Er zijn nog geen geïnstalleerde apps met beheerbare
                    gebruikerstoegang.
                </p>
            ) : (
                <nav aria-label="App kiezen" className="flex flex-wrap gap-2">
                    {apps.map((app) => (
                        <Button
                            key={app.id}
                            variant={
                                app.id === selectedApp ? 'secondary' : 'outline'
                            }
                            asChild
                        >
                            <Link
                                href={url(app.id, kind)}
                                aria-current={
                                    app.id === selectedApp ? 'page' : undefined
                                }
                            >
                                {app.name}
                            </Link>
                        </Button>
                    ))}
                </nav>
            )}
            {selected && (
                <>
                    <nav
                        aria-label="Toegang voor gebruikers of groepen"
                        className="flex flex-wrap gap-2"
                    >
                        <Button
                            variant={kind === 'user' ? 'secondary' : 'ghost'}
                            asChild
                        >
                            <Link
                                href={url(selected.id, 'user')}
                                aria-current={
                                    kind === 'user' ? 'page' : undefined
                                }
                            >
                                Gebruikers
                            </Link>
                        </Button>
                        <Button
                            variant={kind === 'group' ? 'secondary' : 'ghost'}
                            asChild
                        >
                            <Link
                                href={url(selected.id, 'group')}
                                aria-current={
                                    kind === 'group' ? 'page' : undefined
                                }
                            >
                                Groepen
                            </Link>
                        </Button>
                        {!selected.available && (
                            <StatusPill>App niet beschikbaar</StatusPill>
                        )}
                    </nav>
                    {opening && (
                        <div className="space-y-2 text-sm text-muted-foreground">
                            <p>
                                {opening.label
                                    ? 'Recht om te openen: ' + opening.label
                                    : 'Het openingsrecht ' +
                                      opening.permission +
                                      ' is niet geregistreerd. Dit vraagt een installatiecorrectie.'}
                            </p>
                            {opening.projectRoles && (
                                <p>
                                    Voor werk in een project kent een bevoegde
                                    app-beheerder ook een passende rol toe via
                                    Rollen & rechten bij dat project.
                                </p>
                            )}
                            {openingStatus && (
                                <p role="status">
                                    {openingStatus === 'allowed'
                                        ? 'Deze gebruiker kan de app openen.'
                                        : openingStatus === 'denied'
                                          ? 'Een expliciete weigering blokkeert het openingsrecht.'
                                          : openingStatus === 'inactive'
                                            ? 'Deze gebruiker heeft geen actief lidmaatschap.'
                                            : openingStatus === 'unavailable'
                                              ? 'De app is niet beschikbaar voor deze organisatie.'
                                              : openingStatus === 'missing'
                                                ? 'Deze gebruiker heeft nog geen effectieve toegang of voldoet nog niet aan de accountvoorwaarden.'
                                                : 'Het openingsrecht ontbreekt in het register van deze installatie.'}
                                </p>
                            )}
                            {focusedSubject && (
                                <Link
                                    className="underline"
                                    href={url(selected.id, kind)}
                                >
                                    Alle{' '}
                                    {kind === 'user' ? 'gebruikers' : 'groepen'}
                                </Link>
                            )}
                        </div>
                    )}
                    <Card>
                        <CardContent>
                            {items.length > 0 ? (
                                <ModuleList key={JSON.stringify([selected.id, kind, next, focusedSubject])} items={items}
                                    label="Rechtstreekse app-toegang · op deze pagina"
                                    search={{ placeholder: 'Zoek een naam', text: (r) => r.label }}
                                    all={{ name: 'Alle', icon: ListIcon }}
                                    attention={{ name: 'Zonder', icon: AttentionIcon, matches: (r) => !r.enabled }}
                                    ready={{ name: 'Met toegang', icon: ReadyIcon, matches: (r) => r.enabled }}>
                                    {(pageRows) => (
                                        <ul className="divide-y">
                                            {pageRows.map((item) => (
                                                <AccessRow
                                                    key={`${selected.id}:${item.id}:${item.version}`}
                                                    subject={item}
                                                    app={selected}
                                                    path={path}
                                                />
                                            ))}
                                        </ul>
                                    )}
                                </ModuleList>
                            ) : (
                                <p>Er zijn geen kandidaten op deze pagina.</p>
                            )}
                            {next && (
                                <Button variant="outline" asChild>
                                    <Link href={url(selected.id, kind, next)}>
                                        Volgende reeks
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                </>
            )}
        </div>
    );
}
OrganisationAppAccess.layout = {
    breadcrumbs: [{ title: 'Organisaties', href: '/organisations' }],
};
