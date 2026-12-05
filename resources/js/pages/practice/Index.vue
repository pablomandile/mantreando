<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans as t } from 'laravel-vue-i18n';
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import ImageSelect from '@/components/ImageSelect.vue';
import type { ImageSelectOption } from '@/components/ImageSelect.vue';
import MalaStrand from '@/components/mala/MalaStrand.vue';
import MantraCard from '@/components/practice/MantraCard.vue';
import { useLiveQuery } from '@/composables/useLiveQuery';
import { useMala } from '@/composables/useMala';
import { usePracticeSync } from '@/composables/usePracticeSync';
import { deleteToday } from '@/lib/practice/api';
import { db } from '@/lib/practice/db';
import { getLocalDate, newSessionUuid } from '@/lib/practice/localDate';
import { SessionRecorder } from '@/lib/practice/recorder';
import { enqueueSession, refreshBootstrap, syncAll } from '@/lib/practice/sync';
import type {
    ActiveSessionState,
    CachedMalaPreset,
    CachedMantra,
    CachedToday,
    CachedUser,
    PracticeMode,
} from '@/lib/practice/types';

/**
 * LA pantalla de práctica: el mala aparece al entrar a la app.
 * Select de mantra arriba; con mantra elegido, switch "Seguir objetivo"
 * (default, con la meta configurada en el panel Objetivo) o "Cuenta libre".
 * Isla offline: todos los datos salen de IndexedDB.
 */

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Práctica', href: '/practice' }],
    },
});

/**
 * Biblioteca que manda el servidor en el primer render. La isla sigue viviendo
 * de IndexedDB; esto solo evita que el select arranque vacío mientras Dexie
 * abre la base (con la PWA en frío se notaba). El service worker cachea este
 * HTML, así que offline llega la lista de la última visita.
 */
const props = defineProps<{
    mantras?: CachedMantra[];
    settings?: Record<string, unknown>;
    preset?: CachedMalaPreset;
}>();

usePracticeSync();

/**
 * `undefined` mientras el liveQuery no emitió: distinguirlo de la lista vacía
 * evita anunciar "no hay mantras en la memoria local" durante el arranque.
 * Cuando IndexedDB responde, manda ella — es la fuente de verdad de la isla y
 * puede tener cambios que el HTML cacheado no traiga.
 */
const mantrasRaw = useLiveQuery<CachedMantra[] | undefined>(
    () => db.mantras.orderBy('sort').toArray(),
    undefined,
);
/**
 * Union de las dos fuentes, no "gana la cache". La cache manda para los que
 * están en las dos (tiene el orden personal y lo que el usuario cambió sin
 * red), pero los que solo trae el servidor se agregan igual.
 *
 * Con "gana la cache" una cache vieja escondía mantras que sí existen: entrar
 * desde la ficha de uno de ellos dejaba el select en otro y la pantalla en
 * negro, porque el mantra elegido no estaba en la lista.
 */
const mantras = computed<CachedMantra[]>(() => {
    const cached = mantrasRaw.value;
    const fromServer = props.mantras ?? [];

    if (cached === undefined || cached.length === 0) {
        return fromServer.length > 0 ? fromServer : (cached ?? []);
    }

    const merged = new Map<number, CachedMantra>();

    for (const mantra of fromServer) {
        merged.set(mantra.id, mantra);
    }

    for (const mantra of cached) {
        merged.set(mantra.id, mantra);
    }

    return [...merged.values()].sort(
        (a, b) => a.sort - b.sort || a.name.localeCompare(b.name),
    );
});

/**
 * Red de seguridad: si IndexedDB no está disponible (modo privado) el
 * liveQuery no emite nunca. Sin esto la pantalla se quedaría "cargando" para
 * siempre en vez de explicar que no hay biblioteca local.
 */
const libraryLoadTimedOut = ref(false);
const libraryTimer = setTimeout(() => (libraryLoadTimedOut.value = true), 6000);
const libraryReady = computed(
    () =>
        mantrasRaw.value !== undefined ||
        props.mantras !== undefined ||
        libraryLoadTimedOut.value,
);

onUnmounted(() => clearTimeout(libraryTimer));

/**
 * Solo lo que de verdad está esperando subir: una sesión que el servidor
 * rechazó queda marcada `invalid` y no se reintenta nunca, así que contarla
 * dejaba el cartel "sin sincronizar" encendido para siempre prometiendo un
 * sync que no iba a pasar.
 */
