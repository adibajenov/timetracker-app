import { Link, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    LayoutDashboard,
    FolderKanban,
    ChartColumn,
    ListChecks,
    Settings,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain, type NavGroup } from '@/components/nav-main';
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
import { dashboard } from '@/routes';
import { index as activities } from '@/routes/activities';
import { index as people } from '@/routes/people';
import { index as projects } from '@/routes/projects';
import { index as report } from '@/routes/report';
import { index as timesheet } from '@/routes/timesheet';
import { edit as editSettings } from '@/routes/settings';
import type { Auth, NavItem } from '@/types';

const dashboardNavItem: NavItem = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutDashboard,
};

const mainNavItems: NavItem[] = [
    {
        title: 'Timesheet',
        href: timesheet(),
        icon: CalendarClock,
    },
    {
        title: 'Projects',
        href: projects(),
        icon: FolderKanban,
    },
    {
        title: 'Activities',
        href: activities(),
        icon: ListChecks,
    },
];

const peopleNavItem: NavItem = {
    title: 'People',
    href: people(),
    icon: Users,
};

const reportNavItem: NavItem = {
    title: 'Report',
    href: report(),
    icon: ChartColumn,
};

const settingsNavItem: NavItem = {
    title: 'Settings',
    href: editSettings(),
    icon: Settings,
};

export function AppSidebar() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const canManageSettings =
        auth.user.role === 'owner' || auth.user.role === 'admin';

    const isOwner = auth.user.role === 'owner';

    const [timesheetItem, ...others] = mainNavItems;
    const groups: NavGroup[] = [
        {
            label: 'Track',
            items: isOwner
                ? [dashboardNavItem]
                : [dashboardNavItem, timesheetItem],
        },
        {
            label: 'Manage',
            items: [
                ...(canManageSettings || auth.isManager ? [peopleNavItem] : []),
                ...others,
            ],
        },
        { label: 'Analyze', items: [reportNavItem] },
        ...(canManageSettings
            ? [{ label: 'Admin', items: [settingsNavItem] }]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
