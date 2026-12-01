<?php

namespace App\Enums;

/**
 * Tamaño de letra de la app: tres opciones, la del medio por defecto.
 *
 * El default es Normal (el 100 % sobre el que está diseñada la app): nadie
 * hereda el chico, se elige. Quien necesita más, elige Grande.
 *
 * Los valores son porcentajes y no píxeles, y eso no es cosmético. Un
 * `font-size: 18px` en la raíz PISA el tamaño que la persona ya configuró en
 * su navegador — que es justo lo que alguien con poca vista probablemente ya
 * tocó. Con un porcentaje las dos preferencias se multiplican: navegador en
 * 120 % × Grande 112,5 % = 135 %, lo que pidió dos veces.
 *
 * Tailwind mide en `rem`, así que mover la raíz escala la tipografía Y el
 * espaciado. Lo que NO escala son los breakpoints (`md:`): las media queries
 * se miden en px contra el viewport. Por eso la revisión de desborde es una
 * matriz de anchos × tamaños, no un chequeo suelto.
 */
enum TextSize: string
{
    /**
     * El default como constante: duplica a `default()` porque el `$attributes`
     * de User solo admite expresiones constantes.
     */
    public const string DEFAULT = 'normal';

    case Small = 'small';
    case Normal = 'normal';
    case Large = 'large';

    public static function default(): self
    {
        return self::from(self::DEFAULT);
    }

    /**
     * El caso, o el default si el valor no es ninguno. La cookie la escribe
     * el cliente y puede traer cualquier cosa: un valor desconocido cae en el
     * default y no rompe la página.
     */
    public static function fromInput(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::default();
    }

    /** Porcentaje que se aplica al `font-size` de `:root`. */
    public function percentage(): string
    {
        return match ($this) {
            self::Small => '87.5%',
            self::Normal => '100%',
            self::Large => '112.5%',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Small => __('Pequeña'),
            self::Normal => __('Normal'),
            self::Large => __('Grande'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Small => __('Entra más en pantalla.'),
            self::Normal => __('El tamaño con el que viene la app.'),
            self::Large => __('Más fácil de leer. Entra menos en pantalla.'),
        };
    }

    /**
     * El porcentaje como número: Ajustes dibuja la muestra de cada opción a
     * su tamaño real, y para eso necesita la proporción contra la vigente.
     */
    public function scale(): float
    {
        return (float) rtrim($this->percentage(), '%');
    }

    /**
     * Para el selector de Ajustes, de menor a mayor.
     *
     * @return list<array{value: string, label: string, description: string, scale: float}>
     */
    public static function options(): array
    {
        return array_map(static fn (self $case): array => [
            'value' => $case->value,
            'label' => $case->label(),
            'description' => $case->description(),
            'scale' => $case->scale(),
        ], self::cases());
    }
}
