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

namespace WSC\SyliusWalkerOSBundle\Account;

use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

/**
 * The markers for the account events "user login", "user signup" and "user data": a hidden element that
 * walker.js reads on load. The data never holds plain text of the visitor.
 */
class AccountTagger
{
    public const ACTIONS = ['login', 'signup', 'data'];

    public function __construct(private readonly AttributeBuilder $attributes)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function action(string $action, array $data): string
    {
        if (!\in_array($action, self::ACTIONS, true)) {
            return '';
        }

        return '<div hidden ' . $this->attributes->entity('user', $data, 'load:' . $action) . '></div>';
    }
}
