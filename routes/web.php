<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\FairController;
use App\Http\Controllers\JudgeController;
use App\Http\Middleware\EncryptPrivateResponse;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::post('/_feria/initial-page-key', [EncryptPrivateResponse::class, 'initialPageKey']);

Route::get('/', fn () => redirect()->route('dashboard'));
Route::middleware('guest')->group(function () {
    Route::get('/ingresar', fn () => Inertia::render('Access', ['mode' => 'login']))->name('login');
    Route::post('/ingresar', [AccessController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/recuperar', fn () => Inertia::render('Access', ['mode' => 'forgot']))->name('password.request');
    Route::post('/recuperar', [AccessController::class, 'requestReset'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/restablecer/{token}', [AccessController::class, 'resetPage'])->name('password.reset');
    Route::post('/restablecer', [AccessController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/salir', [AccessController::class, 'logout']);
    Route::get('/panel', fn () => redirect()->route(auth()->user()->rol === 'admin' ? 'fair.index' : 'judge.index'))->name('dashboard');

    Route::middleware('rol:admin')->prefix('admin')->group(function () {
        Route::get('/ferias', [FairController::class, 'index'])->name('fair.index');
        Route::post('/ferias/fuentes', [FairController::class, 'saveSources']);
        Route::patch('/ferias/{fair}/fuentes', [FairController::class, 'saveSources'])->whereNumber('fair');
        Route::get('/ferias/{fair}', [FairController::class, 'show'])->whereNumber('fair')->name('fair.show');
        Route::post('/ferias/{fair}/actualizar', [FairController::class, 'sync'])->whereNumber('fair')->middleware('throttle:5,1');
        Route::patch('/ferias/{fair}/rubrica', [FairController::class, 'rubrica'])->whereNumber('fair');
        Route::post('/ferias/{fair}/asignaciones', [FairController::class, 'assign'])->whereNumber('fair');
        Route::patch('/ferias/{fair}/proyectos/{project}/evaluaciones/{assignment}/reabrir', [FairController::class, 'reopen'])->whereNumber(['fair', 'project', 'assignment']);
        Route::post('/ferias/{fair}/proyectos/{project}/publicar', [FairController::class, 'publish'])->whereNumber(['fair', 'project']);
        Route::post('/ferias/{fair}/proyectos/{project}/avisos/{avisos_resultados}/reintentar', [FairController::class, 'retryDelivery'])->whereNumber(['fair', 'project', 'avisos_resultados']);
        Route::get('/jurados', [FairController::class, 'judges']);
        Route::post('/jurados', [FairController::class, 'createJudge'])->middleware('throttle:8,1');
        Route::patch('/jurados/{judge}', [FairController::class, 'updateJudge'])->whereNumber('judge');
        Route::delete('/jurados/{judge}', [FairController::class, 'disableJudge'])->whereNumber('judge');
        Route::post('/jurados/{judge}/habilitar', [FairController::class, 'enableJudge'])->whereNumber('judge');
        Route::post('/jurados/{judge}/recuperar', [FairController::class, 'resetJudge'])->whereNumber('judge')->middleware('throttle:8,1');
    });

    Route::middleware('rol:judge')->group(function () {
        Route::get('/mis-proyectos', [JudgeController::class, 'index'])->name('judge.index');
        Route::get('/mis-proyectos/{assignment}', [JudgeController::class, 'show'])->whereNumber('assignment');
        Route::patch('/mis-proyectos/{assignment}', [JudgeController::class, 'save'])->whereNumber('assignment');
    });
});

