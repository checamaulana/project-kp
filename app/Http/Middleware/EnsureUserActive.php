<?php

namespace App\Http\Middleware;

use App\Enums\StatusUserEnum;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== StatusUserEnum::ACTIVE) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Akun Anda belum aktif atau telah dinonaktifkan.');
        }

        return $next($request);
    }
}
