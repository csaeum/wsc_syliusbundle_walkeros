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

namespace WSC\SyliusWalkerOSBundle\Cart;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Cart actions (product add, product remove) that wait for the next full page. Sylius changes the
 * cart on the server (the add form redirects to the cart page, removing a line is a live action
 * without a page change), so the browser can only hear about it with the next page that is rendered.
 * The queue lives in the session, holds only product fields (no personal data), is capped and drops
 * entries that got too old to be worth reporting.
 */
class PendingEvents
{
    public const SESSION_KEY = 'wsc_walkeros.pending';
    public const ACTIONS = ['add', 'remove', 'login', 'signup', 'data'];
    private const MAX_ENTRIES = 20;
    private const MAX_AGE = 1800;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $product the product, or the data of an account event
     */
    public function add(string $action, array $product): void
    {
        $session = $this->session();
        if (null === $session || !\in_array($action, self::ACTIONS, true)) {
            return;
        }

        $queue = $this->read($session);
        $queue[] = ['action' => $action, 'product' => $product, 'at' => $this->clock->now()->getTimestamp()];
        $session->set(self::SESSION_KEY, \array_slice($queue, -self::MAX_ENTRIES));
    }

    /**
     * Everything that is waiting and still fresh. The queue is empty afterwards.
     *
     * @return list<array{action: string, product: array<string, mixed>}>
     */
    public function take(): array
    {
        $session = $this->session();
        if (null === $session || !$session->has(self::SESSION_KEY)) {
            return [];
        }

        $queue = $this->read($session);
        $session->remove(self::SESSION_KEY);

        $oldest = $this->clock->now()->getTimestamp() - self::MAX_AGE;
        $events = [];
        foreach ($queue as $entry) {
            if ($entry['at'] >= $oldest) {
                $events[] = ['action' => $entry['action'], 'product' => $entry['product']];
            }
        }

        return $events;
    }

    /**
     * @return list<array{action: string, product: array<string, mixed>, at: int}>
     */
    private function read(SessionInterface $session): array
    {
        $data = $session->get(self::SESSION_KEY, []);
        if (!\is_array($data)) {
            return [];
        }

        $queue = [];
        foreach ($data as $entry) {
            if (
                \is_array($entry)
                && \is_string($entry['action'] ?? null)
                && \in_array($entry['action'], self::ACTIONS, true)
                && \is_array($entry['product'] ?? null)
                && \is_int($entry['at'] ?? null)
            ) {
                $queue[] = ['action' => $entry['action'], 'product' => $entry['product'], 'at' => $entry['at']];
            }
        }

        return $queue;
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasSession()) {
            return null;
        }

        return $request->getSession();
    }
}
