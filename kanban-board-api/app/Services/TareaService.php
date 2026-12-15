<?php

namespace App\Services;

use App\Events\TareaCreada;
use App\Events\TareaEliminada;
use App\Events\TareaMovida;
use App\Exceptions\ColumnaInexistenteException;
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
use Illuminate\Support\Facades\Validator;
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

    public const TRANSICIONES = ['creado' => ['por_hacer']];

    public const ELIMINABLES = ['creado', 'por_hacer'];

    /**
     * @return list<array<string, mixed>>
     */
    public function listar(): array
    {
        return Tarea::with(['creador', 'movidaPor'])->orderBy('created_at')->orderBy('id')->get()->map->datosTablero()->all();
    }

    public function crear(int $usuarioId, string $titulo, ?string $creadaEn = null): array
    {
        $titulo = trim($titulo);
        if ($titulo === '' || mb_strlen($titulo) > 100) {
            Log::channel('tablero')->warning('Creación rechazada', [
                'usuario' => $usuarioId,
                'motivo' => 'Título inválido',
            ]);

            throw new TituloInvalidoException;
        }
        $this->exigirUsuario($usuarioId);
        Validator::make(['creadaEn' => $creadaEn], ['creadaEn' => ['nullable', 'date']])->validate();
        $tarea = new Tarea(['user_id' => $usuarioId, 'titulo' => $titulo]);
        if ($creadaEn !== null) {
            $tarea->created_at = Carbon::parse($creadaEn)->utc();
        }
        $tarea->save();
        Log::channel('tablero')->info('Tarea creada', [
            'tarea' => $tarea->id,
            'usuario' => $usuarioId,
            'estado_nuevo' => $tarea->estado,
        ]);
        $datos = $tarea->load(['creador', 'movidaPor'])->datosTablero();

        return ['tarea' => $datos, 'aviso' => $this->difundir(new TareaCreada($datos))];
    }

    public function eliminar(int $tareaId, ?int $usuarioId = null): array
    {
        $nombre = $usuarioId ? User::whereKey($usuarioId)->value('name') : null;
        $estadoAnterior = DB::transaction(function () use ($tareaId, $usuarioId) {
            $tarea = Tarea::lockForUpdate()->find($tareaId);
            if (! $tarea) {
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

    public function mover(int $tareaId, string $estado, int $usuarioId, ?int $version = null): array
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
        [$tarea, $estadoAnterior] = DB::transaction(function () use ($tareaId, $estado, $usuarioId, $version) {
            $tarea = Tarea::lockForUpdate()->find($tareaId);
            if (! $tarea) {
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
            $tarea->estado = $estado;
            $tarea->movida_por = $usuarioId;
            $tarea->version++;
            if ($estado === 'por_hacer' && $tarea->comprometida_en === null) {
                $tarea->comprometida_en = now();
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
        Log::channel('tablero')->info('Tarea movida', [
            'tarea' => $tarea->id,
            'usuario' => $usuarioId,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estado,
            'version' => $tarea->version,
        ]);
        $datos = $tarea->load(['creador', 'movidaPor'])->datosTablero();

        return ['tarea' => $datos, 'aviso' => $this->difundir(new TareaMovida($datos))];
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
