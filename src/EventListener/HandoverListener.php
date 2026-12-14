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

namespace WSC\SyliusWalkerOSBundle\EventListener;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use WSC\SyliusWalkerOSBundle\Handover\HandoverCookies;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\TokenVerifier;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * Takes the handover token (?wsc_t=…) from the Sulu website: verifies it, keeps consent and
 * device id in the session and redirects to the same URL without the token, so it never ends
 * up in the browser history, a bookmark or a Referer. The redirect also sets the cookies the
 * loader script reads (consent state, device id, see HandoverCookies). An invalid token is dropped the same
 * way and changes nothing (the visitor carries on without consent).
 *
 * Only runs for GET requests of the storefront when the tagging is on for the channel.
 */
final class HandoverListener
{
    public function __construct(
        private readonly TokenVerifier $verifier,
        private readonly HandoverStore $store,
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly string $tokenParameter,
        private readonly ClockInterface $clock,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->isMethod('GET') || !$request->query->has($this->tokenParameter)) {
            return;
        }
        if (!$this->switch->isEnabled($this->channelCode())) {
            return;
        }

        $response = new RedirectResponse($this->urlWithoutToken($request), 302);

        $token = $request->query->all()[$this->tokenParameter] ?? null;
        $verified = \is_string($token) ? $this->verifier->verify($token) : null;
        if (null !== $verified) {
            $this->store->save($verified);
            foreach (HandoverCookies::for($verified, $request->isSecure(), $this->clock->now()->getTimestamp()) as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $event->setResponse($response);
    }

    private function channelCode(): ?string
    {
        try {
            return $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            return null;
        }
    }

    /**
     * Relative URL (path and remaining query) so the redirect can never leave the shop.
     */
    private function urlWithoutToken(Request $request): string
    {
        $query = $request->query->all();
        unset($query[$this->tokenParameter]);

        $path = '/' . ltrim($request->getBaseUrl() . $request->getPathInfo(), '/');
        // "//host" would be read as another host by the browser
        $path = (string) preg_replace('#^/{2,}#', '/', $path);

        return [] === $query ? $path : $path . '?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
    }
}
