<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationSync;
use App\Services\SharePointCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class FourJudgeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_four_judges_can_evaluate_and_an_incomplete_project_cannot_rank_or_publish(): void
    {
        config(['feria.fingerprint_key' => str_repeat('f', 64)]);
        $this->withoutVite();
        $fairId = DB::table('ferias')->insertGetId([
            'nombre' => 'Prueba de cuatro jueces',
            'id_hoja_google' => 'prueba_cuatro_jueces',
            'pestana_hoja' => 'Prueba',
            'rubrica' => json_encode(config('feria.rubric'), JSON_THROW_ON_ERROR),
        ]);
        $rows = [[
            'Marca temporal', 'Título del proyecto', 'Asignatura', 'Catedrático',
            'Modalidad de participación', 'Descripción del proyecto', 'Nombre del coordinador',
            'Correo electrónico', 'Número de teléfono',
        ]];
        $catalog = [];
        foreach (range(1, 36) as $index) {
            $title = sprintf('Proyecto %02d', $index);
            $category = $index < 36 ? 'Ingeniería' : 'Finanzas';
            $class = $index < 36 ? 'Laboratorio' : 'Contabilidad';
            $rows[] = [(string) $index, $title, $class, 'Docente de prueba', 'Presencial', 'Descripción de prueba', 'Coordinador', 'equipo@example.test', '55550101'];
            $catalog[] = [$index, $title, $class, $category];
        }
        app(SharePointCatalog::class)->import($fairId, $catalog);
        app(RegistrationSync::class)->sync(DB::table('ferias')->find($fairId), $rows);
        $projects = DB::table('proyectos')->where('feria_id', $fairId)->orderBy('titulo')->pluck('id')->values();
        $admin = User::factory()->create(['rol' => 'admin']);
        $password = 'PruebaJuradoFeria2026';
        $hash = Hash::make($password);
        $engineering = User::factory()->count(4)->create(['rol' => 'judge', 'password' => $hash]);
        $finance = User::factory()->count(4)->create(['rol' => 'judge', 'password' => $hash]);
        $adminUrl = "/admin/ferias/$fairId";
        $this->actingAs($admin);

        // El panel permite asignar hasta 30 proyectos en cada lote.
        foreach ($projects->take(35)->chunk(30) as $batch) {
            $this->post("$adminUrl/asignaciones", [
                'project_ids' => $batch->values()->all(), 'judge_ids' => $engineering->modelKeys(),
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post("$adminUrl/asignaciones", [
            'project_ids' => [$projects[35]], 'judge_ids' => $finance->modelKeys(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ninth = User::factory()->create(['rol' => 'judge']);
        $this->post("$adminUrl/asignaciones", [
            'project_ids' => [$projects[0]], 'judge_ids' => [...$finance->modelKeys(), $ninth->id],
        ])->assertSessionHasErrors('judge_ids');
        $this->assertDatabaseCount('asignaciones', 144);
        $this->post('/salir')->assertRedirect();

        foreach ($engineering as $index => $judge) {
            $this->loginJudge($judge, $password);
            $this->get('/mis-proyectos')->assertOk()->assertViewHas('page', function ($page) {
                return count($page['props']['proyectos']) === 35;
            });
            $assignments = DB::table('asignaciones')->where('juez_id', $judge->id)->orderBy('proyecto_id')->get();
            $otherCategoryAssignment = DB::table('asignaciones')->where('proyecto_id', $projects[35])->value('id');
            $this->get("/mis-proyectos/$otherCategoryAssignment")->assertNotFound();
            foreach ($assignments as $assignment) {
                if ($index === 3 && in_array($assignment->proyecto_id, [$projects[0], $projects[1]], true)) {
                    continue;
                }
                $score = $assignment->proyecto_id === $projects[0] ? 10 : 9;
                $this->submitEvaluation($assignment->id, $score);
            }
            $this->post('/salir')->assertRedirect();
        }

        foreach ($finance as $judge) {
            $this->loginJudge($judge, $password);
            $this->get('/mis-proyectos')->assertOk()->assertViewHas('page', function ($page) {
                return count($page['props']['proyectos']) === 1;
            });
            $assignment = DB::table('asignaciones')->where('juez_id', $judge->id)->first();
            $this->submitEvaluation($assignment->id, 8);
            $this->post('/salir')->assertRedirect();
        }

        $this->actingAs($admin);
        DB::table('asignaciones')->where(['proyecto_id' => $projects[1], 'juez_id' => $engineering[3]->id])
            ->whereNull('enviado_en')->delete();
        $groups = $this->podiums($adminUrl);
        $this->assertSame(4, $groups['Ingeniería']['detectados']);
        $this->assertSame(2, $groups['Ingeniería']['pendientes']);
        $this->assertSame(0, $groups['Finanzas']['pendientes']);
        $this->assertSame(80.0, $groups['Finanzas']['puestos'][0]->promedio);
        $this->assertNotContains($projects[0], array_column($groups['Ingeniería']['puestos'], 'id'));
        $this->assertNotContains($projects[1], array_column($groups['Ingeniería']['puestos'], 'id'));
        $this->assertSame(90.0, $groups['Ingeniería']['puestos'][0]->promedio);
        $this->assertSame($projects[0], $groups['Ingeniería']['cola'][0]->id);
        $this->assertSame(100.0, $groups['Ingeniería']['cola'][0]->promedio);
        $this->assertEquals(3, $groups['Ingeniería']['cola'][1]->jueces);
        $this->post("$adminUrl/proyectos/{$projects[0]}/publicar", ['canal' => 'email'])->assertSessionHasErrors('canal');
        $this->post("$adminUrl/proyectos/{$projects[1]}/publicar", ['canal' => 'email'])->assertSessionHasErrors('canal');
        $this->assertDatabaseCount('avisos_resultados', 0);
        $this->post('/salir')->assertRedirect();

        $fourth = $engineering[3];
        $this->loginJudge($fourth, $password);
        $pending = DB::table('asignaciones')->where(['juez_id' => $fourth->id, 'proyecto_id' => $projects[0]])->first();
        $this->get("/mis-proyectos/{$pending->id}")->assertOk();
        $payload = ['submit' => true, 'puntajes' => array_fill(0, 10, 4)];
        $this->patch("/mis-proyectos/{$pending->id}", $payload)->assertSessionHasErrors('motivo_nota_baja');
        $this->patch("/mis-proyectos/{$pending->id}", $payload + ['motivo_nota_baja' => 'invalido'])
            ->assertSessionHasErrors('motivo_nota_baja');
        $this->patch("/mis-proyectos/{$pending->id}", $payload + ['motivo_nota_baja' => 'proyecto_no_funciona'])
            ->assertRedirect(route('judge.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asignaciones', ['id' => $pending->id, 'nota_total' => 40, 'motivo_nota_baja' => 'proyecto_no_funciona']);
        $this->get("/mis-proyectos/{$pending->id}")->assertOk()->assertViewHas('page', fn ($page) => $page['props']['assignment']['submitted']);
        $this->patch("/mis-proyectos/{$pending->id}", $payload)->assertConflict();
        $reopenUrl = "$adminUrl/proyectos/{$projects[0]}/evaluaciones/{$pending->id}/reabrir";
        $this->patch($reopenUrl)->assertForbidden();
        $this->post('/salir')->assertRedirect();

        $this->actingAs($admin)->get($adminUrl)->assertOk()->assertViewHas('page', function ($page) use ($projects) {
            return collect($page['props']['asignaciones'][$projects[0]])->contains(
                fn ($review) => (int) $review->nota_total === 40 && $review->motivo_nota_baja === 'proyecto_no_funciona'
            );
        });
        $this->patch($reopenUrl)->assertRedirect()->assertSessionHas('status', 'Evaluación reabierta.');
        $this->assertDatabaseHas('asignaciones', ['id' => $pending->id, 'enviado_en' => null, 'nota_total' => null]);
        $this->post('/salir')->assertRedirect();
        $this->loginJudge($fourth, $password);
        $this->patch("/mis-proyectos/{$pending->id}", $payload + ['motivo_nota_baja' => 'proyecto_no_funciona'])
            ->assertRedirect(route('judge.index'))->assertSessionHasNoErrors();
        $this->post('/salir')->assertRedirect();

        $this->actingAs($admin)->post("$adminUrl/proyectos/{$projects[0]}/publicar", ['canal' => 'email'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('proyectos', ['id' => $projects[0], 'nota_publicada' => 85]);
        $this->patch($reopenUrl)->assertConflict();
        $this->assertSame(1, $this->podiums($adminUrl)['Ingeniería']['pendientes']);
    }

    private function loginJudge(User $judge, string $password): void
    {
        $this->post('/ingresar', ['email' => $judge->email, 'password' => $password])
            ->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($judge);
    }

    private function submitEvaluation(int $assignment, int $score): void
    {
        $this->patch("/mis-proyectos/$assignment", ['submit' => true, 'puntajes' => array_fill(0, 10, $score)])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function podiums(string $url): array
    {
        $page = $this->get($url)->assertOk()->viewData('page');

        return collect($page['props']['podios'])->keyBy('categoria')->all();
    }
}

