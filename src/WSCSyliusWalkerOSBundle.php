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

namespace WSC\SyliusWalkerOSBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;
use WSC\SyliusWalkerOSBundle\DependencyInjection\WSCSyliusWalkerOSExtension;

/**
 * Marks up the Sylius checkout with walkerOS events and takes over the consent and the
 * visitor id from the Sulu website (handover token, contract version 1).
 */
final class WSCSyliusWalkerOSBundle extends Bundle
{
    public function getPath(): string
    {
        return __DIR__;
    }

    public function getContainerExtension(): WSCSyliusWalkerOSExtension
    {
        return new WSCSyliusWalkerOSExtension();
    }
}
