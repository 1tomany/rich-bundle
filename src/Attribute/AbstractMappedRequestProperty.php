<?php

namespace OneToMany\RichBundle\Attribute;

abstract readonly class AbstractMappedRequestProperty extends AbstractMappedProperty
{
    /**
     * @param ?non-empty-string $name
     * @param string|list<non-empty-string>|callable|null $callback
     * @param bool $all when true, the entire request bag is mapped to the property and the property must be an array
     */
    public function __construct(
        ?string $name = null,
        bool $trim = true,
        bool $nullify = false,
        mixed $callback = null,
        public bool $all = false,
    ) {
        parent::__construct($name, $trim, $nullify, $callback);
    }
}
