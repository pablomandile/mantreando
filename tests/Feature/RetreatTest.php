<?php

use App\Models\Retreat;
use App\Models\RetreatDeity;
use App\Models\RetreatMantra;
use App\Models\RetreatProgress;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Sin acentos en lo que se busca con assertSee: los props de Inertia viajan
// JSON-escapados y no matchean.

/** Una deidad con sus etapas, como la carga el admin. */
function deityWithStages(string $name = 'Vajrasattva', array $goals = [100000, 10000]): RetreatDeity
{
    $deity = RetreatDeity::factory()->create([
        'name' => $name,
        'slug' => strtolower($name),
    ]);

    foreach ($goals as $index => $goal) {
        RetreatMantra::factory()->create([
            'retreat_deity_id' => $deity->id,
            'position' => $index + 1,
            'name' => 'Etapa '.($index + 1),
            'goal' => $goal,
        ]);
    }

    return $deity->fresh();
}

test('sin retiro activo la pantalla ofrece elegir deidad', function () {
    deityWithStages();

    $this->actingAs(User::factory()->create())
        ->get('/retreats')
        ->assertOk()
        ->assertSee('Vajrasattva')
        ->assertInertia(fn (Assert $page) => $page
            ->where('retreat', null)
            ->where('canManageDeities', false)
            ->etc());
});

test('activar una deidad abre el retiro con su fecha de inicio', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/retreats/activate', [
            'retreat_deity_id' => $deity->id,
            'local_date' => '2026-08-30',
        ])
        ->assertRedirect();

    $retreat = Retreat::first();

    expect($retreat->user_id)->toBe($user->id)
        ->and($retreat->retreat_deity_id)->toBe($deity->id)
        ->and($retreat->started_on->toDateString())->toBe('2026-08-30')
        ->and($retreat->completed_on)->toBeNull();
});

test('la etapa en curso es la primera sin cerrar', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);

    $first = $deity->mantras()->first();

    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->where('retreat.current_stage_id', $first->id)
            ->count('retreat.stages', 2)
            ->etc());
});

test('el conteo se guarda con el valor absoluto y no se duplica', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    $stage = $deity->mantras()->first();

    foreach ([37, 37, 120] as $count) {
        $this->actingAs($user)
            ->patch("/retreats/{$retreat->id}/count", [
                'retreat_mantra_id' => $stage->id,
                'count' => $count,
            ])
            ->assertRedirect();
    }

    expect(RetreatProgress::count())->toBe(1)
        ->and(RetreatProgress::first()->count)->toBe(120);
});

test('se puede contar por encima de la cifra', function () {
    $deity = deityWithStages('Migtsema', [100]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    $stage = $deity->mantras()->first();

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}/count", [
            'retreat_mantra_id' => $stage->id,
            'count' => 240,
        ])
        ->assertRedirect();

    expect(RetreatProgress::first()->count)->toBe(240)
        // La etapa sigue abierta: la cierra el usuario, no la cifra.
        ->and(RetreatProgress::first()->completed_on)->toBeNull();
});

test('una etapa de otra deidad no entra en este retiro', function () {
    $deity = deityWithStages();
    $ajena = deityWithStages('Heruka', [100]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}/count", [
            'retreat_mantra_id' => $ajena->mantras()->first()->id,
            'count' => 10,
        ])
        ->assertSessionHasErrors('retreat_mantra_id');

    expect(RetreatProgress::count())->toBe(0);
});

test('cerrar una etapa deja la siguiente en curso y la ultima completa el retiro', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    [$first, $second] = $deity->mantras()->get()->all();

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}/stage", [
            'retreat_mantra_id' => $first->id,
            'completed' => true,
            'local_date' => '2026-09-01',
        ])
        ->assertRedirect();

    expect($retreat->fresh()->currentStage()->id)->toBe($second->id)
        ->and($retreat->fresh()->completed_on)->toBeNull();

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}/stage", [
            'retreat_mantra_id' => $second->id,
            'completed' => true,
            'local_date' => '2026-09-02',
        ])
        ->assertRedirect();

    expect($retreat->fresh()->currentStage())->toBeNull()
        ->and($retreat->fresh()->completed_on->toDateString())->toBe('2026-09-02');
});

