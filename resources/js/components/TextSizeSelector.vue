<script setup lang="ts">
import { Check } from '@lucide/vue';
import { trans as t } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { useTextSize } from '@/composables/useTextSize';
import type { TextSize } from '@/composables/useTextSize';

const { textSize, options, updateTextSize } = useTextSize();

const currentScale = computed(
    () => options.value.find((o) => o.value === textSize.value)?.scale ?? 100,
);

/*
 * La muestra se dibuja al tamaño que tendría la app con esa opción. En `em`
 * contra la escala vigente y no en px: en px mentiría para quien cambió el
 * tamaño base de su navegador — justo quien viene a esta pantalla.
 */
function sampleSize(scale: number): string {
    return `${scale / currentScale.value}em`;
}

function isSelected(value: TextSize): boolean {
    return value === textSize.value;
}
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="sr-only">{{ t('Tamaño de letra') }}</legend>

        <label
            v-for="option in options"
            :key="option.value"
            :class="[
                'flex cursor-pointer gap-3 rounded-lg border p-4 transition-colors',
                'has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-offset-2',
                isSelected(option.value)
                    ? 'border-primary bg-muted'
                    : 'border-border hover:bg-muted/50',
            ]"
        >
            <!-- Radio de verdad (flechas, barra espaciadora y lectura del
                 estado gratis), oculto a la vista pero no a la accesibilidad. -->
            <input
                type="radio"
                name="text_size"
                class="sr-only"
                :value="option.value"
                :checked="isSelected(option.value)"
                @change="updateTextSize(option.value)"
            />

            <div
                :class="[
                    'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full border-2',
                    isSelected(option.value)
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-muted-foreground/40',
                ]"
                aria-hidden="true"
            >
                <Check v-if="isSelected(option.value)" class="size-4" />
            </div>

            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span class="font-medium">{{ option.label }}</span>
                    <span
                        v-if="isSelected(option.value)"
                        class="text-xs text-muted-foreground"
                        >({{ t('la que estás usando') }})</span
                    >
                </div>

                <p class="text-sm text-muted-foreground">
                    {{ option.description }}
                </p>

                <!-- La muestra a tamaño real, con contenido de la app: hay
                     que ver la diferencia antes de elegir, no después. -->
                <p
                    class="border-t border-border/60 pt-2 leading-snug break-words"
                    :style="{ fontSize: sampleSize(option.scale) }"
                >
                    {{ t('Om Mani Padme Hum · 108 cuentas') }}
                </p>
            </div>
        </label>
    </fieldset>
</template>
