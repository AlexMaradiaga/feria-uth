<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FairSources;
use App\Services\RegistrationSync;
use App\Services\SharePointCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class FairController extends Controller
{
    public function index(Request $request)
    {
        $ferias = DB::table('ferias')->orderByDesc('id');
        if (! $request->boolean('historial')) {
            $principal = (clone $ferias)->whereNotNull('enlace_inscripciones')->value('id') ?? (clone $ferias)->value('id');
            if ($principal) {
                return redirect()->route('fair.show', $principal);
            }
        }

        return Inertia::render('Fairs', ['ferias' => $ferias->get(['id', 'nombre', 'facultad'])]);
    }

    public function saveSources(Request $request, FairSources $sources, ?int $fair = null)
    {
        $edition = $fair === null ? null : $this->edition($fair);
        $data = $request->only(['registrations', 'catalog', 'faculty']);
        $id = DB::transaction(function () use ($sources, $data, $edition, $request) {
            $id = $sources->save($data, $edition);
            $this->audit($request, $edition ? 'sources.updated' : 'sources.created', $id);
            $changes = [];
            foreach (['registrations' => 'enlace_inscripciones', 'catalog' => 'enlace_catalogo'] as $key => $column) {
                $before = $edition?->{$column} ? Crypt::decryptString($edition->{$column}) : null;
                if (isset($data[$key]) && $data[$key] !== $before) {
                    $changes[$key] = ['anterior' => $before, 'actual' => $data[$key]];
                }
            }
            if ($changes !== []) {
                $this->audit($request, 'sources.history:'.Crypt::encryptString(json_encode($changes, JSON_THROW_ON_ERROR)), $id);
            }

            return $id;
        }, 3);

        return redirect()->route('fair.show', $id)->with('status', 'Fuentes guardadas.');
    }

    public function show(Request $request, int $fair)
    {
        $edition = $this->edition($fair);
        $filters = $request->validate([
            'category' => 'nullable|integer',
            'clase' => 'nullable|string|max:200',
            'carrera' => 'nullable|string|max:200',
            'modalidad' => 'nullable|in:virtual,presencial',
            'revision' => 'nullable|in:1',
            'estado' => 'nullable|in:asignados,publicados',
        ]);
        $activos = DB::table('proyectos')->where('feria_id', $fair)->where('activo', true);
        $revision = fn ($query) => $query->whereNotNull('observacion_revision')
            ->orWhereNull('categoria_id')->orWhere('categoria_manual', true);
        $proyectos = clone $activos;
        if (isset($filters['revision'])) {
            $proyectos->where($revision);
        }
        if (($filters['estado'] ?? null) === 'asignados') {
            $proyectos->whereIn('id', DB::table('asignaciones')->select('proyecto_id'));
        }
        if (($filters['estado'] ?? null) === 'publicados') {
            $proyectos->whereNotNull('publicado_en');
        }
        foreach (['category' => 'categoria_id', 'clase' => 'clase', 'carrera' => 'carrera', 'modalidad' => 'modalidad'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $proyectos->where($column, $filters[$filter]);
            }
        }

        $page = $proyectos->orderBy('titulo')->orderBy('id')->paginate(12, [
            'id', 'titulo', 'clase', 'carrera', 'docente', 'modalidad', 'categoria_id', 'categoria_manual', 'observacion_revision', 'nota_publicada',
        ])->withQueryString();
        $asignaciones = DB::table('asignaciones')->join('users', 'users.id', '=', 'asignaciones.juez_id')
            ->whereIn('proyecto_id', $page->getCollection()->pluck('id'))->get(['asignaciones.id', 'proyecto_id', 'name', 'enviado_en', 'nota_total', 'motivo_nota_baja'])->groupBy('proyecto_id');
        $deliveries = DB::table('avisos_resultados')->whereIn('proyecto_id', $page->getCollection()->pluck('id'))
            ->get(['id', 'proyecto_id', 'canal', 'estado', 'intentos'])->groupBy('proyecto_id');
        $sources = $edition->enlace_inscripciones !== null && $edition->enlace_catalogo !== null;
        $categoryJudges = $this->categoryJudges($fair);
        $summary = (clone $activos)->selectRaw('
            COUNT(*) AS inscritos,
            COUNT(CASE WHEN observacion_revision IS NOT NULL OR categoria_id IS NULL OR categoria_manual THEN 1 END) AS revision,
            COUNT(CASE WHEN EXISTS (SELECT 1 FROM asignaciones WHERE proyecto_id = proyectos.id) THEN 1 END) AS asignados,
            COUNT(publicado_en) AS publicados
        ')->first();

        return Inertia::render('Fair', [
            'fair' => ['id' => $fair, 'nombre' => $edition->nombre, 'facultad' => $edition->facultad, 'rubrica_bloqueada' => (bool) $edition->rubrica_bloqueada, 'rubrica' => json_decode($edition->rubrica, true)],
            'proyectos' => $page,
            'asignaciones' => $asignaciones,
            'deliveries' => $deliveries,
            'careers' => (clone $activos)->whereNotNull('carrera')->distinct()->orderBy('carrera')->pluck('carrera'),
            'classes' => DB::table('proyectos')->where('feria_id', $fair)->distinct()->orderBy('clase')->pluck('clase'),
            'categorias' => DB::table('categorias')->where('feria_id', $fair)->orderBy('nombre')->get(['id', 'nombre']),
            'judges' => User::where('rol', 'judge')->where('habilitado', true)->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'podios' => $this->podiums($fair, $categoryJudges),
            'juradosPorCategoria' => $categoryJudges,
            'fuentes' => [
                'registradas' => $sources,
                'registrations' => $edition->enlace_inscripciones ? Crypt::decryptString($edition->enlace_inscripciones) : null,
                'catalog' => $edition->enlace_catalogo ? Crypt::decryptString($edition->enlace_catalogo) : null,
                'ultima_actualizacion' => DB::table('eventos_auditoria')->where(['accion' => 'sync.sources', 'entidad_id' => $fair])
                    ->latest('id')->value('registrado_en'),
            ],
            'historialFuentes' => Inertia::optional(fn () => DB::table('eventos_auditoria')
                ->join('users', 'users.id', '=', 'eventos_auditoria.usuario_id')
                ->where('entidad_id', $fair)->where('accion', 'like', 'sources.history:%')
                ->latest('eventos_auditoria.id')->limit(50)
                ->get(['eventos_auditoria.id', 'accion', 'registrado_en', 'users.name'])
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'usuario' => $event->name,
                    'fecha' => \Illuminate\Support\Carbon::parse($event->registrado_en)->setTimezone('America/Tegucigalpa')->format('d/m/Y H:i'),
                    'cambios' => json_decode(Crypt::decryptString(substr($event->accion, strlen('sources.history:'))), true, flags: JSON_THROW_ON_ERROR),
                ])),
            'resumen' => array_map('intval', (array) $summary),
            'smsEnabled' => filled(config('feria.sms.sid')) && filled(config('feria.sms.token')) && filled(config('feria.sms.from')),
        ]);
    }

    private function categoryJudges(int $fair): array
    {
        return DB::table('asignaciones')
            ->join('proyectos', 'proyectos.id', '=', 'asignaciones.proyecto_id')
            ->where('proyectos.feria_id', $fair)->where('proyectos.activo', true)->whereNotNull('categoria_id')
            ->groupBy('categoria_id')->selectRaw('categoria_id, COUNT(DISTINCT juez_id) as total')
            ->pluck('total', 'categoria_id')->map(fn ($count) => (int) $count)->all();
    }

    private function podiums(int $fair, array $categoryJudges): array
    {
        $projects = DB::table('proyectos')
            ->join('categorias', 'categorias.id', '=', 'proyectos.categoria_id')
            ->leftJoin('asignaciones', 'asignaciones.proyecto_id', '=', 'proyectos.id')
            ->where('proyectos.feria_id', $fair)
            ->where('proyectos.activo', true)
            ->groupBy('proyectos.id', 'proyectos.titulo', 'proyectos.clase', 'proyectos.docente', 'proyectos.modalidad', 'categorias.id', 'categorias.nombre')
            ->orderBy('categorias.nombre')->orderBy('proyectos.titulo')->orderBy('proyectos.id')
            ->get([
                'proyectos.id', 'proyectos.titulo', 'proyectos.clase', 'proyectos.docente', 'proyectos.modalidad',
                'categorias.id as categoria_id', 'categorias.nombre as categoria',
                DB::raw('COUNT(asignaciones.id) as jueces'),
                DB::raw('COUNT(CASE WHEN asignaciones.enviado_en IS NOT NULL AND asignaciones.nota_total IS NOT NULL THEN 1 END) as entregadas'),
                DB::raw('SUM(CASE WHEN asignaciones.enviado_en IS NOT NULL THEN asignaciones.nota_total END) as suma'),
            ]);

        return $projects->groupBy('categoria_id')->map(function ($entries, $category) use ($categoryJudges) {
            $detected = $categoryJudges[$category] ?? 0;
            $required = max(2, $detected);
            $entries->each(function ($entry) {
                $entry->promedio = $entry->entregadas ? round($entry->suma / $entry->entregadas, 2) : null;
            });
            [$ranked, $queue] = $entries->partition(fn ($entry) => (int) $entry->entregadas === $required);
            $ranked = $ranked->sortByDesc('promedio')->values();

            $previous = null;
            $place = 0;
            $podium = [];
            foreach ($ranked as $index => $entry) {
                if ($entry->promedio !== $previous) {
                    $place = $index + 1;
                    $previous = $entry->promedio;
                }
                if ($place > 3) {
                    break;
                }
                $entry->puesto = $place;
                $podium[] = $entry;
            }

            return [
                'id' => $entries->first()->categoria_id,
                'categoria' => $entries->first()->categoria,
                'detectados' => $detected,
                'requeridos' => $required,
                'pendientes' => $queue->count(),
                'puestos' => $podium,
                'cola' => $queue->sortByDesc(fn ($entry) => $entry->promedio ?? -1)->values()->all(),
            ];
        })->values()->all();
    }

    public function sync(Request $request, int $fair, RegistrationSync $registrations, SharePointCatalog $catalog)
    {
        $edition = $this->edition($fair);
        if (! $edition->enlace_inscripciones || ! $edition->enlace_catalogo) {
            throw ValidationException::withMessages(['sync' => 'Esta edición aún no tiene fuentes registradas.']);
        }
        $lock = Cache::lock("fair-sync:$fair", 180);
        abort_unless($lock->get(), 409);

        try {
            $catalogRows = $catalog->fetch($edition);
            $registrationRows = $registrations->fetch($edition);
            $message = DB::transaction(function () use ($request, $fair, $edition, $catalog, $registrations, $catalogRows, $registrationRows) {
                $count = $catalog->import($fair, $catalogRows['categorias']);
                $summary = $registrations->sync($edition, $registrationRows, $catalog->modalities($catalogRows), $catalog->careers($catalogRows));
                $this->audit($request, 'sync.sources', $fair);

                return "$count relaciones del catálogo. ".collect($summary)->map(fn ($count, $label) => "$count $label")->implode(', ').'.';
            }, 3);
        } catch (\Illuminate\Http\Client\HttpClientException | \InvalidArgumentException | \GuzzleHttp\Exception\GuzzleException) {
            throw ValidationException::withMessages(['sync' => 'La fuente no respondió. Verifica sus permisos y la configuración.']);
        } catch (\RuntimeException $exception) {
            $message = $exception::class === \RuntimeException::class ? $exception->getMessage() : 'No se pudo sincronizar la fuente.';
            throw ValidationException::withMessages(['sync' => $message]);
        } finally {
            $lock->release();
        }

        return back()->with('status', $message);
    }

    public function rubrica(Request $request, int $fair)
    {
        $data = $request->validate(['criteria' => 'required|array|min:1|max:30', 'criteria.*' => 'required|string|max:240|distinct:ignore_case']);
        abort_unless(DB::table('ferias')->where('id', $fair)->where('rubrica_bloqueada', false)->update([
            'rubrica' => json_encode(array_values($data['criteria']), JSON_THROW_ON_ERROR),
        ]) === 1, 409);
        $this->audit($request, 'rubrica.updated', $fair);

        return back()->with('status', 'Rúbrica guardada.');
    }

    public function assign(Request $request, int $fair)
    {
        $data = $request->validate([
            'project_ids' => 'required|array|min:1|max:30',
            'project_ids.*' => 'required|integer|distinct',
            'judge_ids' => 'required|array|min:1|max:8',
            'judge_ids.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where(fn ($q) => $q->where('rol', 'judge')->where('habilitado', true))],
        ]);
        DB::transaction(function () use ($request, $data, $fair) {
            abort_unless(DB::table('ferias')->where('id', $fair)->update(['rubrica_bloqueada' => true]), 404);
            $checked = [];
            foreach ($data['project_ids'] as $id) {
                $project = $this->project($fair, $id);
                if ($project->publicado_en || ! $project->categoria_id || $project->categoria_manual || $project->observacion_revision) {
                    throw ValidationException::withMessages(['project_ids' => 'Selecciona proyectos listos para evaluar y pendientes de publicar.']);
                }
                $category = $project->categoria_id;
                if (! isset($checked[$category])) {
                    $members = DB::table('asignaciones')->join('proyectos', 'proyectos.id', '=', 'asignaciones.proyecto_id')
                        ->where(['proyectos.feria_id' => $fair, 'categoria_id' => $category, 'proyectos.activo' => true])
                        ->distinct()->pluck('juez_id');
                    $added = collect($data['judge_ids'])->map(fn ($judge) => (int) $judge)->diff($members->map(fn ($judge) => (int) $judge));
                    if ($members->count() + $added->count() > 8) {
                        throw ValidationException::withMessages(['judge_ids' => 'Cada categoría admite hasta ocho jueces.']);
                    }
                    if ($added->isNotEmpty() && DB::table('proyectos')->where(['feria_id' => $fair, 'categoria_id' => $category])
                        ->whereNotNull('publicado_en')->exists()) {
                        throw ValidationException::withMessages(['judge_ids' => 'El jurado de esta categoría está fijado porque ya tiene resultados publicados.']);
                    }
                    $checked[$category] = true;
                }
                foreach ($data['judge_ids'] as $judge) {
                    DB::table('asignaciones')->insertOrIgnore(['proyecto_id' => $id, 'juez_id' => $judge]);
                }
                $this->audit($request, 'project.assigned', $id);
            }
        }, 3);

        return back()->with('status', 'Asignaciones guardadas.');
    }

    public function publish(Request $request, int $fair, int $project)
    {
        $canal = $request->validate([
            'canal' => 'required|in:email,sms',
            'sms_consent' => 'accepted_if:canal,sms',
        ])['canal'];
        if ($canal === 'sms' && collect(config('feria.sms'))->contains(fn ($value) => blank($value))) {
            throw ValidationException::withMessages(['canal' => 'Configura Twilio antes de publicar por SMS.']);
        }
        DB::transaction(function () use ($request, $fair, $project, $canal) {
            $record = $this->project($fair, $project);
            if ($record->publicado_en) {
                return;
            }
            $reviews = DB::table('asignaciones')->where('proyecto_id', $project)->get(['nota_total', 'enviado_en']);
            $required = max(2, $this->categoryJudges($fair)[$record->categoria_id] ?? 0);
            if (! $record->categoria_id || $reviews->count() !== $required
                || $reviews->contains(fn ($review) => $review->enviado_en === null || $review->nota_total === null)) {
                throw ValidationException::withMessages(['canal' => "El proyecto necesita las $required evaluaciones del jurado de su categoría."]);
            }
            if ($canal === 'sms' && ! preg_match('/^\+[1-9]\d{7,14}$/', \Illuminate\Support\Facades\Crypt::decryptString($record->telefono))) {
                throw ValidationException::withMessages(['canal' => 'El número de teléfono necesita corrección.']);
            }

            $updated = DB::table('proyectos')->where('id', $project)->whereNull('publicado_en')->update([
                'nota_publicada' => round($reviews->avg('nota_total'), 2), 'publicado_en' => now(),
            ]);
            if ($updated) {
                DB::table('avisos_resultados')->insert(['proyecto_id' => $project, 'canal' => $canal]);
                $this->audit($request, 'project.published.'.$canal, $project);
            }
        }, 3);

        return back()->with('status', 'Resultado publicado. El aviso está en cola.');
    }

    public function reopen(Request $request, int $fair, int $project, int $assignment)
    {
        DB::transaction(function () use ($request, $fair, $project, $assignment) {
            $record = $this->project($fair, $project);
            abort_if($record->publicado_en, 409);
            abort_unless(DB::table('asignaciones')->where(['id' => $assignment, 'proyecto_id' => $project])
                ->whereNotNull('enviado_en')->update(['enviado_en' => null, 'nota_total' => null, 'motivo_nota_baja' => null]) === 1, 409);
            $this->audit($request, 'review.reopened', $assignment);
        }, 3);

        return back()->with('status', 'Evaluación reabierta.');
    }

    public function judges(Request $request)
    {
        return Inertia::render('Judges', [
            'judges' => User::where('rol', 'judge')->orderBy('name')->get(['id', 'name', 'email', 'habilitado']),
            'localAccess' => $this->usesLocalJudgeLinks(),
            'accessLink' => $request->session()->get('judgeAccessLink'),
        ]);
    }

    public function createJudge(Request $request)
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:254|unique:users']);
        $judge = new User($data);
        $judge->forceFill(['rol' => 'judge', 'password' => Hash::make(Str::random(64)), 'habilitado' => true])->save();
        $this->audit($request, 'judge.created', $judge->id);
        return $this->sendJudgeAccess($judge, $this->usesLocalJudgeLinks() || $request->boolean('manual'), true);
    }

    public function updateJudge(Request $request, int $judge)
    {
        $account = User::where('rol', 'judge')->findOrFail($judge);
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($account->id)],
        ]);
        \App\Services\FairTransaction::run(function () use ($request, $account, $data) {
            if ($account->email !== $data['email']) {
                Password::deleteToken($account);
                DB::table('sessions')->where('user_id', $account->id)->delete();
            }
            $account->update($data);
            $this->audit($request, 'judge.updated', $account->id);
        });

        return redirect('/admin/jurados')->with('status', 'Datos del juez guardados.');
    }

    public function disableJudge(Request $request, int $judge)
    {
        $account = User::where('rol', 'judge')->findOrFail($judge);
        \App\Services\FairTransaction::run(function () use ($request, $account) {
            $account->forceFill(['habilitado' => false, 'password' => Hash::make(Str::random(64)), 'remember_token' => Str::random(60)])->save();
            Password::deleteToken($account);
            DB::table('sessions')->where('user_id', $account->id)->delete();
            $this->audit($request, 'judge.disabled', $account->id);
        });

        return redirect('/admin/jurados')->with('status', 'Acceso retirado. Las evaluaciones se conservan.');
    }

    public function enableJudge(Request $request, int $judge)
    {
        $account = User::where('rol', 'judge')->findOrFail($judge);
        $account->forceFill(['habilitado' => true])->save();
        $this->audit($request, 'judge.enabled', $judge);

        return redirect('/admin/jurados')->with('status', 'Cuenta habilitada. Genera un enlace para que el juez configure su acceso.');
    }

    public function resetJudge(Request $request, int $judge)
    {
        $account = User::where('rol', 'judge')->where('habilitado', true)->findOrFail($judge);
        $this->audit($request, 'judge.reset_requested', $judge);
        return $this->sendJudgeAccess($account, $this->usesLocalJudgeLinks() || $request->boolean('manual'));
    }

    private function sendJudgeAccess(User $judge, bool $manual, bool $created = false)
    {
        if ($manual || (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true))) {
            return $this->localJudgeLink($judge);
        }

        try {
            $status = Password::sendResetLink(['email' => $judge->email, 'habilitado' => true]);
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
            return $this->localJudgeLink($judge, 'El correo no se pudo enviar. Copia el enlace para compartirlo.');
        }

        return redirect('/admin/jurados')->with('status', $status === Password::RESET_LINK_SENT
            ? ($created ? 'Cuenta creada y enlace enviado al correo.' : 'Enlace enviado al correo.')
            : 'Espera antes de enviar otro enlace o genera uno para compartirlo manualmente.');
    }

    private function usesLocalJudgeLinks(): bool
    {
        return app()->isLocal() && config('mail.default') === 'log';
    }

    private function localJudgeLink(User $judge, string $message = 'Enlace de acceso generado.')
    {
        $url = rtrim(config('app.url'), '/').route('password.reset', [
            'token' => Password::createToken($judge),
            'email' => $judge->email,
        ], false);

        return redirect('/admin/jurados')->with([
            'status' => $message,
            'judgeAccessLink' => ['url' => $url, 'name' => $judge->name, 'minutes' => config('auth.passwords.users.expire')],
        ]);
    }

    public function retryDelivery(Request $request, int $fair, int $project, int $avisos_resultados)
    {
        $this->project($fair, $project);
        abort_unless(DB::table('avisos_resultados')->where(['id' => $avisos_resultados, 'proyecto_id' => $project, 'estado' => 'failed'])
            ->update(['estado' => 'pending']) === 1, 409);
        $this->audit($request, 'avisos_resultados.retried', $avisos_resultados);

        return back()->with('status', 'Aviso programado para reintento.');
    }

    private function edition(int $id): object
    {
        return DB::table('ferias')->where('id', $id)->first() ?? abort(404);
    }

    private function project(int $fair, int $id): object
    {
        return DB::table('proyectos')->where(['feria_id' => $fair, 'id' => $id, 'activo' => true])->first() ?? abort(404);
    }

    private function audit(Request $request, string $action, int $subject): void
    {
        DB::table('eventos_auditoria')->insert(['usuario_id' => $request->user()->id, 'accion' => $action, 'entidad_id' => $subject, 'registrado_en' => now()]);
    }
}

