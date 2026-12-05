// Genera el mosaico de los ocho símbolos auspiciosos del fondo de la app
// (resources/css/simbolos.css, importado desde app.css).
//
// Cada símbolo aparece en una posición, tamaño, giro y opacidad "al azar",
// con semilla fija: el dibujo es siempre el mismo. El que toca un borde se
// dibuja también del lado opuesto, así el mosaico se repite sin cortes.
// No se espejan: la caracola gira a la derecha, y espejada sería otra.
//
//   node resources/images/generar-simbolos.mjs [vista-previa.svg]
//
// Mismo procedimiento que los chanchitos de Mi Billetera. Si se cambia un
// dibujo, la densidad o el color, se vuelve a correr y se commitea el CSS.
import { writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));

// Los ocho, en línea fina sobre un viewBox de 100x100. Todo en un solo color
// (C): a esta opacidad dos tonos no se distinguen, y la línea se lee mejor que
// la silueta llena, que con los pétalos o los peces superpuestos se empasta.
const ring = (cx, cy, r, n, offset = 0) =>
    Array.from({ length: n }, (_, i) => {
        const a = ((i * 360) / n + offset) * (Math.PI / 180);

        return [cx + r * Math.sin(a), cy - r * Math.cos(a)];
    });

const scallops = (x, y, n, w, depth) =>
    `M${x} ${y}` + ` q${w / 2} ${depth} ${w} 0`.repeat(n);

const fish = `<path d='M-22 0 C-12 -12 12 -13 22 0 C12 13 -12 12 -22 0 Z M-21 0 L-32 -10 L-29 0 L-32 10 Z'/><circle cx='12' cy='-3' r='2.2' fill='C' stroke='none'/>`;

const wheelSpokes = ring(50, 50, 9, 8)
    .map(([x, y], i) => {
        const [ox, oy] = ring(50, 50, 30, 8)[i];

        return `M${x.toFixed(1)} ${y.toFixed(1)} L${ox.toFixed(1)} ${oy.toFixed(1)}`;
    })
    .join(' ');
const wheelKnobs = ring(50, 50, 37, 8)
    .map(
        ([x, y]) =>
            `<circle cx='${x.toFixed(1)}' cy='${y.toFixed(1)}' r='3.2' fill='C' stroke='none'/>`,
    )
    .join('');