const outboxCount = useLiveQuery(
    () => db.outbox.filter((item) => !item.invalid).count(),
    0,
);

const selectedId = ref<number | null>(null);
const mantra = computed(
    () => mantras.value.find((m) => m.id === selectedId.value) ?? null,
);

/** Compromiso propio del mantra (ficha): pisa al objetivo genérico. */
const dailyCommitment = computed(
    () => mantra.value?.pivot.daily_commitment ?? null,
);
const totalGoal = computed(() => mantra.value?.pivot.total_goal ?? null);

/**
 * La columna de la práctica tiene que entrar entera en pantalla: imagen,
 * texto y contador. Los mantras largos (Amitayus, Vajrasatva largo) la
 * llenan ellos solos y empujaban el contador fuera de la vista, así que
 * bajan un escalón de letra, interlineado e imagen. Los cortos, que son la
 * mayoría, se ven igual que antes.
 */
const mantraLength = computed(() => {
    const length = mantra.value?.text.length ?? 0;

    return length > 250 ? 'long' : length > 120 ? 'medium' : 'short';
});

// Umbrales y tamaños medidos contra los 19 mantras del sistema en 412x915:
// con estos valores ninguno estira la pantalla. Los dos casos que la
// forzaban son Amitayus (296 caracteres) y Vajrasatva largo (318).
// El escalón `long` bajó de 0.8rem a 0.72rem cuando la imagen pasó a 4/5
// con tope de 36vh: come ~6vh más de alto y el contador volvía a irse.
const mantraTextClass = computed(
    () =>
        ({
            long: 'text-[0.72rem] leading-snug sm:text-sm',
            medium: 'text-base leading-snug sm:text-lg',
            short: 'text-lg leading-relaxed sm:text-xl',
        })[mantraLength.value],
);

// ── Objetivo diario (panel Objetivo) ────────────────────────────────────────
const DEFAULT_DAILY_GOAL = 108;

// Settings reactivos desde la cache: si el sync trae un objetivo nuevo
// (recién guardado en el panel), la leyenda se actualiza sola.
const userMetaLive = useLiveQuery(() => db.meta.get('user'), undefined);
/**
 * Los ajustes del servidor son el piso hasta que la cache emite: sin esto el
 * objetivo diario mostraba 108 (el default) en vez del configurado con la
 * PWA recién abierta o sin red.
 */
const liveSettings = computed(() => {
    const cached = (userMetaLive.value?.value as CachedUser | undefined)
        ?.settings;

    return (cached ?? props.settings ?? {}) as Record<string, unknown>;
});
/** Objetivo genérico del panel: vale para CADA mantra, no para su suma. */
const genericDailyGoal = computed(() =>
    Number(liveSettings.value.daily_goal) > 0
        ? Number(liveSettings.value.daily_goal)
        : DEFAULT_DAILY_GOAL,
);
const globalGoalValue = computed(() =>
    Number(liveSettings.value.total_goal) > 0
        ? Number(liveSettings.value.total_goal)
        : null,
);

/** true = "Seguir objetivo" (default SIEMPRE al entrar); false = cuenta libre */
const followGoal = ref(true);

/**
 * Meta diaria de ESTE mantra. El objetivo del panel es genérico y aplica a
 * cada mantra por separado; si el mantra tiene compromiso propio en su ficha,
 * ese manda. Son el mismo concepto a distinta escala, por eso hay una sola
 * meta y una sola celebración.
 */
const dailyGoalValue = computed(
    () => dailyCommitment.value ?? genericDailyGoal.value,
);

/** Progreso de HOY con ESTE mantra hacia su meta diaria. */
const dailyProgressToday = computed(() =>
    Math.min(
        todayBase.value + mala.snapshot.value.totalCount,
        dailyGoalValue.value,
    ),
);

// ── Celebraciones sobrias ───────────────────────────────────────────────────
/**
 * Loto de las felicitaciones (las cuatro comparten el mismo overlay).
 * Se precarga al montar: la práctica funciona sin conexión, y una imagen que
 * recién se pide cuando aparece la felicitación no estaría en la cache del
 * service worker justo cuando hace falta.
 */