test('cambiar de deidad no pierde lo contado', function () {
    $primera = deityWithStages('Vajrasattva', [100]);
    $segunda = deityWithStages('Heruka', [100]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $primera->id]);
    $retreat = Retreat::first();

    $this->actingAs($user)->patch("/retreats/{$retreat->id}/count", [
        'retreat_mantra_id' => $primera->mantras()->first()->id,
        'count' => 42,
    ]);

    // Se pasa a la otra y se vuelve.
    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $segunda->id]);

    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->where('retreat.deity.name', 'Heruka')
            ->etc());

    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $primera->id]);

    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->where('retreat.deity.name', 'Vajrasattva')
            ->where('retreat.stages.0.count', 42)
            ->etc());

    expect(Retreat::count())->toBe(2);
});

test('un usuario no toca el retiro de otro', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ajeno = Retreat::factory()->ownedBy($other)->create(['retreat_deity_id' => $deity->id]);
    $stage = $deity->mantras()->first();

    $this->actingAs($user)
        ->patch("/retreats/{$ajeno->id}/count", [
            'retreat_mantra_id' => $stage->id,
            'count' => 500,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->patch("/retreats/{$ajeno->id}/stage", [
            'retreat_mantra_id' => $stage->id,
            'completed' => true,
        ])
        ->assertForbidden();

    expect(RetreatProgress::count())->toBe(0);
});

test('las notas y la dedicacion se guardan por separado', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}", ['notes' => 'Hoy costo mas sostener la postura.'])
        ->assertRedirect();

    // Guardar solo la dedicacion no pisa las notas: 'sometimes' hace que
    // validate() devuelva unicamente lo que vino en el request.
    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}", ['dedications' => 'Que todos los seres tengan felicidad.'])
        ->assertRedirect();

    expect($retreat->fresh()->notes)->toBe('Hoy costo mas sostener la postura.')
        ->and($retreat->fresh()->dedications)->toBe('Que todos los seres tengan felicidad.');
});

test('reiniciar el conteo pide el nombre exacto de la deidad', function () {
    $deity = deityWithStages('Vajrasattva', [100000, 10000]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    [$first, $second] = $deity->mantras()->get()->all();

    RetreatProgress::factory()->create([
        'retreat_id' => $retreat->id,
        'retreat_mantra_id' => $first->id,
        'count' => 100000,
        'completed_on' => '2026-09-01',
    ]);
    RetreatProgress::factory()->create([
        'retreat_id' => $retreat->id,
        'retreat_mantra_id' => $second->id,
        'count' => 4200,
    ]);
    $retreat->update(['completed_on' => '2026-09-01']);

    // El nombre equivocado no reinicia nada.
    $this->actingAs($user)
        ->post("/retreats/{$retreat->id}/reset", ['confirm_name' => 'Heruka'])
        ->assertSessionHasErrors('confirm_name');

    expect(RetreatProgress::sum('count'))->toBe(104200);

    // El nombre correcto (sin importar mayusculas ni espacios) reinicia todo.
    $this->actingAs($user)
        ->post("/retreats/{$retreat->id}/reset", ['confirm_name' => ' vajrasattva '])
        ->assertRedirect();

    expect(RetreatProgress::sum('count'))->toBe(0)
        ->and(RetreatProgress::whereNotNull('completed_on')->count())->toBe(0)
        ->and($retreat->fresh()->completed_on)->toBeNull();
});

test('un usuario no reinicia ni edita el retiro de otro', function () {
    $deity = deityWithStages();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ajeno = Retreat::factory()->ownedBy($other)->create(['retreat_deity_id' => $deity->id]);

    $this->actingAs($user)
        ->post("/retreats/{$ajeno->id}/reset", ['confirm_name' => $deity->name])
        ->assertForbidden();

    $this->actingAs($user)
        ->patch("/retreats/{$ajeno->id}", ['notes' => 'ajeno'])
        ->assertForbidden();

    expect($ajeno->fresh()->notes)->toBeNull();
});

test('volver a elegir una deidad guardada no la saca del historial: arranca un retiro nuevo', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $archived = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-08-01',
        'archived_on' => '2026-08-02',
        'is_active' => false,
        'notes' => 'Lo que anoté',
    ]);

    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $deity->id]);

    expect($archived->fresh()->archived_on?->toDateString())->toBe('2026-08-02')
        ->and($archived->fresh()->is_active)->toBeFalse()
        ->and(Retreat::count())->toBe(2);

    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->whereNot('retreat.id', $archived->id)
            ->where('retreat.deity.name', 'Migtsema')
            ->where('retreat.completed_on', null)
            ->where('retreat.notes', null)
            ->where('retreat.stages.0.count', 0)
            ->etc());

    $this->actingAs($user)
        ->get('/retreats/history')
        ->assertInertia(fn (Assert $page) => $page
            ->count('retreats', 1)
            ->where('retreats.0.notes', 'Lo que anoté')
            ->etc());
});

