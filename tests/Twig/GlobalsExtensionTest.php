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

namespace WSC\SyliusWalkerOSBundle\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\ChannelInterface;
use Sylius\Component\Currency\Context\CurrencyContextInterface;
use Sylius\Component\Currency\Context\CurrencyNotFoundException;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Context\LocaleNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\GlobalsTagger;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Twig\GlobalsExtension;

final class GlobalsExtensionTest extends TestCase
{
    public function testFunctionIsRegistered(): void
    {
        $names = array_map(static fn ($f) => $f->getName(), $this->extension()->getFunctions());

        self::assertSame(['wsc_walkeros_globals'], $names);
    }

    public function testPageGetsTheGlobals(): void
    {
        self::assertSame(
            '<div hidden data-elbglobals="channel:WEB;language:de_DE;currency:EUR;pagetype:cart"></div>',
            $this->extension()->globals(),
        );
    }

    public function testTaggingOffGivesNothing(): void
    {
        self::assertSame('', $this->extension(enabled: false)->globals());
    }

    public function testChannelSwitchedOffGivesNothing(): void
    {
        self::assertSame('', $this->extension(switch: new TaggingSwitch(true, ['WEB' => false]))->globals());
    }

    public function testContextsThatCannotBeResolvedLeaveTheirKeyOut(): void
    {
        $locale = $this->createStub(LocaleContextInterface::class);
        $locale->method('getLocaleCode')->willThrowException(new LocaleNotFoundException());
        $currency = $this->createStub(CurrencyContextInterface::class);
        $currency->method('getCurrencyCode')->willThrowException(new CurrencyNotFoundException());

        self::assertSame(
            '<div hidden data-elbglobals="channel:WEB;pagetype:cart"></div>',
            $this->extension(locale: $locale, currency: $currency)->globals(),
        );
    }

    public function testMissingChannelFollowsTheMainSwitch(): void
    {
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willThrowException(new ChannelNotFoundException());

        self::assertStringContainsString('pagetype:cart', $this->extension(channelContext: $channelContext)->globals());
        self::assertSame('', $this->extension(channelContext: $channelContext, enabled: false)->globals());
    }

    public function testPagesWithPersonalContentGetNothing(): void
    {
        self::assertSame('', $this->extension(route: 'sylius_shop_password_reset')->globals());
        self::assertSame('', $this->extension(route: 'sylius_shop_account_dashboard')->globals());
    }

    private function extension(
        string $route = 'sylius_shop_cart_summary',
        bool $enabled = true,
        ?TaggingSwitch $switch = null,
        ?ChannelContextInterface $channelContext = null,
        ?LocaleContextInterface $locale = null,
        ?CurrencyContextInterface $currency = null,
    ): GlobalsExtension {
        $request = new Request();
        $request->attributes->set('_route', $route);
        $stack = new RequestStack();
        $stack->push($request);

        if (null === $channelContext) {
            $channel = $this->createStub(ChannelInterface::class);
            $channel->method('getCode')->willReturn('WEB');
            $channelContext = $this->createStub(ChannelContextInterface::class);
            $channelContext->method('getChannel')->willReturn($channel);
        }
        if (null === $locale) {
            $locale = $this->createStub(LocaleContextInterface::class);
            $locale->method('getLocaleCode')->willReturn('de_DE');
        }
        if (null === $currency) {
            $currency = $this->createStub(CurrencyContextInterface::class);
            $currency->method('getCurrencyCode')->willReturn('EUR');
        }

        return new GlobalsExtension(
            $switch ?? new TaggingSwitch($enabled, []),
            $channelContext,
            $locale,
            $currency,
            $stack,
            new GlobalsTagger(new AttributeBuilder()),
            new PersonalPages(),
        );
    }
}
