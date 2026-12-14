import { Link } from '@inertiajs/react';
import { StatusPill } from '@kampilo/ui';
import { Input } from '@kampilo/ui/components/input';
import { Label } from '@kampilo/ui/components/label';
import { useId, useState } from 'react';
import { permissionReasons } from './rights-explanation';
import type { EffectivePermission } from './types';

export function EffectiveRights({
    permissions,
    organisationId,
    current = true,
    linkGroups = true,
}: {
    permissions: EffectivePermission[];
    organisationId: string;
    current?: boolean;
    linkGroups?: boolean;
}) {
    const [search, setSearch] = useState('');
    const searchId = useId();
    const visible = permissions.filter((permission) =>
        `${permission.appLabel} ${permission.label} ${permission.sources.map((source) => source.name).join(' ')}`
            .toLocaleLowerCase('nl')
            .includes(search.toLocaleLowerCase('nl')),
    );
    const apps = Object.groupBy(visible, (permission) => permission.appKey);
    function sources(
        permission: EffectivePermission,
        effect: 'ALLOW' | 'DENY',
    ) {
        const matching = permission.sources.filter(
            (source) => (source.effect ?? 'ALLOW') === effect,
        );
        return matching.length ? (
            <ul className="space-y-2">
                {matching.map((group) => (
                    <li key={group.id}>
                        {linkGroups ? (
                            <Link
                                href={`/organisations/${organisationId}/groups/${group.id}#rights`}
                                className="inline-flex min-h-11 items-center text-primary-text underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                {group.name}
                                {group.isProtected ? ' · beschermd' : ''}
                            </Link>
                        ) : (
                            <span>
                                {group.name}
                                {group.isProtected ? ' · beschermd' : ''}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        ) : (
            <span className="text-muted-foreground">Geen</span>
        );
    }
    return (
        <div className="space-y-5">
            <div className="space-y-2">
                <Label htmlFor={searchId}>Zoek een functie, app of groep</Label>
                <Input
                    id={searchId}
                    value={search}
                    maxLength={80}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Bijvoorbeeld lezen of beheerders"
                />
            </div>
            {visible.length === 0 && (
                <p role="status" className="text-sm text-muted-foreground">
                    {permissions.length
                        ? 'Geen rechten gevonden. Pas je zoekopdracht aan.'
                        : 'Nog geen rechten via groepen ingesteld.'}
                </p>
            )}
            {Object.entries(apps).map(([appKey, definitions]) => (
                <section key={appKey} className="space-y-3">
                    <h3 className="text-lg font-bold">
                        {definitions?.[0].appLabel}
                    </h3>
                    <div className="overflow-x-auto rounded-xl border border-border">
                        <table className="w-full min-w-[640px] text-left text-sm">
                            <caption className="sr-only">
                                {definitions?.[0].appLabel}:{' '}
                                {current
                                    ? 'actuele toegang en herkomst'
                                    : 'bewaarde groepsrechten, nog niet bruikbaar'}
                            </caption>
                            <thead className="bg-muted/60 text-muted-foreground">
                                <tr>
                                    <th scope="col" className="p-4">
                                        Functie
                                    </th>
                                    <th scope="col" className="p-4">
                                        {current
                                            ? 'Werkelijke toegang'
                                            : 'Aanmeldtoegang'}
                                    </th>
                                    <th scope="col" className="p-4">
                                        {current
                                            ? 'Toekennende groepen'
                                            : 'Bewaarde toekenningen'}
                                    </th>
                                    <th scope="col" className="p-4">
                                        {current
                                            ? 'Blokkerende groepen'
                                            : 'Bewaarde blokkeringen'}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border bg-card">
                                {definitions?.map((permission) => (
                                    <tr key={permission.key}>
                                        <th
                                            scope="row"
                                            className="max-w-64 p-4 align-top font-medium"
                                        >
                                            {permission.label}
                                            {permission.description && (
                                                <p className="mt-1 text-sm font-normal text-muted-foreground">
                                                    {permission.description}
                                                </p>
                                            )}
                                        </th>
                                        <td className="max-w-64 p-4 align-top">
                                            <StatusPill
                                                tone={
                                                    current &&
                                                    permission.allowed
                                                        ? 'success'
                                                        : current &&
                                                            permission.reason ===
                                                                'explicit_deny'
                                                          ? 'warning'
                                                          : 'neutral'
                                                }
                                            >
                                                {!current
                                                    ? 'Nog niet bruikbaar'
                                                    : permission.allowed
                                                      ? 'Toegestaan'
                                                      : permission.reason ===
                                                          'explicit_deny'
                                                        ? 'Geblokkeerd'
                                                        : 'Geen toegang'}
                                            </StatusPill>
                                            {current && !permission.allowed && (
                                                <p className="mt-2 text-sm text-muted-foreground">
                                                    {permissionReasons[
                                                        permission.reason ?? ''
                                                    ] ??
                                                        'Deze functie is niet toegestaan met de huidige toegang.'}
                                                </p>
                                            )}
                                        </td>
                                        <td className="p-4 align-top">
                                            {sources(permission, 'ALLOW')}
                                        </td>
                                        <td className="p-4 align-top">
                                            {sources(permission, 'DENY')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            ))}
        </div>
    );
}