test('ir y volver de deidad despues de guardar no pierde el historial', function () {
    // El caso que se reportó: terminar Vajrayoguini, guardar, pasar a otra
    // deidad, volver, y que lo guardado siga en el historial.
    $vajrayoguini = deityWithStages('Vajrayoguini', [10]);
    $otra = deityWithStages('Heruka', [10]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $vajrayoguini->id]);
    $retreat = Retreat::first();
    $stage = $vajrayoguini->mantras()->first();

    $this->actingAs($user)->patch("/retreats/{$retreat->id}/count", ['retreat_mantra_id' => $stage->id, 'count' => 12]);
    $this->actingAs($user)->patch("/retreats/{$retreat->id}/stage", ['retreat_mantra_id' => $stage->id, 'completed' => true]);
    $this->actingAs($user)->post("/retreats/{$retreat->id}/archive", ['notes' => 'Notas del retiro']);

    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $otra->id]);
    $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $vajrayoguini->id]);

    $this->actingAs($user)
        ->get('/retreats/history')
        ->assertInertia(fn (Assert $page) => $page
            ->count('retreats', 1)
            ->where('retreats.0.id', $retreat->id)
            ->where('retreats.0.notes', 'Notas del retiro')
            ->where('retreats.0.stages.0.count', 12)
            ->etc());
});

test('la misma deidad puede quedar varias veces en el historial', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $stage = $deity->mantras()->first();

    foreach (['Primera vez', 'Segunda vez'] as $notes) {
        $this->actingAs($user)->post('/retreats/activate', ['retreat_deity_id' => $deity->id]);
        $retreat = $user->retreats()->where('is_active', true)->first();
        $this->actingAs($user)->patch("/retreats/{$retreat->id}/stage", ['retreat_mantra_id' => $stage->id, 'completed' => true]);
        $this->actingAs($user)->post("/retreats/{$retreat->id}/archive", ['notes' => $notes]);
    }

    $this->actingAs($user)
        ->get('/retreats/history')
        ->assertInertia(fn (Assert $page) => $page->count('retreats', 2)->etc());

    // Y uno solo en curso, el nuevo, en cero.
    expect($user->retreats()->whereNull('archived_on')->count())->toBe(1);
});

