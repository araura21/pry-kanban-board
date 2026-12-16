<?php

namespace App\Services;

use App\Events\TareaActualizada;
use App\Events\TareaCreada;
use App\Events\TareaEliminada;
use App\Events\TareaMovida;
use App\Exceptions\ClaseServicioInvalidaException;
use App\Exceptions\ColumnaInexistenteException;
use App\Exceptions\FechaLimiteInvalidaException;
use App\Exceptions\LimiteWipAlcanzadoException;
use App\Exceptions\MotivoBloqueoRequeridoException;
use App\Exceptions\TareaNoEditableException;
use App\Exceptions\TareaNoEliminableException;
use App\Exceptions\TareaNoEncontradaException;
use App\Exceptions\TituloInvalidoException;
use App\Exceptions\TransicionNoPermitidaException;
use App\Exceptions\UsuarioNoEncontradoException;
use App\Exceptions\VersionDesactualizadaException;
use App\Models\Movimiento;
use App\Models\Tarea;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TareaService
{
    public const COLUMNAS = [
        'creado' => 'Creado',
        'por_hacer' => 'Por hacer',
        'en_progreso' => 'En progreso',
        'suspendido' => 'Suspendido',
        'hecho' => 'Hecho',
    ];

    public const TRANSICIONES = [
        'creado' => ['por_hacer'],
        'por_hacer' => ['en_progreso'],
        'en_progreso' => ['suspendido', 'hecho'],
        'suspendido' => ['en_progreso'],
        'hecho' => [],
    ];

    public const CLASES_SERVICIO = [
        'estandar' => 'Estándar',
        'urgente' => 'Urgente',
        'fecha_fija' => 'Fecha fija',
    ];

    /** Zona con la que se decide qué día es hoy. La base guarda las horas en UTC. */
    public const ZONA_HORARIA = 'America/Guayaquil';

    public const ELIMINABLES = ['creado', 'por_hacer'];

    public const EDITABLES = ['creado', 'por_hacer', 'en_progreso', 'suspendido'];

    public const BLOQUEO_WIP = 42001;

    /**
     * @return list<array<string, mixed>>
     */
    public function listar(): array
    {
        return Tarea::with(['creador', 'movidaPor'])
            ->where('archivada', false)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map->datosTablero()
            ->all();
    }

    /**
     * Tareas terminadas que ya salieron del tablero, de la más reciente a la más antigua.
     *
     * @return list<array<string, mixed>>
     */
    public function listarArchivadas(): array
    {
        return Tarea::with(['creador', 'movidaPor'])
            ->where('archivada', true)
            ->orderByDesc('finalizada_en')
            ->orderByDesc('id')
            ->get()
            ->map->datosTablero()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPorUsuario(int $usuarioId): array
    {
        return Tarea::with(['creador', 'movidaPor'])
            ->where('archivada', false)
            ->where('user_id', $usuarioId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map->datosTablero()
            ->all();
    }

    public function crear(int $usuarioId, string $titulo, string $claseServicio = 'estandar', ?string $fechaLimite = null): array
    {
        $titulo = trim($titulo);
        if ($titulo === '' || mb_strlen($titulo) > 100) {
            Log::channel('tablero')->warning('Creación rechazada', [
                'usuario' => $usuarioId,
                'motivo' => 'Título inválido',
            ]);

            throw new TituloInvalidoException;
        }
        if (! array_key_exists($claseServicio, self::CLASES_SERVICIO)) {
            Log::channel('tablero')->warning('Creación rechazada', [
                'usuario' => $usuarioId,
                'clase_servicio' => $claseServicio,
                'motivo' => 'Clase de servicio inválida',
            ]);

            throw new ClaseServicioInvalidaException;
        }
        // La fecha límite solo tiene sentido en Fecha fija; en las demás clases se ignora.
        $fechaLimite = $claseServicio === 'fecha_fija' ? $fechaLimite : null;
        if ($claseServicio === 'fecha_fija' && ! $this->esFechaLimiteValida($fechaLimite)) {
            Log::channel('tablero')->warning('Creación rechazada', [
                'usuario' => $usuarioId,
                'fecha_limite' => $fechaLimite,
                'motivo' => 'Fecha límite inválida',
            ]);

            throw new FechaLimiteInvalidaException;
        }
        $this->exigirUsuario($usuarioId);
        $tarea = new Tarea([
            'user_id' => $usuarioId,
            'titulo' => $titulo,
            'clase_servicio' => $claseServicio,
            'fecha_limite' => $fechaLimite,
        ]);
        $tarea->save();
        Log::channel('tablero')->info('Tarea creada', [
            'tarea' => $tarea->id,
            'usuario' => $usuarioId,
            'estado_nuevo' => $tarea->estado,
            'clase_servicio' => $tarea->clase_servicio,
        ]);
        $datos = $tarea->load(['creador', 'movidaPor'])->datosTablero();

        return ['tarea' => $datos, 'aviso' => $this->difundir(new TareaCreada($datos))];
    }

    public function editar(int $tareaId, string $titulo, int $usuarioId, int $version): array
    {
        $titulo = trim($titulo);
        if ($titulo === '' || mb_strlen($titulo) > 100) {
            Log::channel('tablero')->warning('Edición rechazada', [
                'tarea' => $tareaId,
                'usuario' => $usuarioId,
                'motivo' => 'Título inválido',
            ]);

            throw new TituloInvalidoException;
        }
        $this->exigirUsuario($usuarioId);
        $nombreEditor = (string) User::whereKey($usuarioId)->value('name');

        $tarea = DB::transaction(function () use ($tareaId, $titulo, $usuarioId, $version) {
            $tarea = Tarea::lockForUpdate()->find($tareaId);
            if (! $tarea || $tarea->archivada) {
                Log::channel('tablero')->warning('Edición rechazada', [
                    'tarea' => $tareaId,
                    'usuario' => $usuarioId,
                    'motivo' => 'Tarea no encontrada',
                ]);

                throw new TareaNoEncontradaException;
            }
            if (! in_array($tarea->estado, self::EDITABLES, true)) {
                Log::channel('tablero')->warning('Edición rechazada', [
                    'tarea' => $tarea->id,
                    'usuario' => $usuarioId,
                    'estado' => $tarea->estado,
                    'motivo' => 'Estado no editable',
                ]);

                throw new TareaNoEditableException;
            }
            if ($tarea->version !== $version) {
                Log::channel('tablero')->warning('Edición rechazada', [
                    'tarea' => $tarea->id,
                    'usuario' => $usuarioId,
                    'version_enviada' => $version,
                    'version_actual' => $tarea->version,
                    'motivo' => 'Versión desactualizada',
                ]);

                throw new VersionDesactualizadaException;
            }

            $tarea->titulo = $titulo;
            $tarea->version++;
            $tarea->save();

            return $tarea;
        });

        Log::channel('tablero')->info('Tarea editada', [
            'tarea' => $tarea->id,
            'usuario' => $usuarioId,
            'version' => $tarea->version,
        ]);

        $datos = $tarea->load(['creador', 'movidaPor'])->datosTablero();

        return ['tarea' => $datos, 'aviso' => $this->difundir(new TareaActualizada($datos, $nombreEditor))];
    }

    public function eliminar(int $tareaId, ?int $usuarioId = null): array
    {
        $nombre = $usuarioId ? User::whereKey($usuarioId)->value('name') : null;
        $estadoAnterior = DB::transaction(function () use ($tareaId, $usuarioId) {
            $tarea = Tarea::lockForUpdate()->find($tareaId);
            if (! $tarea || $tarea->archivada) {
                Log::channel('tablero')->warning('Eliminación rechazada', [
                    'tarea' => $tareaId,
                    'usuario' => $usuarioId,
                    'motivo' => 'Tarea no encontrada',
                ]);

                throw new TareaNoEncontradaException;
            }
            if (! in_array($tarea->estado, self::ELIMINABLES, true)) {
                Log::channel('tablero')->warning('Eliminación rechazada', [
                    'tarea' => $tarea->id,
                    'usuario' => $usuarioId,
                    'estado_anterior' => $tarea->estado,
                    'motivo' => 'Estado no eliminable',
                ]);

                throw new TareaNoEliminableException;
            }
            $estadoAnterior = $tarea->estado;
            $tarea->delete();

            return $estadoAnterior;
        });
        Log::channel('tablero')->info('Tarea eliminada', [
            'tarea' => $tareaId,
            'usuario' => $usuarioId,
            'estado_anterior' => $estadoAnterior,
        ]);

        return ['tareaId' => $tareaId, 'aviso' => $this->difundir(new TareaEliminada($tareaId, $nombre))];
    }

    public function mover(int $tareaId, string $estado, int $usuarioId, ?int $version = null, ?string $motivo = null): array
    {
        if (! array_key_exists($estado, self::COLUMNAS)) {
            Log::channel('tablero')->warning('Movimiento rechazado', [
                'tarea' => $tareaId,
                'usuario' => $usuarioId,
                'estado_nuevo' => $estado,
                'motivo' => 'Columna inexistente',
            ]);

            throw new ColumnaInexistenteException;
        }
        $this->exigirUsuario($usuarioId);

        [$tarea, $estadoAnterior] = DB::transaction(function () use ($tareaId, $estado, $usuarioId, $version, $motivo) {
            if ($estado === 'en_progreso' && DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [self::BLOQUEO_WIP]);
            }

            $tarea = Tarea::lockForUpdate()->find($tareaId);
            if (! $tarea || $tarea->archivada) {
                Log::channel('tablero')->warning('Movimiento rechazado', [
                    'tarea' => $tareaId,
                    'usuario' => $usuarioId,
                    'motivo' => 'Tarea no encontrada',
                ]);

                throw new TareaNoEncontradaException;
            }
            if ($version !== null && $tarea->version !== $version) {
                Log::channel('tablero')->warning('Movimiento rechazado', [
                    'tarea' => $tarea->id,
                    'usuario' => $usuarioId,
                    'version_enviada' => $version,
                    'version_actual' => $tarea->version,
                    'motivo' => 'Versión desactualizada',
                ]);

                throw new VersionDesactualizadaException;
            }

            $estadoAnterior = $tarea->estado;
            $this->exigirTransicion($estadoAnterior, $estado, $tarea->id, $usuarioId);

            if ($estado === 'en_progreso') {
                $limite = max(1, (int) config('kanban.limite_wip', 3));
                $activasEnProgreso = Tarea::where('estado', 'en_progreso')
                    ->where('archivada', false)
                    ->count();

                if ($activasEnProgreso >= $limite && $tarea->clase_servicio !== 'urgente') {
                    Log::channel('tablero')->warning('Movimiento rechazado', [
                        'tarea' => $tarea->id,
                        'usuario' => $usuarioId,
                        'estado_anterior' => $estadoAnterior,
                        'estado_nuevo' => $estado,
                        'wip_actual' => $activasEnProgreso,
                        'limite_wip' => $limite,
                        'motivo' => 'Límite WIP alcanzado',
                    ]);

                    throw new LimiteWipAlcanzadoException($limite);
                }
            }

            if ($estado === 'suspendido') {
                $motivoLimpio = trim((string) ($motivo ?? ''));
                if ($motivoLimpio === '' || mb_strlen($motivoLimpio) > 255) {
                    Log::channel('tablero')->warning('Movimiento rechazado', [
                        'tarea' => $tarea->id,
                        'usuario' => $usuarioId,
                        'estado_anterior' => $estadoAnterior,
                        'estado_nuevo' => $estado,
                        'motivo' => 'Motivo de bloqueo inválido',
                    ]);

                    throw new MotivoBloqueoRequeridoException;
                }
                $tarea->motivo_bloqueo = $motivoLimpio;
            } elseif ($estadoAnterior === 'suspendido' && $estado === 'en_progreso') {
                $tarea->motivo_bloqueo = null;
            }

            $tarea->estado = $estado;
            $tarea->movida_por = $usuarioId;
            $tarea->version++;
            if ($estado === 'por_hacer' && $tarea->comprometida_en === null) {
                $tarea->comprometida_en = now();
            }
            if ($estado === 'hecho' && $tarea->finalizada_en === null) {
                $tarea->finalizada_en = now();
            }
            $tarea->save();

            // Para demostrar rollback ACID en vivo, descomentar la siguiente línea:
            // throw new \RuntimeException('Falla simulada');

            Movimiento::create([
                'tarea_id' => $tarea->id,
                'user_id' => $usuarioId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estado,
            ]);

            return [$tarea, $estadoAnterior];
        });

        Log::channel('tablero')->info('Tarea movida', array_filter([
            'tarea' => $tarea->id,
            'usuario' => $usuarioId,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estado,
            'version' => $tarea->version,
            'clase_servicio' => $tarea->clase_servicio,
            'motivo_bloqueo' => $tarea->motivo_bloqueo,
        ], fn ($valor) => $valor !== null));

        $datos = $tarea->load(['creador', 'movidaPor'])->datosTablero();

        return ['tarea' => $datos, 'aviso' => $this->difundir(new TareaMovida($datos))];
    }

    /**
     * @return array{tareaId: int, titulo: string, movimientos: list<array<string, mixed>>}
     */
    public function historial(int $tareaId): array
    {
        $tarea = Tarea::find($tareaId);
        if (! $tarea) {
            throw new TareaNoEncontradaException;
        }

        $movimientos = $tarea->movimientos()
            ->with('usuario')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Movimiento $mov) => [
                'id' => $mov->id,
                'estadoAnterior' => $mov->estado_anterior,
                'estadoNuevo' => $mov->estado_nuevo,
                'usuario' => $mov->usuario?->name ?? 'Sistema',
                'creadoEn' => $mov->created_at->toISOString(),
            ])
            ->all();

        return [
            'tareaId' => $tarea->id,
            'titulo' => $tarea->titulo,
            'movimientos' => $movimientos,
        ];
    }

    public function archivar(?int $minutos = null): int
    {
        $umbralMinutos = max(1, $minutos ?? (int) config('kanban.archivar_minutos', 2));
        $corte = now()->subMinutes($umbralMinutos);

        $candidatas = Tarea::where('estado', 'hecho')
            ->where('archivada', false)
            ->whereNotNull('finalizada_en')
            ->where('finalizada_en', '<=', $corte)
            ->pluck('id');

        $archivadas = 0;

        foreach ($candidatas as $tareaId) {
            $fueArchivada = DB::transaction(function () use ($tareaId, $corte): bool {
                $tarea = Tarea::lockForUpdate()->find($tareaId);
                if (! $tarea || $tarea->archivada || $tarea->estado !== 'hecho' || ! $tarea->finalizada_en || $tarea->finalizada_en->gt($corte)) {
                    return false;
                }
                $tarea->archivada = true;
                $tarea->save();

                return true;
            });

            if (! $fueArchivada) {
                continue;
            }

            $archivadas++;
            Log::channel('tablero')->info('Tarea archivada', [
                'tarea' => $tareaId,
                'umbral_minutos' => $umbralMinutos,
            ]);
            $this->difundir(new TareaEliminada((int) $tareaId, null));
        }

        return $archivadas;
    }

    private function exigirTransicion(string $origen, string $destino, int $tareaId, int $usuarioId): void
    {
        if (! in_array($destino, self::TRANSICIONES[$origen] ?? [], true)) {
            Log::channel('tablero')->warning('Movimiento rechazado', [
                'tarea' => $tareaId,
                'usuario' => $usuarioId,
                'estado_anterior' => $origen,
                'estado_nuevo' => $destino,
                'motivo' => 'Transición no permitida',
            ]);

            throw new TransicionNoPermitidaException;
        }
    }

    private function esFechaLimiteValida(?string $fecha): bool
    {
        return $fecha !== null
            && Carbon::canBeCreatedFromFormat($fecha, 'Y-m-d')
            && $fecha >= now(self::ZONA_HORARIA)->toDateString();
    }

    private function exigirUsuario(int $usuarioId): void
    {
        if (! User::whereKey($usuarioId)->exists()) {
            Log::channel('tablero')->warning('Operación rechazada', [
                'usuario' => $usuarioId,
                'motivo' => 'Usuario no encontrado',
            ]);

            throw new UsuarioNoEncontradoException;
        }
    }

    private function difundir(object $evento): ?string
    {
        try {
            $evento->dontBroadcastToCurrentUser();
            event($evento);

            return null;
        } catch (Throwable $error) {
            Log::channel('tablero')->warning('Cambio guardado sin difusión en vivo.', ['evento' => $evento::class, 'error' => $error->getMessage()]);

            return 'El cambio quedó guardado, pero no se pudo enviar en vivo. Recarga el tablero cuando vuelva la conexión; no repitas la operación.';
        }
    }
}
