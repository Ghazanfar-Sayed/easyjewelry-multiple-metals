<?php

namespace App\Services\EInvoice\Provider;

/**
 * The request signature of VyaparProvider: RFC 9421 HTTP Message Signatures, HMAC-SHA256, with the fixed component
 * lists of its documentation. The secret is the HMAC key as given (prefix included, no decoding).
 */
final class VyaparSignature
{
    private const READ = ['@method', '@authority', '@path', '@query', 'x-api-version'];

    private const WRITE = [...self::READ, 'content-digest', 'idempotency-key'];

    /** Seconds a signature is valid (the most the ASP accepts is 300). */
    private const TTL = 240;

    /**
     * The signature headers of one attempt; a retry needs a new nonce, so it is signed again.
     *
     * @param  ?string  $body  the exact bytes sent (null = a read)
     * @return array<string, string>
     */
    public static function headers(string $method, string $url, string $version, string $keyId, string $secret, ?string $body = null, ?string $idempotencyKey = null, ?int $created = null, ?string $nonce = null): array
    {
        $parts = parse_url($url);
        $created ??= time();
        $nonce ??= bin2hex(random_bytes(16));
        $values = [
            '@method' => strtoupper($method),
            '@authority' => strtolower((string) $parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : ''),
            '@path' => $parts['path'] ?? '/',
            '@query' => '?'.($parts['query'] ?? ''),
            'x-api-version' => $version,
        ];
        $headers = ['x-api-version' => $version];
        if ($body !== null) {
            $values['content-digest'] = $headers['Content-Digest'] = 'sha-256=:'.base64_encode(hash('sha256', $body, true)).':';
            $values['idempotency-key'] = $headers['Idempotency-Key'] = (string) $idempotencyKey;
        }

        $components = $body !== null ? self::WRITE : self::READ;
        $params = '('.implode(' ', array_map(fn (string $c) => '"'.$c.'"', $components)).')'
            .';created='.$created.';expires='.($created + self::TTL).';nonce="'.$nonce.'";keyid="'.$keyId.'"';
        $lines = array_map(fn (string $c) => '"'.$c.'": '.$values[$c], $components);
        $lines[] = '"@signature-params": '.$params;

        return $headers + [
            'Signature-Input' => 'sig1='.$params,
            'Signature' => 'sig1=:'.base64_encode(hash_hmac('sha256', implode("\n", $lines), $secret, true)).':',
        ];
    }
}
