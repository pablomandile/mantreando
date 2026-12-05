<script setup lang="ts">
import { Repeat2 } from '@lucide/vue';
import { trans as t } from 'laravel-vue-i18n';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * El mantra en una ficha a todo el ancho que, al tocarla, gira y muestra la
 * imagen ("ya me lo sé de memoria"). Va POR DETRÁS del mala: las cuentas se
 * dibujan encima (z-index de .mala-column en MalaStrand).
 *
 * - Siempre arranca de frente: el padre la monta con :key del mantra, así que
 *   al cambiar de mantra o volver a entrar se ve el texto.
 * - Los gestos sobre la ficha se le pasan al mala, igual que sobre el resto
 *   de la zona serena: deslizar sigue contando. Un TOQUE gira y no cuenta.
 * - Sin imagen no hay nada que girar: la ficha queda pointer-events-none y
 *   los toques caen directo al mala, como el texto de antes.
 * - El control accesible es el botón del ícono (teclado, lector de
 *   pantalla). Si la ficha entera fuera role=button, el lector no leería el
 *   texto del mantra.
 * - El alto lo decide la página (cede lugar para que el contador siempre se
 *   vea). Si el texto no entra, se achica lo justo con `zoom` (reacomoda los
 *   renglones, a diferencia de un transform) hasta un piso de MIN_ZOOM.
 */
const props = defineProps<{
    name: string;
    text: string;
    transliteration?: string | null;
    imageUrl?: string | null;
    textClass: string;
    onPointerDown: (event: PointerEvent) => void;
    onPointerMove: (event: PointerEvent) => void;
    onPointerUp: (
        event: PointerEvent,
        options?: { advanceOnTap?: boolean },
    ) => boolean;
}>();

const flipped = ref(false);

// ── el texto entra en la ficha ───────────────────────────────────────────
const MIN_ZOOM = 0.5;
const face = ref<HTMLElement | null>(null);
const content = ref<HTMLElement | null>(null);

function fits(): boolean {
    return face.value!.scrollHeight <= face.value!.clientHeight + 1;
}

/**
 * Búsqueda binaria del zoom más grande con el que el texto entra. Se escribe
 * directo en el estilo (no reactivo): el ResizeObserver mira la cara, cuyo
 * alto no depende del zoom, así que no hay bucle.
 */
function fit(): void {
    if (!face.value || !content.value) {
        return;
    }

    content.value.style.zoom = '1';

    if (fits()) {
        return;
    }

    let lo = MIN_ZOOM;
    let hi = 1;

    for (let i = 0; i < 7; i++) {
        const mid = (lo + hi) / 2;
        content.value.style.zoom = String(mid);

        if (fits()) {
            lo = mid;
        } else {
            hi = mid;
        }
    }

    content.value.style.zoom = String(lo);
}

let observer: ResizeObserver | null = null;

onMounted(() => {
    fit();
    void document.fonts?.ready.then(fit);
    observer = new ResizeObserver(fit);

    if (face.value) {
        observer.observe(face.value);
    }
});

onBeforeUnmount(() => observer?.disconnect());

function toggle(): void {
    flipped.value = !flipped.value;
}

function onDown(event: PointerEvent): void {
    if (props.imageUrl) {
        props.onPointerDown(event);
    }
}

function onMove(event: PointerEvent): void {
    if (props.imageUrl) {
        props.onPointerMove(event);
    }
}

function onUp(event: PointerEvent): void {
    if (props.imageUrl && props.onPointerUp(event, { advanceOnTap: false })) {
        toggle();
    }
}

function onCancel(event: PointerEvent): void {
    if (props.imageUrl) {
        props.onPointerUp(event, { advanceOnTap: false });
    }
}
</script>

