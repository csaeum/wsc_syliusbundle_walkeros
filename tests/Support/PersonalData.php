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

namespace WSC\SyliusWalkerOSBundle\Tests\Support;

/**
 * Invented values, easy to find in an output. They sit on the test order and must never show up in
 * a browser event or in the server event.
 */
final class PersonalData
{
    public const EMAIL = 'zebulon.quarkmann@example.com';
    public const FIRST_NAME = 'Zebulon';
    public const LAST_NAME = 'Quarkmann';
    public const PHONE = '+49 555 0100';
    public const STREET = 'Quarkweg 99';
    public const CITY = 'Quarkhausen';
    public const POSTCODE = 'QH-98765';
    public const COMPANY = 'Quarkmann Spezialfutter';
    public const NOTE = 'Bitte vor der Tuer ablegen';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::EMAIL, self::FIRST_NAME, self::LAST_NAME, self::PHONE, self::STREET, self::CITY, self::POSTCODE, self::COMPANY, self::NOTE];
    }
}
