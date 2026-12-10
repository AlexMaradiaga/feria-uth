<?php

namespace App\Http\Controllers;

use App\Services\RegistrationSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class JudgeController extends Controller
{
    private const LOW_SCORE_REASONS = [
        'proyecto_no_funciona' => 'El proyecto no funciona',
        'alumnado_no_domina_tema' => 'El alumnado no dominaba el tema',
        'equipo_ausente' => 'No había nadie para ser evaluado',
    ];
    public function index(Request $request)
    {
        $filters = $request->validate(['modalidad' => 'sometimes|required|in:todas,virtual,presencial']);
        $modality = $filters['modalidad'] ?? $request->session()->get('modalidad_jurado', 'todas');
        if (isset($filters['modalidad'])) {
            $request->session()->put('modalidad_jurado', $modality);
        }

        $projects = DB::table('asignaciones')->join('proyectos', 'proyectos.id', '=', 'asignaciones.proyecto_id')
            ->join('ferias', 'ferias.id', '=', 'proyectos.feria_id')->where('juez_id', $request->user()->id)
            ->where('proyectos.activo', true)->orderBy('proyectos.titulo')->get([
                'asignaciones.id', 'proyectos.titulo', 'clase', 'modalidad', 'asignaciones.enviado_en', 'ferias.nombre as fair',
            ])->map(function ($project) {
                $project->modalidad = RegistrationSync::modalidad($project->modalidad) ?: $project->modalidad;

                return $project;
            });

        return Inertia::render('Judge', [
            'proyectos' => $modality === 'todas' ? $projects : $projects->where('modalidad', $modality)->values(),
            'modalidad' => $modality,
            'totalAsignados' => $projects->count(),
        ]);
    }

    public function show(Request $request, int $assignment)
    {
        $record = $this->assignment($request, $assignment);

        return Inertia::render('Evaluate', [
            'assignment' => [
                'id' => $assignment, 'titulo' => $record->titulo, 'clase' => $record->clase,
                'descripcion' => $record->descripcion, 'modalidad' => RegistrationSync::modalidad($record->modalidad) ?: $record->modalidad,
                'enlace_presentacion' => $record->enlace_presentacion ? Crypt::decryptString($record->enlace_presentacion) : null,
                'criteria' => json_decode($record->rubrica, true), 'puntajes' => json_decode($record->puntajes ?? '[]', true),
                'nota_total' => $record->nota_total, 'submitted' => (bool) $record->enviado_en,
                'motivo_nota_baja' => self::LOW_SCORE_REASONS[$record->motivo_nota_baja] ?? null,
                'motivos_disponibles' => self::LOW_SCORE_REASONS,
            ],
        ]);
    }

    public function save(Request $request, int $assignment)
    {
        $record = $this->assignment($request, $assignment);
        abort_if($record->enviado_en || $record->publicado_en, 409);
        $criteria = json_decode($record->rubrica, true);
        $submit = $request->boolean('submit');
        $data = $request->validate([
            'submit' => 'required|boolean',
            'puntajes' => 'required|array|size:'.count($criteria),
            'puntajes.*' => ($submit ? 'required' : 'nullable').'|integer|min:0|max:10',
        ]);
        if (! array_is_list($data['puntajes'])) {
            throw ValidationException::withMessages(['puntajes' => 'Verifica el orden de los criterios.']);
        }

        $total = $submit ? round(array_sum($data['puntajes']) / (count($criteria) * 10) * 100, 2) : null;
        $reason = null;
        if ($total !== null && $total < 70) {
            $reason = $request->validate([
                'motivo_nota_baja' => ['required', Rule::in(array_keys(self::LOW_SCORE_REASONS))],
            ], [
                'motivo_nota_baja.required' => 'Selecciona un motivo para enviar una nota menor que 70.',
                'motivo_nota_baja.in' => 'Selecciona uno de los motivos disponibles.',
            ])['motivo_nota_baja'];
        }

        DB::transaction(function () use ($request, $assignment, $data, $submit, $total, $reason) {
            $updated = DB::table('asignaciones')->where(['id' => $assignment, 'juez_id' => $request->user()->id])
                ->whereNull('enviado_en')->update([
                    'puntajes' => json_encode($data['puntajes'], JSON_THROW_ON_ERROR),
                    'nota_total' => $total,
                    'motivo_nota_baja' => $reason,
                    'enviado_en' => $submit ? now() : null,
                ]);
            abort_unless($updated === 1, 409);
            if ($submit) {
                DB::table('eventos_auditoria')->insert([
                    'usuario_id' => $request->user()->id, 'accion' => 'review.submitted', 'entidad_id' => $assignment, 'registrado_en' => now(),
                ]);
            }
        }, 3);

        return $submit
            ? redirect()->route('judge.index', [], 303)->with('status', 'Evaluación enviada.')
            : back(303)->with('status', 'Borrador guardado.');
    }

    private function assignment(Request $request, int $id): object
    {
        return DB::table('asignaciones')->join('proyectos', 'proyectos.id', '=', 'asignaciones.proyecto_id')
            ->join('ferias', 'ferias.id', '=', 'proyectos.feria_id')->where('asignaciones.id', $id)
            ->where('juez_id', $request->user()->id)->where('proyectos.activo', true)
            ->first(['titulo', 'clase', 'modalidad', 'descripcion', 'enlace_presentacion', 'rubrica', 'publicado_en', 'puntajes', 'nota_total', 'enviado_en', 'motivo_nota_baja']) ?? abort(404);
    }
}

