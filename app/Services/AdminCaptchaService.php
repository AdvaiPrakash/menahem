<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminCaptchaService
{
    public const SESSION_HASH_KEY = 'admin_captcha_hash';

    public const SESSION_EXPIRES_KEY = 'admin_captcha_expires_at';

    public const TTL_MINUTES = 5;

    /**
     * Generate a new server-side CAPTCHA challenge and return its SVG markup.
     */
    public function generateSvg(Request $request): string
    {
        $a = random_int(10, 49);
        $b = random_int(1, 9);
        $usePlus = random_int(0, 1) === 1;
        $answer = $usePlus ? ($a + $b) : ($a - $b);
        $expression = $usePlus ? "{$a} + {$b} = ?" : "{$a} - {$b} = ?";

        $request->session()->put(self::SESSION_HASH_KEY, Hash::make((string) $answer));
        $request->session()->put(self::SESSION_EXPIRES_KEY, Carbon::now()->addMinutes(self::TTL_MINUTES)->toIso8601String());

        $safeExpr = htmlspecialchars($expression, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $y1 = random_int(10, 34);
        $y2 = random_int(10, 34);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="160" height="44" viewBox="0 0 160 44" role="img" aria-label="Security CAPTCHA">
    <rect width="160" height="44" fill="#F4F4F5" stroke="#D4D4D8" stroke-width="1"/>
    <line x1="6" y1="{$y1}" x2="154" y2="{$y2}" stroke="#A1A1AA" stroke-width="1" stroke-dasharray="4 3"/>
    <line x1="12" y1="36" x2="148" y2="8" stroke="#D4D4D8" stroke-width="1"/>
    <text x="80" y="28" text-anchor="middle" font-family="monospace" font-size="18" font-weight="700" letter-spacing="2" fill="#18181B">{$safeExpr}</text>
</svg>
SVG;
    }

    /**
     * Verify a submitted CAPTCHA answer against the single-use session hash.
     */
    public function verify(Request $request, string $answer): bool
    {
        $hash = (string) $request->session()->pull(self::SESSION_HASH_KEY, '');
        $expiresRaw = (string) $request->session()->pull(self::SESSION_EXPIRES_KEY, '');
        $cleanAnswer = trim($answer);

        if ($hash === '' || $expiresRaw === '' || $cleanAnswer === '') {
            return false;
        }

        try {
            if (Carbon::now()->isAfter(Carbon::parse($expiresRaw))) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        return Hash::check($cleanAnswer, $hash);
    }
}
