import { Head, Link, usePage } from '@inertiajs/react';
import { SectionHeading } from '@kampilo/ui';
import { Button } from '@kampilo/ui/components/button';
import { AppLauncherGrid } from '@/components/app-launcher-grid';
import type { RegisteredNavigation } from '@/lib/organisation-navigation';

export default function Workspace({
    organisation,
}: {
    organisation: { id: string; name: string };
}) {
    const { navigation = [] } = usePage<{
        navigation?: RegisteredNavigation[];
    }>().props;
    const appLinks = navigation.filter((item) => item.kind === 'app');
    const launcher = navigation.find(
        (item) => item.kind === 'block' && item.block === 'apps',
    );
    return (
        <>
            <Head title={'Dashboard · ' + organisation.name} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-3 sm:p-5">
                <SectionHeading eyebrow={organisation.name} title="Dashboard">
                    Welkom terug. Open een app en ga aan de slag in je
                    organisatie.
                </SectionHeading>
                <section aria-labelledby="dashboard-apps" className="space-y-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2
                            id="dashboard-apps"
                            className="text-2xl leading-8 font-bold"
                        >
                            Je apps
                        </h2>
                        {launcher && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={launcher.href}>Alle apps</Link>
                            </Button>
                        )}
                    </div>
                    <AppLauncherGrid apps={appLinks} />
                </section>
            </div>
        </>
    );
}
Workspace.layout = {
    breadcrumbs: [{ title: 'Mijn organisaties', href: '/organisations' }],
};
