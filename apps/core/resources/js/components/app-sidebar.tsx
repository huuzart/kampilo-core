import { resetTrail } from '@/lib/navigation-trail';
import { Link, usePage } from '@inertiajs/react';
import { ReleaseVersion, type ReleaseMetadata } from '@kampilo/ui';
import {
    Bell,
    Boxes,
    Globe,
    LayoutGrid,
    Settings,
    ShieldCheck,
    Users,
    type LucideIcon,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type {
    NavigationSection,
    RegisteredNavigation,
} from '@/lib/organisation-navigation';
import type { NavItem } from '@/types';

const icons: Record<string, LucideIcon> = {
    workspace: LayoutGrid,
    dashboard: LayoutGrid,
    apps: Boxes,
    inbox: Bell,
    domains: Globe,
    employees: Users,
    contacts: Users,
    users: Users,
    settings: Settings,
    rights: ShieldCheck,
};
const footerNavItems: NavItem[] = [];

export function AppSidebar() {
    const {
        release,
        navigation = [],
        organisationContext,
        navigationSection,
    } = usePage<{
        release?: ReleaseMetadata;
        navigation?: RegisteredNavigation[];
        organisationContext?: { id: string; name: string };
        navigationSection?: NavigationSection;
    }>().props;
    const blocks = navigation.filter((item) => item.kind === 'block');
    const main = blocks.filter((item) => item.block !== 'platform');
    const apps = navigation.filter((item) => item.kind === 'app');
    const platform = blocks.filter(
        (item) =>
            item.block === 'platform' &&
            (!organisationContext || item.href !== '/organisations'),
    );
    const appItems = apps.map((item) => ({
        ...item,
        icon: icons[item.icon] ?? Boxes,
        isActive:
            navigationSection?.block === 'apps' &&
            navigationSection.section === item.section,
    }));
    const decorate = (items: RegisteredNavigation[]) =>
        items.map((item) => ({
            ...item,
            icon: icons[item.icon] ?? Boxes,
            isActive:
                item.block !== 'platform'
                    ? navigationSection?.block === item.block
                    : navigationSection?.block === 'platform' &&
                      navigationSection.section === item.section,
        }));
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="px-3 pt-5 pb-6">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={
                                    organisationContext
                                        ? '/organisations/' +
                                          organisationContext.id
                                        : '/organisations'
                                }
                                prefetch
                                onStart={resetTrail}
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                {main.length > 0 && (
                    <NavMain items={decorate(main)} label="Deze organisatie" />
                )}
                {appItems.length > 0 && (
                    <NavMain items={appItems} label="Apps" prefetch={false} />
                )}
                {platform.length > 0 && (
                    <NavMain
                        items={decorate(platform)}
                        label={
                            organisationContext
                                ? 'Installatiebeheer'
                                : 'Kampilo Core'
                        }
                    />
                )}
            </SidebarContent>
            <SidebarFooter className="gap-3 border-t border-sidebar-border p-3">
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
                {release && (
                    <div className="px-2 pb-2 group-data-[collapsible=icon]:hidden">
                        <ReleaseVersion release={release} />
                    </div>
                )}
            </SidebarFooter>
        </Sidebar>
    );
}
