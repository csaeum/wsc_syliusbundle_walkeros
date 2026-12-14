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

namespace WSC\SyliusWalkerOSBundle\Tests\Handover;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use WSC\SyliusWalkerOSBundle\Handover\TokenVerifier;

final class TokenVerifierTest extends TestCase
{
    private const SECRET = 'test-secret-not-real';
    private const NOW = 1_800_000_000;

    public function testValidTokenWithConsentCarriesTheDeviceId(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => true, 'marketing' => false], 'ids' => ['walkeros' => 'AbC123xyZ9']]));

        self::assertNotNull($token);
        self::assertTrue($token->analytics);
        self::assertFalse($token->marketing);
        self::assertTrue($token->allowsTracking());
        self::assertSame('AbC123xyZ9', $token->deviceId);
        self::assertSame(self::NOW + 120, $token->expiresAt);
    }

    public function testMarketingAloneAllowsTracking(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => false, 'marketing' => true], 'ids' => ['walkeros' => 'AbC123xyZ9']]));

        self::assertNotNull($token);
        self::assertTrue($token->allowsTracking());
        self::assertSame('AbC123xyZ9', $token->deviceId);
    }

    public function testWithoutConsentTheDeviceIdIsNeverTakenOver(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => false, 'marketing' => false], 'ids' => ['walkeros' => 'AbC123xyZ9']]));

        self::assertNotNull($token);
        self::assertFalse($token->allowsTracking());
        self::assertNull($token->deviceId);
    }

    public function testConsentWithoutIdsIsValid(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => true, 'marketing' => true]]));

        self::assertNotNull($token);
        self::assertNull($token->deviceId);
    }

    #[DataProvider('badDeviceIds')]
    public function testDeviceIdInAWrongShapeIsDropped(mixed $id): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => true, 'marketing' => true], 'ids' => ['walkeros' => $id]]));

        self::assertNotNull($token);
        self::assertNull($token->deviceId);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badDeviceIds(): iterable
    {
        yield 'too short' => ['abc'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'bad characters' => ['abc def 123'];
        yield 'markup' => ['<script>alert(1)'];
        yield 'number' => [12345678];
        yield 'array' => [['x']];
    }

    public function testTamperedBodyIsRejected(): void
    {
        $valid = $this->token(['consent' => ['analytics' => false, 'marketing' => false]]);
        [, $signature] = explode('.', $valid);
        $forged = $this->encode(json_encode(['v' => 1, 'exp' => self::NOW + 120, 'consent' => ['analytics' => true, 'marketing' => true]], \JSON_THROW_ON_ERROR)) . '.' . $signature;

        self::assertNull($this->verifier()->verify($forged));
    }

    public function testWrongKeyIsRejected(): void
    {
        $token = $this->token(['consent' => ['analytics' => true, 'marketing' => true]], 'other-secret');

        self::assertNull($this->verifier()->verify($token));
    }

    public function testExpiredTokenIsRejectedBeyondTheClockSkew(): void
    {
        $token = $this->token(['consent' => ['analytics' => true, 'marketing' => true], 'exp' => self::NOW - 31]);

        self::assertNull($this->verifier()->verify($token));
    }

    public function testTokenJustExpiredIsAcceptedWithinTheClockSkew(): void
    {
        $token = $this->token(['consent' => ['analytics' => true, 'marketing' => true], 'exp' => self::NOW - 30]);

        self::assertNotNull($this->verifier()->verify($token));
    }

    public function testUnknownVersionIsRejectedNotGuessed(): void
    {
        self::assertNull($this->verifier()->verify($this->token(['v' => 2, 'consent' => ['analytics' => true, 'marketing' => true]])));
        self::assertNull($this->verifier()->verify($this->token(['v' => '1', 'consent' => ['analytics' => true, 'marketing' => true]])));
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => true, 'marketing' => false, 'future' => true], 'extra' => ['x' => 1]]));

        self::assertNotNull($token);
    }

    public function testConsentMustBeExactlyTrue(): void
    {
        $token = $this->verifier()->verify($this->token(['consent' => ['analytics' => 'yes', 'marketing' => 1]]));

        self::assertNotNull($token);
        self::assertFalse($token->allowsTracking());
    }

    public function testMissingConsentIsRejected(): void
    {
        self::assertNull($this->verifier()->verify($this->token(['consent' => null])));
    }

    public function testKeyChangeWithOverlapAcceptsTheOldKey(): void
    {
        $verifier = $this->verifier(['new-secret', self::SECRET]);

        self::assertNotNull($verifier->verify($this->token(['consent' => ['analytics' => true, 'marketing' => true]])));
        self::assertNotNull($verifier->verify($this->token(['consent' => ['analytics' => true, 'marketing' => true]], 'new-secret')));
    }

    public function testNoKeyAtAllNeverAccepts(): void
    {
        self::assertNull($this->verifier([])->verify($this->token(['consent' => ['analytics' => true, 'marketing' => true]])));
    }

    #[DataProvider('garbage')]
    public function testGarbageIsRejected(string $token): void
    {
        self::assertNull($this->verifier()->verify($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbage(): iterable
    {
        yield 'empty' => [''];
        yield 'no dot' => ['abcdef'];
        yield 'three parts' => ['a.b.c'];
        yield 'empty signature' => ['abc.'];
        yield 'empty body' => ['.abc'];
        yield 'padding and plus' => ['ab+/==.cd+/=='];
        yield 'not json' => [self::base64Url('not json') . '.' . self::base64Url('sig')];
    }

    /**
     * @param list<string>|null $secrets
     */
    private function verifier(?array $secrets = null): TokenVerifier
    {
        return new TokenVerifier($secrets ?? [self::SECRET], new MockClock('@' . self::NOW), 30);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function token(array $overrides, string $secret = self::SECRET): string
    {
        $data = array_merge(['v' => 1, 'exp' => self::NOW + 120], $overrides);
        $body = $this->encode(json_encode($data, \JSON_THROW_ON_ERROR));

        return $body . '.' . $this->encode(hash_hmac('sha256', $body, $secret, true));
    }

    private function encode(string $value): string
    {
        return self::base64Url($value);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
