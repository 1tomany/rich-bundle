<?php

namespace OneToMany\RichBundle\Bridge\Symfony\Console\Output;

use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

use function array_filter;
use function array_keys;
use function array_map;
use function is_array;
use function is_null;
use function is_scalar;
use function sprintf;
use function Symfony\Component\String\u;

final readonly class ResultRenderer
{
    public function __construct(
        private NormalizerInterface $normalizer,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws LogicException when the object did not normalize to an array
     */
    public function render(
        OutputInterface $output,
        object $object,
        array $context = [],
    ): void {
        if (!is_array($context[AbstractNormalizer::GROUPS] ?? null)) {
            $context[AbstractNormalizer::GROUPS] = ['read', 'read:console'];
        }

        $record = $this->normalizer->normalize($object, null, $context);

        if (!is_array($record)) {
            throw new LogicException(sprintf('The object "%s" did not normalize to an array.', $object::class));
        }

        $record = array_filter($record, static function (mixed $v): bool {
            return is_null($v) || is_scalar($v) || $v instanceof \Stringable;
        });

        $this->table($output, new \ReflectionClass($object)->getShortName(), $record);
    }

    /**
     * @param array<array-key, mixed> $record
     */
    public function table(
        OutputInterface $output,
        string $title,
        array $record,
    ): void {
        $headers = array_map(static function (string $header): string {
            return u((string) $header)->pascal()->trim()->toString();
        }, array_keys($record));

        $table = new Table($output)
            ->setHorizontal(true)
            ->setHeaderTitle($title)
            ->setHeaders($headers)
            ->setRows([$record]);

        $table->render();
    }
}
