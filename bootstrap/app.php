<?php

use App\Support\MissingFileDetector;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // External API terpisah penuh dari rute web: tanpa session, tanpa
        // CSRF, dan tanpa middleware checkLogin. Isi per versi ada di
        // routes/external-api/.
        //
        // apiPrefix sengaja dikosongkan: berkas ini dijalankan SEBELUM config
        // dimuat, sehingga config('externalapi.base_path') belum bisa dibaca
        // di sini. Awalan alamat karena itu dipasang di dalam routes/api.php
        // yang dimuat belakangan — supaya awalannya tetap satu sumber di
        // config, bukan tersebar dua tempat.
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'check.access' => \App\Http\Middleware\checkAccess::class,
            'feature' => \App\Http\Middleware\EnsureFeatureEnabled::class,
            'check.access.any' => \App\Http\Middleware\checkAccessAny::class,
            'external.api.auth' => \App\Http\Middleware\AuthenticateExternalApi::class,
            'dev.manual.sync' => \App\Http\Middleware\DevManualSyncAccess::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\LogDashboardActivity::class,
            \App\Http\Middleware\EnforceAppMaintenance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Klien External API belum tentu mengirim header Accept: application/json,
        // sedangkan bawaan Laravel baru menjawab JSON kalau header itu ada.
        // Tanpa ini, error tak tertangani akan terkirim sebagai halaman HTML
        // milik admin — bentuk yang tidak bisa dibaca sistem pihak ketiga.
        //
        // Closure ini berjalan saat menangani permintaan, bukan saat berkas ini
        // dibaca, jadi config() di dalamnya sudah tersedia.
        $exceptions->shouldRenderJsonWhen(function ($request) {
            return \App\ExternalApi\Support\ExternalApiPath::matches($request) || $request->expectsJson();
        });

        $exceptions->render(function (\Throwable $e, $request) {
            if (! \App\ExternalApi\Support\ExternalApiPath::matches($request)) {
                return null;
            }

            return \App\ExternalApi\Support\ExceptionRenderer::render($e);
        });

        // Manual (non-git) deployments can miss a file on upload -- this turns
        // the resulting "class/view/include not found" crash into a response
        // that names the likely-missing file instead of a bare Server Error,
        // for both full-page loads and this app's jQuery $.ajax calls (which
        // Laravel treats as "expects JSON"). See MissingFileDetector.
        $exceptions->render(function (Throwable $e, Request $request) {
            $detection = MissingFileDetector::detect($e);
            if (!$detection) {
                return null;
            }

            // File-path/class-name detail is only ever shown to a logged-in
            // staff session -- guests just get a generic message, so this
            // doesn't leak internal paths to the public.
            $loggedIn = Session::has('user');

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => -1,
                    'message' => $loggedIn
                        ? $detection['explanation']
                        : 'Terjadi kesalahan pada server.',
                    'detection' => $loggedIn ? $detection : null,
                ], 500);
            }

            return response()->view('errors.deploy-issue', [
                'detection' => $loggedIn ? $detection : null,
            ], 500);
        });
    })->create();