const SYMBOLS = {
    // Parasol: cúpula, flecos, mango y remate.
    parasol: `<path d='M14 46 Q50 4 86 46 Z'/><path d='${scallops(14, 46, 8, 9, 7)}'/><path d='M50 50 V94 M50 21 V25'/><circle cx='50' cy='17' r='4' fill='C' stroke='none'/>`,
    // Peces dorados: la pareja, cabezas arriba, mirándose.
    peces: `<g transform='translate(37 54) rotate(-72)'>${fish}</g><g transform='translate(63 54) scale(-1 1) rotate(-72)'>${fish}</g>`,
    // Jarrón del tesoro: joya arriba, cuello, panza con banda y pie.
    jarron: `<path d='M50 6 Q59 15 50 25 Q41 15 50 6 Z'/><path d='M36 31 H64 M43 40 L45 31 M57 40 L55 31'/><ellipse cx='50' cy='61' rx='25' ry='21'/><path d='M27 57 Q50 66 73 57'/><path d='M41 82 L37 93 H63 L59 82'/>`,
    // Loto: cinco pétalos desde la base, sobre una base curva.
    loto: `<path d='M50 78 C38 62 40 38 50 22 C60 38 62 62 50 78 Z'/><path transform='rotate(-36 50 78)' d='M50 78 C41 64 42 46 50 33 C58 46 59 64 50 78'/><path transform='rotate(36 50 78)' d='M50 78 C41 64 42 46 50 33 C58 46 59 64 50 78'/><path transform='rotate(-70 50 78)' d='M50 78 C43 68 44 56 50 46 C56 56 57 68 50 78'/><path transform='rotate(70 50 78)' d='M50 78 C43 68 44 56 50 46 C56 56 57 68 50 78'/><path d='M22 84 Q50 94 78 84'/>`,
    // Caracola: espira arriba (tres vueltas), cuerpo ancho y la punta del
    // sifón abajo; la abertura se curva hacia la derecha.
    caracola: `<path d='M50 6 C56 6 61 11 63 17 C74 22 82 34 80 50 C78 68 64 82 51 95 C38 82 23 68 21 50 C19 34 27 22 38 17 C40 11 44 6 50 6 Z'/><path d='M39 17 Q50 22 62 17 M30 29 Q50 37 72 29'/><path d='M58 38 C72 46 70 70 51 88'/><path d='M58 38 C50 44 50 56 58 62'/>`,
    // Nudo infinito: la trama en rombo con un lazo en cada punta.
    nudo: `<g transform='rotate(45 50 50)'><rect x='31' y='31' width='38' height='38'/><path d='M43.7 31 V69 M56.3 31 V69 M31 43.7 H69 M31 56.3 H69'/></g><circle cx='50' cy='17' r='7'/><circle cx='50' cy='83' r='7'/><circle cx='17' cy='50' r='7'/><circle cx='83' cy='50' r='7'/>`,
    // Estandarte de la victoria: mástil, copa, cilindro con bandas y flecos.
    estandarte: `<path d='M50 94 V67 M50 25 V18'/><circle cx='50' cy='13' r='4' fill='C' stroke='none'/><path d='M33 27 Q50 17 67 27'/><rect x='34' y='27' width='32' height='39' rx='3'/><path d='M34 39 H66 M34 51 H66'/><path d='${scallops(34, 66, 4, 8, 7)}'/><path d='M33 28 Q24 44 29 60 M67 28 Q76 44 71 60'/>`,
    // Rueda del dharma: aro, cubo, ocho rayos y sus remates.
    rueda: `<circle cx='50' cy='50' r='30'/><circle cx='50' cy='50' r='9'/><path d='${wheelSpokes}'/>${wheelKnobs}`,
};

const NAMES = Object.keys(SYMBOLS);

function rng(seed) {
    return () => {
        seed = (seed * 1664525 + 1013904223) % 4294967296;

        return seed / 4294967296;
    };
}

function tile({ w, h, rounds, minSize, maxSize, seed }) {
    const rand = rng(seed);
    // Cada vuelta usa los ocho una vez, en otro orden: así ninguno falta ni
    // se amontona.
    const queue = [];

    for (let r = 0; r < rounds; r++) {
        const order = [...NAMES];

        for (let i = order.length - 1; i > 0; i--) {
            const j = Math.floor(rand() * (i + 1));
            [order[i], order[j]] = [order[j], order[i]];
        }

        queue.push(...order);
    }

    const placed = [];
    let tries = 0;

    while (placed.length < queue.length && tries++ < 20000) {
        const size = minSize + rand() * (maxSize - minSize);
        const x = rand() * w;
        const y = rand() * h;
        // Distancia mínima medida "dando la vuelta" (el mosaico se repite).
        const far = placed.every((q) => {
            const dx = Math.min(Math.abs(q.x - x), w - Math.abs(q.x - x));
            const dy = Math.min(Math.abs(q.y - y), h - Math.abs(q.y - y));

            return Math.hypot(dx, dy) > (q.size + size) * 0.85;
        });

        if (!far) {
            continue;
        }

        placed.push({
            name: queue[placed.length],
            x,
            y,
            size,
            rot: -22 + rand() * 44,
            op: 0.6 + rand() * 0.4,
        });
    }

    const uses = [];

    for (const p of placed) {
        const half = p.size / 2;

        for (const ox of [-w, 0, w]) {
            for (const oy of [-h, 0, h]) {
                const cx = p.x + ox;
                const cy = p.y + oy;

                if (
                    cx + half < 0 ||
                    cx - half > w ||
                    cy + half < 0 ||
                    cy - half > h
                ) {
                    continue;
                }

                uses.push(
                    `<use href='#${p.name}' x='${(-half).toFixed(1)}' y='${(-half).toFixed(1)}' width='${p.size.toFixed(1)}' height='${p.size.toFixed(1)}' opacity='${p.op.toFixed(2)}' transform='translate(${cx.toFixed(1)} ${cy.toFixed(1)}) rotate(${p.rot.toFixed(1)})'/>`,
                );
            }
        }
    }

    return { placed: placed.length, wanted: queue.length, body: uses.join('') };
}

