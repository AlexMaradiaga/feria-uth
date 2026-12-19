<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationSync;
use App\Services\SharePointCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class FairWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_admin_can_issue_a_judge_access_link(): void
    {
        $this->app['env'] = 'local';
        config(['mail.default' => 'log']);
        $admin = User::factory()->create(['rol' => 'admin']);

        $this->actingAs($admin)->withSession(['_token' => 'csrf-test'])->post('/admin/jurados', [
            'name' => 'Juez de prueba', 'email' => 'juez-local@example.test', '_token' => 'csrf-test',
        ])
            ->assertRedirect('/admin/jurados')->assertSessionHas('judgeAccessLink', function (array $link) {
                $judge = User::where('email', 'juez-local@example.test')->firstOrFail();
                $token = basename(parse_url($link['url'], PHP_URL_PATH));

                return Password::tokenExists($judge, $token);
            });
    }

    public function test_projects_in_the_same_class_can_have_different_categories(): void
    {
        $fair = $this->fair();
        $catalog = app(SharePointCatalog::class);
        $catalog->import($fair->id, [
            [1, '', 'Física', 'Sin proyecto'],
            [2, 'Estación solar', 'Física', 'Energía'],
            [3, 'Robot autónomo', 'Física', 'Robótica'],
        ]);
        $rows = $this->rows();
        $rows[] = array_replace($rows[1], [0 => '4', 1 => 'Robot autónomo']);
        $rows[] = array_replace($rows[1], [0 => '5', 1 => 'Proyecto pendiente']);
        app(RegistrationSync::class)->sync($fair, $rows);
        $energy = DB::table('categorias')->where('nombre', 'Energía')->value('id');
        $robotics = DB::table('categorias')->where('nombre', 'Robótica')->value('id');
        $this->assertDatabaseHas('proyectos', ['titulo' => 'Estación solar', 'clase' => 'Física', 'categoria_id' => $energy]);
        $this->assertDatabaseHas('proyectos', ['titulo' => 'Robot autónomo', 'clase' => 'Física', 'categoria_id' => $robotics]);
        $this->assertDatabaseHas('proyectos', ['titulo' => 'Proyecto pendiente', 'clase' => 'Física', 'categoria_id' => null]);
    }

    public function test_shared_links_can_be_read_without_credentials(): void
    {
        config([
            'feria.google_credentials' => null,
            'feria.sharepoint.tenant' => null,
        ]);
        $sourceRows = $this->rows();
        $sourceRows[1][4] = '';
        $book = fopen('php://memory', 'r+');
        foreach ($sourceRows as $row) {
            fputcsv($book, $row, ',', '"', '');
        }
        rewind($book);
        $csv = stream_get_contents($book);
        fclose($book);
        $path = tempnam(sys_get_temp_dir(), 'catalog_test_');
        try {
            $writer = new \OpenSpout\Writer\XLSX\Writer();
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('CATEGORIAS');
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['', 'N.º', 'Nombre del proyecto', 'Clase', 'Categoría']));
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['', 1, 'Estación solar', 'Fisica', 'Ciencias']));
            $writer->addNewSheetAndMakeItCurrent()->setName('PROYECTOS');
            $writer->addNewSheetAndMakeItCurrent()->setName('CLASES');
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['Título del proyecto', 'Asignatura', 'Nombre del coordinador', 'Modalidad de participación']));
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['Estación solar', 'Física', 'María', 'Presencial']));
            $writer->close();
            $xls = file_get_contents($path);
        } finally {
            unlink($path);
        }

        Http::fake([
            'https://docs.google.com/spreadsheets/d/test_for_fair_workflow/export?format=csv&gid=23' => fn () => Http::response($csv, 200, ['Content-Type' => 'text/csv; charset=utf-8']),
            'https://uthhn.sharepoint.com/sites/feria/catalogo.xlsx?download=1' => Http::response($xls),
        ]);
        $fair = $this->fair();
        $fair->pestana_hoja = 'gid:23';
        $fair->enlace_catalogo = Crypt::encryptString('https://uthhn.sharepoint.com/sites/feria/catalogo.xlsx?download=0');
        $catalog = app(SharePointCatalog::class);
        $workbook = $catalog->fetch($fair);
        $this->assertSame(1, $catalog->import($fair->id, $workbook['categorias']));
        $registration = app(RegistrationSync::class);
        $result = $registration->sync($fair, $registration->fetch($fair), $catalog->modalities($workbook));
        $this->assertSame(1, $result['duplicados']);
        $this->assertSame(0, $result['filas incompletas']);
        $this->assertSame(2, DB::table('proyectos')->whereNotNull('categoria_id')->count());
        Http::assertSentCount(2);

        $admin = User::factory()->create(['rol' => 'admin']);
        $googleCatalog = 'https://docs.google.com/spreadsheets/d/test_for_google_catalog/edit#gid=45';
        DB::table('ferias')->where('id', $fair->id)->update([
            'enlace_inscripciones' => Crypt::encryptString('https://docs.google.com/spreadsheets/d/test_for_fair_workflow/edit#gid=23'),
            'pestana_hoja' => 'gid:23',
        ]);
        Http::fake([
            'https://docs.google.com/spreadsheets/d/test_for_google_catalog/export?format=xlsx' => Http::response($xls),
        ]);
        $this->actingAs($admin)->patch("/admin/ferias/{$fair->id}/fuentes", ['catalog' => $googleCatalog, 'faculty' => 'Ingeniería'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->from("/admin/ferias/{$fair->id}")->post("/admin/ferias/{$fair->id}/actualizar")
            ->assertRedirect("/admin/ferias/{$fair->id}")->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(2, DB::table('proyectos')->whereNotNull('categoria_id')->count());
        Http::assertSent(fn ($request) => $request->url() === 'https://docs.google.com/spreadsheets/d/test_for_google_catalog/export?format=xlsx');
    }

    public function test_sources_are_saved_per_faculty_and_one_link_can_be_updated(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $judge = User::factory()->create(['rol' => 'judge']);
        $catalog = 'https://uthhn.sharepoint.com/sites/feria/catalogo.xlsx';
        $engineering = 'https://docs.google.com/spreadsheets/d/test_engineering_sheet/edit#gid=42';
        $finance = 'https://docs.google.com/spreadsheets/d/test_finance_sheet/edit?gid=44';

        $this->actingAs($judge)->post('/admin/ferias/fuentes', [
            'faculty' => 'Ingeniería', 'registrations' => $engineering, 'catalog' => $catalog,
        ])->assertForbidden();
        $this->actingAs($admin)->post('/admin/ferias/fuentes', [
            'faculty' => 'Ingeniería', 'registrations' => $engineering, 'catalog' => $catalog,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $first = DB::table('ferias')->where('facultad', 'Ingeniería')->first();
        $this->assertSame('gid:42', $first->pestana_hoja);
        $this->assertNotSame($engineering, $first->enlace_inscripciones);
        $this->assertSame($engineering, Crypt::decryptString($first->enlace_inscripciones));

        $this->post('/admin/ferias/fuentes', [
            'faculty' => 'Finanzas', 'registrations' => $finance, 'catalog' => $catalog,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $second = DB::table('ferias')->where('facultad', 'Finanzas')->first();
        $this->get('/admin/ferias')->assertRedirect("/admin/ferias/{$second->id}");
        $changedCatalog = 'https://uthhn.sharepoint.com/sites/feria/nuevo-catalogo.xlsx';
        $this->patch("/admin/ferias/{$first->id}/fuentes", ['catalog' => $changedCatalog])
            ->assertRedirect("/admin/ferias/{$first->id}")->assertSessionHasNoErrors();
        $this->assertSame($changedCatalog, Crypt::decryptString(DB::table('ferias')->find($first->id)->enlace_catalogo));
        $this->assertSame($catalog, Crypt::decryptString(DB::table('ferias')->find($second->id)->enlace_catalogo));
        $this->assertSame($engineering, Crypt::decryptString(DB::table('ferias')->find($first->id)->enlace_inscripciones));
    }

    private function fair(): object
    {
        config(['feria.fingerprint_key' => str_repeat('f', 64)]);
        $id = DB::table('ferias')->insertGetId([
            'nombre' => 'Feria de prueba', 'id_hoja_google' => 'test_for_fair_workflow', 'pestana_hoja' => 'Respuestas',
            'rubrica' => json_encode(config('feria.rubric'), JSON_THROW_ON_ERROR),
        ]);

        return DB::table('ferias')->find($id);
    }

    private function rows(): array
    {
        return [
            ['Marca temporal', 'Título del proyecto', 'Asignatura', 'Catedrático', 'Modalidad de participación', 'Descripción del proyecto', 'Nombre del coordinador', 'Correo electrónico', 'Número de teléfono', 'Coloque el enlace del vídeo donde explica su proyecto'],
            ['1', 'Estación solar', 'Física', 'Docente 1', 'Presencial', 'Una estación solar.', 'María', 'maria@example.test', '5555-0101', ''],
            ['2', 'Estación solar', 'Física', 'Docente 2', 'Presencial', 'Una estación solar.', 'María', 'MARIA@example.test', '+504 5555-0101', ''],
            ['3', 'Estación solar', 'Matemáticas', 'Docente 1', 'Presencial', 'Una estación solar.', 'María', 'maria@example.test', '55550101', ''],
            ['3', 'Estación solar', 'Física', 'Docente 1', 'Virtual', 'Una estación solar.', 'María', 'maria@example.test', '55550101', 'https://www.youtube.com/watch?v=demo'],
        ];
    }

    public function test_sheets_deduplication_keeps_classes_modalities_and_encrypts_contacts(): void
    {
        $fair = $this->fair();
        $sync = app(RegistrationSync::class);
        $rows = $this->rows();
        $this->assertSame(1, $sync->sync($fair, $rows)['duplicados']);
        $this->assertSame(1, $sync->sync($fair, $rows)['duplicados']);
        $this->assertDatabaseCount('proyectos', 3);
        $this->assertDatabaseHas('proyectos', ['docente' => 'Docente 1', 'clase' => 'Matemáticas']);
        $this->assertDatabaseHas('proyectos', ['modalidad' => 'presencial', 'enlace_presentacion' => null]);
        $project = DB::table('proyectos')->where('modalidad', 'virtual')->first();
        $this->assertNotSame('maria@example.test', $project->correo);
        $this->assertSame('maria@example.test', Crypt::decryptString($project->correo));
    }

    public function test_academic_programs_are_imported_without_changing_registration_identity(): void
    {
        $fair = $this->fair();
        $sync = app(RegistrationSync::class);
        $rows = $this->rows();
        $sync->sync($fair, $rows);
        $ids = DB::table('proyectos')->orderBy('id')->pluck('id')->all();

        $rows[0][] = 'Carrera';
        $rows[1][] = 'Ingeniería en Computación';
        $catalog = app(SharePointCatalog::class)->careers(['carreras' => [
            ['Proyecto', 'Clase', 'Carrera'],
            ['Estación solar', 'Matemáticas', 'Ingeniería en Electrónica'],
        ]]);
        $sync->sync($fair, $rows, catalogCareers: $catalog);

        $this->assertSame($ids, DB::table('proyectos')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('proyectos', [
            'clase' => 'Física', 'modalidad' => 'presencial', 'carrera' => 'Ingeniería en Computación',
        ]);
        $this->assertDatabaseHas('proyectos', [
            'clase' => 'Matemáticas', 'carrera' => 'Ingeniería en Electrónica',
        ]);
        $this->assertDatabaseHas('proyectos', ['modalidad' => 'virtual', 'carrera' => null]);
    }

    public function test_category_is_read_from_the_catalog_and_conflicts_are_fixed_at_source(): void
    {
        $fair = $this->fair();
        $catalog = app(SharePointCatalog::class);
        $catalog->import($fair->id, [
            ['N.º', 'Proyecto', 'Clase', 'Categoría', 'Modalidad de participación'],
            [1, 'Estación solar', 'Física', 'Ciencias', 'Presencial'],
        ]);
        app(RegistrationSync::class)->sync($fair, $this->rows());

        $virtual = DB::table('proyectos')->where('modalidad', 'virtual')->first();
        $category = DB::table('categorias')->where('nombre', 'Ciencias')->value('id');
        $this->assertStringContainsString('La modalidad difiere', $virtual->observacion_revision);
        $this->assertNull($virtual->categoria_id);
        $admin = User::factory()->create(['rol' => 'admin']);
        $base = "/admin/ferias/{$fair->id}";
        $this->actingAs($admin)->post("$base/categorias", ['nombre' => 'Manual'])->assertNotFound();
        $this->patch("$base/proyectos/{$virtual->id}/categoria", ['categoria_id' => $category])->assertNotFound();
        $catalog->import($fair->id, [
            ['N.º', 'Proyecto', 'Clase', 'Categoría', 'Modalidad de participación'],
            [1, 'Estación solar', 'Física', 'Ciencias', 'Presencial'],
            [2, 'Estación solar', 'Física', 'Ciencias', 'Virtual'],
        ]);
        app(RegistrationSync::class)->sync($fair, $this->rows());
        $this->assertDatabaseHas('proyectos', ['id' => $virtual->id, 'categoria_id' => $category, 'observacion_revision' => null, 'modalidad' => 'virtual']);
    }

    public function test_roles_scoring_and_single_publication(): void
    {
        $fair = $this->fair();
        app(SharePointCatalog::class)->import($fair->id, [[1, 'Estación solar', 'Física', 'Ciencias']]);
        app(RegistrationSync::class)->sync($fair, $this->rows());
        $project = DB::table('proyectos')->where('clase', 'Física')->where('modalidad', 'presencial')->first();
        $admin = User::factory()->create(['rol' => 'admin']);
        $judge = User::factory()->create(['rol' => 'judge']);
        $otherJudge = User::factory()->create(['rol' => 'judge']);
        $base = "/admin/ferias/{$fair->id}";
        $publish = "$base/proyectos/{$project->id}/publicar";

        $this->actingAs($admin)->post("$base/asignaciones", [
            'project_ids' => [$project->id], 'judge_ids' => [$judge->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch("$base/rubrica", ['criteria' => ['Nuevo criterio']])->assertStatus(409);
        $this->post($publish, ['canal' => 'email'])->assertSessionHasErrors('canal');
        $assignment = DB::table('asignaciones')->where('proyecto_id', $project->id)->value('id');
        $url = "/mis-proyectos/$assignment";

        $this->actingAs($otherJudge)->get($url)->assertNotFound();
        $this->patch($url, ['submit' => true, 'puntajes' => array_fill(0, 10, 8)])->assertNotFound();
        $this->get($base)->assertForbidden();
        $this->actingAs($judge)->patch($url, ['submit' => true, 'puntajes' => array_fill(0, 10, 11)])->assertSessionHasErrors('puntajes.0');
        $this->patch($url, ['submit' => false, 'puntajes' => array_replace(array_fill(0, 10, null), [0 => 0])])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($url, ['submit' => true, 'puntajes' => array_fill(0, 10, 8)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asignaciones', [
            'id' => $assignment, 'puntajes' => json_encode(array_fill(0, 10, 8)), 'nota_total' => 80,
        ]);
        $this->assertNotNull(DB::table('asignaciones')->find($assignment)->enviado_en);
        $this->patch($url, ['submit' => true, 'puntajes' => array_fill(0, 10, 7)])->assertStatus(409);

        $this->actingAs($admin)->post($publish, ['canal' => 'email'])->assertSessionHasErrors('canal');
        $this->post("$base/asignaciones", [
            'project_ids' => [$project->id], 'judge_ids' => [$otherJudge->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $secondAssignment = DB::table('asignaciones')->where(['proyecto_id' => $project->id, 'juez_id' => $otherJudge->id])->value('id');
        $this->actingAs($otherJudge)->patch("/mis-proyectos/$secondAssignment", [
            'submit' => true, 'puntajes' => array_fill(0, 10, 8),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->post($publish, ['canal' => 'email'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($publish, ['canal' => 'email'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('avisos_resultados', 1);
        $this->assertDatabaseHas('proyectos', ['id' => $project->id, 'nota_publicada' => 80]);
        $this->artisan('feria:avisos')->assertSuccessful();
        $this->artisan('feria:avisos')->assertSuccessful();
        $this->assertDatabaseHas('avisos_resultados', ['proyecto_id' => $project->id, 'estado' => 'sent', 'intentos' => 1]);
    }

    public function test_production_admin_can_copy_an_invitation_without_a_mail_provider(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        config(['app.url' => 'https://127.0.0.1']);
        Notification::fake();
        $admin = User::factory()->create(['rol' => 'admin']);

        $this->actingAs($admin)->withSession(['_token' => 'csrf-test'])->post('https://127.0.0.1/admin/jurados', [
            'name' => 'Juez QA', 'email' => 'qa-judge@example.test', '_token' => 'csrf-test',
        ])->assertRedirect('/admin/jurados')->assertSessionHas('judgeAccessLink');
        $judge = User::where('email', 'qa-judge@example.test')->firstOrFail();
        $link = session('judgeAccessLink')['url'];
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->assertTrue(Password::tokenExists($judge, $token));
        Notification::assertNothingSent();

        $this->post("https://127.0.0.1/admin/jurados/{$judge->id}/recuperar", ['manual' => true, '_token' => 'csrf-test'])
            ->assertRedirect('/admin/jurados')->assertSessionHas('judgeAccessLink');
        $this->assertFalse(Password::tokenExists($judge, $token));
    }

    public function test_admin_can_send_judge_recovery(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['rol' => 'admin']);
        $judge = User::factory()->create(['rol' => 'judge']);
        $this->actingAs($admin)->post("/admin/jurados/{$judge->id}/recuperar")->assertRedirect();
        Notification::assertSentTo($judge, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_podium_waits_for_all_assigned_judges_and_ranks_ties_by_category(): void
    {
        $fair = $this->fair();
        $rows = $this->rows();
        $catalog = [[1, 'Estación solar', 'Física', 'Ciencias']];
        foreach (['Robot', 'Riego', 'Panel'] as $index => $title) {
            $rows[] = array_replace($rows[1], [0 => (string) ($index + 10), 1 => $title]);
            $catalog[] = [$index + 2, $title, 'Física', $title === 'Panel' ? 'Energía' : 'Ciencias'];
        }
        app(SharePointCatalog::class)->import($fair->id, $catalog);
        app(RegistrationSync::class)->sync($fair, $rows);
        $judges = User::factory()->count(2)->create(['rol' => 'judge']);
        foreach (['Estación solar' => [70, 90], 'Robot' => [80, 80], 'Riego' => [60, 80], 'Panel' => [100, null]] as $title => $scores) {
            $id = DB::table('proyectos')->where(['titulo' => $title, 'modalidad' => 'presencial', 'clase' => 'Física'])->value('id');
            foreach ($scores as $index => $score) {
                DB::table('asignaciones')->insert([
                    'proyecto_id' => $id, 'juez_id' => $judges[$index]->id,
                    'nota_total' => $score, 'enviado_en' => $score === null ? null : now(),
                ]);
            }
        }

        $admin = User::factory()->create(['rol' => 'admin']);
        $response = $this->withoutVite()->actingAs($admin)->get("/admin/ferias/{$fair->id}")->assertOk();
        $groups = collect($response->viewData('page')['props']['podios'])->keyBy('categoria');
        $this->assertSame([1, 1, 3], array_column($groups['Ciencias']['puestos'], 'puesto'));
        $this->assertSame([80.0, 80.0, 70.0], array_column($groups['Ciencias']['puestos'], 'promedio'));
        $this->assertEquals(160, $groups['Ciencias']['puestos'][0]->suma);
        $this->assertSame(1, $groups['Ciencias']['pendientes']);
        $this->assertSame([], $groups['Energía']['puestos']);
        $this->assertSame(1, $groups['Energía']['pendientes']);
    }

    public function test_password_reset_rejects_token_reuse_and_invalidates_existing_sessions(): void
    {
        $judge = User::factory()->create(['rol' => 'judge']);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $judge->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $input = [
            'email' => $judge->email,
            'token' => Password::createToken($judge),
            'password' => 'FraseFeria2026Segura',
            'password_confirmation' => 'FraseFeria2026Segura',
        ];

        $this->post('/restablecer', $input)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($input['password'], $judge->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->post('/restablecer', $input)->assertSessionHasErrors('email');
    }
}

