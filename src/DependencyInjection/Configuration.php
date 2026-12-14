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

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Configuration tree of the bundle (alias wsc_sylius_walkeros).
 *
 * Tagging is off by default. Secrets never belong into the repository, they come from the
 * environment (for example '%env(WSC_WALKEROS_HANDOVER_SECRET)%').
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(WSCSyliusWalkerOSExtension::ALIAS);
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->booleanNode('enabled')
                    ->info('Default for all channels: emit walkerOS markup. Off by default.')
                    ->defaultFalse()
                ->end()
                ->arrayNode('channels')
                    ->info('Per channel code: true or false overrides the default above.')
                    ->useAttributeAsKey('code')
                    ->booleanPrototype()->end()
                ->end()
                ->scalarNode('order_id_prefix')
                    ->info('Prefix of the order number in walkerOS events (browser and server). It makes sure the id holds a non-digit character, walker.js would turn "000000123" into the number 123.')
                    ->defaultValue('SO-')
                    ->validate()
                        ->ifTrue(static fn ($v): bool => !\is_string($v) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,15}$/', $v))
                        ->thenInvalid('order_id_prefix must start with a letter and may hold letters, digits, _ and - (max. 16 characters).')
                    ->end()
                ->end()
                ->arrayNode('events')
                    ->info('Every event can be switched off on its own.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('order_start')->defaultTrue()->end()
                        ->booleanNode('checkout_step')->defaultTrue()->end()
                        ->booleanNode('order_complete')->defaultTrue()->end()
                        ->booleanNode('product_view')->defaultTrue()->end()
                        ->booleanNode('list_view')->defaultTrue()->end()
                        ->booleanNode('search_view')->defaultTrue()->end()
                        ->booleanNode('product_click')->defaultTrue()->end()
                        ->booleanNode('product_impression')->defaultTrue()->end()
                        ->booleanNode('cart_view')->defaultTrue()->end()
                        ->booleanNode('product_add')->defaultTrue()->end()
                        ->booleanNode('product_remove')->defaultTrue()->end()
                        ->booleanNode('login')->defaultTrue()->end()
                        ->booleanNode('sign_up')->defaultTrue()->end()
                        ->booleanNode('user_data')->info('Hash of the e-mail for Enhanced Conversions. Off by default, needs marketing consent.')->defaultFalse()->end()
                    ->end()
                ->end()
                ->arrayNode('channel_settings')
                    ->info('Per channel code: own collector, IDs and Sulu page (one collector per shop domain). Keys that are not set fall back to loader and handover.sulu_url.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('walker_url')->defaultNull()->validate()->ifTrue(static fn ($v): bool => null !== $v && (!\is_string($v) || 1 !== preg_match('#^https://[^\s"<>]+$#', $v)))->thenInvalid('walker_url must be a https address.')->end()->end()
                            ->scalarNode('sulu_url')->defaultNull()->validate()->ifTrue(static fn ($v): bool => null !== $v && (!\is_string($v) || 1 !== preg_match('#^https://[^\s"<>]+$#', $v)))->thenInvalid('sulu_url must be a https address.')->end()->end()
                            ->scalarNode('ga4_measurement_id')->defaultNull()->end()
                            ->scalarNode('meta_pixel_id')->defaultNull()->end()
                            ->scalarNode('pinterest_tag_id')->defaultNull()->end()
                            ->booleanNode('meta_server')->defaultNull()->end()
                            ->booleanNode('pinterest_server')->defaultNull()->end()
                            ->scalarNode('server_url')->defaultNull()->validate()->ifTrue(static fn ($v): bool => null !== $v && (!\is_string($v) || 1 !== preg_match('#^https://[^\s"<>]+$#', $v)))->thenInvalid('server_url must be a https address.')->end()->end()
                            ->scalarNode('server_token')->defaultNull()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('server')
                    ->info('Purchase from the shop backend to the collector (own path with token, stack #1). Off by default.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->info('Send "order complete" when the payment is paid. Needs url and token.')->defaultFalse()->end()
                        ->scalarNode('url')->info('Https address of the purchase path of the collector.')->defaultNull()->validate()->ifTrue(static fn ($v): bool => null !== $v && (!\is_string($v) || 1 !== preg_match('#^https://[^\s"<>]+$#', $v)))->thenInvalid('server.url must be a https address.')->end()->end()
                        ->scalarNode('token')->info('Secret token, from the environment, e.g. %env(WSC_WALKEROS_SERVER_TOKEN)%. Never in the repository.')->defaultNull()->end()
                        ->floatNode('timeout')->defaultValue(5.0)->min(0.5)->end()
                    ->end()
                ->end()
                ->arrayNode('handover')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('secrets')
                            ->info('Shared HMAC keys with the Sulu website. The first is current, more than one allows a key change with an overlap.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue([])
                        ->end()
                        ->scalarNode('token_parameter')
                            ->info('Query parameter that carries the token.')
                            ->defaultValue('wsc_t')
                            ->cannotBeEmpty()
                        ->end()
                        ->integerNode('clock_skew')
                            ->info('Tolerated clock difference to the website in seconds.')
                            ->defaultValue(30)
                            ->min(0)
                        ->end()
                        ->scalarNode('sulu_url')
                            ->info('Https address of the Sulu page that has the cookie banner, for the footer link "cookie settings".')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn ($value): bool => null !== $value && (!\is_string($value) || 1 !== preg_match('#^https://[^\s"<>]+$#', $value)))
                                ->thenInvalid('sulu_url must be a https address.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('loader')
                    ->info('Addresses and IDs for walker.js. Same values as in the Sulu webspace, so shop and website feed the same targets.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('walker_url')
                            ->info('Full https address of walker.js on the collector, e.g. https://collect.example.com/walker.js. Without it nothing is loaded.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn ($value): bool => null !== $value && !\is_string($value) || (\is_string($value) && 1 !== preg_match('#^https://[^\s"<>]+$#', $value)))
                                ->thenInvalid('walker_url must be a https address.')
                            ->end()
                        ->end()
                        ->scalarNode('ga4_measurement_id')->defaultNull()->end()
                        ->scalarNode('meta_pixel_id')->defaultNull()->end()
                        ->scalarNode('pinterest_tag_id')->defaultNull()->end()
                        ->booleanNode('meta_server')->info('Server path (Conversions API) for Meta.')->defaultFalse()->end()
                        ->booleanNode('pinterest_server')->info('Server path (Conversions API) for Pinterest.')->defaultFalse()->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
