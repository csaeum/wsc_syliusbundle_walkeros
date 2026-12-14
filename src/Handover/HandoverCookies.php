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

use Symfony\Component\HttpFoundation\Cookie;

/**
 * The two cookies the shop sets on the redirect that removes the token:
 *
 *  - wsc_walkeros_consent: "a1m0" = analytics yes, marketing no. Session cookie, readable by the
 *    loader script, so the page HTML carries nothing personal and stays cacheable.
 *  - elbDeviceId: the walkerOS device id of the website, so walker.js carries on with the same
 *    visitor (name, path and lifetime as in the stack, flow.web.json). Only with consent. Without
 *    consent (withdrawn in Sulu) the id and the click cookies are expired instead.
 */
final class HandoverCookies
{
    public const CONSENT = 'wsc_walkeros_consent';
    public const DEVICE_ID = 'elbDeviceId';
    private const DEVICE_ID_LIFETIME = 30 * 24 * 60 * 60;
    /** Cookies that hold a visitor id and must not stay after consent is withdrawn. */
    private const STORED_IDS = [self::DEVICE_ID, '_fbc', '_fbp', '_epik'];

    /**
     * @return list<Cookie>
     */
    public static function for(HandoverToken $token, bool $secure, int $now): array
    {
        $cookies = [
            Cookie::create(self::CONSENT, self::consentValue($token), 0, '/', null, $secure, false, false, Cookie::SAMESITE_LAX),
        ];
        if ($token->allowsTracking()) {
            if (null !== $token->deviceId) {
                $cookies[] = Cookie::create(self::DEVICE_ID, $token->deviceId, $now + self::DEVICE_ID_LIFETIME, '/', null, $secure, false, false, Cookie::SAMESITE_LAX);
            }
        } else {
            // Withdrawn consent: remove what an earlier handover may have stored (contract point 8)
            foreach (self::STORED_IDS as $name) {
                $cookies[] = Cookie::create($name, null, 1, '/', null, $secure, false, false, Cookie::SAMESITE_LAX);
            }
        }

        return $cookies;
    }

    public static function consentValue(HandoverToken $token): string
    {
        return 'a' . ($token->analytics ? '1' : '0') . 'm' . ($token->marketing ? '1' : '0');
    }
}
