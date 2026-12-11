import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useOnlineStatus } from '@/hooks/use-online-status';
import type { NavItem } from '@/types';

export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentUrl } = useCurrentUrl();
    const online = useOnlineStatus();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Platform</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const disabled = !online && item.requiresOnline === true;

                    return (
                        <SidebarMenuItem key={item.title}>
                            {disabled ? (
                                <SidebarMenuButton
                                    disabled
                                    aria-disabled="true"
                                    data-test="nav-requires-online"
                                    tooltip={{
                                        children: `${item.title} · Requiere conexión`,
                                    }}
                                >
                                    {item.icon && <item.icon />}
                                    <span>
                                        {item.title} · Requiere conexión
                                    </span>
                                </SidebarMenuButton>
                            ) : (
                                <SidebarMenuButton
                                    asChild
                                    isActive={isCurrentUrl(item.href)}
                                    tooltip={{ children: item.title }}
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            )}
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
