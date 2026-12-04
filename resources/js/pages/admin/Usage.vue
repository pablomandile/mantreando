<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { getActiveLanguage, trans as t } from 'laravel-vue-i18n';
import { computed } from 'vue';
import BarChart from '@/components/stats/BarChart.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';

type Sort = 'recent' | 'recitations' | 'signup';

interface UsageRow {
    id: number;
    name: string;
    email: string;
    avatar_url: string | null;
    is_admin: boolean;
    via_google: boolean;
    created_at: string | null;
    last_seen_at: string | null;
    last_practice: string | null;
    recitations: number;
    sessions: number;
    duration_seconds: number;
    recitations_30d: number;
    duration_30d: number;
    active_days_30d: number;
}

const props = defineProps<{
    filters: { sort: Sort };
    summary: {
        users: number;
        new_30d: number;
        seen_7d: number;
        practiced_7d: number;
        practiced_30d: number;
        recitations_30d: number;
    };
    series: { key: string; value: number }[];
    users: UsageRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Uso de la app', href: '/admin/usage' }],
    },
});

const { getInitials } = useInitials();

const SORTS = computed(
    () =>
        [
            { key: 'recent', label: t('Actividad reciente') },
            { key: 'recitations', label: t('Más recitaciones') },
            { key: 'signup', label: t('Más nuevas') },
        ] as const,
);

