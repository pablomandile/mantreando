<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    ChartColumn,
    CircleDashed,
    Flower,
    HandHeart,
    Info,
    Palette,
    ScrollText,
    Star,
    Target,
    Tent,
    Users,
} from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onUnmounted } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import InstallAppButton from '@/components/InstallAppButton.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

// En móvil el menú es un panel superpuesto: al elegir una opción hay que
// cerrarlo a mano. Se engancha a la navegación (y no al click de cada
// Link) para que valga también para el logo y el menú de usuario.
const { setOpenMobile } = useSidebar();
const stopListening = router.on('start', () => setOpenMobile(false));

onUnmounted(() => stopListening());

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: trans('Práctica'),
        href: '/practice',
        icon: Flower,
    },
    {
        title: trans('Mantras'),
        href: '/mantras',
        icon: BookOpen,
    },
    {
        title: trans('Favoritos'),
        href: '/mantras/favorites',
        icon: Star,
    },
    {
        title: trans('Objetivo'),
        href: '/goal',
        icon: Target,
    },
    {
        title: trans('Otras recitaciones'),
        href: '/recitations',
        icon: ScrollText,
    },
    {
        title: trans('Retiro de aproximación'),
        href: '/retreats',
        icon: Tent,
    },
    {
        title: trans('Lista de oración'),
        href: '/prayers',
        icon: HandHeart,
    },
    {
        title: trans('Estadísticas'),
        href: '/stats',
        icon: ChartColumn,
    },
]);

// Atajos a los dos ajustes que se tocan seguido; siguen estando dentro de
// Ajustes, esto solo evita entrar ahí para cambiar el mala o el tema.
const customizationNavItems = computed<NavItem[]>(() => [
    {
        title: trans('Mi mala'),
        href: '/settings/mala',
        icon: CircleDashed,
    },
    {
        title: trans('Apariencia'),
        href: '/settings/appearance',
        icon: Palette,
    },
]);

const aboutNavItems = computed<NavItem[]>(() => [
    {
        title: trans('Acerca de'),
        href: '/about',
        icon: Info,
    },
]);

// Solo el administrador: la ruta igual lo exige (can:admin), esto solo evita
// mostrarle al resto un ítem que le daría 403.
const page = usePage();
const adminNavItems = computed<NavItem[]>(() =>
    page.props.auth?.user?.is_admin
        ? [
              {
                  title: trans('Uso de la app'),
                  href: '/admin/usage',
                  icon: Users,
              },
          ]
        : [],
);

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/practice">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
            <NavMain
                class="mt-4"
                :items="customizationNavItems"
                :label="trans('Personalización')"
            />
            <NavMain
                v-if="adminNavItems.length > 0"
                class="mt-4"
                :items="adminNavItems"
                :label="trans('Administración')"
            />
            <NavMain class="mt-2" :items="aboutNavItems" label="" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <InstallAppButton />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
