<?php

namespace OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Type;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_array;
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
     */
    #[\Override]
    public function convertToPHPValue(
        mixed $value,
        AbstractPlatform $platform,
    ): ?array {
        $value = is_string($value) ? trim($value) : '';

        // Example: (-631765.752065, -5310503.3232811, 3475694.6822414)
        if (1 === preg_match('/^\((\S+)\, (\S+)\, (\S+)\)$/', $value)) {
            /** @var Earth $earthPoint */
            $earthPoint = array_map('trim', explode(',', trim($value, '()')));
        }

        return $earthPoint ?? null;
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
        if (!is_array($value)) {
            return null;
        }

        $points = array_filter($value, 'is_numeric');

        if (3 !== count($points)) {
            throw new ConversionException(sprintf('Type "%s" requires a list of exactly three numeric elements.', $this->getName()));
        }

        return sprintf('(%s)', implode(', ', array_values($points)));
    }
}