const LOTUS_SRC = '/img/decoratios/loto.webp';
// 'commitment' se fusionó con 'daily-goal': el compromiso del mantra ES su
// meta diaria, así que una sola celebración (antes disparaban las dos).
const celebration = ref<'mala' | 'goal' | 'daily-goal' | 'global-goal' | null>(
    null,
);
let celebrationTimer: ReturnType<typeof setTimeout> | undefined;
let totalGoalCelebrated = false;
let dailyGoalCelebrated = false;
let globalGoalCelebrated = false;

const celebrationText = computed(() => {
    switch (celebration.value) {
        case 'mala':
            return t('Completaste un mala');
        case 'goal':
            return t('Alcanzaste tu objetivo total');
        case 'daily-goal':
            return t('Alcanzaste tu objetivo diario de :goal recitaciones', {
                goal: String(dailyGoalValue.value),
            });
        case 'global-goal':
            return t('Alcanzaste tu objetivo global de :goal recitaciones', {
                goal: (globalGoalValue.value ?? 0).toLocaleString('es'),
            });
        default:
            return '';
    }
});

function celebrate(kind: NonNullable<typeof celebration.value>): void {
    celebration.value = kind;
    clearTimeout(celebrationTimer);
    celebrationTimer = setTimeout(() => (celebration.value = null), 3500);
}

// ── Mala + recorder ─────────────────────────────────────────────────────────
const recorder = new SessionRecorder();
const mala = useMala('traditional');
// El preset del servidor arranca la pantalla con el mala del usuario; la
// cache lo pisa al abrir. Sin esto se veía un instante (o toda la visita, sin
// red) con las cuentas y la borla de fábrica.
const preset = ref<CachedMalaPreset>(
    props.preset ?? {
        material: 'wood',
        tassel_color: null,
        texture_url: null,
    },
);
const resumeCandidate = ref<ActiveSessionState | null>(null);

let timezone: string | undefined;
let defaultMode: PracticeMode = 'traditional';
let todayByMantra: Record<string, number> = {};
let todayLocalDate = '';
let totalsByMantra: Record<string, number> = {};
// Recitaciones de HOY con ESTE mantra, previas a la sesión en curso.
// Reactiva: es la base de la leyenda del objetivo.
const todayBase = ref(0);
let totalBase = 0;

// Base del objetivo global (panel Objetivo): histórico de TODOS los mantras.
let allTimeBase = 0;

function resetPerSessionFlags(): void {
    followGoal.value = true; // objetivo por default, siempre
}

async function startSession(
    mantraId: number,
    resume: ActiveSessionState | null,
): Promise<void> {
    resetPerSessionFlags();

    todayBase.value =
        todayLocalDate === getLocalDate(timezone)
            ? (todayByMantra[String(mantraId)] ?? 0)
            : 0;
    totalBase = totalsByMantra[String(mantraId)] ?? 0;
    // La meta de este mantra puede estar ya cumplida hoy: no se recelebra.
    dailyGoalCelebrated = todayBase.value >= dailyGoalValue.value;
    totalGoalCelebrated =
        totalGoal.value !== null && totalBase >= (totalGoal.value ?? 0);

    if (resume) {
        mala.restore({
            mode: resume.mode,
            count: resume.count,
            round: resume.round,
            totalCount: resume.totalCount,
            direction: resume.direction,
            position: resume.position,
        });
    } else {
        mala.setMode(defaultMode);
    }

    await recorder.begin({
        mantraId,
        mode: resume?.mode ?? defaultMode,
        resume,
    });
    await db.meta.put({ key: 'lastMantraId', value: mantraId });
}

/** Cierra la sesión en curso (encola si hubo cuentas) y arranca otra. */
async function switchMantra(mantraId: number): Promise<void> {
    const state = recorder.getState();

    if (state !== null) {
        // Lo contado se acredita al mantra que se estaba practicando (de ahí
        // sale su meta diaria) y al histórico global.
        allTimeBase += state.totalCount;
        todayByMantra[String(state.mantra_id)] =
            (todayByMantra[String(state.mantra_id)] ?? 0) + state.totalCount;
        await recorder.finish(timezone);
        void syncAll();
    }

    selectedId.value = mantraId;
    await startSession(mantraId, null);
}

// Opciones del desplegable: la miniatura si ya viene (lo cacheado antes de
// que existiera no la trae, y ahí sirve la imagen entera) y la categoría.
const mantraOptions = computed<ImageSelectOption[]>(() =>
    mantras.value.map((item) => ({
        id: item.id,
        name: item.name,
        image: item.image_thumb_url ?? item.image_url,
        color: item.color,
        hint: item.category?.name ?? null,
    })),
);

