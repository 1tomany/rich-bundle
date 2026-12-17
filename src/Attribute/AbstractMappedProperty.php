<?php

namespace OneToMany\RichBundle\Attribute;

use OneToMany\RichBundle\Exception\DomainException;
use OneToMany\RichBundle\Exception\RuntimeException;

use function is_callable;
use function trim;

abstract readonly class AbstractMappedProperty
{
    /**
     * @param ?non-empty-string $name
     * @param string|list<non-empty-string>|callable|null $callback
     *
     * @throws RuntimeException when the callback is not callable
     */
    public function __construct(
        public ?string $name = null,
        public bool $trim = true,
        public bool $nullify = false,
        public mixed $callback = null,
    ) {
        if (null !== $callback && !is_callable($callback)) {
            throw new RuntimeException('The callback parameter is not callable: ensure it references a closure, function, or static class method.');
        }
    }

    /**
     * @return non-empty-string
     *
     * @throws DomainException when the name is null and the property is empty
     */
    public function getName(string $property): string
    {
        if (null !== $this->name) {
            return $this->name;
        }

        if ('' === $property = trim($property)) {
            throw new DomainException('The property cannot be empty when the name is null.');
        }

        return $property;
    }
}