function applySort(sort: Sort): void {
    router.get(
        '/admin/usage',
        { sort: sort === 'recent' ? undefined : sort },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const locale = computed(() => getActiveLanguage() || 'es');

function number(value: number): string {
    return value.toLocaleString(locale.value);
}

function duration(seconds: number): string {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.round((seconds % 3600) / 60);

    return hours > 0 ? `${hours} h ${minutes} min` : `${minutes} min`;
}

/** Fecha 'Y-m-d' (local_date) o ISO, como fecha corta sin hora. */
function shortDate(value: string): string {
    // Un 'Y-m-d' pelado se interpretaría en UTC y podría correrse un día.
    const date = /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T12:00:00`)
        : new Date(value);

    return date.toLocaleDateString(locale.value, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/** "hace 3 horas", "ayer"… para la última vez que abrió la app. */
function relative(iso: string): string {
    const diff = (new Date(iso).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat(locale.value, { numeric: 'auto' });
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [
        ['minute', 60],
        ['hour', 3600],
        ['day', 86400],
        ['month', 2592000],
        ['year', 31536000],
    ];

    if (Math.abs(diff) < 60) {
        return t('recién');
    }

    let unit: Intl.RelativeTimeFormatUnit = 'minute';
    let size = 60;

    for (const [candidate, seconds] of steps) {
        if (Math.abs(diff) >= seconds) {
            unit = candidate;
            size = seconds;
        }
    }

    return rtf.format(Math.round(diff / size), unit);
}

const kpis = computed(() => [
    {
        value: number(props.summary.users),
        label: t('cuentas'),
        hint: t('+:count en 30 días', { count: String(props.summary.new_30d) }),
    },
    {
        value: number(props.summary.seen_7d),
        label: t('abrieron la app'),
        hint: t('últimos 7 días'),
    },
    {
        value: number(props.summary.practiced_7d),
        label: t('practicaron'),
        hint: t('últimos 7 días'),
    },
    {
        value: number(props.summary.practiced_30d),
        label: t('practicaron'),
        hint: t('últimos 30 días'),
    },
]);
</script>

<template>
    <Head :title="t('Uso de la app')" />

    <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <header>
            <h1 class="text-xl font-semibold">{{ t('Uso de la app') }}</h1>
            <p class="text-sm text-muted-foreground">
                {{ t('Cuánto se usa, cuenta por cuenta. Solo lo ves vos.') }}
            </p>
        </header>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div
                v-for="(kpi, index) in kpis"
                :key="index"
                class="rounded-xl border p-4"
            >
                <p class="text-2xl font-semibold">{{ kpi.value }}</p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    {{ kpi.label }}
                    <span class="block">{{ kpi.hint }}</span>
                </p>
            </div>
        </div>

        <section class="rounded-xl border p-4">
            <h2 class="text-sm font-medium">
                {{ t('Cuentas que practicaron, por día') }}
            </h2>
            <p class="mb-3 text-xs text-muted-foreground">
                {{
                    t(':total recitaciones entre todos en 30 días', {
                        total: number(summary.recitations_30d),
                    })
                }}
            </p>
            <BarChart :data="series" granularity="day" />
        </section>

        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-medium">{{ t('Por cuenta') }}</h2>
                <div class="flex rounded-md border p-0.5">
                    <button
                        v-for="sort in SORTS"
                        :key="sort.key"
                        type="button"
                        class="rounded px-2.5 py-1.5 text-xs transition-colors"
                        :class="
                            filters.sort === sort.key
                                ? 'bg-foreground text-background'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="applySort(sort.key)"
                    >
                        {{ sort.label }}
                    </button>
                </div>
            </div>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="user in users"
                    :key="user.id"
                    class="rounded-xl border p-4"
                    data-test="usage-user"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <Avatar
                            class="h-9 w-9 shrink-0 overflow-hidden rounded-lg"
                        >
                            <AvatarImage
                                v-if="user.avatar_url"
                                :src="user.avatar_url"
                                :alt="user.name"
                            />
                            <AvatarFallback class="rounded-lg">
                                {{ getInitials(user.name) }}
                            </AvatarFallback>
                        </Avatar>
                        <div class="min-w-0 flex-1">
                            <p class="flex min-w-0 items-center gap-2">
                                <span class="truncate text-sm font-medium">
                                    {{ user.name }}
                                </span>
                                <span
                                    v-if="user.is_admin"
                                    class="shrink-0 rounded border px-1.5 text-[10px] text-muted-foreground uppercase"
                                >
                                    {{ t('admin') }}
                                </span>
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ user.email }}
                            </p>
                        </div>
                        <p
                            class="shrink-0 text-right text-xs text-muted-foreground"
                        >
                            <template v-if="user.last_seen_at">
                                {{ relative(user.last_seen_at) }}
                            </template>
                            <template v-else>—</template>
                        </p>
                    </div>

                    <dl
                        class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 sm:grid-cols-4"
                    >
                        <div>
                            <dt class="text-[11px] text-muted-foreground">
                                {{ t('Recitaciones 30 d') }}
                            </dt>
                            <dd class="text-sm font-medium tabular-nums">
                                {{ number(user.recitations_30d) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-muted-foreground">
                                {{ t('Días activos 30 d') }}
                            </dt>
                            <dd class="text-sm font-medium tabular-nums">
                                {{ user.active_days_30d }}
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                    >/ 30</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-muted-foreground">
                                {{ t('Tiempo 30 d') }}
                            </dt>
                            <dd class="text-sm font-medium tabular-nums">
                                {{ duration(user.duration_30d) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-muted-foreground">
                                {{ t('Total histórico') }}
                            </dt>
                            <dd class="text-sm font-medium tabular-nums">
                                {{ number(user.recitations) }}
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                >
                                    ·
                                    {{
                                        t(':count sesiones', {
                                            count: number(user.sessions),
                                        })
                                    }}
                                </span>
                            </dd>
                        </div>
                    </dl>

                    <p class="mt-3 text-[11px] text-muted-foreground">
                        <template v-if="user.created_at">
                            {{
                                t('Alta :date', {
                                    date: shortDate(user.created_at),
                                })
                            }}
                        </template>
                        <template v-if="user.via_google">
                            · {{ t('con Google') }}
                        </template>
                        ·
                        <template v-if="user.last_practice">
                            {{
                                t('última práctica :date', {
                                    date: shortDate(user.last_practice),
                                })
                            }}
                        </template>
                        <template v-else>{{
                            t('todavía no practicó')
                        }}</template>
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>
