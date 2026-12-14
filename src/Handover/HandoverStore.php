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

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Keeps what the shop took from a valid handover token in the session: consent and the
 * walkerOS device id. Nothing else is stored, no secret and no raw token.
 */
class HandoverStore
{
    public const SESSION_KEY = 'wsc_walkeros.handover';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function save(HandoverToken $token): void
    {
        $session = $this->session();
        if (null === $session) {
            return;
        }

        $session->set(self::SESSION_KEY, [
            'analytics' => $token->analytics,
            'marketing' => $token->marketing,
            'deviceId' => $token->deviceId,
            'expiresAt' => $token->expiresAt,
        ]);
    }

    /**
     * The current consent of the visitor, or null if there is none. The consent cookie
     * wsc_walkeros_consent ("a1m0") comes first: it is the latest decision, set by the handover
     * from Sulu or by a banner in the shop itself. Without it, the state saved from the handover
     * token decides. Reading never starts a session.
     */
    public function get(): ?HandoverToken
    {
        return $this->fromCookie() ?? $this->fromSession();
    }

    private function fromCookie(): ?HandoverToken
    {
        $cookies = $this->requestStack->getCurrentRequest()?->cookies;
        $value = $cookies?->get(HandoverCookies::CONSENT);
        if (!\is_string($value) || 1 !== preg_match('/^a([01])m([01])$/', $value, $match)) {
            return null;
        }
        $deviceId = $cookies->get(HandoverCookies::DEVICE_ID);
        $deviceId = \is_string($deviceId) && 1 === preg_match('/^[A-Za-z0-9._-]{1,255}$/', $deviceId) ? $deviceId : null;

        return new HandoverToken('1' === $match[1], '1' === $match[2], $deviceId, \PHP_INT_MAX);
    }

    private function fromSession(): ?HandoverToken
    {
        $session = $this->session();
        if (null === $session || !$session->has(self::SESSION_KEY)) {
            return null;
        }

        $data = $session->get(self::SESSION_KEY);
        if (
            !\is_array($data)
            || !\is_bool($data['analytics'] ?? null)
            || !\is_bool($data['marketing'] ?? null)
            || !\is_int($data['expiresAt'] ?? null)
        ) {
            return null;
        }
        $deviceId = $data['deviceId'] ?? null;

        return new HandoverToken($data['analytics'], $data['marketing'], \is_string($deviceId) ? $deviceId : null, $data['expiresAt']);
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return null;
        }

        return $request->getSession();
    }
}
