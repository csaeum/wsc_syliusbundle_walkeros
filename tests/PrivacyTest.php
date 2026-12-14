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

namespace WSC\SyliusWalkerOSBundle\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Server\OrderContext;
use WSC\SyliusWalkerOSBundle\Server\ServerEventBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;
use WSC\SyliusWalkerOSBundle\Tests\Support\PersonalData;

/**
 * Data protection check (issue 7): an order that carries e-mail, names, address, phone, company and
 * a note must leak none of it into a checkout tag or into the server event, with every consent.
 */
final class PrivacyTest extends TestCase
{
    use BuildsOrder;

    public function testNoCheckoutTagCarriesPersonalData(): void
    {
        $tagger = new CheckoutTagger(new AttributeBuilder(), 'SO-');
        $order = $this->paidOrder();

        $output = [
            $tagger->forRoute('sylius_shop_checkout_address', $order),
            $tagger->forRoute('sylius_shop_checkout_select_payment', $order),
            $tagger->forRoute('sylius_shop_checkout_complete', $order),
            $tagger->orderComplete($order),
            $tagger->cartView($order),
        ];

        foreach ($output as $html) {
            self::assertNotSame('', $html);
            $this->assertNothingPersonal($html);
        }
    }

    #[DataProvider('consents')]
    public function testServerEventCarriesNoPersonalDataWithAnyConsent(bool $analytics, bool $marketing): void
    {
        $builder = new ServerEventBuilder(new CheckoutTagger(new AttributeBuilder(), 'SO-'));
        $context = new OrderContext(42, $analytics, $marketing, 'dev123', 'fb.1.1.2', 'fb.1.1.3', 'epik1', 100, null, 'Mozilla/5.0 Test');

        $event = $builder->build($this->paidOrder(), $context, ['meta_server' => true, 'pinterest_server' => true], 1700000000);

        $this->assertNothingPersonal((string) json_encode($event, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{0: bool, 1: bool}>
     */
    public static function consents(): iterable
    {
        yield 'analytics' => [true, false];
        yield 'marketing' => [false, true];
        yield 'both' => [true, true];
        yield 'none' => [false, false];
    }

    private function assertNothingPersonal(string $output): void
    {
        foreach (PersonalData::all() as $value) {
            self::assertStringNotContainsStringIgnoringCase($value, $output, \sprintf('"%s" must not appear in the output', $value));
        }
    }
}
