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

namespace WSC\SyliusWalkerOSBundle\Tagging;

/**
 * Decides per channel whether walkerOS markup is emitted. Off by default. When it is off
 * nothing is emitted, the storefront HTML is the same as without the bundle.
 */
final class TaggingSwitch
{
    /**
     * @param array<string, bool> $channels
     */
    public function __construct(
        private readonly bool $enabled,
        private readonly array $channels,
    ) {
    }

    public function isEnabled(?string $channelCode): bool
    {
        if (null !== $channelCode && \array_key_exists($channelCode, $this->channels)) {
            return $this->channels[$channelCode];
        }

        return $this->enabled;
    }
}
