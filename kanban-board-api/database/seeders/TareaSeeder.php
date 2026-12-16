<?php

namespace Database\Seeders;

use App\Models\Movimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Services\TareaService;
use Illuminate\Database\Seeder;

class TareaSeeder extends Seeder
{
    /**
     * Tarjetas iniciales de demostración. Se puede ejecutar varias veces sin duplicarlas.
     */
    public function run(): void
    {
        $ana = User::where('email', 'ana@kanban.test')->first();
        $luis = User::where('email', 'luis@kanban.test')->first();

        if (! $ana || ! $luis) {
            return;
        }

        $tarjetas = [
            [
                'titulo' => 'Definir endpoints de reportes',
                'creador' => $ana,
                'clase' => 'estandar',
                'estado' => 'creado',
                'pasos' => [],
            ],
            [
                'titulo' => 'Revisar diseño responsive del tablero',
                'creador' => $luis,
                'clase' => 'fecha_fija',
                'fecha_limite' => now(TareaService::ZONA_HORARIA)->addDays(5)->toDateString(),
                'estado' => 'creado',
                'pasos' => [],
            ],
            [
                'titulo' => 'Configurar autenticación JWT en API',
                'creador' => $ana,
                'clase' => 'estandar',
                'estado' => 'por_hacer',
                'pasos' => [['creado', 'por_hacer', $ana]],
            ],
            [
                'titulo' => 'Validar historial de movimientos ACID',
                'creador' => $luis,
                'clase' => 'urgente',
                'estado' => 'en_progreso',
                'pasos' => [
                    ['creado', 'por_hacer', $luis],
                    ['por_hacer', 'en_progreso', $ana],
                ],
            ],
        ];

        foreach ($tarjetas as $datos) {
            if (Tarea::where('titulo', $datos['titulo'])->exists()) {
                continue;
            }

            $tarea = new Tarea([
                'user_id' => $datos['creador']->id,
                'titulo' => $datos['titulo'],
                'clase_servicio' => $datos['clase'],
                'fecha_limite' => $datos['fecha_limite'] ?? null,
            ]);

            if ($datos['pasos'] !== []) {
                $ultimoPaso = end($datos['pasos']);
                $tarea->estado = $datos['estado'];
                $tarea->movida_por = $ultimoPaso[2]->id;
                $tarea->version = 1 + count($datos['pasos']);
                $tarea->comprometida_en = now()->subMinutes(10);
            }

            $tarea->save();

            foreach ($datos['pasos'] as [$anterior, $nuevo, $actor]) {
                Movimiento::create([
                    'tarea_id' => $tarea->id,
                    'user_id' => $actor->id,
                    'estado_anterior' => $anterior,
                    'estado_nuevo' => $nuevo,
                ]);
            }
        }
    }
}
