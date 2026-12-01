<?php

use App\Enums\TextSize;
use App\Models\User;

test('viene en Normal por defecto, la opción del medio', function () {
    expect(TextSize::default())->toBe(TextSize::Normal)
        ->and(TextSize::cases()[1])->toBe(TextSize::Normal)
        ->and(User::factory()->create()->text_size)->toBe(TextSize::Normal);
});

/*
 * En porcentaje y no en px: un tamaño en px pisa el que la persona configuró
 * en su navegador. Si esto pasa a px, se rompe esa composición sin síntoma.
 */
test('los tamaños se expresan en porcentaje', function () {
    foreach (TextSize::cases() as $case) {
        expect($case->percentage())->toEndWith('%');
    }

    expect(TextSize::Normal->percentage())->toBe('100%');
});

test('el css tiene una regla por cada tamaño, con el mismo porcentaje que el enum', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    foreach (TextSize::cases() as $case) {
        expect($css)->toMatch(
            "/html\[data-text-size='{$case->value}'\]\s*\{\s*font-size:\s*".preg_quote($case->percentage(), '/').';/'
        );
    }
});

test('escribe el atributo en el html de un invitado, sin depender de JavaScript', function () {
    expect($this->get('/login')->getContent())->toContain('data-text-size="normal"');
});

test('un invitado puede cambiar el tamaño y se recuerda por la cookie', function () {
    $this->put(route('text-size.update'), ['text_size' => 'large'])
        ->assertRedirect()
        ->assertCookie('text_size', 'large', encrypted: false);

    expect($this->withUnencryptedCookie('text_size', 'large')->get('/login')->getContent())
        ->toContain('data-text-size="large"');
});

test('con sesión se guarda en la cuenta y avisa con un toast', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('text-size.update'), ['text_size' => 'small'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    expect($user->refresh()->text_size)->toBe(TextSize::Small);
});

/*
 * El caso que motiva la columna: la persona entra desde otro teléfono, con
 * otra cookie (o ninguna). Manda la cuenta.
 */
test('la cuenta manda por encima de la cookie', function () {
    $user = User::factory()->create();
    $user->forceFill(['text_size' => TextSize::Large])->save();

    $html = $this->actingAs($user)
        ->withUnencryptedCookie('text_size', 'small')
        ->get(route('practice.index'))
        ->getContent();

    expect($html)->toContain('data-text-size="large"');
});

test('rechaza un tamaño que no existe', function () {
    $this->put(route('text-size.update'), ['text_size' => 'gigante'])
        ->assertSessionHasErrors('text_size');
});

test('una cookie con basura cae en el tamaño por defecto', function () {
    expect($this->withUnencryptedCookie('text_size', 'jajaja')->get('/login')->getContent())
        ->toContain('data-text-size="normal"');
});

test('Apariencia recibe los tres tamaños con su escala', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Appearance')
            ->where('textSize', 'normal')
            ->has('textSizes', 3)
            // La escala es lo que permite dibujar cada opción a su tamaño real.
            ->has('textSizes.0', fn ($option) => $option
                ->where('value', 'small')
                ->where('scale', 87.5)
                ->etc()
            )
        );
});