function onMantraChange(mantraId: number): void {
    if (mantraId !== selectedId.value) {
        void switchMantra(mantraId);
    }
}

// ── Registrar recitaciones hechas fuera de la app ───────────────────────────
// Se encola como una sesión más (duración 0): así entra por el mismo camino
// que la práctica en pantalla — agregados, rachas, estadísticas y sync
// offline — en vez de ser un contador aparte.
const registerOpen = ref(false);
const registerAmount = ref<number | null>(null);
const registerSaving = ref(false);
const registerInput = ref<HTMLInputElement | null>(null);

const registerIsValid = computed(
    () =>
        registerAmount.value !== null &&
        Number.isInteger(registerAmount.value) &&
        registerAmount.value > 0 &&
        registerAmount.value <= 1000000,
);

async function openRegister(): Promise<void> {
    registerAmount.value = null;
    registerOpen.value = true;
    await nextTick();
    registerInput.value?.focus();
}

async function saveRegister(): Promise<void> {
    const mantraId = selectedId.value;
    const amount = registerAmount.value;

    if (mantraId === null || !registerIsValid.value || amount === null) {
        return;
    }

    registerSaving.value = true;

    try {
        const now = new Date();
        const localDate = getLocalDate(timezone);

        await enqueueSession({
            uuid: newSessionUuid(),
            mantra_id: mantraId,
            mode: defaultMode,
            recitations: amount,
            completed_malas: Math.floor(amount / 108),
            started_at: now.toISOString(),
            ended_at: now.toISOString(),
            duration_seconds: 0,
            local_date: localDate,
        });

        // Se acredita en el acto: la leyenda no espera al sync. La fecha
        // recién calculada ES hoy, así que también se adopta como la del día
        // en curso: si la cache venía de ayer (o vacía, en la primera
        // práctica), las bases quedaban desfasadas y el registro no se veía
        // hasta recargar.
        todayLocalDate = localDate;
        todayByMantra[String(mantraId)] =
            (todayByMantra[String(mantraId)] ?? 0) + amount;
        todayBase.value += amount;

        totalsByMantra[String(mantraId)] =
            (totalsByMantra[String(mantraId)] ?? 0) + amount;
        totalBase += amount;
        allTimeBase += amount;

        registerOpen.value = false;
        void syncAll();

        if (
            followGoal.value &&
            !dailyGoalCelebrated &&
            todayBase.value + mala.snapshot.value.totalCount >=
                dailyGoalValue.value
        ) {
            dailyGoalCelebrated = true;
            celebrate('daily-goal');
        }
    } finally {
        registerSaving.value = false;
    }
}

// ── Reinicio del día ────────────────────────────────────────────────────────
// Pone en cero la sesión Y el total del día. Es destructivo: borra la
// práctica de hoy CON ESTE MANTRA en el servidor (sesiones y agregados) y
// recalcula rachas. Acotado al mantra porque la meta diaria es por mantra:
// reiniciar no puede llevarse por delante lo recitado con los otros.
// Tiene que ser en el servidor o sería cosmético — el siguiente bootstrap
// traería el total de vuelta.
const confirmingReset = ref(false);
const resetting = ref(false);
const resetError = ref(false);
let resetConfirmTimer: ReturnType<typeof setTimeout> | undefined;

async function resetToday(): Promise<void> {
    const mantraId = selectedId.value;

    if (mantraId === null) {
        return;
    }

    // El reinicio tiene que llegar al servidor, así que sin red se avisa en el
    // acto en vez de dejar el botón en "Reiniciando…" hasta que corte el
    // timeout del fetch.
    if (!navigator.onLine) {
        resetError.value = true;

        return;
    }

    resetting.value = true;
    resetError.value = false;

    try {
        // La sesión en curso se descarta sin encolar: si se encolara,
        // volvería a sumar en el próximo sync.
        await recorder.discard();
        // Lo pendiente de este mantra también: si no, resucita la cuenta.
        await db.outbox.where('mantra_id').equals(mantraId).delete();

        await deleteToday(getLocalDate(timezone), mantraId);
        await refreshBootstrap();

        // Base de HOY de este mantra en cero (el bootstrap ya la trae así,
        // pero la pantalla no debe esperar al fetch para reflejarlo).
        todayByMantra[String(mantraId)] = 0;

        mala.reset();
        await startSession(mantraId, null);
    } catch {
        // Sin conexión no hay forma de borrarlo en el servidor: mejor no
        // tocar nada local que dejar los dos lados en desacuerdo.
        resetError.value = true;
    } finally {
        resetting.value = false;
    }
}

