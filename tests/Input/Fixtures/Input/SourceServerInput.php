<?php

namespace OneToMany\RichBundle\Tests\Input\Fixtures\Input;

use OneToMany\RichBundle\Attribute\MapRequestServer;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Tests\Input\Fixtures\Command\InputCommand;
use OneToMany\RichBundle\Tests\Input\Fixtures\Input\Trait\ToCommandTrait;

/**
 * @implements InputInterface<InputCommand>
 */
final readonly class SourceServerInput implements InputInterface
{
    use ToCommandTrait;

    public function __construct(
        #[MapRequestServer]
        public string $request_uri,

        #[MapRequestServer(name: 'SERVER_NAME')]
        public string $serverName,
    ) {
    }
}
