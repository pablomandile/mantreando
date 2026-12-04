<?php

use App\Models\Mantra;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Estadísticas de uso por cuenta. Lo central es que sean SOLO del
 * administrador: muestran mails y actividad de todas las cuentas.
 */
function usageSession(User $user, Mantra $mantra, string $localDate, int $recitations, int $seconds = 600): void
{
    test()->actingAs($user)->postJson('/api/v1/practice-sessions', [
        'sessions' => [[
            'uuid' => (string) Str::uuid(),
            'mantra_id' => $mantra->id,
            'mode' => 'assisted',
            'recitations' => $recitations,
            'completed_malas' => intdiv($recitations, 108),
            'started_at' => "{$localDate}T09:00:00-03:00",
            'ended_at' => "{$localDate}T09:30:00-03:00",
            'duration_seconds' => $seconds,
            'local_date' => $localDate,
        ]],
    ])->assertOk();
}

test('una cuenta común no puede ver el uso', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin/usage')
        ->assertForbidden();
});

test('sin sesión manda al login', function () {
    $this->get('/admin/usage')->assertRedirect('/login');
});

test('el admin ve el uso de cada cuenta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $active = User::factory()->create(['name' => 'Activa']);
    $idle = User::factory()->create(['name' => 'Sin práctica']);
    $mantra = Mantra::factory()->create();

    $today = now($admin->timezone)->toDateString();
    $yesterday = now($admin->timezone)->subDay()->toDateString();
    $old = now($admin->timezone)->subDays(60)->toDateString();

    usageSession($active, $mantra, $today, 108, 900);
    usageSession($active, $mantra, $yesterday, 54, 300);
    usageSession($active, $mantra, $old, 1000, 3600);

    $this->actingAs($admin)
        ->get('/admin/usage')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Usage')
            ->where('filters.sort', 'recent')
            ->where('summary.users', 3)
            ->where('summary.practiced_7d', 1)
            ->where('summary.practiced_30d', 1)
            ->where('summary.recitations_30d', 162)
            ->has('series', 30)
            ->where('series.29.value', 1)
            ->has('users', 3)
        );

    $users = collect($this->actingAs($admin)->get('/admin/usage')->viewData('page')['props']['users'])
        ->keyBy('id');

    expect($users[$active->id])
        ->recitations->toBe(1162)
        ->recitations_30d->toBe(162)
        ->duration_30d->toBe(1200)
        ->active_days_30d->toBe(2)
        ->sessions->toBe(3)
        ->last_practice->toBe($today)
        ->and($users[$idle->id])
        ->recitations->toBe(0)
        ->last_practice->toBeNull();
});

test('ordena por recitaciones', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $few = User::factory()->create();
    $many = User::factory()->create();
    $mantra = Mantra::factory()->create();
    $today = now()->toDateString();

    usageSession($few, $mantra, $today, 10);
    usageSession($many, $mantra, $today, 500);

    $ids = collect($this->actingAs($admin)->get('/admin/usage?sort=recitations')->viewData('page')['props']['users'])
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$many->id, $few->id, $admin->id]);
});

test('no expone datos privados de la práctica', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $props = $this->actingAs($admin)->get('/admin/usage')->viewData('page')['props'];

    expect(array_keys($props['users'][0]))
        ->not->toContain('password')
        ->not->toContain('two_factor_secret')
        ->not->toContain('remember_token');
});

test('anota la última vez que la cuenta abrió la app, sin escribir en cada request', function () {
    $user = User::factory()->create();
    expect($user->fresh()->last_seen_at)->toBeNull();

    $this->travelTo(now()->startOfMinute());
    $this->actingAs($user)->get('/stats')->assertOk();
    $first = $user->fresh()->last_seen_at;
    expect($first)->not->toBeNull();

    // Dentro del intervalo no vuelve a escribir.
    $this->travel(2)->minutes();
    $this->actingAs($user->fresh())->get('/stats')->assertOk();
    expect($user->fresh()->last_seen_at->equalTo($first))->toBeTrue();

    // Pasado el intervalo, sí.
    $this->travel(10)->minutes();
    $this->actingAs($user->fresh())->get('/stats')->assertOk();
    expect($user->fresh()->last_seen_at->gt($first))->toBeTrue();
});

test('anotar la visita no cambia updated_at', function () {
    $user = User::factory()->create();
    $updatedAt = $user->fresh()->updated_at;

    $this->travel(1)->hour();
    $this->actingAs($user)->get('/stats')->assertOk();

    expect($user->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

test('el menú muestra el ítem solo al admin', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/stats')
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', true));

    // Recién creada no trae la columna cargada (la pone el default de la base):
    // ausente y false valen lo mismo para el menú.
    $user = $this->actingAs(User::factory()->create())
        ->get('/stats')
        ->viewData('page')['props']['auth']['user'];

    expect($user['is_admin'] ?? false)->toBeFalse();
});