test('el conteo guarda la fecha de la primera y la ultima cuenta', function () {
    $deity = deityWithStages('Migtsema', [100]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    $stage = $deity->mantras()->first();

    expect($retreat->first_counted_on)->toBeNull()
        ->and($retreat->last_counted_on)->toBeNull();

    // Un conteo en cero no cuenta como "empezar": todavia no se toco nada.
    $this->actingAs($user)->patch("/retreats/{$retreat->id}/count", [
        'retreat_mantra_id' => $stage->id,
        'count' => 0,
        'local_date' => '2026-09-01',
    ]);

    expect($retreat->fresh()->first_counted_on)->toBeNull()
        ->and($retreat->fresh()->last_counted_on->toDateString())->toBe('2026-09-01');

    // La primera cuenta real la fija.
    $this->actingAs($user)->patch("/retreats/{$retreat->id}/count", [
        'retreat_mantra_id' => $stage->id,
        'count' => 10,
        'local_date' => '2026-09-02',
    ]);

    expect($retreat->fresh()->first_counted_on->toDateString())->toBe('2026-09-02');

    // Días después: last_counted_on avanza, first_counted_on no se mueve.
    $this->actingAs($user)->patch("/retreats/{$retreat->id}/count", [
        'retreat_mantra_id' => $stage->id,
        'count' => 50,
        'local_date' => '2026-09-05',
    ]);

    expect($retreat->fresh()->first_counted_on->toDateString())->toBe('2026-09-02')
        ->and($retreat->fresh()->last_counted_on->toDateString())->toBe('2026-09-05');
});

test('reiniciar el conteo borra tambien las fechas de la primera y la ultima cuenta', function () {
    $deity = deityWithStages('Migtsema', [100]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'first_counted_on' => '2026-08-01',
        'last_counted_on' => '2026-08-15',
    ]);

    $this->actingAs($user)->post("/retreats/{$retreat->id}/reset", ['confirm_name' => $deity->name]);

    expect($retreat->fresh()->first_counted_on)->toBeNull()
        ->and($retreat->fresh()->last_counted_on)->toBeNull();
});

test('terminar todas las etapas no lo manda solo al historial', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);
    $stage = $deity->mantras()->first();

    $this->actingAs($user)->patch("/retreats/{$retreat->id}/stage", [
        'retreat_mantra_id' => $stage->id,
        'completed' => true,
        'local_date' => '2026-09-01',
    ]);

    expect($retreat->fresh()->completed_on?->toDateString())->toBe('2026-09-01')
        ->and($retreat->fresh()->archived_on)->toBeNull()
        ->and($retreat->fresh()->is_active)->toBeTrue();

    // Sigue siendo el retiro activo: la pantalla de "terminado, a guardar"
    // vuelve a aparecer, no desaparece sola.
    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->where('retreat.completed_on', '2026-09-01')
            ->etc());
});

test('guardar el retiro terminado lo archiva y deja la misma deidad en cero, sin textos', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'notes' => 'Notas viejas',
        'dedications' => 'Dedicacion',
    ]);
    RetreatProgress::create([
        'retreat_id' => $retreat->id,
        'retreat_mantra_id' => $deity->mantras()->first()->id,
        'count' => 10,
        'completed_on' => '2026-09-01',
    ]);

    $this->actingAs($user)
        ->post("/retreats/{$retreat->id}/archive", ['local_date' => '2026-09-02'])
        ->assertRedirect('/retreats/history');

    expect($retreat->fresh()->archived_on?->toDateString())->toBe('2026-09-02')
        ->and($retreat->fresh()->is_active)->toBeFalse()
        // Lo guardado queda como estaba.
        ->and($retreat->fresh()->notes)->toBe('Notas viejas')
        ->and($retreat->progress()->first()->count)->toBe(10);

    $this->actingAs($user)
        ->get('/retreats')
        ->assertInertia(fn (Assert $page) => $page
            ->whereNot('retreat.id', $retreat->id)
            ->where('retreat.deity.name', 'Migtsema')
            ->where('retreat.started_on', '2026-09-02')
            ->where('retreat.completed_on', null)
            ->where('retreat.notes', null)
            ->where('retreat.dedications', null)
            ->where('retreat.stages.0.count', 0)
            ->where('retreat.stages.0.completed_on', null)
            ->etc());
});

test('guardar toma las ultimas notas que vienen en el pedido', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'notes' => 'Borrador',
    ]);

    $this->actingAs($user)->post("/retreats/{$retreat->id}/archive", ['notes' => 'Version final']);

    expect($retreat->fresh()->notes)->toBe('Version final');
});

test('guardar dos veces no duplica el retiro nuevo', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
    ]);

    $this->actingAs($user)->post("/retreats/{$retreat->id}/archive");
    $this->actingAs($user)->post("/retreats/{$retreat->id}/archive")->assertRedirect('/retreats/history');

    expect(Retreat::count())->toBe(2)
        ->and($user->retreats()->where('is_active', true)->count())->toBe(1);
});

