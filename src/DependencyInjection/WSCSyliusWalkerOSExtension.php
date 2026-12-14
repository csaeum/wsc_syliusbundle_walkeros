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

namespace WSC\SyliusWalkerOSBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Loads the configuration and the service definitions.
 */
final class WSCSyliusWalkerOSExtension extends Extension implements PrependExtensionInterface
{
    public const ALIAS = 'wsc_sylius_walkeros';

    public function getAlias(): string
    {
        return self::ALIAS;
    }

    /**
     * Puts the loader into the storefront layout (Twig Hooks), no template override needed.
     */
    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'WSCSyliusWalkerOSBundle' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/../Server',
                        'prefix' => 'WSC\\SyliusWalkerOSBundle\\Server',
                        'alias' => 'WSCSyliusWalkerOS',
                    ],
                ],
            ],
        ]);
        // With the banner bundle in the shop itself the visitor changes the consent there; the link to Sulu is not needed
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
        $shopHasBanner = \is_array($bundles) && isset($bundles['WSCSyliusOrestbidaCookieConsentBundle']);
        if (!$shopHasBanner) {
            $container->prependExtensionConfig('sylius_twig_hooks', [
                'hooks' => [
                    'sylius_shop.base.footer.content' => [
                        'wsc_walkeros_settings' => [
                            'template' => '@WSCSyliusWalkerOS/settings_link.html.twig',
                            'priority' => -100,
                        ],
                    ],
                ],
            ]);
        }
        $container->prependExtensionConfig('sylius_twig_hooks', [
            'hooks' => [
                'sylius_shop.product.show.content' => [
                    'wsc_walkeros_product' => [
                        'template' => '@WSCSyliusWalkerOS/product.html.twig',
                        'priority' => -100,
                    ],
                ],
                'sylius_shop.product.index.content' => [
                    'wsc_walkeros_list' => [
                        'template' => '@WSCSyliusWalkerOS/list.html.twig',
                        'priority' => -100,
                    ],
                ],
                'sylius_shop.shared.product.card' => [
                    'wsc_walkeros_card' => [
                        'template' => '@WSCSyliusWalkerOS/card.html.twig',
                        'priority' => -100,
                    ],
                ],
                'sylius_shop.cart.index.content' => [
                    'wsc_walkeros_cart' => [
                        'template' => '@WSCSyliusWalkerOS/cart.html.twig',
                        'priority' => -100,
                    ],
                ],
                'sylius_shop.order.thank_you.content' => [
                    'wsc_walkeros_order_complete' => [
                        'template' => '@WSCSyliusWalkerOS/order_complete.html.twig',
                        'priority' => -100,
                    ],
                ],
                'sylius_shop.base#javascripts' => [
                    'wsc_walkeros' => [
                        'template' => '@WSCSyliusWalkerOS/loader.html.twig',
                        'priority' => -100,
                    ],
                    'wsc_walkeros_globals' => [
                        'template' => '@WSCSyliusWalkerOS/globals.html.twig',
                        'priority' => -105,
                    ],
                    'wsc_walkeros_pending' => [
                        'template' => '@WSCSyliusWalkerOS/pending.html.twig',
                        'priority' => -115,
                    ],
                    'wsc_walkeros_checkout' => [
                        'template' => '@WSCSyliusWalkerOS/checkout.html.twig',
                        'priority' => -110,
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param array<array<mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter(self::ALIAS . '.enabled', $config['enabled']);
        $container->setParameter(self::ALIAS . '.channels', $config['channels']);
        foreach ($config['loader'] as $key => $value) {
            $container->setParameter(self::ALIAS . '.loader.' . $key, $value);
        }
        $container->setParameter(self::ALIAS . '.settings', $config['loader'] + ['sulu_url' => $config['handover']['sulu_url'], 'server_url' => $config['server']['url'], 'server_token' => $config['server']['token']]);
        $container->setParameter(self::ALIAS . '.server.enabled', $config['server']['enabled']);
        $container->setParameter(self::ALIAS . '.server.timeout', $config['server']['timeout']);
        $container->setParameter(self::ALIAS . '.events', $config['events']);
        $container->setParameter(self::ALIAS . '.order_id_prefix', $config['order_id_prefix']);
        $container->setParameter(self::ALIAS . '.channel_settings', $config['channel_settings']);
        foreach ($config['handover'] as $key => $value) {
            $container->setParameter(self::ALIAS . '.handover.' . $key, $value);
        }

        (new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config')))->load('services.yaml');
    }
}
