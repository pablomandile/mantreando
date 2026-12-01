import { onBeforeUnmount } from 'vue';
import type { Ref } from 'vue';

const MARK = 'closeOnBack';

/** Cierre del overlay abierto ahora, si hay uno. */
let activeClose: (() => void) | null = null;

/**
 * Listener global de `popstate`, que TIENE QUE registrarse antes de
 * createInertiaApp (va arriba de todo en app.ts).
 *
 * Inertia también escucha `popstate`, y si procesa el "atrás" restaura la
 * página con `preserveState: false`, o sea que la VUELVE A MONTAR — en la
 * práctica, eso corta el mala. La única forma fiable de ganarle es el orden
 * de registro: en un mismo objetivo los listeners corren en el orden en que
 * se agregaron. Un listener de captura NO alcanza: en `window`, Chrome lo
 * corre después de los de burbuja (medido).
 */
export function initializeCloseOnBack(): void {
    window.addEventListener('popstate', (event) => {
        if (activeClose === null) {
            return;
        }

        event.stopImmediatePropagation();
        const close = activeClose;
        activeClose = null;
        close();
    });
}

/**
 * Que el "atrás" del celular cierre un overlay en vez de irse de la página.
 *
 * Al abrir se apila una entrada de historial (copia del estado de Inertia, en
 * la misma URL) y el "atrás" la consume. Cerrar desde la UI (X, Escape)
 * también pasa por `history.back()`, para no dejar la entrada colgada: el
 * cierre real lo hace el popstate.
 */
export function useCloseOnBack(open: Ref<boolean>): {
    show: () => void;
    hide: () => void;
} {
    function close(): void {
        open.value = false;
    }

    function show(): void {
        if (open.value) {
            return;
        }

        history.pushState({ ...history.state, [MARK]: true }, '');
        activeClose = close;
        open.value = true;
    }

    function hide(): void {
        if (!open.value) {
            return;
        }

        if (activeClose === close && history.state?.[MARK]) {
            history.back(); // el popstate cierra
        } else {
            if (activeClose === close) {
                activeClose = null;
            }

            close();
        }
    }

    onBeforeUnmount(() => {
        if (activeClose === close) {
            activeClose = null;
        }
    });

    return { show, hide };
}
