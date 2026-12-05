<script setup lang="ts">
import { computed, reactive } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

/**
 * Desplegable con imagen y texto en cada opción (mantras, deidades). Un
 * <select> nativo no admite imágenes, así que va sobre el Select de reka-ui,
 * que conserva teclado (flechas, escribir para saltar) y lector de pantalla.
 *
 * Sin imagen —o si no carga, p. ej. sin conexión y sin la miniatura en la
 * cache del service worker— cae a un círculo con la inicial, en el color de
 * la opción si tiene (mismos data-color que las tarjetas de mantra).
 */
export interface ImageSelectOption {
    id: number;
    name: string;
    image?: string | null;
    color?: string | null;
    /** Segunda línea, más tenue (la categoría, la cantidad de etapas…). */
    hint?: string | null;
}

const props = defineProps<{
    options: ImageSelectOption[];
    modelValue: number | null;
    placeholder?: string;
    ariaLabel?: string;
    id?: string;
    disabled?: boolean;
    class?: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: number];
}>();

const selected = computed(
    () => props.options.find((o) => o.id === props.modelValue) ?? null,
);

// Las que fallaron al cargar: se recuerdan para no reintentar en cada
// apertura y mostrar la inicial de una.
const failed = reactive(new Set<string>());

function showImage(option: ImageSelectOption): boolean {
    return !!option.image && !failed.has(option.image);
}

function initial(name: string): string {
    return name.trim().charAt(0).toUpperCase() || '·';
}

function onUpdate(value: unknown): void {
    if (typeof value === 'number') {
        emit('update:modelValue', value);
    }
}
</script>

<template>
    <Select
        :model-value="modelValue ?? undefined"
        :disabled="disabled"
        @update:model-value="onUpdate"
    >
        <SelectTrigger
            :id="id"
            :aria-label="ariaLabel"
            :class="
                cn(
                    'h-auto min-h-11 w-full bg-background py-1.5 pl-1.5 dark:bg-background',
                    props.class,
                )
            "
        >
            <span
                v-if="selected"
                class="flex min-w-0 items-center gap-2.5 text-left"
            >
                <span
                    class="image-select-avatar size-8"
                    :class="{ 'mantra-swatch': !showImage(selected) }"
                    :data-color="selected.color ?? undefined"
                >
                    <img
                        v-if="showImage(selected)"
                        :src="selected.image!"
                        alt=""
                        class="size-full object-cover"
                        @error="failed.add(selected.image!)"
                    />
                    <template v-else>{{ initial(selected.name) }}</template>
                </span>
                <span class="truncate font-medium">{{ selected.name }}</span>
            </span>
            <span v-else class="truncate pl-1.5 text-muted-foreground">
                {{ placeholder }}
            </span>
        </SelectTrigger>

        <SelectContent
            class="max-h-[min(24rem,var(--reka-select-content-available-height))] max-w-[calc(100vw-2rem)]"
        >
            <SelectItem
                v-for="option in options"
                :key="option.id"
                :value="option.id"
                :text-value="option.name"
                class="gap-3 border-b border-border/60 py-2 pl-2 last:border-b-0"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <span
                        class="image-select-avatar size-10"
                        :class="{ 'mantra-swatch': !showImage(option) }"
                        :data-color="option.color ?? undefined"
                    >
                        <img
                            v-if="showImage(option)"
                            :src="option.image!"
                            alt=""
                            loading="lazy"
                            class="size-full object-cover"
                            @error="failed.add(option.image!)"
                        />
                        <template v-else>{{ initial(option.name) }}</template>
                    </span>
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate font-medium">{{
                            option.name
                        }}</span>
                        <span
                            v-if="option.hint"
                            class="truncate text-xs text-muted-foreground"
                        >
                            {{ option.hint }}
                        </span>
                    </span>
                </span>
            </SelectItem>
        </SelectContent>
    </Select>
</template>

<style scoped>
/* Avatar redondo con aro, como las fotos de perfil de una lista. Sin color
   (ni imagen) queda en el gris de la UI; con data-color, .mantra-swatch le
   pone el degradado del color y la inicial va en blanco. */
.image-select-avatar {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--muted);
    box-shadow:
        0 0 0 2px var(--background),
        0 0 0 3px color-mix(in oklab, var(--foreground) 12%, transparent);
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--muted-foreground);
}

.image-select-avatar[data-color] {
    color: white;
}
</style>
