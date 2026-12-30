<?php

namespace Tests\Feature;

use App\Models\Pais;
use App\Models\PostulacionLaboral;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BolsaTalentoTest extends TestCase
{
    private Pais $pais;
    private string $publica = '/empleos/postularme';
    private string $portal = '/portal/bolsa-de-talento';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('.env.testing', app()->environmentFile());
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('system_edma_testing', config('database.connections.mysql.database'));
        $this->assertSame('edma_testing', config('database.connections.mysql.username'));
        foreach (['url', 'read', 'write'] as $key) {
            $this->assertEmpty(config("database.connections.mysql.$key"));
        }
        $identity = DB::selectOne('SELECT DATABASE() db, CURRENT_USER() usr, @@foreign_key_checks fk', [], false);
        $this->assertSame('system_edma_testing', $identity->db);
        $this->assertSame('edma_testing@127.0.0.1', $identity->usr);
        $this->assertSame(1, (int) $identity->fk);
        try {
            DB::select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
            $this->fail('Cuenta sin aislamiento');
        } catch (QueryException $e) {
            $this->assertContains($e->errorInfo[1], [1044, 1142]);
        }

        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame(storage_path('app/private/talento'), config('filesystems.disks.talento.root'));
        Storage::fake('talento');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () {
            DB::rollBack();
            Storage::fake('talento');
        });
        $this->pais = Pais::create(['nombre' => 'País extranjero de prueba', 'codigo_iso2' => 'ZZ']);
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

    private function datos(): array
    {
        return [
            'nombres' => 'Lina', 'apellidos' => 'Prueba', 'pais_nacionalidad_id' => $this->pais->id,
            'tipo_documento' => 'pasaporte', 'numero_documento' => '00 ab-9', 'correo_electronico' => 'lina@example.test',
            'telefono' => '+34 612 345 678', 'consentimiento_aceptado' => '1',
            'cv' => UploadedFile::fake()->createWithContent('perfil.pdf', $this->pdf()),
        ];
    }

    private function usuario(string $rol): User
    {
        $persona = DB::table('personas')->insertGetId(['primer_nombre' => 'Prueba', 'primer_apellido' => $rol]);
        $id = DB::table('users')->insertGetId([
            'persona_id' => $persona, 'email' => $rol.'@example.test', 'username' => 'test'.$rol,
            'password' => 'invalida', 'debe_cambiar_password' => false,
        ]);
        $user = User::findOrFail($id);
        $user->roles()->attach(DB::table('roles')->where('nombre', $rol)->value('id')
            ?? DB::table('roles')->insertGetId(['nombre' => $rol]));
        return $user;
    }

    public function test_inicio_empleos_y_formulario(): void
    {
        $home = $this->get('/')->assertOk()->assertSee('Diploma por nivel')->assertSee('data-edma-carousel-toggle');
        foreach (['hero-students', 'gallery/gallery-01', 'gallery/gallery-04'] as $image) {
            $this->assertFileExists(public_path("images/website/$image.jpg"));
            $home->assertSee("images/website/$image.jpg");
        }
        $this->assertSame(3, substr_count($home->getContent(), 'data-bs-slide-to='));
        $jobs = $this->get('/empleos')->assertOk()->assertSee('POSTULARME')->assertSee('Compartir mi perfil');
        $this->assertSame(2, substr_count($jobs->getContent(), 'href="'.url($this->publica).'"'));
        $this->get($this->publica)->assertOk()->assertSee('name="_token"', false)->assertSee($this->pais->nombre);
    }

    public function test_navegacion_publica_existente(): void
    {
        foreach (['/nosotros', '/cursos', '/inscripciones', '/contacto'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_rechaza_contenido_ajeno_a_pdf_y_acepta_el_limite_exacto(): void
    {
        $invalido = UploadedFile::fake()->createWithContent('archivo.pdf', 'archivo de texto');
        $this->post($this->publica, ['cv' => $invalido] + $this->datos())->assertSessionHasErrors('cv');
        $contenido = str_pad($this->pdf(), 5242880);
        $archivo = UploadedFile::fake()->createWithContent('maximo.pdf', $contenido);
        $this->post($this->publica, ['cv' => $archivo, 'tipo_documento' => 'dni'] + $this->datos())
            ->assertRedirect($this->publica.'/confirmacion');
        $perfil = $this->pais->postulacionesLaborales()->sole();
        $this->assertSame(5242880, $perfil->cv_tamano_bytes);
    }

    public function test_perfil_extranjero_privado_y_duplicado(): void
    {
        $this->post($this->publica, $this->datos())->assertSessionHasNoErrors()->assertRedirect($this->publica.'/confirmacion');
        $this->get($this->publica.'/confirmacion')->assertOk()->assertSee('¡Tu perfil ha sido recibido!')
            ->assertSee('Volver a Empleos')->assertDontSee('lina@example.test')->assertDontSee('00AB-9');
        $perfil = $this->pais->postulacionesLaborales()->sole();
        $this->assertSame('00AB-9', $perfil->numero_documento);
        $this->assertSame('+34612345678', $perfil->telefono);
        $this->assertNull($perfil->area_interes);
        $this->assertSame('perfil.pdf', $perfil->cv_nombre_original);
        $this->assertSame($this->pdf(), Storage::disk('talento')->get($perfil->cv_ruta_archivo));
        $this->assertFileDoesNotExist(public_path('storage/'.$perfil->cv_ruta_archivo));
        $this->post($this->publica, ['numero_documento' => '00AB-9', 'nombres' => 'Cambio'] + $this->datos())
            ->assertSessionHasNoErrors()->assertRedirect($this->publica.'/confirmacion');
        $this->assertSame('Lina', $this->pais->postulacionesLaborales()->sole()->nombres);
        $this->assertCount(1, Storage::disk('talento')->allFiles());
    }

    public function test_pdf_real_con_comentarios_y_errores_diferenciados(): void
    {
        $datos = $this->datos();
        unset($datos['cv']);
        $this->post($this->publica, $datos)->assertSessionHasErrors(['cv' => 'Selecciona tu currículum para continuar.']);
        foreach ([
            ['texto', 'El contenido del archivo no corresponde a un PDF.'],
            [substr($this->pdf(), 0, -10), 'El PDF parece dañado o incompleto. Vuelve a exportarlo y selecciónalo de nuevo.'],
            [str_pad($this->pdf(), 5242881), 'El PDF no puede superar los 5 MiB.'],
            [str_replace('/Root 1', "/Root% comentario\n1", $this->pdf()), null],
        ] as [$contenido, $error]) {
            // UploadedFile::fake() infiere MIME por extensión. Aquí interviene fileinfo.
            $temp = tmpfile();
            fwrite($temp, $contenido);
            $archivo = new UploadedFile(stream_get_meta_data($temp)['uri'], 'curriculum.PDF', 'application/pdf', 0, true);
            $response = $this->post($this->publica, ['cv' => $archivo] + $datos);
            if ($error) {
                $response->assertSessionHasErrors(['cv' => $error]);
            } else {
                $response->assertSessionHasNoErrors()->assertRedirect($this->publica.'/confirmacion');
            }
            fclose($temp);
        }
    }

    public function test_numeros_locales_con_prefijos_compartidos_y_troncales(): void
    {
        foreach ([
            ['HN', '9123-4567', '+50491234567'],
            ['ES', '612 34 56 78', '+34612345678'],
            ['GB', '07400 123456', '+447400123456'],
            ['CA', '(506) 234-5678', '+15062345678'],
            ['US', '202-555-0123', '+12025550123'],
        ] as [$iso, $local, $e164]) {
            $this->post($this->publica, [
                'numero_documento' => $iso.'001', 'telefono_region' => $iso, 'telefono' => $local,
            ] + $this->datos())->assertSessionHasNoErrors()->assertRedirect($this->publica.'/confirmacion');
            $this->assertSame($e164, $this->pais->postulacionesLaborales()->where('numero_documento', $iso.'001')->sole()->telefono);
        }
    }

    public function test_conserva_region_manual_y_numero_local_al_corregir_errores(): void
    {
        $datos = ['telefono_region' => 'GB', 'prefijo_manual' => '1', 'telefono' => '07400 123456'];
        $this->from($this->publica)->post($this->publica, $datos + ['nombres' => ''] + $this->datos())
            ->assertSessionHasErrors('nombres')->assertSessionHasInput('telefono', $datos['telefono']);
        $this->get($this->publica)->assertOk()->assertSee('value="07400 123456"', false)
            ->assertSee('name="prefijo_manual" value="1"', false)
            ->assertSee('selected>Reino Unido (+44)', false)->assertSee('Vuelve a seleccionar el PDF');
        foreach ([['HN', '123'], ['GB', '+50491234567'], ['ZZ', '91234567']] as [$region, $telefono]) {
            $this->post($this->publica, ['telefono_region' => $region, 'telefono' => $telefono] + $this->datos())
                ->assertSessionHasErrors('telefono');
        }
    }

    public function test_validacion_y_limite_de_envios(): void
    {
        $this->from($this->publica)->post($this->publica)->assertSessionHasErrors(array_keys($this->datos()));
        $this->post($this->publica, ['telefono' => '123', 'consentimiento_aceptado' => '0',
            'correo_electronico' => 'error', 'pais_nacionalidad_id' => 0] + $this->datos())
            ->assertSessionHasErrors(['telefono', 'consentimiento_aceptado', 'correo_electronico', 'pais_nacionalidad_id'])
            ->assertSessionHasInput('nombres', 'Lina');
        foreach ([
            UploadedFile::fake()->createWithContent('cv.txt', $this->pdf()),
            UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\nfalso\n%%EOF"),
            UploadedFile::fake()->createWithContent('cv.pdf', $this->pdf().str_repeat(' ', 5242880)),
        ] as $archivo) {
            $this->post($this->publica, ['cv' => $archivo] + $this->datos())->assertSessionHasErrors('cv');
        }
        $this->post($this->publica, $this->datos())->assertStatus(429)->assertSee('Espera un minuto');
        $this->assertFalse($this->pais->postulacionesLaborales()->exists());
        $this->assertEmpty(Storage::disk('talento')->allFiles());
    }

    public function test_fallo_de_escritura_revierte_el_registro_y_el_archivo_parcial(): void
    {
        $disk = Storage::disk('talento');
        $mock = \Mockery::mock($disk);
        $mock->shouldReceive('putFileAs')->once()->andReturnUsing(function ($dir, $file, $path) use ($disk) {
            $disk->put($path, 'parcial');
            throw new \RuntimeException('Fallo simulado');
        });
        Storage::set('talento', $mock);
        $this->post($this->publica, $this->datos())->assertSessionHasErrors('cv');
        $this->assertEmpty($disk->allFiles());
        $this->assertFalse($this->pais->postulacionesLaborales()->exists());
    }

    public function test_solo_administracion_puede_consultar_y_revisar(): void
    {
        $this->post($this->publica, ['area_interes' => 'Idiomas'] + $this->datos())->assertSessionHasNoErrors();
        $perfil = $this->pais->postulacionesLaborales()->sole();
        $url = $this->portal.'/'.$perfil->id;
        foreach ([null, 'Docente', 'Estudiante'] as $rol) {
            if ($rol) {
                $this->actingAs($this->usuario($rol));
            }
            foreach ([$this->portal, $url, "$url/cv", "$url/cv/descargar"] as $ruta) {
                $this->getJson($ruta)->assertStatus($rol ? 403 : 401);
            }
            $this->patchJson($url, ['estado' => 'archivado'])->assertStatus($rol ? 403 : 401);
        }
        $admin = $this->usuario('Administrador');
        $this->actingAs($admin);
        $this->get($url)->assertOk()->assertSee('perfil.pdf')->assertSee('lina@example.test')->assertDontSee($perfil->cv_ruta_archivo);
        foreach (['cv' => 'inline', 'cv/descargar' => 'attachment'] as $ruta => $modo) {
            $response = $this->get("$url/$ruta")->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith($modo, $response->headers->get('Content-Disposition'));
            $this->assertSame($this->pdf(), $response->streamedContent());
        }
        $this->patchJson($url, ['estado' => 'contratado'])->assertUnprocessable();
        foreach (array_keys(PostulacionLaboral::ESTADOS) as $estado) {
            $this->patch($url, ['estado' => $estado, 'observaciones_administracion' => 'Revisado', 'nombres' => 'Otro'])->assertRedirect($url);
            $this->assertSame($estado, $perfil->refresh()->estado);
        }
        $this->assertSame('Lina', $perfil->nombres);
        $this->assertSame($admin->id, $perfil->revisada_por);
        $this->assertNotNull($perfil->revisada_at);
        $this->assertSame('Revisado', $perfil->observaciones_administracion);
    }

    public function test_busquedas_filtros_y_paginacion(): void
    {
        $this->post($this->publica, ['area_interes' => 'Idiomas'] + $this->datos())->assertSessionHasNoErrors();
        $perfil = $this->pais->postulacionesLaborales()->sole();
        $this->actingAs($this->usuario('Administrador'));
        foreach (['Lina Prueba', 'lina@example.test', '00 ab-9'] as $texto) {
            $this->get($this->portal.'?buscar='.urlencode($texto))->assertOk()->assertSee('Lina Prueba');
        }
        $filtros = ['pais' => $this->pais->id, 'area' => 'idiom', 'fecha' => now()->toDateString(), 'estado' => 'recibido'];
        $this->get($this->portal.'?'.http_build_query($filtros))->assertOk()->assertSee('Lina Prueba');
        foreach (['pais' => 0, 'area' => 'Música', 'fecha' => '2000-01-01', 'estado' => 'archivado'] as $key => $value) {
            if ($key === 'pais') {
                $value = Pais::create(['nombre' => 'País alternativo', 'codigo_iso2' => 'ZY'])->id;
            }
            $this->get($this->portal.'?'.http_build_query([$key => $value] + $filtros))->assertOk()->assertDontSee('Lina Prueba');
        }
        for ($i = 1; $i <= 15; $i++) {
            $otro = $perfil->replicate();
            $otro->numero_documento = "XYZ$i";
            $otro->cv_ruta_archivo = "ejemplo$i.pdf";
            $otro->save();
        }
        $this->get($this->portal.'?pais='.$this->pais->id.'&page=2')->assertOk()
            ->assertViewHas('postulaciones', fn ($items) => $items->total() === 16 && $items->count() === 1);
    }
}
