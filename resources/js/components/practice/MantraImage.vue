<script setup lang="ts">
import { X } from '@lucide/vue';
import { trans as t } from 'laravel-vue-i18n';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useCloseOnBack } from '@/composables/useCloseOnBack';
import { VISIBLE_BEADS } from '@/lib/mala/types';

/**
 * La imagen del mantra en la práctica: tocarla la agranda.
 *
 * Lo que la distingue de ImageLightbox es que el mala TIENE QUE SEGUIR
 * ANDANDO con la imagen abierta:
 * - El overlay tapa el header y el texto del mantra (ya se sabe de memoria),
 *   pero frena antes de las cuentas, con lugar para la borla.
 * - Los gestos sobre la imagen (miniatura o agrandada) se le pasan al mala,
 *   igual que hoy pasan los que se hacen sobre el texto. En la miniatura un
 *   TOQUE agranda y no cuenta; deslizar mueve el mala como siempre.
 * - Se cierra con la X, con Escape o con el "atrás" del celular.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    src: string;
    alt: string;
    onPointerDown: (event: PointerEvent) => void;
    onPointerMove: (event: PointerEvent) => void;
    onPointerUp: (
        event: PointerEvent,
        options?: { advanceOnTap?: boolean },
    ) => boolean;
}>();

const open = ref(false);
const { show, hide } = useCloseOnBack(open);

const thumb = ref<HTMLImageElement | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);

/** Distancia del borde derecho del viewport que queda libre para el mala. */
const reservedRight = ref(0);

/*
 * Las cuentas están pegadas al borde derecho del área de práctica y miden un
 * pitch (alto del área / VISIBLE_BEADS). La borla cuelga rotada 30° desde la
 * cuenta gurú y llega a ~1,4 pitch del borde: se reservan 1,6 más un margen.
 * Se mide el área real (no el viewport) porque el layout puede tener
 * márgenes a la derecha.
 */
function measure(): void {
    const area = thumb.value?.closest<HTMLElement>('[data-practice-area]');

    if (!area) {
        reservedRight.value = window.innerHeight * 0.14;

        return;
    }

    const rect = area.getBoundingClientRect();
    const pitch = rect.height / VISIBLE_BEADS;

    reservedRight.value = window.innerWidth - rect.right + pitch * 1.6 + 8;
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        hide();
    }
}

watch(open, async (value) => {
    if (value) {
        measure();
        window.addEventListener('resize', measure);
        document.addEventListener('keydown', onKeydown);
        await nextTick();
        closeButton.value?.focus({ preventScroll: true });
    } else {
        window.removeEventListener('resize', measure);
        document.removeEventListener('keydown', onKeydown);
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', measure);
    document.removeEventListener('keydown', onKeydown);
});

// ── miniatura: deslizar mueve el mala, tocar agranda ─────────────────────
function onThumbUp(event: PointerEvent): void {
    if (props.onPointerUp(event, { advanceOnTap: false })) {
        show();
    }
}
</script>

<template>
    <img
        ref="thumb"
        v-bind="$attrs"
        :src="props.src"
        :alt="props.alt"
        role="button"
        tabindex="0"
        :aria-label="t('Agrandar la imagen')"
        draggable="false"
        class="pointer-events-auto cursor-zoom-in touch-none select-none"
        @pointerdown="props.onPointerDown"
        @pointermove="props.onPointerMove"
        @pointerup="onThumbUp"
        @pointercancel="props.onPointerUp($event, { advanceOnTap: false })"
        @keydown.enter="show"
        @keydown.space.prevent="show"
    />

    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-200"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity duration-200"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                role="dialog"
                :aria-label="t('Imagen del mantra')"
                class="fixed inset-y-0 left-0 z-50 flex touch-none items-center justify-center bg-black/90 p-4 pt-[max(1rem,env(safe-area-inset-top))] pb-[max(1rem,env(safe-area-inset-bottom))] select-none"
                :style="{ right: `${reservedRight}px` }"
                @pointerdown="props.onPointerDown"
                @pointermove="props.onPointerMove"
                @pointerup="props.onPointerUp"
                @pointercancel="props.onPointerUp"
            >
                <img
                    :src="props.src"
                    :alt="props.alt"
                    draggable="false"
                    class="pointer-events-none max-h-full max-w-full rounded-lg object-contain"
                />
                <!-- pointerdown.stop: que tocar la X no arranque un gesto del mala -->
                <button
                    ref="closeButton"
                    type="button"
                    class="absolute top-[max(0.75rem,env(safe-area-inset-top))] right-3 inline-flex size-11 items-center justify-center rounded-full bg-black/60 text-white ring-1 ring-white/20 transition-colors hover:bg-black/80"
                    :aria-label="t('Cerrar')"
                    @pointerdown.stop
                    @click="hide"
                >
                    <X class="size-5" />
                </button>
            </div>
        </Transition>
    </Teleport>
</template>