function onResetClick(): void {
    if (resetting.value) {
        return;
    }

    if (!confirmingReset.value) {
        confirmingReset.value = true;
        resetError.value = false;
        resetConfirmTimer = setTimeout(() => {
            confirmingReset.value = false;
        }, 4000);

        return;
    }

    clearTimeout(resetConfirmTimer);
    confirmingReset.value = false;
    void resetToday();
}

async function resolveResume(action: 'continue' | 'finish-and-restart') {
    const candidate = resumeCandidate.value;

    if (!candidate) {
        return;
    }

    resumeCandidate.value = null;

    if (action === 'continue') {
        await startSession(candidate.mantra_id, { ...candidate });

        return;
    }

    await recorder.begin({
        mantraId: candidate.mantra_id,
        mode: candidate.mode,
        resume: { ...candidate },
    });
    await recorder.finish(timezone);
    todayByMantra[String(candidate.mantra_id)] =
        (todayByMantra[String(candidate.mantra_id)] ?? 0) +
        candidate.totalCount;
    allTimeBase += candidate.totalCount;
    void syncAll();
    await startSession(candidate.mantra_id, null);
}

onMounted(async () => {
    new Image().src = LOTUS_SRC;

    const [userMeta, todayMeta, totalsMeta, presetMeta, lastMeta] =
        await Promise.all([
            db.meta.get('user'),
            db.meta.get('today'),
            db.meta.get('totals'),
            db.meta.get('malaPreset'),
            db.meta.get('lastMantraId'),
        ]);

    const user = userMeta?.value as CachedUser | undefined;
    timezone = user?.timezone ?? undefined;
    const settings = (user?.settings ?? {}) as Record<string, unknown>;
    defaultMode = (settings.default_mode as PracticeMode) ?? 'traditional';

    mala.applyFeedbackPrefs({
        haptics: (settings.haptics_enabled as boolean) ?? true,
        sound: (settings.sound_enabled as boolean) ?? false,
    });

    // (daily_goal y total_goal se leen reactivos vía liveSettings)

    if (presetMeta?.value) {
        preset.value = presetMeta.value as CachedMalaPreset;
    }

    const today = todayMeta?.value as CachedToday | undefined;
    todayByMantra = today?.by_mantra ?? {};
    todayLocalDate = today?.local_date ?? '';
    totalsByMantra =
        (totalsMeta?.value as { by_mantra: Record<string, number> })
            ?.by_mantra ?? {};

    // Base del objetivo global (la diaria la fija startSession, por mantra)
    allTimeBase = Object.values(totalsByMantra).reduce((a, b) => a + b, 0);
    globalGoalCelebrated =
        globalGoalValue.value !== null && allTimeBase >= globalGoalValue.value;

    // Prioridad de selección: sesión interrumpida → ?mantra=ID → último usado
    const active = await SessionRecorder.findAnyActive();

    if (active && active.totalCount > 0) {
        selectedId.value = active.mantra_id;
        resumeCandidate.value = active;
    } else {
        const fromUrl = Number(
            new URLSearchParams(window.location.search).get('mantra'),
        );
        const lastUsed = Number(lastMeta?.value ?? 0);
        const candidate = fromUrl || lastUsed;

        if (candidate > 0) {
            selectedId.value = candidate;
            await startSession(candidate, null);
        }
    }

    // Recorder + celebraciones
    mala.subscribe((event) => {
        recorder.update(
            {
                count: mala.snapshot.value.count,
                round: mala.snapshot.value.round,
                totalCount: mala.snapshot.value.totalCount,
                direction: mala.snapshot.value.direction,
                position: mala.snapshot.value.position,
            },
            { force: event.type === 'completed' },
        );

        const total = mala.snapshot.value.totalCount;

        if (event.type === 'bead' || event.type === 'completed') {
            // Meta diaria DE ESTE MANTRA (su compromiso propio, o el
            // objetivo genérico del panel), si el switch está activo.
            if (
                followGoal.value &&
                !dailyGoalCelebrated &&
                todayBase.value + total >= dailyGoalValue.value
            ) {
                dailyGoalCelebrated = true;
                celebrate('daily-goal');

                return;
            }
        }

        if (event.type === 'completed' && celebration.value === null) {
            celebrate('mala');
        }

        if (event.type === 'bead') {
            if (
                !totalGoalCelebrated &&
                totalGoal.value !== null &&
                totalBase + total >= totalGoal.value
            ) {
                totalGoalCelebrated = true;

                if (celebration.value === null) {
                    celebrate('goal');
                }
            }

            // Meta global de por vida (siempre, es un hito)
            if (
                !globalGoalCelebrated &&
                globalGoalValue.value !== null &&
                allTimeBase + total >= globalGoalValue.value
            ) {
                globalGoalCelebrated = true;

                if (celebration.value === null) {
                    celebrate('global-goal');
                }
            }
        }
    });
});

