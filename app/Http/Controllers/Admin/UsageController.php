<?php

namespace App\Http\Controllers\Admin;

use App\Models\DailyAggregate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Estadísticas de uso por cuenta, solo para el administrador (la ruta pide
 * `can:admin`). Igual que las estadísticas personales, lee de
 * daily_aggregates —la fila total-del-día, mantra_key = 0— y nunca de las
 * sesiones crudas. Muestra cuánto se usa la app, no qué se ora: nada de la
 * lista de oración ni de las notas de los retiros.
 */
class UsageController
{
    private const SORTS = ['recent', 'recitations', 'signup'];

    public function __invoke(Request $request): Response
    {
        $sort = in_array($request->query('sort'), self::SORTS, true)
            ? (string) $request->query('sort')
            : 'recent';

        $admin = $request->user();

        try {
            $today = now($admin?->timezone ?: config('app.timezone'));
        } catch (\Throwable) {
            $today = now();
        }

        $from7 = $today->copy()->subDays(6)->toDateString();
        $from30 = $today->copy()->subDays(29)->toDateString();

        // ── Por cuenta: una sola consulta agrupada ──────────────────────
        $perUser = DailyAggregate::query()
            ->where('mantra_key', 0)
            ->groupBy('user_id')
            ->selectRaw(
                'user_id,
                SUM(recitations) as recitations,
                SUM(sessions_count) as sessions,
                SUM(duration_seconds) as duration_seconds,
                MAX(local_date) as last_practice,
                SUM(CASE WHEN local_date >= ? THEN recitations ELSE 0 END) as recitations_30d,
                SUM(CASE WHEN local_date >= ? THEN duration_seconds ELSE 0 END) as duration_30d,
                SUM(CASE WHEN local_date >= ? THEN 1 ELSE 0 END) as active_days_30d',
                [$from30, $from30, $from30],
            )
            ->toBase()
            ->get()
            ->keyBy('user_id');

        $users = User::query()
            ->get(['id', 'name', 'email', 'avatar', 'google_id', 'is_admin', 'created_at', 'last_seen_at'])
            ->map(function (User $user) use ($perUser) {
                $row = $perUser->get($user->id);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatar_url,
                    'is_admin' => $user->is_admin,
                    'via_google' => $user->google_id !== null,
                    'created_at' => $user->created_at?->toIso8601String(),
                    'last_seen_at' => $user->last_seen_at?->toIso8601String(),
                    'last_practice' => $row?->last_practice ? substr((string) $row->last_practice, 0, 10) : null,
                    'recitations' => (int) ($row->recitations ?? 0),
                    'sessions' => (int) ($row->sessions ?? 0),
                    'duration_seconds' => (int) ($row->duration_seconds ?? 0),
                    'recitations_30d' => (int) ($row->recitations_30d ?? 0),
                    'duration_30d' => (int) ($row->duration_30d ?? 0),
                    'active_days_30d' => (int) ($row->active_days_30d ?? 0),
                ];
            });

        $users = match ($sort) {
            'recitations' => $users->sortByDesc('recitations'),
            'signup' => $users->sortByDesc('created_at'),
            // Lo más reciente entre abrir la app y practicar: la práctica sin
            // conexión se sincroniza tarde, y una cuenta sin last_seen_at
            // (anterior a esta columna) igual tiene su última práctica.
            default => $users->sortByDesc(fn (array $u) => max(
                $u['last_seen_at'] ? Carbon::parse($u['last_seen_at'])->getTimestamp() : 0,
                $u['last_practice'] ? Carbon::parse($u['last_practice'])->getTimestamp() : 0,
            )),
        };

        // ── Resumen ─────────────────────────────────────────────────────
        $practiced = fn (string $from) => $perUser
            ->filter(fn ($row) => substr((string) $row->last_practice, 0, 10) >= $from)
            ->count();

        // ── Cuentas que practicaron, día por día ────────────────────────
        $daily = DailyAggregate::query()
            ->where('mantra_key', 0)
            ->where('local_date', '>=', $from30)
            ->selectRaw('local_date, COUNT(DISTINCT user_id) as users')
            ->groupBy('local_date')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($row) => [substr((string) $row->local_date, 0, 10) => (int) $row->users]);

        $from = Carbon::parse($from30);
        $series = collect(range(0, 29))->map(function (int $i) use ($from, $daily) {
            $date = $from->copy()->addDays($i)->toDateString();

            return ['key' => $date, 'value' => (int) ($daily[$date] ?? 0)];
        });

        return Inertia::render('admin/Usage', [
            'filters' => ['sort' => $sort],
            'summary' => [
                'users' => $users->count(),
                'new_30d' => User::where('created_at', '>=', $today->copy()->subDays(29)->startOfDay())->count(),
                'seen_7d' => User::where('last_seen_at', '>=', $today->copy()->subDays(6)->startOfDay())->count(),
                'practiced_7d' => $practiced($from7),
                'practiced_30d' => $practiced($from30),
                'recitations_30d' => (int) $perUser->sum('recitations_30d'),
            ],
            'series' => $series,
            'users' => $users->values(),
        ]);
    }
}
