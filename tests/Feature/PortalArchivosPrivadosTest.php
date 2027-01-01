<?php

namespace Tests\Feature;

use App\Models\Persona;
use App\Models\User;
use App\Services\Portal\ArchivoPortal;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PortalArchivosPrivadosTest extends TestCase
{
    private const DISCOS = ['public', 'portal_documentos', 'portal_fotografias', 'portal_comprobantes'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('.env.testing', app()->environmentFile());
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('system_edma_testing', config('database.connections.mysql.database'));
        $this->assertSame('edma_testing', config('database.connections.mysql.username'));
        $this->assertContains(config('database.connections.mysql.host'), ['localhost', '127.0.0.1']);
        foreach (['url', 'read', 'write', 'unix_socket'] as $clave) {
            $this->assertEmpty(config("database.connections.mysql.$clave"));
        }
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $identidad = DB::selectOne('SELECT DATABASE() db, CURRENT_USER() usr, @@foreign_key_checks fk', [], false);
        $this->assertSame('system_edma_testing', $identidad->db);
        $this->assertSame('edma_testing@127.0.0.1', $identidad->usr);
        $this->assertSame(1, (int) $identidad->fk);
        try {
            DB::select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
            $this->fail('La cuenta tiene acceso a la base de trabajo.');
        } catch (QueryException $error) {
            $this->assertContains($error->errorInfo[1], [1044, 1142]);
        }

        $prefijo = 'prueba-portal-'.Str::uuid().'-';
        foreach (self::DISCOS as $disco) {
            if ($disco !== 'public') {
                $this->assertSame('private', config("filesystems.disks.$disco.visibility"));
                $this->assertTrue(config("filesystems.disks.$disco.throw"));
            }
            Storage::set($disco, Storage::fake($prefijo.$disco, ['throw' => true]));
        }
        config(['filesystems.portal_lectura_historica' => true]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () use ($prefijo): void {
            DB::rollBack();
            foreach (self::DISCOS as $disco) {
                Storage::fake($prefijo.$disco);
            }
        });
    }

    private function usuario(string $rol): User
    {
        $persona = Persona::create(['primer_nombre' => 'Prueba', 'primer_apellido' => 'Privacidad']);
        $id = DB::table('users')->insertGetId([
            'persona_id' => $persona->id, 'username' => 'test-'.Str::random(16),
            'password' => 'invalida', 'debe_cambiar_password' => false, 'activo' => true,
        ]);
        $usuario = User::findOrFail($id);
        $rolId = DB::table('roles')->where('nombre', $rol)->value('id')
            ?? DB::table('roles')->insertGetId(['nombre' => $rol, 'activo' => true]);
        $usuario->roles()->attach($rolId);

        return $usuario;
    }

    private function curso(): array
    {
        $programa = DB::table('programas')->insertGetId([
            'codigo' => Str::random(12), 'nombre' => 'Curso ficticio', 'segmento' => 'jóvenes_adultos',
        ]);
        $nivel = DB::table('niveles')->insertGetId([
            'programa_id' => $programa, 'codigo' => 'A0', 'nombre' => 'Inicial', 'orden' => 1,
        ]);
        $periodo = DB::table('periodos_academicos')->insertGetId([
            'codigo' => Str::random(12), 'nombre' => 'Periodo de prueba', 'estado' => 'matricula_abierta',
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->addMonths(3)->toDateString(),
            'fecha_inicio_matricula' => now()->subDay()->toDateString(),
            'fecha_fin_matricula' => now()->addDay()->toDateString(),
        ]);

        return [$programa, $nivel, $periodo];
    }

    private function alumno(int $nivel): User
    {
        $usuario = $this->usuario('Estudiante');
        DB::table('estudiantes')->insert([
            'persona_id' => $usuario->persona_id, 'nivel_autorizado_id' => $nivel,
            'codigo_estudiante' => 'TEST-'.Str::random(10), 'fecha_ingreso' => now(),
        ]);

        return $usuario;
    }

    private function comprobarPerfil(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        foreach (['aside', 'header'] as $elemento) {
            $this->assertSame(1, preg_match("~<{$elemento}\\b.*?</$elemento>~s", $html, $partes));
            $this->assertStringContainsString('href="'.$url.'"', $partes[0]);
            $this->assertSame(1, substr_count($partes[0], route('password.change.edit')));
        }

        return $html;
    }

    public function test_p013d_perfiles_del_area_y_permisos_efectivos(): void
    {
        [, $nivel] = $this->curso();
        $usuario = $this->alumno($nivel);
        $empleado = DB::table('empleados')->insertGetId([
            'persona_id' => $usuario->persona_id, 'codigo_empleado' => Str::random(12), 'fecha_ingreso' => now(),
        ]);
        DB::table('docentes')->insert([
            'empleado_id' => $empleado, 'codigo_docente' => Str::random(12), 'fecha_inicio_docencia' => now(),
        ]);
        $propio = route('portal.mi-perfil.index');
        $docente = route('portal.docente.mi-perfil.index');
        $admin = route('portal.personas.show', $usuario->persona_id);
        $this->actingAs($usuario);
        $roles = [];
        foreach (['Docente', 'Administrador'] as $nombre) {
            $roles[$nombre] = DB::table('roles')->insertGetId(['nombre' => $nombre, 'activo' => true]);
            $usuario->roles()->attach($roles[$nombre]);
        }

        $html = $this->comprobarPerfil($propio);
        foreach ([$docente, $admin, route('portal.usuarios.index'), route('portal.talento.index')] as $url) {
            $this->assertStringNotContainsString('href="'.$url.'"', $html);
            $this->get($url)->assertForbidden()->assertSee('No tiene permiso')->assertDontSee('Middleware');
        }

        $this->actingAs($usuario);
        $this->get('/portal')->assertRedirect(route('portal.admin.inicio'));
        DB::enableQueryLog();
        $html = $this->comprobarPerfil($docente);
        $consultas = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        DB::flushQueryLog();
        $this->assertCount(1, $consultas->filter(fn ($sql) => str_contains($sql, 'role_user')));
        $this->assertStringContainsString(route('portal.talento.index'), $html);
        $this->comprobarPerfil($admin);
        $this->comprobarPerfil($propio);

        $usuario->roles()->detach($roles['Administrador']);
        $this->getJson($admin)->assertForbidden()->assertJsonStructure(['message']);
        $html = $this->comprobarPerfil($docente);
        $this->assertStringNotContainsString(route('portal.talento.index'), $html);
        DB::table('roles')->where('id', $roles['Docente'])->update(['activo' => false]);
        $this->get($docente)->assertForbidden();
        $this->assertStringNotContainsString($docente, $this->comprobarPerfil($propio));
        $this->get('/portal')->assertRedirect(route('portal.estudiante.inicio'));
    }

    public function test_p013d_perfiles_individuales_y_expediente_ausente(): void
    {
        $admin = $this->usuario('Administrador');
        $this->actingAs($admin);
        $this->comprobarPerfil(route('portal.personas.show', $admin->persona_id));
        $docente = $this->usuario('Docente');
        $this->actingAs($docente);
        $this->get(route('portal.docente.mi-perfil.index'))->assertForbidden()->assertSee('Comuníquese con Administración');
        $id = DB::table('empleados')->insertGetId([
            'persona_id' => $docente->persona_id, 'codigo_empleado' => Str::random(12), 'fecha_ingreso' => now(),
        ]);
        DB::table('docentes')->insert([
            'empleado_id' => $id, 'codigo_docente' => Str::random(12), 'fecha_inicio_docencia' => now(),
        ]);
        $html = $this->comprobarPerfil(route('portal.docente.mi-perfil.index'));
        $this->assertStringNotContainsString(route('portal.usuarios.index'), $html);
        $this->assertStringNotContainsString(route('portal.mi-perfil.index'), $html);
    }

    public function test_p013d_actividad_html_formularios_y_recursos(): void
    {
        $this->freezeTime();
        $admin = $this->usuario('Administrador');
        $docente = $this->usuario('Docente');
        $this->actingAs($admin)->actingAs($docente, 'campus');
        $limite = session('edma.web.limite');
        $antes = DB::table('vinculos_sesion')->orderBy('id')->pluck('expira_en')->all();
        $this->travel(15)->minutes();
        $html = ['Accept' => 'text/html,application/xhtml+xml', 'User-Agent' => 'Mozilla/5.0 (Mobile)'];
        $perfil = route('portal.personas.show', $admin->persona_id);
        foreach ([
            ['X-Requested-With' => 'XMLHttpRequest'], ['Sec-Purpose' => 'prefetch'],
            ['Sec-Fetch-Mode' => 'cors'], ['Sec-Fetch-Dest' => 'image'], ['Accept' => '*/*'],
        ] as $headers) {
            $this->get($perfil, $headers + $html)->assertOk();
        }
        $admin->persona->update(['foto_perfil' => ArchivoPortal::Fotografia->guardar(
            UploadedFile::fake()->createWithContent('foto.png', $this->png()), 'personas/fotografias'
        )]);
        $this->get(route('portal.personas.fotografia', $admin->persona_id), $html)->assertOk();
        $this->assertSame($antes, DB::table('vinculos_sesion')->orderBy('id')->pluck('expira_en')->all());
        $this->get($perfil, $html)->assertOk();
        $vence = fn () => DB::table('vinculos_sesion')->orderBy('id')->first()->expira_en;
        $this->assertSame(now()->addMinutes(120)->format('Y-m-d H:i:s.u'), $vence());
        $this->travel(10)->minutes();
        $this->patch(route('portal.usuarios.cambiar-estado', $docente), [
            'activo' => true, '_token' => session()->token(),
        ], $html)->assertRedirect();
        $this->assertSame(now()->addMinutes(120)->format('Y-m-d H:i:s.u'), $vence());
        $this->assertSame($limite, session('edma.web.limite'));
        $this->assertSame($antes[1], DB::table('vinculos_sesion')->orderByDesc('id')->first()->expira_en);
    }

    private function verificarPrivado(string $disco, string $ruta): void
    {
        Storage::disk($disco)->assertExists($ruta);
        Storage::disk('public')->assertMissing($ruta);
        $this->assertFileDoesNotExist(public_path('storage/'.$ruta));
        $this->get('/storage/'.$ruta)->assertNotFound();
    }

    public function test_solicitud_publica_menor_con_responsable(): void
    {
        $this->solicitudPublica(true);
    }

    /** @group pendiente-p12 */
    public function test_solicitud_publica_adulta_sin_responsable(): void
    {
        $this->solicitudPublica(false);
    }

    private function solicitudPublica(bool $menor): void
    {
        [$programa, $nivel] = $this->curso();
        $pais = DB::table('paises')->insertGetId(['nombre' => 'País ficticio', 'codigo_iso2' => 'ZZ']);
        $responsable = $menor ? [
            'responsable_primer_nombre' => 'Responsable', 'responsable_primer_apellido' => 'Ficticio',
            'responsable_tipo_documento' => 'pasaporte', 'responsable_numero_documento' => 'R'.Str::random(12),
            'responsable_correo' => 'responsable@example.test', 'responsable_telefono' => '99999998',
            'responsable_pais_residencia_id' => $pais, 'parentesco' => 'Tutor',
        ] : [];
        $diagnostico = null;
        app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$diagnostico) {
            $diagnostico = $e::class.' '.basename($e->getFile()).':'.$e->getLine();
        });
        $this->post(route('inscripciones.solicitud.store'), $responsable + [
            'primer_nombre' => 'Aspirante', 'primer_apellido' => 'Ficticio',
            'tipo_documento' => 'pasaporte', 'numero_documento' => 'P'.Str::upper(Str::random(10)),
            'fecha_nacimiento' => now()->subYears($menor ? 16 : 24)->toDateString(), 'sexo' => 'femenino', 'pais_residencia_id' => $pais,
            'correo_personal' => 'aspirante@example.test', 'telefono_movil' => '99999999',
            'direccion' => 'Calle de prueba', 'ciudad_municipio' => 'Ciudad', 'departamento_estado' => 'Prueba',
            'programa_id' => $programa, 'nivel_solicitado_id' => $nivel, 'monto_total' => 750,
            'fecha_pago' => now()->toDateString(), 'metodo_pago' => 'transferencia_bancaria',
            'acepta_declaracion' => '1', 'comprobante_pago' => UploadedFile::fake()->createWithContent('recibo.png', $this->png()),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $error = session('error');
        if ($error) {
            $this->assertEmpty(Storage::disk('portal_comprobantes')->allFiles());
            $this->fail($diagnostico ?? (preg_match('/Column .([a-z_]+). cannot be null/', $error, $m)
                ? 'Columna obligatoria ausente: '.$m[1] : (str_contains($error, 'SQLSTATE') ? 'Error SQL' : 'Error del proceso')));
        }
        $solicitud = \App\Models\SolicitudInscripcion::where('nivel_solicitado_id', $nivel)->sole();
        $pago = $solicitud->pagos()->sole();
        $this->assertNull($pago->matricula_id);
        $this->assertSame('pendiente_revision', $pago->estado);
        $archivo = $pago->comprobantes()->sole();
        $this->assertStringStartsWith('comprobantes/solicitudes/', $archivo->ruta_archivo);
        $this->verificarPrivado('portal_comprobantes', $archivo->ruta_archivo);
        $url = route('portal.solicitudes-inscripcion.comprobantes.show', [$solicitud, $archivo]);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->usuario('Administrador'))->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_pago_estudiantil_es_privado_y_no_duplica_un_pendiente(): void
    {
        [, $nivel] = $this->curso();
        $usuario = $this->alumno($nivel);
        $this->actingAs($usuario);
        $datos = fn () => [
            'monto_total' => 750, 'fecha_pago' => now()->toDateString(), 'metodo_pago' => 'transferencia',
            'comprobante' => UploadedFile::fake()->createWithContent('recibo.png', $this->png()),
        ];
        $this->post(route('portal.pagos.store'), $datos())->assertSessionHasNoErrors()->assertSessionHas('success');
        $pago = \App\Models\Pago::where('estudiante_id', $usuario->persona->estudiante->id)->sole();
        $archivo = $pago->comprobantes()->sole();
        $this->assertStringStartsWith('comprobantes/pagos/', $archivo->ruta_archivo);
        $this->verificarPrivado('portal_comprobantes', $archivo->ruta_archivo);
        $this->post(route('portal.pagos.store'), $datos())->assertSessionHas('error');
        $this->assertCount(1, Storage::disk('portal_comprobantes')->allFiles());
        $url = route('portal.admin.pagos.comprobante', [$pago, $archivo]);
        $this->get($url)->assertForbidden();
        $this->actingAs($this->usuario('Administrador'))->get($url)->assertOk();
    }

    public function test_formacion_reutiliza_documento_historico_y_rechaza_otro_titular(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $empleado = DB::table('empleados')->insertGetId([
            'persona_id' => $persona->id, 'codigo_empleado' => Str::random(12), 'fecha_ingreso' => now(),
        ]);
        $otra = $this->usuario('Docente')->persona;
        $ruta = "personas/{$persona->id}/documentos/historico.png";
        Storage::disk('public')->put($ruta, $this->png());
        $datos = ['tipo_documento' => 'formacion_academica', 'ruta_archivo' => $ruta,
            'nombre_original' => 'histórico.png', 'nombre_almacenado' => basename($ruta)];
        $propio = $persona->documentos()->create($datos);
        $ajeno = $otra->documentos()->create($datos);
        $url = route('portal.empleados.formaciones-academicas.store', $empleado);
        $form = ['nivel_academico' => 'Prueba', 'titulo_obtenido' => 'Prueba', 'institucion_educativa' => 'Prueba'];
        $this->actingAs($admin)->post($url, $form + ['documento_persona_id' => $propio->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('formaciones_academicas', ['documento_persona_id' => $propio->id]);
        $this->assertFalse((bool) $propio->refresh()->verificado);
        $this->post($url, $form + ['documento_persona_id' => $ajeno->id])->assertSessionHasErrors('documento_persona_id');
        $this->assertEmpty(Storage::disk('portal_documentos')->allFiles());
        $this->get(route('portal.personas.documentos.ver', [$otra, $ajeno]))->assertNotFound();
        $this->get(route('portal.personas.documentos.ver', [$persona, $propio]))->assertOk();
        $this->get(route('portal.personas.documentos.descargar', [$persona, $propio]))->assertDownload();
    }

    public function test_limites_reales_e_incompatibilidad_de_formato(): void
    {
        foreach ([
            [ArchivoPortal::Fotografia, 'personas/fotografias', 3],
            [ArchivoPortal::Documento, 'personas/1/documentos', 5],
            [ArchivoPortal::Comprobante, 'comprobantes/pagos/2026/12', 5],
        ] as [$tipo, $destino, $mib]) {
            $limite = str_pad($this->png(), $mib * 1024 * 1024);
            $ruta = $tipo->guardar(UploadedFile::fake()->createWithContent('limite.png', $limite), $destino);
            $this->verificarPrivado($tipo->value, $ruta);
            foreach ([$limite.'x', '', 'texto sin imagen', '%PDF-1.4 sin final'] as $contenido) {
                try {
                    $tipo->guardar(UploadedFile::fake()->createWithContent('falso.png', $contenido), $destino);
                    $this->fail("Contenido inválido aceptado en {$tipo->value}");
                } catch (\RuntimeException $error) {
                    $this->assertSame('No se pudo guardar el archivo. Intente nuevamente.', $error->getMessage());
                }
            }
            $this->assertCount(1, Storage::disk($tipo->value)->allFiles());
        }
    }

    public function test_retirar_foto_conserva_el_archivo_y_anula_su_acceso(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $ruta = ArchivoPortal::Fotografia->guardar(UploadedFile::fake()->createWithContent('foto.png', $this->png()), 'personas/fotografias');
        $persona->update(['foto_perfil' => $ruta]);
        $this->actingAs($admin)->put(route('portal.personas.update', $persona), [
            'primer_nombre' => 'Prueba', 'primer_apellido' => 'Privacidad', 'estado' => 'activo', 'eliminar_foto_perfil' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull($persona->refresh()->foto_perfil);
        Storage::disk('portal_fotografias')->assertExists($ruta);
        $this->get(route('portal.personas.fotografia', $persona))->assertNotFound();
    }

    public function test_cuenta_inactiva_y_rol_inactivo_no_pueden_leer_archivos(): void
    {
        $this->assertFalse(DB::table('roles')->where('nombre', 'Administrador')->exists(), 'Se necesita un rol ficticio propio.');
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $ruta = 'personas/fotografias/ejemplo.png';
        $persona->update(['foto_perfil' => $ruta]);
        Storage::disk('public')->put($ruta, $this->png());
        $url = route('portal.personas.fotografia', $persona);
        $this->actingAs($admin)->get($url)->assertOk();
        DB::table('users')->where('id', $admin->id)->update(['activo' => false]);
        $this->get($url)->assertRedirect(route('login'))->assertSessionMissing('password_hash_web');
        $this->assertGuest('web');
        $admin->refresh()->update(['activo' => true]);
        $this->actingAs($admin)->get($url)->assertOk();
        DB::table('roles')->where('id', $admin->roles()->sole()->id)->update(['activo' => false]);
        $this->getJson($url)->assertUnauthorized()->assertSessionMissing('password_hash_web');
        $this->assertGuest('web');
    }

    private function pdf(): string
    {
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach (['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << >> >>'] as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$object\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 4\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
    }
    public function test_respuestas_de_expedientes_impresiones_y_visores_con_fotos(): void
    {
        foreach (['personas', 'estudiantes', 'docentes', 'empleados', 'pagos'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
        [, $nivel, $periodo] = $this->curso();
        $admin = $this->usuario('Administrador');
        $alumno = $this->alumno($nivel);
        $docente = $this->usuario('Docente');
        $estudiante = $alumno->persona->estudiante;
        $grupo = DB::table('grupos')->insertGetId([
            'nivel_id' => $nivel, 'periodo_academico_id' => $periodo, 'codigo' => Str::random(12),
            'nombre' => 'Grupo demostrativo', 'fecha_inicio' => now(), 'fecha_fin' => now()->addMonth(), 'estado' => 'activo',
        ]);
        DB::table('matriculas')->insert([
            'codigo_matricula' => Str::random(12), 'estudiante_id' => $estudiante->id, 'grupo_id' => $grupo,
            'fecha_matricula' => now(), 'precio_nivel_acordado' => 2100, 'cantidad_cuotas' => 3, 'estado' => 'activa',
        ]);
        $empleado = fn ($id) => DB::table('empleados')->insertGetId([
            'persona_id' => $id, 'codigo_empleado' => Str::random(12), 'fecha_ingreso' => now(),
        ]);
        $laboral = $empleado($docente->persona_id);
        $empleado($admin->persona_id);
        $profesor = DB::table('docentes')->insertGetId([
            'empleado_id' => $laboral, 'codigo_docente' => Str::random(12), 'fecha_inicio_docencia' => now(),
        ]);
        $this->actingAs($admin);
        $this->post(route('portal.empleados.formaciones-academicas.store', $laboral), [
            'nivel_academico' => 'Licenciatura', 'titulo_obtenido' => 'Título de prueba',
            'institucion_educativa' => 'Centro de prueba',
            'documento_nuevo' => UploadedFile::fake()->createWithContent('titulo.pdf', $this->pdf()),
        ])->assertSessionHas('success');
        for ($i = 0; $i < 12; $i++) {
            Persona::create(['primer_nombre' => 'Persona', 'primer_apellido' => 'Ficticia '.$i]);
        }
        $personas = Persona::all();
        $this->assertCount(15, $personas);
        foreach ($personas as $persona) {
            $persona->update(['foto_perfil' => ArchivoPortal::Fotografia->guardar(
                UploadedFile::fake()->createWithContent('foto.png', $this->png()), 'personas/fotografias'
            )]);
        }
        $paginas = [];
        $inicio = hrtime(true);
        DB::enableQueryLog();
        foreach ($personas as $persona) {
            $img = $this->get(route('portal.personas.fotografia', $persona))->assertOk();
            $this->assertSame($this->png(), $img->streamedContent());
        }
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();
        $tiempo = round((hrtime(true) - $inicio) / 1e6);
        if (getenv('P012B_METRICAS')) {
            fwrite(STDERR, "15 fotos en serie: $tiempo ms, $consultas consultas\n");
        }
        foreach (['personas' => $docente->persona_id, 'empleados' => $laboral,
            'docentes' => $profesor, 'estudiantes' => $estudiante->id] as $modulo => $id) {
            foreach (['index', 'show', 'create', 'edit'] as $vista) {
                $params = in_array($vista, ['show', 'edit']) ? [$id] : [];
                $r = $this->get(route("portal.$modulo.$vista", $params))->assertOk()->assertDontSee('/storage/personas/');
                if ($vista !== 'create' || $modulo !== 'personas') {
                    $r->assertSee('/fotografia', false);
                }
                $paginas["$modulo-$vista"] = $r->getContent();
            }
        }
        foreach (['png' => $this->png(), 'pdf' => $this->pdf()] as $ext => $contenido) {
            $id = DB::table('pagos')->insertGetId([
                'codigo_pago' => Str::random(12), 'periodo_academico_id' => $periodo, 'estudiante_id' => $estudiante->id,
                'metodo_pago' => 'transferencia', 'monto_total' => 750, 'fecha_pago' => now(),
            ]);
            $ruta = ArchivoPortal::Comprobante->guardar(
                UploadedFile::fake()->createWithContent("recibo.$ext", $contenido), 'comprobantes/pagos/2026/12'
            );
            $archivo = DB::table('comprobantes_pago')->insertGetId([
                'pago_id' => $id, 'nombre_original' => "recibo.$ext", 'nombre_almacenado' => basename($ruta),
                'ruta_archivo' => $ruta, 'mime_type' => $ext === 'pdf' ? 'application/pdf' : 'image/png',
            ]);
            $url = route('portal.admin.pagos.comprobante', [$id, $archivo]);
            $paginas["pago-$ext"] = $this->get(route('portal.admin.pagos.show', $id))
                ->assertOk()->assertSee($url, false)->assertDontSee('/storage/comprobantes/')->getContent();
        }
        $this->actingAs($docente)->get(route('portal.personas.fotografia', $docente->persona_id))->assertOk();
        $this->actingAs($alumno);
        foreach (['comprobante-matricula', 'historial-academico'] as $vista) {
            $paginas[$vista] = $this->get(route("portal.$vista.index"))->assertOk()
                ->assertSee('/fotografia', false)->assertSee('window.print()', false)->getContent();
        }
        $this->assertCount(20, $paginas);
        $this->assertStringContainsString('Ver documento', $paginas['empleados-show']);
        $this->assertStringContainsString('Descargar', $paginas['empleados-show']);
        $this->assertStringContainsString('<iframe', $paginas['pago-pdf']);
        $this->assertStringContainsString('<img', $paginas['pago-png']);
        $this->assertStringContainsString('Abrir comprobante', $paginas['pago-png']);
    }

    public function test_fallo_antes_y_despues_del_commit_logico_del_pago(): void
    {
        [, $nivel] = $this->curso();
        $estudiante = $this->alumno($nivel)->persona->estudiante;
        $servicio = app(\App\Services\Pagos\RegistrarPagoEstudianteService::class);
        $fase = 'antes';
        \App\Models\ComprobantePago::creating(function () use (&$fase) {
            if ($fase === 'antes') {
                throw new \RuntimeException('Interrupción antes de confirmar');
            }
        });
        \App\Models\ComprobantePago::retrieved(function () use (&$fase) {
            if ($fase === 'despues') {
                throw new \RuntimeException('Interrupción tras confirmar');
            }
        });
        foreach (['antes', 'despues'] as $fase) {
            $mensaje = null;
            try {
                $servicio->ejecutar($estudiante, [
                    'monto_total' => 750, 'metodo_pago' => 'transferencia', 'fecha_pago' => now(),
                ], UploadedFile::fake()->createWithContent('foto.png', $this->png()));
            } catch (\RuntimeException $e) {
                $mensaje = $e->getMessage();
            }
            $this->assertSame($fase === 'antes' ? 'Interrupción antes de confirmar' : 'Interrupción tras confirmar', $mensaje);
            $esperados = $fase === 'antes' ? 0 : 1;
            $this->assertCount($esperados, Storage::disk('portal_comprobantes')->allFiles());
            $this->assertSame($esperados, DB::table('pagos')->where('estudiante_id', $estudiante->id)->count());
            $this->assertSame(1, DB::transactionLevel());
        }
        $this->assertSame(DB::table('comprobantes_pago')->sole()->ruta_archivo, Storage::disk('portal_comprobantes')->allFiles()[0]);
    }

    public function test_edicion_intercalada_no_sobrescribe_la_fotografia_concurrente(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $ruta = ArchivoPortal::Fotografia->guardar(UploadedFile::fake()->createWithContent('ok.png', $this->png()), 'personas/fotografias');
        $cambio = false;
        Persona::retrieved(function ($modelo) use ($persona, &$cambio, $ruta) {
            if (! $cambio && $modelo->is($persona)) {
                $cambio = true;
                DB::table('personas')->where('id', $persona->id)->update(['foto_perfil' => $ruta]);
            }
        });
        $this->actingAs($admin)->put(route('portal.personas.update', $persona), [
            'primer_nombre' => 'Prueba', 'primer_apellido' => 'Privacidad', 'estado' => 'activo',
            'foto_perfil' => UploadedFile::fake()->createWithContent('segunda.png', $this->png()),
        ])->assertSessionHas('error');
        $this->assertTrue($cambio);
        $this->assertSame($ruta, $persona->refresh()->foto_perfil);
        $this->assertSame([$ruta], Storage::disk('portal_fotografias')->allFiles());
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    }

    public function test_formacion_privada_verificada_con_descarga_y_pertenencia(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $empleado = DB::table('empleados')->insertGetId([
            'persona_id' => $persona->id, 'codigo_empleado' => 'TEST-'.Str::random(12),
            'fecha_ingreso' => now()->toDateString(),
        ]);
        $this->actingAs($admin, 'web')->post(route('portal.empleados.formaciones-academicas.store', $empleado), [
            'nivel_academico' => 'Prueba', 'titulo_obtenido' => 'Título',
            'institucion_educativa' => 'Centro de prueba',
            'documento_nuevo' => UploadedFile::fake()->createWithContent('titulo.png', $this->png()),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $doc = $persona->documentos()->sole();
        $this->assertTrue((bool) $doc->verificado);
        $this->assertEquals($admin->id, $doc->verificado_por);
        $this->assertDatabaseHas('formaciones_academicas', [
            'persona_id' => $persona->id, 'documento_persona_id' => $doc->id,
        ]);
        Storage::disk('portal_documentos')->assertExists($doc->ruta_archivo);
        Storage::disk('public')->assertMissing($doc->ruta_archivo);
        $url = route('portal.personas.documentos.ver', [$persona, $doc]);
        $respuesta = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('no-store'));
        $this->assertSame($this->png(), $respuesta->streamedContent());
        $this->get(route('portal.personas.documentos.descargar', [$persona, $doc]))->assertDownload();
        $otro = $this->usuario('Docente');
        $this->get(route('portal.personas.documentos.ver', [$otro->persona_id, $doc]))->assertNotFound();
        $this->actingAs($otro, 'web')->get($url)->assertForbidden();

        $this->actingAs($admin, 'web');
        DB::table('users')->where('id', $admin->id)->update(['activo' => false]);
        $this->getJson(route('portal.personas.documentos.descargar', [$persona, $doc]))
            ->assertUnauthorized()->assertJsonStructure(['message']);
        $this->assertGuest('web');
    }

    public function test_foto_historica_solo_para_titular_o_administracion_y_sustitucion_segura(): void
    {
        $alumno = $this->usuario('Estudiante');
        $persona = $alumno->persona;
        $programa = DB::table('programas')->insertGetId([
            'codigo' => Str::random(12), 'nombre' => 'Programa ficticio', 'segmento' => 'jóvenes_adultos',
        ]);
        $nivel = DB::table('niveles')->insertGetId([
            'programa_id' => $programa, 'codigo' => 'TEST', 'nombre' => 'Nivel ficticio', 'orden' => 1,
        ]);
        DB::table('estudiantes')->insert([
            'nivel_autorizado_id' => $nivel,
            'persona_id' => $persona->id, 'codigo_estudiante' => 'TEST-'.Str::random(10),
        ]);
        $anterior = 'personas/fotografias/anterior.png';
        Storage::disk('public')->put($anterior, $this->png());
        $persona->update(['foto_perfil' => $anterior]);
        $url = route('portal.personas.fotografia', $persona);
        $this->get($url)->assertRedirect();
        $this->actingAs($alumno, 'web')->get($url)->assertOk();
        config(['filesystems.portal_lectura_historica' => false]);
        $this->get($url)->assertNotFound();
        config(['filesystems.portal_lectura_historica' => true]);
        $this->actingAs($this->usuario('Estudiante'), 'web')->get($url)->assertForbidden();
        $admin = $this->usuario('Administrador');
        $this->actingAs($admin, 'web')->put(route('portal.personas.update', $persona), [
            'primer_nombre' => 'Prueba', 'primer_apellido' => 'Privacidad', 'estado' => 'activo',
            'foto_perfil' => UploadedFile::fake()->createWithContent('foto.png', $this->png()),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $nueva = $persona->refresh()->foto_perfil;
        $this->assertNotSame($anterior, $nueva);
        Storage::disk('public')->assertExists($anterior);
        Storage::disk('public')->assertMissing($nueva);
        ArchivoPortal::Fotografia->descartarCarga($nueva);
        Storage::disk('portal_fotografias')->assertExists($nueva);
        $this->get($url)->assertOk();
        Storage::disk('portal_fotografias')->delete($nueva);
        Storage::disk('public')->put($nueva, $this->png());
        $this->get($url)->assertNotFound();
    }

    public function test_no_se_entregan_rutas_fuera_del_contexto_ni_contenidos_invalidos(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $this->actingAs($admin, 'web');
        foreach (['../otro.png', 'personas/fotografias/../otro.png', 'comprobantes/pagos/2026/12/otro.png',
            'personas/fotografias/ausente.png', 'personas/fotografias/falsa.png'] as $ruta) {
            $persona->update(['foto_perfil' => $ruta]);
            Storage::disk('portal_fotografias')->put('personas/fotografias/falsa.png', 'texto');
            Storage::disk('public')->put('personas/fotografias/falsa.png', $this->png());
            $this->get(route('portal.personas.fotografia', $persona))->assertNotFound();
        }
    }

    public function test_comprobantes_de_ambos_origenes_validan_pago_y_rol(): void
    {
        $admin = $this->usuario('Administrador');
        $periodo = DB::table('periodos_academicos')->insertGetId([
            'codigo' => 'TEST-'.Str::random(10), 'nombre' => 'Periodo ficticio',
            'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-12-31',
        ]);
        $solicitud = fn () => DB::table('solicitudes_inscripcion')->insertGetId([
            'codigo_solicitud' => 'TEST-'.Str::random(12), 'persona_id' => $admin->persona_id,
            'segmento_solicitado' => 'jóvenes_adultos',
        ]);
        $origenSolicitud = $solicitud();
        $otraSolicitud = $solicitud();
        $pago = fn () => DB::table('pagos')->insertGetId([
            'solicitud_inscripcion_id' => $origenSolicitud,
            'codigo_pago' => 'TEST-'.Str::random(10), 'periodo_academico_id' => $periodo,
            'metodo_pago' => 'transferencia', 'monto_total' => 100, 'fecha_pago' => now(),
        ]);
        $id = $pago();
        $otro = $pago();
        $pdf = $this->pdf();
        foreach (['pagos', 'solicitudes'] as $origen) {
            $ruta = ArchivoPortal::Comprobante->guardar(
                UploadedFile::fake()->createWithContent('recibo.pdf', $pdf), "comprobantes/$origen/2026/12"
            );
            $archivo = DB::table('comprobantes_pago')->insertGetId([
                'pago_id' => $id, 'nombre_original' => 'recibo.pdf', 'nombre_almacenado' => basename($ruta),
                'ruta_archivo' => $ruta, 'tamano_bytes' => strlen($pdf), 'mime_type' => 'application/pdf',
            ]);
            $url = route('portal.admin.pagos.comprobante', [$id, $archivo]);
            Storage::disk('public')->assertMissing($ruta);
            $r = $this->actingAs($admin, 'web')->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertSame($pdf, $r->streamedContent());
            $this->get(route('portal.admin.pagos.comprobante', [$otro, $archivo]))->assertNotFound();
            $ver = 'portal.solicitudes-inscripcion.comprobantes.show';
            $this->get(route($ver, [$origenSolicitud, $archivo]))->assertOk();
            $this->get(route($ver, [$otraSolicitud, $archivo]))->assertNotFound();
            $this->actingAs($this->usuario('Estudiante'), 'web')->get($url)->assertForbidden();
        }
    }

    public function test_compensa_solo_cargas_nuevas_sin_referencia(): void
    {
        $ruta = ArchivoPortal::Comprobante->guardar(
            UploadedFile::fake()->createWithContent('recibo.png', $this->png()), 'comprobantes/pagos/2026/12'
        );
        Storage::disk('portal_comprobantes')->assertExists($ruta);
        ArchivoPortal::Comprobante->descartarCarga($ruta);
        Storage::disk('portal_comprobantes')->assertMissing($ruta);
    }

    public function test_fallo_de_escritura_conserva_foto_y_referencia_anterior(): void
    {
        $admin = $this->usuario('Administrador');
        $persona = $admin->persona;
        $ruta = 'personas/fotografias/anterior.png';
        Storage::disk('public')->put($ruta, $this->png());
        $persona->update(['foto_perfil' => $ruta]);
        $fallo = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $fallo->shouldReceive('exists')->once()->andReturnFalse();
        $fallo->shouldReceive('putFileAs')->once()->andReturnFalse();
        $fallo->shouldReceive('delete')->once()->andReturnTrue();
        Storage::set('portal_fotografias', $fallo);
        $this->actingAs($admin, 'web')->put(route('portal.personas.update', $persona), [
            'primer_nombre' => 'Prueba', 'primer_apellido' => 'Privacidad', 'estado' => 'activo',
            'foto_perfil' => UploadedFile::fake()->createWithContent('foto.png', $this->png()),
        ])->assertSessionHas('error');
        $this->assertSame($ruta, $persona->refresh()->foto_perfil);
        Storage::disk('public')->assertExists($ruta);
    }

    public function test_rechaza_contenido_invalido_sin_crear_archivos(): void
    {
        try {
            ArchivoPortal::Fotografia->guardar(
                UploadedFile::fake()->createWithContent('foto.png', 'texto'), 'personas/fotografias'
            );
            $this->fail('Se aceptó un archivo inválido.');
        } catch (\RuntimeException $error) {
            $this->assertSame('No se pudo guardar el archivo. Intente nuevamente.', $error->getMessage());
        }
        $this->assertSame([], Storage::disk('portal_fotografias')->allFiles());
    }
}
