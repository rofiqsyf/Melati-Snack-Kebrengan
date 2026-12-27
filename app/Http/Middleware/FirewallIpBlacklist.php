<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class FirewallIpBlacklist
{
    private function logEvent(string $aksi, string $deskripsi, string $ip): void
    {
        try {
            DB::table('log_aktivitas')->insert([
                'waktu'     => date('Y-m-d H:i:s'),
                'peran'     => 'sistem',
                'id_user'   => null,
                'username'  => 'waf',
                'aksi'      => mb_substr($aksi, 0, 50),
                'deskripsi' => mb_substr($deskripsi, 0, 500),
                'ip'        => $ip,
            ]);
        } catch (\Throwable $e) {
            // Jangan hentikan alur utama jika logging gagal.
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip() ?: '0.0.0.0';

        // 1. Daftar hitam IP (Firewall aplikasi)
        try {
            $row = DB::table('ip_blacklist')->where('ip', $ip)->first();
            if ($row) {
                $alasan = $row->alasan ?: 'IP masuk daftar hitam.';
                return response('Akses diblokir oleh sistem keamanan. Alasan: ' . e($alasan), 403);
            }
        } catch (\Throwable $e) {
            // Abaikan bila tabel belum tersedia saat migrasi awal.
        }

        // 2. Rate limiting global anti-flood / DDoS ringan & bot (120 req/menit per IP)
        $path = trim($request->path(), '/');
        if (!str_starts_with($path, 'assets/') && !str_starts_with($path, 'uploads/')) {
            $gKey = 'global:' . $ip;
            if (RateLimiter::tooManyAttempts($gKey, 120)) {
                $wait = RateLimiter::availableIn($gKey);
                $this->logEvent('Rate Limit', "Flood/bot terdeteksi dari IP $ip (>120 req/menit).", $ip);
                return response("Terlalu banyak permintaan. Coba lagi dalam {$wait} detik.", 429);
            }
            RateLimiter::hit($gKey, 60);
        }

        // 2b. Rate limiting ketat pada endpoint sensitif (login & lupa password)
        if ($request->isMethod('POST')) {
            if (in_array($path, ['login', 'login.php'], true)) {
                $key = 'login:' . $ip;
                if (RateLimiter::tooManyAttempts($key, 10)) {
                    $wait = RateLimiter::availableIn($key);
                    $this->logEvent('Rate Limit', "Percobaan login berlebih dari IP $ip (tunggu {$wait}s).", $ip);
                    return response("Terlalu banyak percobaan login. Silakan coba lagi dalam {$wait} detik.", 429);
                }
                RateLimiter::hit($key, 60);
            } elseif (in_array($path, ['lupa-password', 'lupa_password.php'], true)) {
                $key = 'forgot:' . $ip;
                if (RateLimiter::tooManyAttempts($key, 5)) {
                    $wait = RateLimiter::availableIn($key);
                    $this->logEvent('Rate Limit', "Permintaan reset password berlebih dari IP $ip.", $ip);
                    return response("Terlalu banyak permintaan reset password. Tunggu {$wait} detik.", 429);
                }
                RateLimiter::hit($key, 120);
            }
        }

        // 3. WAF ringan pada query string (lewati SQL Console developer)
        if (!in_array($path, ['dev/database', 'dev/database.php'], true)) {
            $rawQs = urldecode((string)$request->server('QUERY_STRING', ''));
            if ($rawQs !== '') {
                $badPatterns = [
                    '/\.\.\//',
                    '/\x00/',
                    '/<\s*(script|iframe|object|embed|svg)\b/i',
                    '/union\s+(all\s+)?select\b/i',
                    '/(sleep|benchmark|load_file)\s*\(/i',
                    '/into\s+(out|dump)file\b/i',
                    '/javascript\s*:/i',
                    '/on(error|load|mouseover|focus|click)\s*=/i',
                    '/(\'|")\s*(or|and)\s+\d+\s*=\s*\d+/i',
                ];
                foreach ($badPatterns as $pat) {
                    if (preg_match($pat, $rawQs)) {
                        $this->logEvent('WAF Blokir', "Pola mencurigakan pada query /$path dari IP $ip.", $ip);
                        return response('Permintaan diblokir oleh firewall keamanan aplikasi.', 403);
                    }
                }
            }
        }

        return $next($request);
    }
}
