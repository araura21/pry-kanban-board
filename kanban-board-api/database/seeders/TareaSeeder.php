<?php

namespace Database\Seeders;

use App\Models\Movimiento;
use App\Models\Tarea;
use App\Models\User;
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
            ['titulo' => 'Definir endpoints de reportes', 'creador' => $ana, 'estado' => 'creado', 'movida_por' => null],
            ['titulo' => 'Revisar diseño responsive del tablero', 'creador' => $luis, 'estado' => 'creado', 'movida_por' => null],
            ['titulo' => 'Configurar autenticación JWT en API', 'creador' => $ana, 'estado' => 'por_hacer', 'movida_por' => $ana],
            ['titulo' => 'Validar historial de movimientos ACID', 'creador' => $luis, 'estado' => 'por_hacer', 'movida_por' => $luis],
        ];

        foreach ($tarjetas as $datos) {
            $tarea = Tarea::where('titulo', $datos['titulo'])->first();
            if ($tarea) {
                continue;
            }

            $tarea = new Tarea([
                'user_id' => $datos['creador']->id,
                'titulo' => $datos['titulo'],
            ]);

            if ($datos['estado'] === 'por_hacer') {
                $tarea->estado = 'por_hacer';
                $tarea->movida_por = $datos['movida_por']->id;
                $tarea->version = 2;
                $tarea->comprometida_en = now();
            }

            $tarea->save();

            if ($datos['estado'] === 'por_hacer') {
                Movimiento::create([
                    'tarea_id' => $tarea->id,
                    'user_id' => $datos['movida_por']->id,
                    'estado_anterior' => 'creado',
                    'estado_nuevo' => 'por_hacer',
                ]);
            }
        }
    }
}
