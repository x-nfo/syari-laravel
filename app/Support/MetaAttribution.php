<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Browser identifiers Meta uses to match a server-side event to an ad click.
 * Captured at checkout because the Purchase event fires later, from an admin action.
 */
final class MetaAttribution
{
    /**
     * @return array{fb_fbp: string|null, fb_fbc: string|null, fb_client_ip: string|null, fb_user_agent: string|null}
     */
    public static function fromRequest(Request $request): array
    {
        $rawFbp = $request->cookie('_fbp');
        $rawFbc = $request->cookie('_fbc');
        $fbp = is_string($rawFbp) ? $rawFbp : '';
        $fbc = is_string($rawFbc) ? $rawFbc : '';
        $ip = $request->ip();
        $userAgent = trim((string) $request->userAgent());

        return [
            // Cookies are client-controlled: only persist values shaped like Meta's own.
            'fb_fbp' => preg_match('/^fb\.\d\.\d{10,13}\.\d{1,20}$/', $fbp) === 1 ? $fbp : null,
            'fb_fbc' => preg_match('/^fb\.\d\.\d{10,13}\.[A-Za-z0-9_-]{1,200}$/', $fbc) === 1 ? $fbc : null,
            'fb_client_ip' => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null,
            'fb_user_agent' => $userAgent !== '' ? mb_substr($userAgent, 0, 512) : null,
        ];
    }
}
