import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

export type TextSize = 'small' | 'normal' | 'large';

export type TextSizeOption = {
    value: TextSize;
    label: string;
    description: string;
    /** El porcentaje como número (87.5, 100, 112.5), para calcular la muestra. */
    scale: number;
};

export type UseTextSizeReturn = {
    textSize: ComputedRef<TextSize>;
    options: ComputedRef<TextSizeOption[]>;
    updateTextSize: (value: TextSize) => void;
};

/**
 * El servidor ya escribe `data-text-size` en el `<html>` de arranque, así que
 * al cargar no hay nada que hacer. Esto es para cuando la persona elige un
 * tamaño en Ajustes: Inertia no recarga el documento, así que el atributo lo
 * mueve el cliente o el cambio no se ve hasta la próxima carga completa.
 */
function applyToDocument(value: TextSize): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.textSize = value;
}

/**
 * Mantiene el atributo al día en cada navegación de Inertia.
 *
 * El servidor lo escribe en el HTML de arranque, pero Inertia no vuelve a
 * pedir ese HTML al navegar: al INICIAR SESIÓN en un dispositivo nuevo, el
 * `<html>` se quedaba con el tamaño del invitado (la página de login) aunque
 * la cuenta tuviera otro, hasta la próxima recarga completa. Lo mismo al
 * cerrar sesión. Cada página trae `textSize` en sus props: se aplica ahí.
 */
export function initializeTextSize(): void {
    router.on('navigate', (event) => {
        const value = event.detail.page.props.textSize as TextSize | undefined;

        if (value) {
            applyToDocument(value);
        }
    });
}

export function useTextSize(): UseTextSizeReturn {
    const page = usePage();

    const textSize = computed<TextSize>(
        () => (page.props.textSize as TextSize | undefined) ?? 'normal',
    );

    const options = computed<TextSizeOption[]>(
        () => (page.props.textSizes as TextSizeOption[] | undefined) ?? [],
    );

    function updateTextSize(value: TextSize): void {
        if (value === textSize.value) {
            return;
        }

        // Se aplica antes de que conteste el servidor: esperar el viaje lo
        // haría sentir trabado. Si el PUT falla, onError lo devuelve.
        const previous = textSize.value;

        applyToDocument(value);

        router.put(
            '/settings/text-size',
            { text_size: value },
            {
                preserveScroll: true,
                // false para que textSize se relea de los props: con el
                // estado preservado el selector seguiría marcando la opción
                // vieja aunque la letra ya hubiera cambiado.
                preserveState: false,
                onError: () => applyToDocument(previous),
            },
        );
    }

    return { textSize, options, updateTextSize };
}