const defs = (color) =>
    NAMES.map(
        (name) =>
            `<symbol id='${name}' viewBox='0 0 100 100'><g fill='none' stroke='${color}' stroke-width='3.2' stroke-linecap='round' stroke-linejoin='round'>${SYMBOLS[name].replaceAll("'C'", `'${color}'`)}</g></symbol>`,
    ).join('');

const svg = (w, h, body, color, opacity) =>
    `<svg xmlns='http://www.w3.org/2000/svg' width='${w}' height='${h}' viewBox='0 0 ${w} ${h}' opacity='${opacity}'><defs>${defs(color)}</defs>${body}</svg>`;

const uri = (s) =>
    `url("data:image/svg+xml,${s.replace(/#/g, '%23').replace(/</g, '%3C').replace(/>/g, '%3E')}")`;

// Arena del mala en claro, ámbar pálido en oscuro: los mismos palos que el
// degradado de --app-backdrop, para que los símbolos se lean como parte de él.
const TILE = { w: 560, h: 500, rounds: 2, minSize: 38, maxSize: 66, seed: 108 };
const LIGHT = { color: '#9c7243', opacity: 0.13 };
const DARK = { color: '#e2c497', opacity: 0.075 };

// Tarjetas (la ficha del mantra en la práctica): mosaico más chico y de otra
// proporción, para que no "rime" con el del fondo que se ve alrededor, y
// símbolos más chicos. Un poco más tenue: ahí encima va el texto del mantra.
// Símbolos al doble de los primeros (eran 24–38): el mosaico creció lo justo
// para que entren los ocho sin pisarse y se vean unos cinco por ficha en el
// celular.
const CARD = { w: 460, h: 350, rounds: 1, minSize: 48, maxSize: 76, seed: 21 };
const CARD_LIGHT = { color: '#9c7243', opacity: 0.11 };
const CARD_DARK = { color: '#e2c497', opacity: 0.07 };

const result = tile(TILE);
const card = tile(CARD);

const css = `/* GENERADO por resources/images/generar-simbolos.mjs: no editar a mano.
   Los ocho símbolos auspiciosos, en mosaico: --auspicious detrás del
   contenido (ver el fondo de la app en app.css) y --auspicious-card en la
   ficha del mantra (components/practice/MantraCard.vue). */
:root {
    --auspicious: ${uri(svg(TILE.w, TILE.h, result.body, LIGHT.color, LIGHT.opacity))};
    --auspicious-size: ${TILE.w}px ${TILE.h}px;
    --auspicious-card: ${uri(svg(CARD.w, CARD.h, card.body, CARD_LIGHT.color, CARD_LIGHT.opacity))};
    --auspicious-card-size: ${CARD.w}px ${CARD.h}px;
}

.dark {
    --auspicious: ${uri(svg(TILE.w, TILE.h, result.body, DARK.color, DARK.opacity))};
    --auspicious-card: ${uri(svg(CARD.w, CARD.h, card.body, CARD_DARK.color, CARD_DARK.opacity))};
}
`;

writeFileSync(resolve(here, '../css/simbolos.css'), css);

if (process.argv[2]) {
    const body = result.body;
    const preview = svg(
        TILE.w * 2,
        TILE.h * 2,
        `${body}<g transform='translate(${TILE.w} 0)'>${body}</g><g transform='translate(0 ${TILE.h})'>${body}</g><g transform='translate(${TILE.w} ${TILE.h})'>${body}</g>`,
        '#5b4126',
        1,
    );
    writeFileSync(process.argv[2], preview);
}

console.log(
    `fondo: ${result.placed}/${result.wanted}, tarjeta: ${card.placed}/${card.wanted}, css: ${css.length} bytes`,
);
