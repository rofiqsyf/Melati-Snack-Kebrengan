<?php

use App\Http\Middleware\FirewallIpBlacklist;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            FirewallIpBlacklist::class,
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            $maxUpload = ini_get('upload_max_filesize') ?: '2M';
            $maxPost = ini_get('post_max_size') ?: '8M';
            $msg = "Ukuran file atau payload melebihi batas unggahan maksimum server (upload: {$maxUpload}, post: {$maxPost}). Silakan kompres atau pilih file berukuran lebih kecil.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                ], 413);
            }

            return redirect()->back()->withInput($request->except(['password', 'password_confirmation']))->with('error', $msg);
        });
    })->create();
