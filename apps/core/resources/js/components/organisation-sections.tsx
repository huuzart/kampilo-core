import { Link, usePage } from '@inertiajs/react';
import type {
    NavigationSection,
    RegisteredNavigation,
} from '@/lib/organisation-navigation';

export function OrganisationSectionLinks({
    navigation,
    active,
}: {
    navigation: RegisteredNavigation[];
    active: NavigationSection;
}) {
    const items = navigation.filter(
        (item) =>
            item.block === active.block &&
            (item.kind === 'section' ||
                (active.block === 'apps' && item.kind === 'app')),
    );
    if (items.length === 0) return null;
    const labels = {
        dashboard: 'Dashboard',
        apps: 'Apps',
        users: 'Connect',
        settings: 'Instellingen',
        notifications: 'Meldingen',
        platform: 'Installatiebeheer',
    };
    return (
        <nav
            aria-label={
                active.block
                    ? labels[active.block] + ' onderdelen'
                    : 'Onderdelen'
            }
            className="min-w-0 border-b border-border bg-card px-4 sm:px-6"
        >
            <ul className="flex min-w-0 gap-2 overflow-x-auto px-1 py-3">
                {items.map((item) => {
                    const selected = item.section === active.section;
                    return (
                        <li key={item.href} className="shrink-0">
                            <Link
                                href={item.href}
                                aria-current={selected ? 'page' : undefined}
                                className={[
                                    'inline-flex min-h-11 items-center whitespace-nowrap rounded-xl border px-4 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                    selected
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-muted-foreground hover:border-primary hover:text-primary-text',
                                ].join(' ')}
                            >
                                {item.title}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

export function OrganisationSections() {
    const { navigation = [], navigationSection } = usePage<{
        navigation?: RegisteredNavigation[];
        navigationSection?: NavigationSection;
    }>().props;
    return navigationSection ? (
        <OrganisationSectionLinks
            navigation={navigation}
            active={navigationSection}
        />
    ) : null;
}
