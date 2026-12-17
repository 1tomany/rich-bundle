<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Type;

use function array_filter;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_numeric;
use function is_string;
use function preg_match;
use function sprintf;
use function trim;

/**
 * @phpstan-type Earth list{
 *   0: numeric-string,
 *   1: numeric-string,
 *   2: numeric-string,
 * }
 */
final class EarthType extends Type
{
    public const string NAME = 'earth';

    /**
     * @return 'earth'
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @see Doctrine\DBAL\Types\Type
     *
     * @return 'earth'
     */
    #[\Override]
    public function getSQLDeclaration(
        array $column,
        AbstractPlatform $platform,
    ): string {
        return 'earth';
    }

    /**
     * @see Doctrine\DBAL\Types\Type
     *
     * @return ?Earth
     *
     * @throws ConversionException when the value is not a string of exactly three numeric elements
     */
    #[\Override]
    public function convertToPHPValue(
        mixed $value,
        AbstractPlatform $platform,
    ): ?array {
        if (null === $value) {
            return null;
        }

        // Example: (-631765.752065, -5310503.3232811, 3475694.6822414)
        if (is_string($value) && 1 === preg_match('/^\((\S+), (\S+), (\S+)\)$/', trim($value), $matches)) {
            if (is_numeric($matches[1]) && is_numeric($matches[2]) && is_numeric($matches[3])) {
                return [$matches[1], $matches[2], $matches[3]];
            }
        }

        throw new ConversionException(sprintf('Type "%s" requires a string of exactly three numeric elements formatted as "(x, y, z)".', $this->getName()));
    }

    /**
     * @see Doctrine\DBAL\Types\Type
     *
     * @throws ConversionException when the value is not an array of exactly three numeric elements
     */
    #[\Override]
    public function convertToDatabaseValue(
        mixed $value,
        AbstractPlatform $platform,
    ): ?string {
        if (null === $value) {
            return null;
        }

        $points = is_array($value) ? array_filter($value, 'is_numeric') : [];

        if (!is_array($value) || 3 !== count($value) || 3 !== count($points)) {
            throw new ConversionException(sprintf('Type "%s" requires a list of exactly three numeric elements.', $this->getName()));
        }

        return sprintf('(%s)', implode(', ', array_values($points)));
    }
}
