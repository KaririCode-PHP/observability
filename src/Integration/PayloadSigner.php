<?php

declare(strict_types=1);

namespace KaririCode\Observability\Integration;

use KaririCode\Observability\Exception\InvalidSettingException;

/**
 * Signs telemetry queue payloads with HMAC-SHA-256, so a worker exports
 * only batches its own deployment produced.
 *
 * QueueWorker unserializes what it pops. `allowed_classes` limits which
 * classes can appear; the signature rejects an altered or foreign payload
 * before unserialize() runs at all (Spec V4.3.3 §23.4). The MAC is compared
 * in constant time. Format: `kc1.` + 64 hex characters + `.` + payload.
 *
 * Rotation: sign with the new key and keep the old one as a previous key
 * until the queue holds no envelope signed with it — deploy workers with
 * `new PayloadSigner($new, $old)` before producers switch to `$new`.
 *
 * Preconditions: shared secrets of at least 32 bytes each, from the
 * environment or a secret store — never from code. Otherwise
 * InvalidSettingException.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Observability\Integration\PayloadSigner;
 *
 * $signer = new PayloadSigner(str_repeat('k', 32));   // from a secret store in production
 *
 * $envelope = $signer->sign('batch');
 *
 * assert($signer->verify($envelope) === 'batch');
 * assert($signer->verify($envelope . 'x') === null);
 * ```
 *
 * References: RFC 2104 (HMAC); ADR-017.
 *
 * @api
 */
final readonly class PayloadSigner
{
    private const string PREFIX = 'kc1.';

    private const int MAC_LENGTH = 64;

    /** @var list<string> the current key first, then keys still accepted during a rotation */
    private array $acceptedKeys;

    public function __construct(
        #[\SensitiveParameter]
        private string $key,
        #[\SensitiveParameter]
        string ...$previousKeys,
    ) {
        $this->acceptedKeys = [$key, ...array_values($previousKeys)];
        foreach ($this->acceptedKeys as $candidate) {
            if (strlen($candidate) < 32) {
                throw InvalidSettingException::outOfRange('payload signing key');
            }
        }
    }

    public function sign(string $payload): string
    {
        return self::PREFIX . hash_hmac(algo: 'sha256', data: $payload, key: $this->key) . '.' . $payload;
    }

    /** The payload, or null when the envelope is malformed or its signature does not match. */
    public function verify(string $envelope): ?string
    {
        $macStart = strlen(self::PREFIX);
        $payloadStart = $macStart + self::MAC_LENGTH + 1;

        if (!str_starts_with($envelope, self::PREFIX) || strlen($envelope) < $payloadStart || $envelope[$payloadStart - 1] !== '.') {
            return null;
        }

        $payload = substr($envelope, $payloadStart);
        $mac = substr(string: $envelope, offset: $macStart, length: self::MAC_LENGTH);

        foreach ($this->acceptedKeys as $key) {
            if (hash_equals(hash_hmac(algo: 'sha256', data: $payload, key: $key), $mac)) {
                return $payload;
            }
        }

        return null;
    }
}
