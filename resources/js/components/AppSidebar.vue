<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    ChartColumn,
    Clock,
    TrendingUp,
    Landmark,
    Store,
    Tags,
    UserRoundCog,
    Wallet,
    FileSpreadsheet,
    ClipboardList,
    FileText,
    LayoutGrid,
    Palette,
    Users,
    Settings,
    ShieldCheck,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import OfficeSwitcher from '@/components/kit/OfficeSwitcher.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { home } from '@/routes';
import { computed, ref, watch } from 'vue';
import type { NavItem } from '@/types';

const page = usePage();

const role = computed(() => page.props.auth.role);

function officeFromUrl(): string | null {
    const query = page.url.split('?')[1];

    return query ? new URLSearchParams(query).get('office') : null;
}

const office = ref<string | null>(officeFromUrl());

// Only money accounts belong to an office, so the switcher is shown on the pages
// that narrow by account: the dashboard (balances, money collected) and the reports.
const showOfficeSwitcher = computed(() =>
    /^\/(dashboard|reports)(\/|\?|$)/.test(page.url),
);

watch(
    () => page.url,
    () => {
        office.value = officeFromUrl();
    },
);

const mainNavItems: NavItem[] = [
    {
        title: 'Triage',
        href: '/',
        icon: LayoutGrid,
    },
    {
        title: 'Dashboard',
        href: '/dashboard',
        icon: ChartColumn,
    },
    {
        title: 'Forecast',
        href: '/forecast',
        icon: TrendingUp,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Cash report',
        href: '/reports/cash',
        icon: FileSpreadsheet,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Clients',
        href: '/clients',
        icon: Users,
    },
    {
        title: 'Contracts',
        href: '/contracts',
        icon: FileText,
    },
    {
        title: 'Accounts',
        href: '/accounts',
        icon: Landmark,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Employees',
        href: '/employees',
        icon: UserRoundCog,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Attendance',
        href: '/attendance/sessions',
        icon: Clock,
        roles: ['owner'] as App.Enums.Role[],
    },
    {
        title: 'Payroll',
        href: '/payroll/close',
        icon: Wallet,
        ability: 'view-salaries',
    },
    {
        title: 'Suppliers',
        href: '/suppliers',
        icon: Store,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Categories',
        href: '/categories',
        icon: Tags,
        roles: ['owner', 'finance'] as App.Enums.Role[],
    },
    {
        title: 'Users',
        href: '/users',
        icon: ClipboardList,
        roles: ['owner'] as App.Enums.Role[],
    },
    {
        title: 'Offices',
        href: '/offices',
        icon: Building2,
        roles: ['owner'] as App.Enums.Role[],
    },
    {
        title: 'Settings',
        href: '/settings',
        icon: Settings,
        roles: ['owner'] as App.Enums.Role[],
    },
    {
        title: 'Audit log',
        href: '/audit-log',
        icon: ShieldCheck,
        roles: ['owner'] as App.Enums.Role[],
    },
    ...(import.meta.env.DEV
        ? [
              {
                  title: 'UI kit',
                  href: '/dev/ui',
                  icon: Palette,
                  roles: ['owner'] as App.Enums.Role[],
              },
          ]
        : []),
];

const abilities = computed(() => page.props.auth.user?.abilities ?? {});

const navGroups: Record<string, string> = {
    Triage: 'Overview',
    Dashboard: 'Overview',
    Forecast: 'Overview',
    'Cash report': 'Overview',
    Clients: 'Receivables',
    Contracts: 'Receivables',
    Accounts: 'Money',
    Suppliers: 'Money',
    Categories: 'Money',
    Employees: 'Team',
    Attendance: 'Team',
    Payroll: 'Team',
    Users: 'Admin',
    Offices: 'Admin',
    Settings: 'Admin',
    'Audit log': 'Admin',
    'UI kit': 'Admin',
};

const visibleMainNavItems = computed(() =>
    mainNavItems
        .map((item) => ({ ...item, group: navGroups[item.title] }))
        .filter(
            (item) =>
                (!item.roles ||
                    (role.value !== null && item.roles.includes(role.value))) &&
                (!item.ability || abilities.value[item.ability] === true),
        ),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="home()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <div v-if="showOfficeSwitcher" class="px-2 py-2">
                <OfficeSwitcher
                    v-model="office"
                    :offices="page.props.offices"
                />
            </div>
            <NavMain :items="visibleMainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
