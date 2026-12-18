import { Head } from '@inertiajs/react';
import { SectionHeading } from '@kampilo/ui';
import { AppLauncherGrid } from '@/components/app-launcher-grid';

type AvailableApp = {
    id: string;
    name: string;
    href: string;
    icon: string;
};
export default function AppLauncher({
    organisation,
    apps,
}: {
    organisation: { id: string; name: string };
    apps: AvailableApp[];
}) {
    return (
        <>
            <Head title={'Apps · ' + organisation.name} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <SectionHeading eyebrow={organisation.name} title="Apps">
                    Alles wat je binnen deze organisatie mag gebruiken, op één
                    plek.
                </SectionHeading>
                <AppLauncherGrid
                    apps={apps.map((app) => ({
                        title: app.name,
                        href: app.href,
                        icon: app.icon,
                    }))}
                />
            </div>
        </>
    );
}
AppLauncher.layout = {
    breadcrumbs: [{ title: 'Mijn organisaties', href: '/organisations' }],
};
