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

/**
 * What the shop takes from a valid handover token: the consent of the website and, only
 * with consent, the walkerOS device id.
 */
final readonly class HandoverToken
{
    public function __construct(
        public bool $analytics,
        public bool $marketing,
        public ?string $deviceId,
        public int $expiresAt,
    ) {
    }

    /**
     * walker.js may only run if analytics or marketing is granted.
     */
    public function allowsTracking(): bool
    {
        return $this->analytics || $this->marketing;
    }
}
