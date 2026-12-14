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

namespace WSC\SyliusWalkerOSBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use WSC\SyliusWalkerOSBundle\DependencyInjection\WSCSyliusWalkerOSExtension;

final class FooterLinkHookTest extends TestCase
{
    public function testFooterLinkIsHookedWithoutShopBanner(): void
    {
        self::assertTrue($this->hasFooterLink([]));
    }

    public function testFooterLinkIsLeftOutWithShopBanner(): void
    {
        self::assertFalse($this->hasFooterLink(['WSCSyliusOrestbidaCookieConsentBundle' => 'X']));
    }

    /**
     * @param array<string, string> $bundles
     */
    private function hasFooterLink(array $bundles): bool
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        (new WSCSyliusWalkerOSExtension())->prepend($container);

        foreach ($container->getExtensionConfig('sylius_twig_hooks') as $config) {
            if (isset($config['hooks']['sylius_shop.base.footer.content']['wsc_walkeros_settings'])) {
                return true;
            }
        }

        return false;
    }
}