<template>
    <div
        class="mantra-card"
        :class="
            imageUrl
                ? 'pointer-events-auto cursor-pointer touch-none select-none'
                : 'pointer-events-none'
        "
        :data-flipped="flipped || undefined"
        @pointerdown="onDown"
        @pointermove="onMove"
        @pointerup="onUp"
        @pointercancel="onCancel"
    >
        <div class="mantra-card-inner">
            <!-- Frente: el mantra. A la derecha deja la misma reserva que la
                 zona serena para que las cuentas no tapen el texto.
                 justify-center-safe: si el texto se pasara, que se corte
                 abajo y no arriba (y que scrollHeight lo mida). Con imagen,
                 pb-12 deja lugar al botón de girar. -->
            <div
                ref="face"
                class="mantra-card-face flex flex-col justify-center-safe overflow-hidden rounded-2xl border border-border/60 bg-background/75 pt-5 pr-[calc(8.5vh+0.5rem)] pl-5 shadow-sm"
                :class="imageUrl ? 'pb-12' : 'pb-5'"
                :aria-hidden="flipped || undefined"
            >
                <div ref="content">
                    <p
                        class="text-xs tracking-widest text-muted-foreground uppercase"
                    >
                        {{ name }}
                    </p>
                    <p
                        class="mt-2 font-light whitespace-pre-line"
                        :class="textClass"
                    >
                        {{ text }}
                    </p>
                    <p
                        v-if="transliteration"
                        class="mt-1 text-xs text-muted-foreground italic"
                    >
                        {{ transliteration }}
                    </p>
                </div>
            </div>

            <!-- Dorso: la imagen, también por debajo de las cuentas. -->
            <div
                v-if="imageUrl"
                class="mantra-card-face mantra-card-back overflow-hidden rounded-2xl shadow-sm"
                :aria-hidden="!flipped || undefined"
            >
                <img
                    :src="imageUrl"
                    :alt="name"
                    draggable="false"
                    class="absolute inset-0 size-full object-cover object-[50%_20%]"
                />
            </div>
        </div>

        <!-- pointerdown/up.stop: sin eso el toque lo tomaría también la
             ficha y giraría dos veces (vuelta al mismo lado). -->
        <button
            v-if="imageUrl"
            type="button"
            class="absolute bottom-2 left-2 z-10 inline-flex size-9 items-center justify-center rounded-full transition-colors"
            :class="
                flipped
                    ? 'bg-black/45 text-white hover:bg-black/60'
                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
            "
            :aria-label="
                flipped ? t('Mostrar el mantra') : t('Mostrar la imagen')
            "
            :aria-pressed="flipped"
            @pointerdown.stop
            @pointerup.stop
            @click="toggle"
        >
            <Repeat2 class="size-4" />
        </button>
    </div>
</template>

<style scoped>
.mantra-card {
    position: relative;
    perspective: 1200px;
}

/* Las dos caras en la misma celda y del alto de la ficha (que decide la
   página), así el giro no mueve el contador. */
.mantra-card-inner {
    display: grid;
    height: 100%;
    transform-style: preserve-3d;
    transition: transform 0.55s cubic-bezier(0.4, 0.15, 0.2, 1);
}

.mantra-card-face {
    grid-area: 1 / 1;
    position: relative;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

.mantra-card-back {
    transform: rotateY(180deg);
}

/* El frente lleva los símbolos auspiciosos, más chicos y tenues que los del
   fondo (ver resources/images/generar-simbolos.mjs). Solo background-image:
   el color translúcido lo sigue poniendo bg-background/75. El dorso no: es la
   foto entera. */
.mantra-card-face:not(.mantra-card-back) {
    background-image: var(--auspicious-card);
    background-size: var(--auspicious-card-size);
    background-repeat: repeat;
}

.mantra-card[data-flipped] .mantra-card-inner {
    transform: rotateY(180deg);
}

/* Sin animaciones: fundido entre caras, sin rotar. */
@media (prefers-reduced-motion: reduce) {
    .mantra-card-inner,
    .mantra-card[data-flipped] .mantra-card-inner {
        transform: none;
        transition: none;
    }

    .mantra-card-face {
        transition: opacity 0.2s ease;
    }

    .mantra-card-back {
        transform: none;
        opacity: 0;
    }

    .mantra-card[data-flipped] .mantra-card-back {
        opacity: 1;
    }

    .mantra-card[data-flipped] .mantra-card-face:not(.mantra-card-back) {
        opacity: 0;
    }
}
</style>
