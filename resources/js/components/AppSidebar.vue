<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    CalendarClock,
    Package,
    RefreshCw,
    Server,
    Sun,
    Building2,
    CalendarCheck,
    ChartColumn,
    ClipboardList,
    Clock,
    FileSpreadsheet,
    FileText,
    KeyRound,
    Landmark,
    LayoutGrid,
    Palette,
    Settings,
    ShieldCheck,
    Store,
    Tags,
    TrendingUp,
    UserRoundCog,
    Users,
    Wallet,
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

const counts = computed(() => page.props.counts);

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Today',
        href: '/',
        icon: Sun,
    },
    {
        title: 'Dues',
        href: '/dues',
        icon: LayoutGrid,
        ability: 'billing.view',
    },
    {
        title: 'Renewals',
        href: '/renewals',
        icon: RefreshCw,
        ability: 'billing.view',
        badge: counts.value?.renewals,
    },
    {
        title: 'Dashboard',
        href: '/dashboard',
        icon: ChartColumn,
        ability: 'billing.view',
    },
    {
        title: 'Forecast',
        href: '/forecast',
        icon: TrendingUp,
        ability: 'forecast.view',
    },
    {
        title: 'Cash report',
        href: '/reports/cash',
        icon: FileSpreadsheet,
        ability: 'money.view',
    },
    {
        title: 'Clients',
        href: '/clients',
        icon: Users,
    },
    {
        title: 'Follow-ups',
        href: '/follow-ups',
        icon: CalendarCheck,
        ability: 'notes.manage',
    },
    {
        title: 'Services',
        href: '/services',
        icon: Server,
        ability: 'services.view',
    },
    {
        title: 'Deadlines',
        href: '/deadlines',
        icon: CalendarClock,
        ability: 'services.view',
        badge: counts.value?.deadlines,
    },
    {
        title: 'Monitors',
        href: '/monitors',
        icon: Activity,
        ability: 'services.view',
        badge: counts.value?.monitors,
    },
    {
        title: 'Contracts',
        href: '/contracts',
        icon: FileText,
        ability: 'billing.view',
    },
    {
        title: 'Accounts',
        href: '/accounts',
        icon: Landmark,
        ability: 'money.view',
    },
    {
        title: 'Employees',
        href: '/employees',
        icon: UserRoundCog,
        ability: 'team.manage',
    },
    {
        title: 'Attendance',
        href: '/attendance/sessions',
        icon: Clock,
        ability: 'view-attendance',
    },
    {
        title: 'Payroll',
        href: '/payroll/close',
        icon: Wallet,
        ability: 'view-salaries',
    },
    {
        title: 'Service catalog',
        href: '/catalog',
        icon: Package,
        ability: 'catalog.manage',
    },
    {
        title: 'Suppliers',
        href: '/suppliers',
        icon: Store,
        ability: 'costs.manage',
    },
    {
        title: 'Categories',
        href: '/categories',
        icon: Tags,
        ability: 'costs.manage',
    },
    {
        title: 'Users',
        href: '/users',
        icon: ClipboardList,
        ability: 'users.manage',
    },
    {
        title: 'Offices',
        href: '/offices',
        icon: Building2,
        ability: 'offices.manage',
    },
    {
        title: 'Settings',
        href: '/settings',
        icon: Settings,
        ability: 'settings.manage',
    },
    {
        title: 'Audit log',
        href: '/audit-log',
        icon: ShieldCheck,
        ability: 'audit.view',
    },
    {
        title: 'Vault access log',
        href: '/vault/access-log',
        icon: KeyRound,
        ability: 'vault.audit',
    },
    ...(import.meta.env.DEV
        ? [
              {
                  title: 'UI kit',
                  href: '/dev/ui',
                  icon: Palette,
                  ability: 'settings.manage',
              },
          ]
        : []),
]);

const abilities = computed(() => page.props.auth.user?.abilities ?? {});

const navGroups: Record<string, string> = {
    Today: 'Overview',
    Dues: 'Overview',
    Renewals: 'Overview',
    Dashboard: 'Overview',
    Forecast: 'Overview',
    'Cash report': 'Overview',
    Clients: 'Receivables',
    Services: 'Services',
    Deadlines: 'Services',
    Monitors: 'Services',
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
    mainNavItems.value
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
