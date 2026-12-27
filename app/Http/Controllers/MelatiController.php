<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MelatiRedirectException extends \RuntimeException
{
    public function __construct(public readonly string $targetUrl)
    {
        parent::__construct('Redirect to ' . $targetUrl);
    }
}

class MelatiController extends Controller
{
    public function dispatchPage(Request $request, string $script): Response
    {
        $script = ltrim(str_replace('\\', '/', $script), '/');
        if (str_contains($script, '..') || !str_ends_with($script, '.php')) {
            abort(404);
        }

        $base = resource_path('melati');
        $target = realpath($base . '/' . $script);
        $baseReal = realpath($base);

        if (!$target || !$baseReal || !str_starts_with($target, $baseReal) || !is_file($target)) {
            abort(404);
        }

        // Blokir akses langsung ke file internal inc/
        $rel = ltrim(str_replace('\\', '/', substr($target, strlen($baseReal))), '/');
        if (str_starts_with($rel, 'inc/')) {
            abort(403);
        }

        // Sinkronkan state sesi dari Laravel -> $_SESSION
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        $_SESSION = $request->session()->get('melati_state', []);
        $_SESSION['csrf'] = $request->session()->token();

        // Set variabel lingkungan agar helper cur_path() & $_SERVER konsisten
        $GLOBALS['__melati_script'] = $rel;
        $_SERVER['SCRIPT_NAME'] = '/' . $rel;
        $_SERVER['REQUEST_METHOD'] = $request->method();

        ob_start();
        try {
            require $target;
            $output = ob_get_clean();
        } catch (MelatiRedirectException $redir) {
            ob_end_clean();
            $request->session()->put('melati_state', $_SESSION ?? []);
            return redirect()->to($redir->targetUrl);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            throw $e;
        }

        // Simpan kembali state sesi ke Laravel session driver
        $request->session()->put('melati_state', $_SESSION ?? []);

        return response($output === false ? '' : $output, http_response_code() ?: 200);
    }
}
