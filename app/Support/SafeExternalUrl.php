<?php

namespace App\Support;

/**
 * Validates external HTTPS endpoints against SSRF (localhost, private networks, metadata IPs).
 */
class SafeExternalUrl
{
    /**
     * Determine whether the provided base URL is safe for server-side outbound AI requests.
     */
    public static function validateHttpsEndpoint(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return 'Base URL API wajib diisi.';
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return 'Format Base URL API tidak valid.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return 'Base URL API wajib menggunakan HTTPS agar kunci API terlindungi saat dikirim.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Base URL API tidak boleh menyertakan username atau password.';
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return 'Host pada Base URL API tidak valid.';
        }

        $blockedSuffixes = ['.localhost', '.local', '.internal', '.localdomain', '.home.arpa'];
        if ($host === 'localhost' || $host === 'metadata.google.internal') {
            return 'Host lokal atau internal tidak diizinkan untuk keamanan server.';
        }
        foreach ($blockedSuffixes as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return 'Host lokal atau internal tidak diizinkan untuk keamanan server.';
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'Alamat IP privat atau loopback tidak diizinkan.';
            }

            return null;
        }

        $resolvedIps = @gethostbynamel($host);
        if (is_array($resolvedIps)) {
            foreach ($resolvedIps as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return 'Domain Base URL mengarah ke IP privat atau internal yang diblokir.';
                }
            }
        }

        return null;
    }
}