test('no se puede archivar un retiro sin terminar', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);

    $this->actingAs($user)
        ->post("/retreats/{$retreat->id}/archive")
        ->assertSessionHasErrors('retreat');

    expect($retreat->fresh()->archived_on)->toBeNull();
});

test('el historial trae los retiros guardados, con sus datos', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'archived_on' => '2026-09-01',
        'is_active' => false,
        'notes' => 'Nota de prueba',
        'dedications' => 'Dedicacion de prueba',
    ]);

    // Uno terminado pero todavía sin guardar no aparece.
    Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => deityWithStages('Heruka', [10])->id,
        'completed_on' => '2026-09-01',
    ]);

    $this->actingAs($user)
        ->get('/retreats/history')
        ->assertInertia(fn (Assert $page) => $page
            ->count('retreats', 1)
            ->where('retreats.0.id', $retreat->id)
            ->where('retreats.0.notes', 'Nota de prueba')
            ->where('retreats.0.dedications', 'Dedicacion de prueba')
            ->etc());
});

test('las notas de un retiro guardado se pueden editar sin sacarlo del historial', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'archived_on' => '2026-09-02',
        'is_active' => false,
        'notes' => 'Lo de entonces',
        'dedications' => 'Dedicacion',
    ]);

    $this->actingAs($user)
        ->patch("/retreats/{$retreat->id}", ['notes' => "Lo de entonces\nY algo que agrego hoy"])
        ->assertSessionHasNoErrors();

    $fresh = $retreat->fresh();
    expect($fresh->notes)->toBe("Lo de entonces\nY algo que agrego hoy")
        ->and($fresh->dedications)->toBe('Dedicacion')
        ->and($fresh->archived_on?->toDateString())->toBe('2026-09-02')
        ->and($fresh->is_active)->toBeFalse();

    $this->actingAs($user)
        ->get('/retreats/history')
        ->assertInertia(fn (Assert $page) => $page
            ->count('retreats', 1)
            ->where('retreats.0.notes', "Lo de entonces\nY algo que agrego hoy")
            ->etc());
});

test('un usuario no edita las notas del historial de otro', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $retreat = Retreat::factory()->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'archived_on' => '2026-09-02',
        'is_active' => false,
        'notes' => 'Ajenas',
    ]);

    $this->actingAs(User::factory()->create())
        ->patch("/retreats/{$retreat->id}", ['notes' => 'Pisadas'])
        ->assertForbidden();

    expect($retreat->fresh()->notes)->toBe('Ajenas');
});

test('se puede borrar un retiro del historial', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'archived_on' => '2026-09-01',
        'is_active' => false,
    ]);

    $this->actingAs($user)
        ->delete("/retreats/{$retreat->id}")
        ->assertRedirect();

    expect(Retreat::find($retreat->id))->toBeNull();
});

test('no se puede borrar un retiro que no esta en el historial', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $retreat = Retreat::factory()->ownedBy($user)->create(['retreat_deity_id' => $deity->id]);

    $this->actingAs($user)
        ->delete("/retreats/{$retreat->id}")
        ->assertSessionHasErrors('retreat');

    expect(Retreat::find($retreat->id))->not->toBeNull();
});

test('un usuario no archiva ni borra el retiro de otro', function () {
    $deity = deityWithStages('Migtsema', [10]);
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ajeno = Retreat::factory()->ownedBy($other)->create([
        'retreat_deity_id' => $deity->id,
        'completed_on' => '2026-09-01',
        'archived_on' => '2026-09-01',
    ]);

    $this->actingAs($user)
        ->post("/retreats/{$ajeno->id}/archive")
        ->assertForbidden();

    $this->actingAs($user)
        ->delete("/retreats/{$ajeno->id}")
        ->assertForbidden();

    expect(Retreat::find($ajeno->id))->not->toBeNull();
});

test('un invitado no llega al retiro', function () {
    $this->get('/retreats')->assertRedirect('/login');
});
