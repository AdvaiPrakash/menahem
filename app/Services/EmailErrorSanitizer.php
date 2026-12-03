<?php

namespace App\Services;

class EmailErrorSanitizer
{
    public const CATEGORY_QUOTA = 'quota';

    public const CATEGORY_PERMANENT = 'permanent';

    public const CATEGORY_UNCERTAIN = 'uncertain';

    public const CATEGORY_TRANSIENT = 'transient';

    /**
     * Redact sensitive SMTP credentials and secrets from exception messages before logging or storing.
     */
    public function sanitize(string $rawMessage, int $maxLength = 500): string
    {
        $sanitized = trim($rawMessage);

        $password = (string) config('mail.mailers.smtp.password', '');
        if ($password !== '') {
            $sanitized = str_replace($password, '[REDACTED]', $sanitized);
        }

        $username = trim((string) config('mail.mailers.smtp.username', ''));
        if ($username !== '' && str_contains($sanitized, 'AUTH ')) {
            $sanitized = str_replace($username, '[REDACTED_USER]', $sanitized);
        }

        // Redact base64/credential strings that may appear in verbose SMTP AUTH traces
        $sanitized = (string) preg_replace(
            '/(AUTH\s+(?:LOGIN|PLAIN)\s+)([A-Za-z0-9+\/=]+)/i',
            '$1[REDACTED]',
            $sanitized
        );

        $sanitized = (string) preg_replace(
            '/((?:password|passwd|pwd|secret|token)\s*[:=]\s*)([^\s,;]+)/i',
            '$1[REDACTED]',
            $sanitized
        );

        if ($sanitized === '') {
            return 'Unable to connect to the Hostinger SMTP server. Please verify SMTP configuration and try again.';
        }

        return mb_substr($sanitized, 0, $maxLength);
    }

    /**
     * Classify an SMTP or transport exception to guide retry vs. permanent failure vs. uncertain handling.
     *
     * @return 'quota'|'permanent'|'uncertain'|'transient'
     */
    public function classifyException(\Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());

        // 1. Quota / daily sending limit / rate-limit indicators (check before generic 5xx/4xx)
        $quotaPatterns = [
            'daily limit',
            'sending limit',
            'quota exceeded',
            'rate limit',
            'too many messages',
            'too many emails',
            'too many recipients',
            'hourly limit',
            '550 5.7.',
            '421 ',
            '452 4.5.3',
        ];
        foreach ($quotaPatterns as $pattern) {
            if (str_contains($message, $pattern)) {
                return self::CATEGORY_QUOTA;
            }
        }

        // 2. Permanent 5xx and authentication failures (do not waste retries)
        if (preg_match('/\b535\b|\b534\b|\b530\b/', $message) === 1) {
            return self::CATEGORY_PERMANENT;
        }
        if (str_contains($message, 'authentication failed') || str_contains($message, 'failed to authenticate')) {
            return self::CATEGORY_PERMANENT;
        }
        if (preg_match('/\b55[0-4]\b|\b50[0-4]\b/', $message) === 1) {
            return self::CATEGORY_PERMANENT;
        }

        // 3. Uncertain post-DATA / socket-read interruptions (message may have been accepted by SMTP)
        $uncertainPatterns = [
            'timed out',
            'timeout',
            'unexpected end of file',
            'eof',
            'broken pipe',
            'connection reset',
            'failed to read',
            'stream_get_contents',
        ];
        // Only treat timeouts/EOF as uncertain when not clearly a pre-connect refusal
        $isPreConnect = str_contains($message, 'connection refused')
            || str_contains($message, 'unable to connect')
            || str_contains($message, 'could not resolve host')
            || str_contains($message, 'getaddrinfo');

        if (! $isPreConnect) {
            foreach ($uncertainPatterns as $pattern) {
                if (str_contains($message, $pattern)) {
                    return self::CATEGORY_UNCERTAIN;
                }
            }
        }

        // 4. Default to transient (4xx temporary errors, DNS/connect refused)
        return self::CATEGORY_TRANSIENT;
    }
}
