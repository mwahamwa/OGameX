<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OGame\Models\User;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LocalAdminAutoLogin
{
    /**
     * Automatically authenticate requests arriving from a genuine local/LAN IP
     * onto the configured admin account when `auth.local_admin_auto_login` is enabled.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('auth.local_admin_auto_login', false)) {
            return $next($request);
        }

        if (Auth::check() || $request->is('up') || ($request->isMethod('POST') && $request->is('login', 'register'))) {
            return $next($request);
        }

        $clientIp = $this->resolveVerifiedClientIp($request);
        if ($clientIp === null || !$this->isLocalIp($clientIp)) {
            return $next($request);
        }

        $admin = $this->resolveAdminUser();
        if ($admin !== null) {
            Auth::login($admin, true);
        }

        return $next($request);
    }

    /**
     * Resolve client IP without trusting arbitrary spoofed X-Forwarded-For chains.
     * Accepts X-Real-IP (set by Nginx from $remote_addr) only when the TCP peer is also local/private.
     */
    private function resolveVerifiedClientIp(Request $request): string|null
    {
        $rawRemote = $request->server('REMOTE_ADDR');
        $remoteAddr = is_string($rawRemote) ? trim($rawRemote) : '';
        if ($remoteAddr !== '' && !$this->isLocalIp($remoteAddr)) {
            return null;
        }

        $rawRealIp = $request->server('HTTP_X_REAL_IP');
        $realIp = is_string($rawRealIp) ? trim($rawRealIp) : '';
        if ($realIp !== '') {
            return $realIp;
        }

        return $remoteAddr !== '' ? $remoteAddr : $request->ip();
    }

    private function isLocalIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    private function resolveAdminUser(): User|null
    {
        try {
            $configuredId = config('auth.local_admin_auto_login_user_id');
            if ($configuredId !== null && (int) $configuredId > 0) {
                $candidate = User::where('id', (int) $configuredId)
                    ->where('is_bot', false)
                    ->first();
                if ($candidate !== null && $candidate->hasRole('admin') && !$candidate->isBanned()) {
                    return $candidate;
                }

                return null;
            }

            $admins = User::where('is_bot', false)
                ->role('admin')
                ->orderByRaw("CASE WHEN username = 'Admin' THEN 0 ELSE 1 END, id ASC")
                ->limit(5)
                ->get();

            foreach ($admins as $admin) {
                if (!$admin->isBanned()) {
                    return $admin;
                }
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }
}
