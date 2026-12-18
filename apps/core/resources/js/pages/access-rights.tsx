import { Head, Link } from '@inertiajs/react';
import { SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { ShieldCheck } from 'lucide-react';
import { EffectiveRights } from '@/components/access/effective-rights';
import type { EffectivePermission } from '@/components/access/types';

type PermissionDecision = Omit<EffectivePermission, 'key' | 'appLabel'> & {
    permission: string;
    appLabel?: string;
};

export default function AccessRights({
    organisation,
    permissions,
    groupsUrl,
}: {
    organisation: { id: string; name: string };
    permissions: PermissionDecision[];
    groupsUrl: string | null;
}) {
    const explained = permissions.map((permission) => ({
        ...permission,
        key: permission.permission,
        appLabel:
            permission.appLabel ??
            (permission.appKey === 'core' ? 'Kampilo Core' : permission.appKey),
    }));
    return (
        <>
            <Head title={'Mijn rechten · ' + organisation.name} />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-3 sm:p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <SectionHeading
                        eyebrow={organisation.name}
                        title="Mijn effectieve rechten"
                    >
                        Je actuele toegang per functie, met de groepen die
                        toegang toekennen of blokkeren.
                    </SectionHeading>
                    {groupsUrl && (
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={groupsUrl}>
                                <ShieldCheck
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Groepen bekijken
                            </Link>
                        </Button>
                    )}
                </div>
                <EffectiveRights
                    permissions={explained}
                    organisationId={organisation.id}
                    linkGroups={groupsUrl !== null}
                />
                <p className="text-sm text-muted-foreground">
                    Rechten wijzigen doe je in de groep. Dit overzicht is
                    alleen-lezen; iedere handeling controleert je actuele
                    toegang opnieuw.
                </p>
            </div>
        </>
    );
}
AccessRights.layout = {
    breadcrumbs: [{ title: 'Mijn organisaties', href: '/organisations' }],
};
