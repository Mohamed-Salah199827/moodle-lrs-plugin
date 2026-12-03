<?php
namespace local_moodle_lrs_plugin\local;

defined('MOODLE_INTERNAL') || die();

/** A pinned, bounded HTTPS request to the operator-approved endpoint. */
final class transport {
    public static function valid_endpoint(string $url): bool {
        $parts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL) !== false && is_array($parts) &&
            ($parts['scheme'] ?? '') === 'https' && ($parts['port'] ?? 443) === 443 &&
            preg_match('/\A[a-z0-9][a-z0-9.-]*\.[a-z]{2,}\z/', $parts['host'] ?? '') === 1 &&
            !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) &&
            !isset($parts['fragment']) && preg_match('~/statements$~D', $parts['path'] ?? '') === 1 &&
            !str_contains($url, '\\');
    }

    public static function public_address(string $ip): bool {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false &&
            !str_starts_with($ip, '169.254.');
    }

    public static function request(array $server, ?string $id = null, ?string $payload = null): array {
        $url = (string)($server['endpoint'] ?? '');
        $auth = self::authorization($server);
        $mode = $server['method'] ?? '';
        if (!self::valid_endpoint($url) || !$auth || !in_array($mode, ['PUT', 'POST'], true)) {
            return ['blocked', 'invalid_transport', 0];
        }
        $host = parse_url($url, PHP_URL_HOST);
        $ips = gethostbynamel($host);
        if (!$ips) {
            return ['retry', 'connection', 0];
        }
        foreach ($ips as $ip) {
            if (!self::public_address($ip)) {
                return ['blocked', 'endpoint_address', 0];
            }
        }

        // Direct cURL is used to enforce address pinning and streaming response limits.
        $method = $id === null ? 'GET' : $mode;
        $url = $id === null ? substr($url, 0, -strlen('statements')) . 'about' :
            ($method === 'PUT' ? $url . '?statementId=' . rawurlencode($id) : $url);
        $curl = curl_init($url);
        $body = '';
        $retryafter = '';
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['X-Experience-API-Version: 1.0.3', 'Content-Type: application/json', $auth],
            CURLOPT_RESOLVE => [$host . ':443:' . reset($ips)],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$retryafter): int {
                if (stripos($header, 'Retry-After:') === 0) {
                    $retryafter = trim(substr($header, 12));
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 65536) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = $payload;
        }
        curl_setopt_array($curl, $options);
        $complete = curl_exec($curl) !== false;
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return self::classify($method, $id, $code, $complete, $body, $retryafter);
    }

    public static function classify(
        string $method,
        ?string $id,
        int $code,
        bool $complete,
        string $body,
        string $retryafter = ''
    ): array {
        if ($code === 401 || $code === 403) {
            return ['blocked', 'authorization', 0];
        }
        if ($code === 429 || $code === 408 || ($code >= 500 && $code <= 599 && !in_array($code, [501, 505], true))) {
            $delay = ctype_digit($retryafter) ? (int)$retryafter : ((int)strtotime($retryafter) - time());
            return ['retry', 'http_' . $code, max(0, min(604800, $delay))];
        }
        if (!$complete || $code === 0) {
            return ['retry', 'connection', 0];
        }
        $document = json_decode($body, true);
        if (
            ($method === 'PUT' && $code === 204 && $body === '') ||
                ($method === 'POST' && $code === 200 && $document === [$id]) ||
                ($method === 'GET' && $code === 200 && in_array('1.0.3', (array)($document['version'] ?? []), true))
        ) {
            return ['sent', '', 0];
        }
        if ($code >= 200 && $code < 300) {
            return ['failed', 'invalid_acknowledgment', 0];
        }
        return ['failed', 'http_' . $code, 0];
    }

    private static function authorization(array $server): ?string {
        $secret = (string)($server['secret'] ?? '');
        if ($secret === '' || preg_match('/[\x00-\x1F\x7F]/', $secret)) {
            return null;
        }
        if (($server['auth'] ?? '') === 'bearer') {
            return preg_match('~\A[A-Za-z0-9._+/\~-]+=*\z~D', $secret) ? 'Authorization: Bearer ' . $secret : null;
        }
        $username = (string)($server['username'] ?? '');
        if (($server['auth'] ?? '') === 'basic' && $username !== '' && !str_contains($username, ':')) {
            return 'Authorization: Basic ' . base64_encode($username . ':' . $secret);
        }
        return null;
    }
}
