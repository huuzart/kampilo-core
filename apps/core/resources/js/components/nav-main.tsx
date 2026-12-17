import { resetTrail } from '@/lib/navigation-trail';
import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

export function NavMain({
    items,
    label = 'Platform',
    prefetch = true,
}: {
    items: (NavItem & { badge?: number })[];
    label?: string;
    prefetch?: boolean;
}) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu className="gap-2">
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton
                            asChild
                            isActive={item.isActive ?? isCurrentUrl(item.href)}
                            tooltip={{ children: item.title }}
                        >
                            <Link
                                href={item.href}
                                aria-current={
                                    (item.isActive ?? isCurrentUrl(item.href))
                                        ? 'page'
                                        : undefined
                                }
                                prefetch={prefetch}
                                onStart={resetTrail}
                                onClick={() => setOpenMobile(false)}
                            >
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                                {typeof item.badge === 'number' &&
                                    item.badge > 0 && (
                                        <span
                                            className="ml-auto rounded-md bg-primary-subtle px-2 py-0.5 text-xs font-semibold text-primary-text group-data-[collapsible=icon]:hidden"
                                            aria-label={`${item.badge} ongelezen meldingen`}
                                        >
                                            {item.badge > 99
                                                ? '99+'
                                                : item.badge}
                                        </span>
                                    )}
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
