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

namespace WSC\SyliusWalkerOSBundle\Tagging;

/**
 * Builds walkerOS attributes (data-elb, data-elb-ENTITY, data-elbaction). Values are protected
 * twice: first for the walkerOS syntax (";", "'" and "\" get a backslash), then for HTML. Same
 * rules as the Sulu bundle. Invalid names raise an InvalidArgumentException.
 */
final class AttributeBuilder
{
    private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]*$/';
    private const ACTION_PATTERN = '/^(?:load|click|impression|visible|hover|submit)(?::[A-Za-z][A-Za-z0-9_-]*)?$/';

    /**
     * @param array<string, mixed> $data
     */
    public function entity(string $entity, array $data = [], ?string $action = null): string
    {
        $this->assertName($entity, 'entity');

        $attributes = ['data-elb' => $entity];
        $encoded = $this->encodePairs($data);
        if ('' !== $encoded) {
            $attributes['data-elb-' . $entity] = $encoded;
        }
        if (null !== $action) {
            if (1 !== preg_match(self::ACTION_PATTERN, $action)) {
                throw new \InvalidArgumentException(\sprintf('Invalid walkerOS action "%s".', $action));
            }
            $attributes['data-elbaction'] = $action;
        }

        $html = [];
        foreach ($attributes as $name => $value) {
            $html[] = \sprintf('%s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
        }

        return implode(' ', $html);
    }

    /**
     * The attribute data-elbglobals: key/value pairs that walker.js adds to every event of the page.
     * Empty when no pair is left (null values are skipped).
     *
     * @param array<string, mixed> $data
     */
    public function globals(array $data): string
    {
        $encoded = $this->encodePairs($data);
        if ('' === $encoded) {
            return '';
        }

        return \sprintf('data-elbglobals="%s"', htmlspecialchars($encoded, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encodePairs(array $data): string
    {
        $pairs = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $this->assertName($key, 'key');
            if (null === $value) {
                continue;
            }
            $pairs[] = $key . ':' . $this->encodeValue($value);
        }

        return implode(';', $pairs);
    }

    private function encodeValue(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (\is_int($value)) {
            return (string) $value;
        }
        if (\is_float($value)) {
            if (!is_finite($value)) {
                throw new \InvalidArgumentException('Value must be a finite number.');
            }

            // Locale-independent, decimal point, no thousands separator
            return rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Unsupported value type "%s".', get_debug_type($value)));
        }

        // Line breaks and control characters would break the attribute and the key:value syntax
        $value = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);

        return strtr($value, ['\\' => '\\\\', ';' => '\;', "'" => "\\'"]);
    }

    private function assertName(string $name, string $what): void
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(\sprintf('Invalid walkerOS %s "%s".', $what, $name));
        }
    }
}
