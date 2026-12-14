<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sylius WalkerOS Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SyliusWalkerOSBundle\Handover;

use Symfony\Component\Clock\ClockInterface;

/**
 * Checks the handover token of the Sulu website (contract "Vertrag Sulu und Shop", version 1,
 * see docs/architecture.md in wsc_sulubundle_walkeros).
 *
 * Token: "<body>.<signature>", both parts base64url without padding. The signature is
 * HMAC-SHA256 over the first part as text. Order of the checks: signature (hash_equals),
 * expiry (with clock skew), version. Unknown fields are ignored. Every failure returns null:
 * the caller drops the token and carries on without consent.
 */
final class TokenVerifier
{
    public const VERSION = 1;

    private const DEVICE_ID_PATTERN = '/^[A-Za-z0-9_-]{8,64}$/';

    /**
     * @param list<string> $secrets current key first, older keys while they overlap
     */
    public function __construct(
        private readonly array $secrets,
        private readonly ClockInterface $clock,
        private readonly int $clockSkew = 30,
    ) {
    }

    public function verify(string $token): ?HandoverToken
    {
        $parts = explode('.', $token);
        if (2 !== \count($parts) || '' === $parts[0] || '' === $parts[1]) {
            return null;
        }
        [$body, $signature] = $parts;

        if (!$this->hasValidSignature($body, $signature)) {
            return null;
        }

        $data = $this->decode($body);
        if (null === $data) {
            return null;
        }

        $expiresAt = $data['exp'] ?? null;
        if (!\is_int($expiresAt) || $expiresAt + $this->clockSkew < $this->clock->now()->getTimestamp()) {
            return null;
        }

        if (self::VERSION !== ($data['v'] ?? null)) {
            return null;
        }

        $consent = $data['consent'] ?? null;
        if (!\is_array($consent)) {
            return null;
        }
        $analytics = true === ($consent['analytics'] ?? false);
        $marketing = true === ($consent['marketing'] ?? false);

        return new HandoverToken($analytics, $marketing, $analytics || $marketing ? $this->deviceId($data) : null, $expiresAt);
    }

    private function hasValidSignature(string $body, string $signature): bool
    {
        $given = $this->base64UrlDecode($signature);
        if (null === $given) {
            return false;
        }

        $valid = false;
        foreach ($this->secrets as $secret) {
            // No early exit: every key is checked in the same way
            $valid = hash_equals(hash_hmac('sha256', $body, $secret, true), $given) || $valid;
        }

        return $valid;
    }

    /**
     * @return array<mixed>|null
     */
    private function decode(string $body): ?array
    {
        $json = $this->base64UrlDecode($body);
        if (null === $json) {
            return null;
        }

        $data = json_decode($json, true);

        return \is_array($data) ? $data : null;
    }

    /**
     * The id is only taken over with consent and only in the agreed shape.
     *
     * @param array<mixed> $data
     */
    private function deviceId(array $data): ?string
    {
        $ids = $data['ids'] ?? null;
        $id = \is_array($ids) ? ($ids['walkeros'] ?? null) : null;

        return \is_string($id) && 1 === preg_match(self::DEVICE_ID_PATTERN, $id) ? $id : null;
    }

    private function base64UrlDecode(string $value): ?string
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $value)) {
            return null;
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return false === $decoded ? null : $decoded;
    }
}
