<?php

namespace Tests\Feature;

use App\Events\TareaActualizada;
use App\Events\TareaCreada;
use App\Events\TareaEliminada;
use App\Events\TareaMovida;
use App\Exceptions\ClaseServicioInvalidaException;
use App\Exceptions\ColumnaInexistenteException;
use App\Exceptions\CredencialesInvalidasException;
use App\Exceptions\FechaLimiteInvalidaException;
use App\Exceptions\LimiteWipAlcanzadoException;
use App\Exceptions\MotivoBloqueoRequeridoException;
use App\Exceptions\ReglaTableroException;
use App\Exceptions\TareaNoEliminableException;
use App\Exceptions\TareaNoEncontradaException;
use App\Exceptions\TituloInvalidoException;
use App\Exceptions\TransicionNoPermitidaException;
use App\Exceptions\UsuarioNoEncontradoException;
use App\Exceptions\VersionDesactualizadaException;
use App\Models\Movimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Services\AuthService;
use App\Services\TareaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class TableroTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_token_no_se_pueden_ver_ni_modificar_los_datos(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/tareas')->assertUnauthorized();
        $this->getJson('/api/tareas/archivadas')->assertUnauthorized();
        $this->getJson('/api/mis-tareas')->assertUnauthorized();
        $this->postJson('/api/tareas', ['titulo' => 'Prueba'])->assertUnauthorized();
        $this->patchJson('/api/tareas/1', ['titulo' => 'Editada', 'version' => 1])->assertUnauthorized();
        $this->patchJson('/api/tareas/1/mover', ['estado' => 'por_hacer', 'version' => 1])->assertUnauthorized();
        $this->getJson('/api/tareas/1/movimientos')->assertUnauthorized();
        $this->deleteJson('/api/tareas/1')->assertUnauthorized();
        $this->postJson('/api/refresh')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-tablero'])->assertUnauthorized();
        $this->assertDatabaseCount('tareas', 0);
    }

    public function test_un_token_alterado_o_vencido_se_rechaza(): void
    {
        $token = auth('api')->login(User::factory()->create());
        [$cabecera, $contenido, $firma] = explode('.', $token);
        $this->conToken($cabecera.'.'.$contenido.'.'.strrev($firma))->getJson('/api/me')->assertUnauthorized();
        $this->conToken($token)->getJson('/api/me')->assertOk();
        $this->travel(config('jwt.ttl') + 1)->minutes();
        $this->conToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_el_autor_sale_del_token_y_no_de_la_peticion(): void
    {
        $autor = User::factory()->create();
        $otro = User::factory()->create();
        $this->conToken(auth('api')->login($autor))->postJson('/api/tareas', [
            'titulo' => 'Autoría', 'user_id' => $otro->id, 'usuario' => $otro->id,
        ])->assertCreated()->assertJsonPath('tarea.creador', $autor->name);
        $this->assertDatabaseHas('tareas', ['titulo' => 'Autoría', 'user_id' => $autor->id]);
    }

    public function test_las_paginas_cargan_sin_incluir_tareas(): void
    {
        Tarea::factory()->create(['titulo' => 'Dato reservado']);
        foreach (['/login', '/registro', '/sala'] as $pagina) {
            $this->get($pagina)->assertOk();
        }
        $this->get('/')->assertOk()->assertSee('Tablero del equipo')
            ->assertViewHas('columnas', TareaService::COLUMNAS)->assertDontSee('Dato reservado');
    }

    public function test_registro_entrega_un_token_y_guarda_un_hash(): void
    {
        $respuesta = $this->postJson('/api/registro', [
            'name' => 'Ariel', 'email' => 'ariel@example.test',
            'password' => 'clave123', 'password_confirmation' => 'clave123',
        ])->assertCreated()->assertJsonPath('usuario.name', 'Ariel')->assertJsonMissingPath('usuario.password');
        $usuario = User::first();
        $this->assertNotSame('clave123', $usuario->password);
        $this->assertTrue(Hash::check('clave123', $usuario->password));
        $this->conToken($respuesta->json('access_token'))->getJson('/api/me')->assertOk()->assertJsonPath('id', $usuario->id);
    }

    public function test_registro_rechaza_correo_duplicado_y_contrasenas_distintas(): void
    {
        $usuario = User::factory()->create();
        $this->postJson('/api/registro', [
            'name' => 'Otro', 'email' => $usuario->email,
            'password' => 'clave123', 'password_confirmation' => 'otra123',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_rechaza_claves_incorrectas_y_logout_invalida_el_token(): void
    {
        $usuario = User::factory()->create(['password' => 'clave123']);
        foreach ([[$usuario->email, 'incorrecta'], ['nadie@example.test', 'clave123']] as [$correo, $clave]) {
            $this->postJson('/api/login', ['email' => $correo, 'password' => $clave])
                ->assertUnauthorized()->assertExactJson(['error' => 'El correo o la contraseña no son correctos.']);
        }
        $token = $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'clave123'])
            ->assertOk()->assertJsonPath('token_type', 'bearer')
            ->assertJsonPath('expires_in', config('jwt.ttl') * 60)
            ->assertJsonPath('usuario.id', $usuario->id)->json('access_token');
        $this->conToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('id', $usuario->id);
        $this->conToken($token)->postJson('/api/logout')->assertOk();
        $this->conToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_seeder_crea_las_cuentas_de_demostracion_sin_duplicarlas(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('tareas', 4);
        $this->assertDatabaseCount('movimientos', 3);
        $this->postJson('/api/login', ['email' => 'ana@kanban.test', 'password' => 'secreto123'])->assertOk();
    }

    public function test_tablero_comparte_las_tarjetas_y_las_ordena_por_creacion_e_id(): void
    {
        $autor = User::factory()->create();
        $lector = User::factory()->create();
        $fecha = now()->subDay();
        $primera = Tarea::factory()->create(['user_id' => $autor->id, 'created_at' => $fecha]);
        $segunda = Tarea::factory()->create(['user_id' => $autor->id, 'created_at' => $fecha]);
        $tareas = $this->actingAs($lector, 'api')->getJson('/api/tareas')->assertOk()->json('tareas');
        $this->assertSame([$primera->id, $segunda->id], array_column($tareas, 'id'));
        $this->assertSame([
            'id', 'titulo', 'estado', 'version', 'claseServicio', 'fechaLimite', 'motivoBloqueo',
            'creadorId', 'creador', 'movidaPor', 'creadaEn', 'comprometidaEn',
            'finalizadaEn', 'actualizadaEn', 'leadTimeMinutos',
        ], array_keys($tareas[0]));
        $this->assertIsInt($tareas[0]['version']);
        $this->assertNull($tareas[0]['movidaPor']);
    }

    public function test_crear_recorta_el_titulo_y_emite_solo_datos_del_tablero(): void
    {
        Event::fake([TareaCreada::class]);
        $usuario = User::factory()->create();
        $respuesta = $this->actingAs($usuario, 'api')->postJson('/api/tareas', ['titulo' => '  Preparar clase  '])
            ->assertCreated()->assertJsonPath('tarea.titulo', 'Preparar clase')
            ->assertJsonPath('tarea.estado', 'creado')->assertJsonPath('tarea.version', 1)
            ->assertJsonPath('tarea.creador', $usuario->name)->assertJsonPath('aviso', null);
        $this->assertDatabaseHas('tareas', ['id' => $respuesta->json('tarea.id'), 'titulo' => 'Preparar clase', 'user_id' => $usuario->id]);
        Event::assertDispatched(TareaCreada::class, function ($evento) use ($usuario) {
            $this->assertSame('private-tablero', $evento->broadcastOn()->name);
            $this->assertArrayNotHasKey('email', $evento->tarea);
            $this->assertStringNotContainsString($usuario->email, json_encode($evento->tarea));

            return true;
        });
    }

    public function test_la_fecha_de_creacion_la_pone_siempre_el_sistema(): void
    {
        Event::fake([TareaCreada::class]);
        $this->travelTo(Carbon::parse('2026-11-23T15:00:00Z'));
        $this->actingAs(User::factory()->create(), 'api')
            ->postJson('/api/tareas', ['titulo' => 'Fecha actual', 'creadaEn' => '2026-11-01'])
            ->assertCreated()->assertJsonPath('tarea.creadaEn', '2026-11-23T15:00:00.000000Z')
            ->assertJsonPath('tarea.fechaLimite', null);
    }

    public function test_fecha_fija_guarda_una_fecha_limite_desde_hoy_en_ecuador(): void
    {
        Event::fake([TareaCreada::class]);
        // En UTC ya es 24, pero en Ecuador todavía es 23.
        $this->travelTo(Carbon::parse('2026-11-24T02:00:00Z'));
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['2026-11-23', '2026-12-20'] as $fecha) {
            $this->postJson('/api/tareas', ['titulo' => 'Con entrega', 'claseServicio' => 'fecha_fija', 'fechaLimite' => $fecha])
                ->assertCreated()->assertJsonPath('tarea.fechaLimite', $fecha);
            $this->assertDatabaseHas('tareas', ['fecha_limite' => $fecha]);
        }
        Event::assertDispatched(TareaCreada::class, fn ($evento) => $evento->tarea['fechaLimite'] === '2026-12-20');
    }

    public function test_fecha_fija_rechaza_una_fecha_limite_ausente_pasada_o_invalida(): void
    {
        Event::fake([TareaCreada::class]);
        $this->travelTo(Carbon::parse('2026-11-23T15:00:00Z'));
        $this->actingAs(User::factory()->create(), 'api');
        $datos = ['titulo' => 'Con entrega', 'claseServicio' => 'fecha_fija'];
        foreach ([[], ['fechaLimite' => null], ['fechaLimite' => '2026-11-22']] as $fecha) {
            $this->postJson('/api/tareas', [...$datos, ...$fecha])->assertUnprocessable()
                ->assertJsonPath('error', 'Las tareas de Fecha fija necesitan una fecha límite de hoy en adelante.');
        }
        foreach (['no-es-fecha', '2027-02-30', 'tomorrow', ['2026-12-01'], 123] as $fecha) {
            $this->postJson('/api/tareas', [...$datos, 'fechaLimite' => $fecha])
                ->assertUnprocessable()->assertJsonValidationErrors('fechaLimite');
        }
        $this->assertDatabaseCount('tareas', 0);
        Event::assertNotDispatched(TareaCreada::class);
    }

    public function test_las_demas_clases_ignoran_la_fecha_limite(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['estandar', 'urgente'] as $clase) {
            $this->postJson('/api/tareas', ['titulo' => 'Sin entrega', 'claseServicio' => $clase, 'fechaLimite' => '2099-01-01'])
                ->assertCreated()->assertJsonPath('tarea.fechaLimite', null);
        }
    }

    public function test_mover_conserva_la_fecha_de_creacion(): void
    {
        Event::fake([TareaMovida::class]);
        $tarea = Tarea::factory()->create(['created_at' => '2026-11-01 09:30:00']);

        $this->actingAs(User::factory()->create(), 'api')->patchJson('/api/tareas/'.$tarea->id.'/mover', [
            'estado' => 'por_hacer', 'version' => 1,
        ])->assertOk()->assertJsonPath('tarea.creadaEn', '2026-11-01T09:30:00.000000Z');

        $this->assertDatabaseHas('tareas', ['id' => $tarea->id, 'created_at' => '2026-11-01 09:30:00']);
        Event::assertDispatched(TareaMovida::class, fn ($evento) => $evento->tarea['creadaEn'] === '2026-11-01T09:30:00.000000Z');
    }

    public function test_titulos_vacios_y_mayores_de_cien_se_rechazan(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['', '   ', str_repeat('a', 101)] as $titulo) {
            $this->postJson('/api/tareas', ['titulo' => $titulo])->assertUnprocessable();
        }
        $this->assertDatabaseCount('tareas', 0);
        $this->postJson('/api/tareas', ['titulo' => str_repeat('á', 100)])->assertCreated();
    }

    public function test_mover_registra_compromiso_version_y_autor_y_emite_evento(): void
    {
        Event::fake([TareaMovida::class]);
        $tarea = Tarea::factory()->create();
        $actor = User::factory()->create();
        $respuesta = $this->actingAs($actor, 'api')->patchJson('/api/tareas/'.$tarea->id.'/mover', ['estado' => 'por_hacer', 'version' => 1]);
        $respuesta
            ->assertOk()->assertJsonPath('tarea.estado', 'por_hacer')
            ->assertJsonPath('tarea.version', 2)->assertJsonPath('tarea.movidaPor', $actor->name);
        $tarea->refresh();
        $this->assertSame('por_hacer', $tarea->estado);
        $this->assertSame($actor->id, $tarea->movida_por);
        $this->assertNotNull($tarea->comprometida_en);
        $respuesta->assertJsonPath('tarea.comprometidaEn', $tarea->comprometida_en->toISOString());
        $this->assertDatabaseHas('movimientos', [
            'tarea_id' => $tarea->id,
            'user_id' => $actor->id,
            'estado_anterior' => 'creado',
            'estado_nuevo' => 'por_hacer',
        ]);
        Event::assertDispatched(TareaMovida::class);
    }

    public function test_si_falla_el_registro_del_movimiento_la_transaccion_revierte_la_tarea(): void
    {
        Event::fake([TareaMovida::class]);
        $tarea = Tarea::factory()->create();
        $actor = User::factory()->create();

        Movimiento::creating(function () {
            throw new \RuntimeException('Falla simulada');
        });

        try {
            app(TareaService::class)->mover($tarea->id, 'por_hacer', $actor->id, 1);
            $this->fail('Se esperaba una falla simulada durante la transacción.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Falla simulada', $error->getMessage());
        } finally {
            Movimiento::flushEventListeners();
        }

        $tarea->refresh();
        $this->assertSame('creado', $tarea->estado);
        $this->assertSame(1, $tarea->version);
        $this->assertNull($tarea->movida_por);
        $this->assertNull($tarea->comprometida_en);
        $this->assertDatabaseCount('movimientos', 0);
        Event::assertNotDispatched(TareaMovida::class);
    }

    public function test_logs_registran_operaciones_aceptadas_rechazadas_y_accesos_sin_contrasenas(): void
    {
        Event::fake([TareaCreada::class, TareaMovida::class, TareaEliminada::class]);
        $rutaLog = storage_path('logs/tablero_test_'.uniqid().'.log');
        config(['logging.channels.tablero.path' => $rutaLog]);
        Log::forgetChannel('tablero');

        try {
            $usuario = User::factory()->create(['email' => 'logs@kanban.test', 'password' => 'clave123']);

            $this->postJson('/api/login', ['email' => 'logs@kanban.test', 'password' => 'clave-erronea-999'])->assertUnauthorized();
            $token = $this->postJson('/api/login', ['email' => 'logs@kanban.test', 'password' => 'clave123'])->assertOk()->json('access_token');

            $creada = $this->conToken($token)->postJson('/api/tareas', ['titulo' => 'Probar logs'])->assertCreated()->json('tarea');
            $this->conToken($token)->patchJson('/api/tareas/'.$creada['id'].'/mover', ['estado' => 'hecho', 'version' => 1])->assertUnprocessable();
            $this->conToken($token)->patchJson('/api/tareas/'.$creada['id'].'/mover', ['estado' => 'por_hacer', 'version' => 1])->assertOk();
            $this->conToken($token)->deleteJson('/api/tareas/'.$creada['id'])->assertOk();

            $tareaFallida = Tarea::factory()->create(['user_id' => $usuario->id]);
            Movimiento::creating(function () {
                throw new \RuntimeException('Falla log');
            });
            try {
                app(TareaService::class)->mover($tareaFallida->id, 'por_hacer', $usuario->id, 1);
            } catch (\RuntimeException) {
                // Falla esperada para comprobar que no se escribe info si la transacción revierte.
            } finally {
                Movimiento::flushEventListeners();
            }

            $contenido = file_get_contents($rutaLog);
            $this->assertStringContainsString('WARNING: Inicio de sesión fallido', $contenido);
            $this->assertStringNotContainsString('clave-erronea-999', $contenido);
            $this->assertStringNotContainsString('clave123', $contenido);
            $this->assertStringContainsString('INFO: Inicio de sesión correcto', $contenido);
            $this->assertStringContainsString('INFO: Tarea creada', $contenido);
            $this->assertStringContainsString('WARNING: Movimiento rechazado', $contenido);
            $this->assertStringContainsString('INFO: Tarea movida', $contenido);
            $this->assertStringContainsString('INFO: Tarea eliminada', $contenido);
            $this->assertStringNotContainsString('"tarea":'.$tareaFallida->id, $contenido);
        } finally {
            Log::forgetChannel('tablero');
            @unlink($rutaLog);
        }
    }

    public function test_version_antigua_no_cambia_fechas_estado_ni_autor(): void
    {
        $tarea = Tarea::factory()->create();
        $actor = User::factory()->create();
        $this->actingAs($actor, 'api');
        $ruta = '/api/tareas/'.$tarea->id.'/mover';
        $this->patchJson($ruta, ['estado' => 'por_hacer', 'version' => 1])->assertOk();
        $antes = $tarea->fresh()->getAttributes();
        $this->patchJson($ruta, ['estado' => 'por_hacer', 'version' => 1])
            ->assertConflict()->assertJsonPath('error', 'La tarea cambió mientras la movías. Recarga el tablero.');
        $this->assertSame($antes, $tarea->fresh()->getAttributes());
    }

    public function test_no_se_pueden_saltar_columnas_ni_usar_un_destino_inexistente(): void
    {
        Event::fake([TareaMovida::class]);
        $tarea = Tarea::factory()->create();
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['creado', 'en_progreso', 'suspendido', 'hecho', 'inventado'] as $destino) {
            $this->patchJson('/api/tareas/'.$tarea->id.'/mover', ['estado' => $destino, 'version' => 1])->assertUnprocessable();
        }
        $this->assertSame('creado', $tarea->fresh()->estado);
        $this->assertSame(1, $tarea->fresh()->version);
        $this->assertNull($tarea->fresh()->comprometida_en);
        Event::assertNotDispatched(TareaMovida::class);
    }

    public function test_http_exige_una_version_entera_positiva(): void
    {
        $tarea = Tarea::factory()->create();
        $this->actingAs(User::factory()->create(), 'api');
        foreach ([null, 0, -1, 1.5, 'abc'] as $version) {
            $this->patchJson('/api/tareas/'.$tarea->id.'/mover', ['estado' => 'por_hacer', 'version' => $version])
                ->assertUnprocessable()->assertJsonValidationErrors('version');
        }
        $this->assertSame(1, $tarea->fresh()->version);
    }

    public function test_no_se_puede_regresar_desde_por_hacer(): void
    {
        $tarea = Tarea::factory()->create(['estado' => 'por_hacer', 'version' => 2, 'comprometida_en' => now()]);
        $antes = $tarea->fresh()->getAttributes();
        $this->actingAs(User::factory()->create(), 'api')->patchJson('/api/tareas/'.$tarea->id.'/mover', ['estado' => 'creado', 'version' => 2])->assertUnprocessable();
        $this->assertSame($antes, $tarea->fresh()->getAttributes());
    }

    public function test_eliminar_en_los_dos_estados_permitidos_emite_el_id(): void
    {
        Event::fake([TareaEliminada::class]);
        $usuario = User::factory()->create();
        $this->actingAs($usuario, 'api');
        foreach (['creado', 'por_hacer'] as $estado) {
            $tarea = Tarea::factory()->create(['estado' => $estado]);
            $this->deleteJson('/api/tareas/'.$tarea->id)->assertOk()->assertJsonPath('tareaId', $tarea->id);
            $this->assertDatabaseMissing('tareas', ['id' => $tarea->id]);
        }
        Event::assertDispatchedTimes(TareaEliminada::class, 2);
        Event::assertDispatched(TareaEliminada::class, fn ($evento) => $evento->eliminadaPor === $usuario->name);
    }

    public function test_servidor_impide_borrar_trabajo_iniciado_aunque_se_force_la_peticion(): void
    {
        Event::fake([TareaEliminada::class]);
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['en_progreso', 'suspendido', 'hecho'] as $estado) {
            $tarea = Tarea::factory()->create(['estado' => $estado]);
            $this->deleteJson('/api/tareas/'.$tarea->id)->assertUnprocessable();
            $this->assertDatabaseHas('tareas', ['id' => $tarea->id, 'estado' => $estado]);
        }
        Event::assertNotDispatched(TareaEliminada::class);
    }

    public function test_tarjetas_que_ya_no_existen_devuelven_un_rechazo_claro(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        $this->deleteJson('/api/tareas/999999')->assertNotFound();
        $this->patchJson('/api/tareas/999999/mover', ['estado' => 'por_hacer', 'version' => 1])->assertNotFound();
    }

    public function test_el_servicio_lanza_excepciones_especificas_por_cada_regla(): void
    {
        $usuario = User::factory()->create();
        $tarea = Tarea::factory()->create(['user_id' => $usuario->id]);
        $enProgreso = Tarea::factory()->create(['user_id' => $usuario->id, 'estado' => 'en_progreso']);
        $servicio = app(TareaService::class);
        $auth = app(AuthService::class);

        $casos = [
            [TituloInvalidoException::class, 422, fn () => $servicio->crear($usuario->id, '   ')],
            [ClaseServicioInvalidaException::class, 422, fn () => $servicio->crear($usuario->id, 'Valida', 'vip')],
            [FechaLimiteInvalidaException::class, 422, fn () => $servicio->crear($usuario->id, 'Valida', 'fecha_fija')],
            [UsuarioNoEncontradoException::class, 422, fn () => $servicio->crear(999999, 'Valida')],
            [ColumnaInexistenteException::class, 422, fn () => $servicio->mover($tarea->id, 'inventada', $usuario->id, 1)],
            [TareaNoEncontradaException::class, 404, fn () => $servicio->mover(999999, 'por_hacer', $usuario->id, 1)],
            [VersionDesactualizadaException::class, 409, fn () => $servicio->mover($tarea->id, 'por_hacer', $usuario->id, 99)],
            [TransicionNoPermitidaException::class, 422, fn () => $servicio->mover($tarea->id, 'hecho', $usuario->id, 1)],
            [MotivoBloqueoRequeridoException::class, 422, fn () => $servicio->mover($enProgreso->id, 'suspendido', $usuario->id, 1, '   ')],
            [TareaNoEliminableException::class, 422, fn () => $servicio->eliminar($enProgreso->id, $usuario->id)],
            [CredencialesInvalidasException::class, 401, fn () => $auth->entrar('nadie@kanban.test', 'incorrecta')],
        ];

        foreach ($casos as [$clase, $codigoHttp, $accion]) {
            try {
                $accion();
                $this->fail("Se esperaba la excepción {$clase}.");
            } catch (ReglaTableroException $error) {
                $this->assertInstanceOf($clase, $error);
                $this->assertSame($codigoHttp, $error->codigoHttp());
            }
        }
    }

    public function test_canal_privado_solo_autoriza_tablero_a_usuarios_autenticados(): void
    {
        config(['broadcasting.default' => 'reverb']);
        Broadcast::channel('tablero', fn (User $user): bool => true, ['guards' => ['api']]);
        $this->actingAs(User::factory()->create(), 'api');
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-tablero'])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-otro'])->assertForbidden();
    }

    public function test_fallo_de_difusion_al_crear_devuelve_exito_con_aviso_y_conserva_la_tarjeta(): void
    {
        Event::listen(TareaCreada::class, function () {
            throw new \RuntimeException('Fallo de difusión simulado');
        });
        $respuesta = $this->actingAs(User::factory()->create(), 'api')->postJson('/api/tareas', ['titulo' => 'Guardada'])
            ->assertCreated()->assertJsonPath('tarea.titulo', 'Guardada');
        $this->assertStringContainsString('quedó guardado', $respuesta->json('aviso'));
        $this->assertDatabaseHas('tareas', ['titulo' => 'Guardada']);
    }

    public function test_fallo_de_difusion_no_revierte_un_movimiento_o_borrado_confirmado(): void
    {
        Event::listen(TareaMovida::class, function () {
            throw new \RuntimeException('Fallo simulado');
        });
        Event::listen(TareaEliminada::class, function () {
            throw new \RuntimeException('Fallo simulado');
        });
        $tarea = Tarea::factory()->create();
        $this->actingAs(User::factory()->create(), 'api');
        $movida = $this->patchJson('/api/tareas/'.$tarea->id.'/mover', ['estado' => 'por_hacer', 'version' => 1])->assertOk();
        $this->assertNotNull($movida->json('aviso'));
        $this->assertSame('por_hacer', $tarea->fresh()->estado);
        $borrada = $this->deleteJson('/api/tareas/'.$tarea->id)->assertOk();
        $this->assertNotNull($borrada->json('aviso'));
        $this->assertDatabaseMissing('tareas', ['id' => $tarea->id]);
    }

    public function test_comando_reutiliza_el_servicio_registra_autor_y_emite_evento(): void
    {
        Event::fake([TareaMovida::class]);
        $tarea = Tarea::factory()->create();
        $actor = User::factory()->create();
        $this->artisan('tareas:mover', ['tarea' => (string) $tarea->id, 'estado' => 'por_hacer', 'usuario' => (string) $actor->id])
            ->expectsOutput('Tarea movida.')->assertSuccessful();
        $this->assertSame('por_hacer', $tarea->fresh()->estado);
        $this->assertSame($actor->id, $tarea->fresh()->movida_por);
        Event::assertDispatched(TareaMovida::class);
    }

    public function test_comando_rechaza_ids_destinos_y_usuarios_invalidos_con_salida_uno(): void
    {
        $tarea = Tarea::factory()->create();
        $actor = User::factory()->create();
        foreach ([
            ['abc', 'por_hacer', $actor->id],
            [$tarea->id, 'por_hacer', 0],
            [$tarea->id, 'por_hacer', 999999],
            [999999, 'por_hacer', $actor->id],
            [$tarea->id, 'hecho', $actor->id],
        ] as [$id, $estado, $usuario]) {
            $this->artisan('tareas:mover', ['tarea' => (string) $id, 'estado' => $estado, 'usuario' => (string) $usuario])->assertExitCode(1);
        }
        $this->assertSame(1, $tarea->fresh()->version);
    }

    public function test_el_evento_excluye_el_socket_de_quien_hizo_el_cambio(): void
    {
        Event::fake([TareaCreada::class]);
        $this->actingAs(User::factory()->create(), 'api')
            ->postJson('/api/tareas', ['titulo' => 'Solo para los demás'], ['X-Socket-ID' => '123.456'])
            ->assertCreated();
        Event::assertDispatched(TareaCreada::class, fn ($evento) => $evento->socket === '123.456');
    }

    public function test_flujo_wip_urgente_suspender_reanudar_y_entrega_con_lead_time(): void
    {
        Event::fake([TareaCreada::class, TareaMovida::class]);
        config(['kanban.limite_wip' => 2]);
        $usuario = User::factory()->create();
        $this->actingAs($usuario, 'api');

        $t1 = Tarea::factory()->create(['user_id' => $usuario->id, 'estado' => 'por_hacer', 'version' => 2, 'comprometida_en' => now()->subMinutes(15)]);
        $t2 = Tarea::factory()->create(['user_id' => $usuario->id, 'estado' => 'por_hacer', 'version' => 2, 'comprometida_en' => now()->subMinutes(10)]);
        $t3 = Tarea::factory()->create(['user_id' => $usuario->id, 'estado' => 'por_hacer', 'version' => 2, 'clase_servicio' => 'fecha_fija', 'comprometida_en' => now()->subMinutes(8)]);
        $tUrgente = Tarea::factory()->create(['user_id' => $usuario->id, 'estado' => 'por_hacer', 'version' => 2, 'clase_servicio' => 'urgente', 'comprometida_en' => now()->subMinutes(5)]);

        $this->patchJson("/api/tareas/{$t1->id}/mover", ['estado' => 'en_progreso', 'version' => 2])->assertOk();
        $this->patchJson("/api/tareas/{$t2->id}/mover", ['estado' => 'en_progreso', 'version' => 2])->assertOk();

        // Con WIP=2 lleno, una tarea fecha_fija es rechazada con LimiteWipAlcanzadoException (422).
        $this->patchJson("/api/tareas/{$t3->id}/mover", ['estado' => 'en_progreso', 'version' => 2])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'En progreso ya tiene el máximo de tareas (2). Termina o suspende una antes de pasar otra.');

        // Una tarea urgente sí puede superar el límite WIP.
        $this->patchJson("/api/tareas/{$tUrgente->id}/mover", ['estado' => 'en_progreso', 'version' => 2])
            ->assertOk()
            ->assertJsonPath('tarea.estado', 'en_progreso');

        // Suspender exige motivo; sin motivo se rechaza.
        $this->patchJson("/api/tareas/{$t1->id}/mover", ['estado' => 'suspendido', 'version' => 3, 'motivo' => '   '])
            ->assertUnprocessable();
        $this->patchJson("/api/tareas/{$t1->id}/mover", ['estado' => 'suspendido', 'version' => 3, 'motivo' => 'Esperando credenciales'])
            ->assertOk()
            ->assertJsonPath('tarea.motivoBloqueo', 'Esperando credenciales');

        // Reanudar con WIP todavía lleno (2/2: t2 y tUrgente) se rechaza y CONSERVA motivo_bloqueo.
        $this->patchJson("/api/tareas/{$t1->id}/mover", ['estado' => 'en_progreso', 'version' => 4])
            ->assertUnprocessable();
        $this->assertSame('Esperando credenciales', $t1->fresh()->motivo_bloqueo);

        // Entregar t2 en Hecho libera cupo WIP y calcula Lead Time.
        $entrega = $this->patchJson("/api/tareas/{$t2->id}/mover", ['estado' => 'hecho', 'version' => 3])
            ->assertOk()
            ->assertJsonPath('tarea.estado', 'hecho');
        $this->assertNotNull($entrega->json('tarea.finalizadaEn'));
        $this->assertGreaterThanOrEqual(9.5, $entrega->json('tarea.leadTimeMinutos'));

        // Desde Hecho no se puede mover a otra columna.
        $this->patchJson("/api/tareas/{$t2->id}/mover", ['estado' => 'en_progreso', 'version' => 4])
            ->assertUnprocessable();

        // Ahora con WIP 1/2, t1 se reanuda y limpia motivo_bloqueo.
        $this->patchJson("/api/tareas/{$t1->id}/mover", ['estado' => 'en_progreso', 'version' => 4])
            ->assertOk()
            ->assertJsonPath('tarea.motivoBloqueo', null);
    }

    public function test_historial_devuelve_movimientos_ordenados_y_404_si_no_existe(): void
    {
        Event::fake([TareaMovida::class]);
        $usuario = User::factory()->create(['name' => 'Ana']);
        $tarea = Tarea::factory()->create(['user_id' => $usuario->id]);
        $this->actingAs($usuario, 'api');

        $this->patchJson("/api/tareas/{$tarea->id}/mover", ['estado' => 'por_hacer', 'version' => 1])->assertOk();
        $this->patchJson("/api/tareas/{$tarea->id}/mover", ['estado' => 'en_progreso', 'version' => 2])->assertOk();

        $this->getJson("/api/tareas/{$tarea->id}/movimientos")
            ->assertOk()
            ->assertJsonCount(2, 'movimientos')
            ->assertJsonPath('movimientos.0.estadoAnterior', 'creado')
            ->assertJsonPath('movimientos.0.estadoNuevo', 'por_hacer')
            ->assertJsonPath('movimientos.1.estadoAnterior', 'por_hacer')
            ->assertJsonPath('movimientos.1.estadoNuevo', 'en_progreso')
            ->assertJsonPath('movimientos.1.usuario', 'Ana');

        $this->getJson('/api/tareas/999999/movimientos')->assertNotFound();
    }

    public function test_editar_titulo_usa_version_optimista_y_emite_evento(): void
    {
        Event::fake([TareaActualizada::class]);
        $usuario = User::factory()->create(['name' => 'Luis']);
        $tarea = Tarea::factory()->create(['user_id' => $usuario->id, 'titulo' => 'Original']);
        $this->actingAs($usuario, 'api');

        $this->patchJson("/api/tareas/{$tarea->id}", ['titulo' => '  Corregido  ', 'version' => 1])
            ->assertOk()
            ->assertJsonPath('tarea.titulo', 'Corregido')
            ->assertJsonPath('tarea.version', 2);

        Event::assertDispatched(TareaActualizada::class, fn ($e) => $e->tarea['titulo'] === 'Corregido' && $e->editadaPor === 'Luis');

        // Versión antigua responde 409 Conflict sin modificar el título.
        $this->patchJson("/api/tareas/{$tarea->id}", ['titulo' => 'Viejo', 'version' => 1])
            ->assertConflict();
        $this->assertSame('Corregido', $tarea->fresh()->titulo);
    }

    public function test_solo_se_puede_editar_una_tarea_que_no_esta_terminada(): void
    {
        Event::fake([TareaActualizada::class]);
        $this->actingAs(User::factory()->create(), 'api');
        foreach (['creado', 'por_hacer', 'en_progreso', 'suspendido'] as $estado) {
            $tarea = Tarea::factory()->create(['estado' => $estado]);
            $this->patchJson("/api/tareas/{$tarea->id}", ['titulo' => 'Corregido', 'version' => 1])->assertOk();
        }
        $terminada = Tarea::factory()->create(['estado' => 'hecho', 'titulo' => 'Entregada']);
        $this->patchJson("/api/tareas/{$terminada->id}", ['titulo' => 'Otro', 'version' => 1])
            ->assertUnprocessable()->assertJsonPath('error', 'No puedes editar una tarea terminada.');
        $this->assertSame('Entregada', $terminada->fresh()->titulo);
        $this->assertSame(1, $terminada->fresh()->version);
        Event::assertDispatchedTimes(TareaActualizada::class, 4);
    }

    public function test_mis_tareas_devuelve_solo_las_tarjetas_del_usuario_del_token(): void
    {
        $ana = User::factory()->create(['name' => 'Ana']);
        $luis = User::factory()->create(['name' => 'Luis']);
        $tareaAna = Tarea::factory()->create(['user_id' => $ana->id, 'titulo' => 'De Ana']);
        $tareaLuis = Tarea::factory()->create(['user_id' => $luis->id, 'titulo' => 'De Luis']);

        $tokenAna = auth('api')->login($ana);
        $tokenLuis = auth('api')->login($luis);

        $this->conToken($tokenAna)->getJson('/api/mis-tareas')
            ->assertOk()
            ->assertJsonCount(1, 'tareas')
            ->assertJsonPath('tareas.0.id', $tareaAna->id);

        $this->conToken($tokenLuis)->getJson('/api/mis-tareas')
            ->assertOk()
            ->assertJsonCount(1, 'tareas')
            ->assertJsonPath('tareas.0.id', $tareaLuis->id);
    }

    public function test_refresh_renueva_el_token_e_invalida_el_anterior(): void
    {
        $usuario = User::factory()->create();
        $tokenOriginal = auth('api')->login($usuario);

        $nuevoToken = $this->conToken($tokenOriginal)
            ->postJson('/api/refresh')
            ->assertOk()
            ->assertJsonPath('token_type', 'bearer')
            ->assertJsonPath('usuario.id', $usuario->id)
            ->json('access_token');

        $this->assertNotSame($tokenOriginal, $nuevoToken);
        $this->conToken($nuevoToken)->getJson('/api/me')->assertOk()->assertJsonPath('id', $usuario->id);
        $this->conToken($tokenOriginal)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_archivado_automatico_oculta_tareas_vencidas_en_hecho_conservando_registro(): void
    {
        Event::fake([TareaEliminada::class]);
        config(['kanban.archivar_minutos' => 2]);
        $usuario = User::factory()->create();

        $vencida = Tarea::factory()->create([
            'user_id' => $usuario->id,
            'estado' => 'hecho',
            'comprometida_en' => now()->subMinutes(10),
            'finalizada_en' => now()->subMinutes(5),
        ]);
        $reciente = Tarea::factory()->create([
            'user_id' => $usuario->id,
            'estado' => 'hecho',
            'comprometida_en' => now()->subMinutes(3),
            'finalizada_en' => now()->subSeconds(30),
        ]);

        $this->artisan('tareas:archivar')->expectsOutput('Tareas archivadas: 1.')->assertSuccessful();
        $this->artisan('tareas:archivar')->expectsOutput('Tareas archivadas: 0.')->assertSuccessful();

        $this->assertTrue($vencida->fresh()->archivada);
        $this->assertFalse($reciente->fresh()->archivada);
        $this->assertDatabaseHas('tareas', ['id' => $vencida->id, 'archivada' => true]);

        $this->actingAs($usuario, 'api')->getJson('/api/tareas')
            ->assertOk()
            ->assertJsonCount(1, 'tareas')
            ->assertJsonPath('tareas.0.id', $reciente->id);

        Event::assertDispatchedTimes(TareaEliminada::class, 1);
    }

    public function test_archivadas_lista_solo_las_archivadas_desde_la_mas_reciente(): void
    {
        $this->actingAs(User::factory()->create(), 'api');
        Tarea::factory()->create(['estado' => 'hecho', 'finalizada_en' => now()]);
        [$antigua, $reciente] = [
            Tarea::factory()->create(['estado' => 'hecho', 'comprometida_en' => now()->subHours(3), 'finalizada_en' => now()->subHours(2)]),
            Tarea::factory()->create(['estado' => 'hecho', 'comprometida_en' => now()->subHours(2), 'finalizada_en' => now()->subHour()]),
        ];
        foreach ([$antigua, $reciente] as $tarea) {
            $tarea->archivada = true;
            $tarea->save();
        }

        $tareas = $this->getJson('/api/tareas/archivadas')->assertOk()->json('tareas');
        $this->assertSame([$reciente->id, $antigua->id], array_column($tareas, 'id'));
        $this->assertEquals(60, $tareas[0]['leadTimeMinutos']);
        $this->getJson("/api/tareas/{$reciente->id}/movimientos")->assertOk();
    }

    /**
     * Envía el token como lo hace el navegador, sin recordar al usuario de la petición anterior.
     */
    private function conToken(string $token): static
    {
        app('tymon.jwt')->unsetToken();
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }
}