onUnmounted(() => {
    clearTimeout(celebrationTimer);
    clearTimeout(resetConfirmTimer);
    // Al navegar a otra sección se cierra y encola la sesión en curso.
    void recorder.finish(timezone).then((queued) => {
        if (queued) {
            void syncAll();
        }
    });
});
</script>

<template>
    <Head :title="t('Práctica')" />

    <!-- Contenedor de la práctica: llena el área bajo el header del panel.
         contain:size hace que su contenido NO lo agrande: el layout tiene
         min-h-svh pero no tope, así que sin esto una ficha alta estiraba la
         página por debajo de la pantalla (y el contador quedaba afuera, sin
         forma de scrollear: el mala se queda con los gestos). -->
    <div
        class="relative min-h-0 flex-1 overflow-hidden contain-size"
        data-practice-area
    >
        <!-- Velo con el color del mantra elegido (el mismo de su tarjeta).
             Primero en el DOM: queda detrás del mala y del texto. La opacidad
             hace el fondido al cambiar de mantra (background-image no anima). -->
        <div
            class="mantra-backdrop pointer-events-none absolute inset-0 transition-opacity duration-700"
            :data-color="mantra?.color ?? undefined"
            :class="mantra?.color ? 'opacity-100' : 'opacity-0'"
            aria-hidden="true"
        />
        <MalaStrand
            :pool="mala.pool"
            :material="preset.material"
            :texture-url="preset.texture_url"
            :tassel-color="preset.tassel_color"
            :aria-label="
                t('Mala: deslizá verticalmente para avanzar una cuenta')
            "
            :set-container="mala.setContainer"
            :set-column="mala.setColumn"
            :set-surface="mala.setSurface"
            :on-pointer-down="mala.onPointerDown"
            :on-pointer-move="mala.onPointerMove"
            :on-pointer-up="mala.onPointerUp"
        />

        <!-- Zona serena (sobre la superficie de gestos). Ocupa todo el ancho
             porque la ficha del mantra va de lado a lado POR DETRÁS de las
             cuentas (.mala-column tiene z-index mayor). Lo que no debe quedar
             bajo las cuentas reserva a la derecha 8.5vh + 1.5rem desde el
             borde: las cuentas ocupan un pitch y el pitch es
             alto/VISIBLE_BEADS (≈ 8.33vh); sobre 100vh queda holgado porque
             el área de práctica es más baja que el viewport (hay header).
             El select se queda angosto vía --serene-narrow (el 60% de antes
             en el celular; max-w-sm en pantallas anchas); el interruptor y
             los botones usan todo el ancho libre, que en 320 px se partían en
             dos renglones y le comían alto a la ficha.
             Pantalla apaisada (celular acostado, pero también la compu): no
             hay alto para apilar selector, ficha y contador (acostado, la
             ficha quedaba en 0 px) y sobra ancho, así que pasa a dos
             columnas: selector y contador a la izquierda, la ficha a todo el
             alto a la derecha, por debajo de las cuentas. Va `landscape` y no
             `landscape-touch` a propósito: acá sí se quiere en escritorio. -->
        <div
            class="pointer-events-none relative z-10 flex h-full flex-col gap-5 p-5 [--serene-narrow:calc(60vw-2.5rem)] sm:[--serene-narrow:24rem] landscape:grid landscape:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] landscape:grid-rows-[auto_minmax(0,1fr)] landscape:gap-x-5 landscape:gap-y-3 landscape:p-4"
        >
            <!-- Selector de mantra -->
            <div
                class="pointer-events-auto max-w-[calc(100%-8.5vh-0.25rem)] shrink-0 space-y-2 sm:max-w-sm landscape:col-start-1 landscape:row-start-1 landscape:max-w-none"
            >
                <ImageSelect
                    class="max-w-[var(--serene-narrow)]"
                    :options="mantraOptions"
                    :model-value="selectedId"
                    :aria-label="t('Elegí un mantra')"
                    :placeholder="
                        libraryReady ? t('Elegí un mantra') : t('Cargando…')
                    "
                    @update:model-value="onMantraChange"
                />

                <!-- Objetivo o cuenta libre (con mantra elegido) -->
                <div
                    v-if="mantra"
                    class="flex items-center gap-2 text-xs text-muted-foreground"
                >
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="followGoal"
                        class="relative h-5 w-9 rounded-full transition-colors"
                        :class="followGoal ? 'bg-foreground' : 'bg-muted'"
                        @click="followGoal = !followGoal"
                    >
                        <span
                            class="absolute top-0.5 left-0.5 size-4 rounded-full bg-background shadow transition-transform"
                            :class="{ 'translate-x-4': followGoal }"
                        />
                    </button>
                    <span>
                        {{
                            followGoal
                                ? t('Seguir objetivo: :goal por día', {
                                      goal: String(dailyGoalValue),
                                  })
                                : t('Cuenta libre')
                        }}
                    </span>
                </div>

                <!-- Pone en cero la sesión Y el total del día. Es
                     destructivo (borra la práctica de hoy), así que
                     confirma en el mismo botón y dice qué va a borrar. -->
                <div v-if="mantra" class="space-y-1">
                    <div class="flex flex-wrap gap-1.5">
                        <!-- Recitaciones hechas fuera de la app (mala físico) -->
                        <button
                            type="button"
                            class="rounded-md border border-input px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                            @click="openRegister"
                        >
                            {{ t('Registrar') }}
                        </button>
                        <button
                            type="button"
                            :disabled="resetting"
                            class="rounded-md border border-input px-2 py-1 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-foreground disabled:opacity-50"
                            :class="{
                                'border-destructive text-destructive':
                                    confirmingReset,
                            }"
                            @click="onResetClick"
                        >
                            {{
                                resetting
                                    ? t('Reiniciando…')
                                    : confirmingReset
                                      ? t('¿Borrar la práctica de hoy?')
                                      : t('Reiniciar')
                            }}
                        </button>
                    </div>
                    <p v-if="resetError" class="text-xs text-destructive">
                        {{ t('No se pudo reiniciar. Necesitás conexión.') }}
                    </p>
                </div>

                <span
                    v-if="outboxCount > 0"
                    class="inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                >
                    {{
                        t(':count sin sincronizar', {
                            count: String(outboxCount),
                        })
                    }}
                </span>
            </div>

            <template v-if="mantra">
                <!-- La ficha: de frente el mantra, al tocarla gira y muestra la
                     imagen. Base 50vh; en pantallas bajas cede el lugar (el
                     contador nunca se achica) y si el texto no entra, la ficha
                     lo achica lo justo (ver MantraCard). -->
                <MantraCard
                    :key="mantra.id"
                    :name="mantra.name"
                    :text="mantra.text"
                    :transliteration="mantra.transliteration"
                    :image-url="mantra.image_url"
                    :text-class="mantraTextClass"
                    :on-pointer-down="mala.onPointerDown"
                    :on-pointer-move="mala.onPointerMove"
                    :on-pointer-up="mala.onPointerUp"
                    class="min-h-0 flex-[0_1_50vh] sm:max-w-xl landscape:col-start-2 landscape:row-span-2 landscape:row-start-1 landscape:max-w-none"
                />

                <!-- Contador: crece en el lugar que sobra, nunca se achica -->
                <div
                    class="flex flex-[1_0_auto] flex-col justify-center pr-[calc(8.5vh+0.25rem)] landscape:col-start-1 landscape:row-start-2 landscape:pr-0"
                >
                    <div>
                        <p
                            class="font-mono text-5xl font-extralight tabular-nums sm:text-6xl"
                            aria-live="polite"
                        >
                            {{ mala.snapshot.value.count }}
                        </p>
                        <p
                            v-if="followGoal"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ dailyProgressToday }} / {{ dailyGoalValue }}
                            {{ t('del objetivo de hoy') }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            <template v-if="mala.snapshot.value.round > 0">
                                {{ mala.snapshot.value.round }}
                                {{
                                    mala.snapshot.value.round === 1
                                        ? t('mala completo')
                                        : t('malas completos')
                                }}
                                ·
                            </template>
                            {{
                                t(':count en esta sesión', {
                                    count: String(
                                        mala.snapshot.value.totalCount,
                                    ),
                                })
                            }}
                        </p>
                    </div>
                </div>
            </template>

            <p
                v-else-if="!libraryReady"
                class="flex flex-1 items-center text-sm text-muted-foreground"
            >
                {{ t('Cargando tu biblioteca…') }}
            </p>
            <p
                v-else-if="mantras.length > 0"
                class="flex flex-1 items-center text-sm text-muted-foreground"
            >
                {{ t('Elegí un mantra para comenzar.') }}
            </p>
            <p
                v-else
                class="flex flex-1 items-center text-sm text-muted-foreground"
            >
                {{
                    t(
                        'Todavía no hay mantras en la memoria local. Conectate una vez para descargar tu biblioteca.',
                    )
                }}
            </p>
        </div>

        <!-- Registrar recitaciones hechas fuera de la app -->
        <div
            v-if="registerOpen"
            class="absolute inset-0 z-20 flex items-center justify-center bg-background/85 p-6 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="register-title"
            @keydown.esc="registerOpen = false"
        >
            <form
                class="w-full max-w-sm space-y-4"
                @submit.prevent="saveRegister"
            >
                <div>
                    <h2 id="register-title" class="font-medium">
                        {{ t('Registrar recitaciones') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            t(
                                'Las que hiciste fuera de la app, por ejemplo con un mala físico. Se suman a :mantra.',
                                { mantra: mantra?.name ?? '' },
                            )
                        }}
                    </p>
                </div>

                <input
                    ref="registerInput"
                    v-model.number="registerAmount"
                    type="number"
                    inputmode="numeric"
                    min="1"
                    max="1000000"
                    required
                    :aria-label="t('Cantidad de recitaciones')"
                    placeholder="108"
                    class="w-full rounded-md border border-input bg-background px-3 py-2 text-center font-mono text-2xl text-foreground tabular-nums focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                />

                <div class="flex flex-col gap-2">
                    <button
                        type="submit"
                        :disabled="!registerIsValid || registerSaving"
                        class="rounded-md border bg-foreground px-4 py-2.5 text-sm font-medium text-background disabled:opacity-50"
                    >
                        {{ registerSaving ? t('Guardando…') : t('Registrar') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-md border px-4 py-2.5 text-sm"
                        @click="registerOpen = false"
                    >
                        {{ t('Cancelar') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- Recuperación de sesión interrumpida -->
        <div
            v-if="resumeCandidate"
            class="absolute inset-0 z-20 flex items-center justify-center bg-background/85 p-6 backdrop-blur-sm"
        >
            <div class="w-full max-w-sm space-y-4 text-center">
                <p class="text-sm text-muted-foreground">
                    {{ t('Tenés una práctica sin terminar con este mantra:') }}
                    <span class="font-medium text-foreground">
                        {{
                            t(':count recitaciones', {
                                count: String(resumeCandidate.totalCount),
                            })
                        }}
                    </span>
                </p>
                <div class="flex flex-col gap-2">
                    <button
                        type="button"
                        class="rounded-md border bg-foreground px-4 py-2.5 text-sm font-medium text-background"
                        @click="resolveResume('continue')"
                    >
                        {{ t('Continuar donde quedé') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-md border px-4 py-2.5 text-sm"
                        @click="resolveResume('finish-and-restart')"
                    >
                        {{ t('Guardarla y empezar de nuevo') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Felicitación sobria -->
        <Transition
            enter-active-class="transition-opacity duration-500"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-500"
            leave-to-class="opacity-0"
        >
            <button
                v-if="celebration"
                type="button"
                class="absolute inset-0 z-20 flex cursor-default flex-col items-center justify-center gap-2 bg-background/70 backdrop-blur-[2px]"
                @click="celebration = null"
            >
                <img
                    :src="LOTUS_SRC"
                    alt=""
                    class="mb-2 w-36 max-w-[45%] object-contain"
                />
                <span class="h-px w-10 bg-foreground/30" />
                <p class="px-6 text-center text-lg font-light">
                    {{ celebrationText }}
                </p>
                <span class="h-px w-10 bg-foreground/30" />
            </button>
        </Transition>
    </div>
</template>
