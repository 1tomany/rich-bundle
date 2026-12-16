<?php

namespace OneToMany\RichBundle\Tests\Input\Fixtures\Input;

use OneToMany\RichBundle\Attribute\MapRequestAttribute;
use OneToMany\RichBundle\Attribute\MapRequestCookie;
use OneToMany\RichBundle\Attribute\MapRequestHeader;
use OneToMany\RichBundle\Attribute\MapRequestPayload;
use OneToMany\RichBundle\Attribute\MapRequestQuery;
use OneToMany\RichBundle\Attribute\MapRequestServer;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Tests\Input\Fixtures\Command\InputCommand;
use OneToMany\RichBundle\Tests\Input\Fixtures\Input\Trait\ToCommandTrait;

/**
 * @implements InputInterface<InputCommand>
 */
final readonly class SourceRequestBagInput implements InputInterface
{
    use ToCommandTrait;

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $request
     * @param array<string, mixed> $server
     */
    public function __construct(
        #[MapRequestAttribute(all: true)]
        public array $attributes,

        #[MapRequestCookie(all: true)]
        public array $cookies,

        #[MapRequestHeader(all: true)]
        public array $headers,

        #[MapRequestQuery(all: true)]
        public array $query,

        #[MapRequestPayload(all: true)]
        public array $request,

        #[MapRequestServer(all: true)]
        public array $server,
    ) {
    }
}
