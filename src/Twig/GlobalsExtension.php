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

namespace WSC\SyliusWalkerOSBundle\Twig;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Currency\Context\CurrencyContextInterface;
use Sylius\Component\Currency\Context\CurrencyNotFoundException;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Context\LocaleNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SyliusWalkerOSBundle\Tagging\GlobalsTagger;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * wsc_walkeros_globals(): the element with data-elbglobals for the current page (channel, language,
 * currency, page type). Empty when the tagging is off for the channel or on pages with personal
 * content (see PersonalPages). A context that cannot be
 * resolved (no channel, no locale, no currency) leaves its key out instead of failing the page.
 */
final class GlobalsExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly CurrencyContextInterface $currencyContext,
        private readonly RequestStack $requestStack,
        private readonly GlobalsTagger $tagger,
        private readonly PersonalPages $personalPages,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_walkeros_globals', $this->globals(...), ['is_safe' => ['html']]),
        ];
    }

    public function globals(): string
    {
        try {
            $channel = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $channel = null;
        }
        if (!$this->switch->isEnabled($channel)) {
            return '';
        }

        try {
            $language = $this->localeContext->getLocaleCode();
        } catch (LocaleNotFoundException) {
            $language = null;
        }
        try {
            $currency = $this->currencyContext->getCurrencyCode();
        } catch (CurrencyNotFoundException) {
            $currency = null;
        }
        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
        $route = \is_string($route) ? $route : null;
        if ($this->personalPages->matches($route)) {
            return '';
        }

        return $this->tagger->forPage($route, $channel, $language, $currency);
    }
}
