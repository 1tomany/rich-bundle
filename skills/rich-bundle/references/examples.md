# RICH examples

These examples use an `Account` domain backed by an `App\Entity\Account` Doctrine entity. Adapt the names, constraints, and routes to the application you are working in.

## Command

```php
<?php

namespace App\Domain\Account\Action\Command;

use OneToMany\RichBundle\Contract\Action\CommandInterface;

final readonly class CreateAccountCommand implements CommandInterface
{
    public function __construct(
        public ?int $userId,
        public string $name,
        public string $email,
        public ?string $notes,
        public ?\DateTimeImmutable $founded = null,
        public ?string $ipAddress = null,
    ) {
    }
}
```

## Input

```php
<?php

namespace App\Domain\Account\Action\Input;

use App\Domain\Account\Action\Command\CreateAccountCommand;
use App\Entity\User;
use OneToMany\RichBundle\Attribute\MapCurrentUser;
use OneToMany\RichBundle\Attribute\MapRequestClientIp;
use OneToMany\RichBundle\Attribute\MapRequestPayload;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @implements InputInterface<CreateAccountCommand>
 */
final readonly class CreateAccountInput implements InputInterface
{
    public function __construct(
        #[MapCurrentUser]
        public ?User $user,

        #[MapRequestPayload]
        #[Assert\NotBlank]
        #[Assert\Length(min: 4, max: 128)]
        public ?string $name,

        #[MapRequestPayload]
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 128)]
        public ?string $email,

        #[MapRequestPayload(nullify: true)]
        #[Assert\Length(max: 1024)]
        public ?string $notes = null,

        #[MapRequestPayload(nullify: true)]
        #[Assert\Range(min: '1900-01-01', max: 'today')]
        public ?\DateTimeImmutable $founded = null,

        #[MapRequestClientIp(nullify: true)]
        #[Assert\Ip(version: 'all')]
        public ?string $ipAddress = null,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\InputInterface
     */
    #[\Override]
    public function toCommand(): CommandInterface
    {
        return new CreateAccountCommand($this->user?->getId(), (string) $this->name, (string) $this->email, $this->notes, $this->founded, $this->ipAddress);
    }
}
```

An Input for reading a single record by route parameter:

```php
<?php

namespace App\Domain\Account\Action\Input;

use App\Domain\Account\Action\Command\ReadAccountCommand;
use OneToMany\RichBundle\Attribute\MapRouteParameter;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @implements InputInterface<ReadAccountCommand>
 */
final readonly class ReadAccountInput implements InputInterface
{
    public function __construct(
        #[MapRouteParameter]
        #[Assert\NotBlank]
        #[Assert\Positive]
        public ?int $accountId,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\InputInterface
     */
    #[\Override]
    public function toCommand(): CommandInterface
    {
        return new ReadAccountCommand((int) $this->accountId);
    }
}
```

## Repository contract and implementation

```php
<?php

namespace App\Domain\Account\Contract\Repository;

use App\Entity\Account;

interface AccountRepositoryInterface
{
    public function findOneById(?int $accountId): ?Account;
}
```

```php
<?php

namespace App\Repository;

use App\Domain\Account\Contract\Repository\AccountRepositoryInterface;
use App\Entity\Account;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Account>
 */
class AccountRepository extends ServiceEntityRepository implements AccountRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    /**
     * @see App\Domain\Account\Contract\Repository\AccountRepositoryInterface
     */
    #[\Override]
    public function findOneById(?int $accountId): ?Account
    {
        return $accountId ? $this->find($accountId) : null;
    }
}
```

## Handler

```php
<?php

namespace App\Domain\Account\Action\Handler;

use App\Domain\Account\Action\Command\CreateAccountCommand;
use App\Domain\Account\Action\Handler\Exception\CreatingAccountFailedUserNotFoundException;
use App\Domain\User\Contract\Repository\UserRepositoryInterface;
use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use OneToMany\RichBundle\Action\Result\HandlerResult;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\HandlerInterface;
use OneToMany\RichBundle\Contract\Action\ResultInterface;

/**
 * @implements HandlerInterface<CreateAccountCommand, ResultInterface<Account>>
 */
final readonly class CreateAccountHandler implements HandlerInterface
{
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\HandlerInterface
     */
    #[\Override]
    public function handle(CommandInterface $command): ResultInterface
    {
        $account = new Account(
            $command->name,
            $command->email,
            $command->notes,
            $command->founded,
            $command->ipAddress,
        );

        if (null !== $command->userId) {
            $user = $this->userRepository->findOneById(...[
                'userId' => $command->userId,
            ]);

            if (null === $user) {
                throw new CreatingAccountFailedUserNotFoundException($command->userId);
            }

            $account->setAuthor($user);
        }

        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return HandlerResult::created($account);
    }
}
```

```php
<?php

namespace App\Domain\Account\Action\Handler;

use App\Domain\Account\Action\Command\ReadAccountCommand;
use App\Domain\Account\Action\Handler\Exception\AccountNotFoundException;
use App\Domain\Account\Contract\Repository\AccountRepositoryInterface;
use App\Entity\Account;
use OneToMany\RichBundle\Action\Result\HandlerResult;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\HandlerInterface;
use OneToMany\RichBundle\Contract\Action\ResultInterface;

/**
 * @implements HandlerInterface<ReadAccountCommand, ResultInterface<Account>>
 */
final readonly class ReadAccountHandler implements HandlerInterface
{
    public function __construct(
        private AccountRepositoryInterface $accountRepository,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\HandlerInterface
     */
    #[\Override]
    public function handle(CommandInterface $command): ResultInterface
    {
        $account = $this->accountRepository->findOneById(...[
            'accountId' => $command->accountId,
        ]);

        if (null === $account) {
            throw new AccountNotFoundException($command->accountId);
        }

        return HandlerResult::ok($account);
    }
}
```

## Handler exception

```php
<?php

namespace App\Domain\Account\Action\Handler\Exception;

use App\Domain\Account\Exception\DomainException;
use OneToMany\RichBundle\Attribute\HasUserMessage;

use function sprintf;

#[HasUserMessage]
final class AccountNotFoundException extends DomainException
{
    public function __construct(
        int $accountId,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(sprintf('Account #%d could not be found.', $accountId), 404, $previous);
    }
}
```

## API controller

```php
<?php

namespace App\Domain\Account\Framework\Controller\API;

use App\Domain\Account\Action\Handler\CreateAccountHandler;
use App\Domain\Account\Action\Input\CreateAccountInput;
use App\Entity\Account;
use OneToMany\RichBundle\Contract\Action\ResultInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class CreateAccountController
{
    public function __construct(
        private CreateAccountHandler $createAccountHandler,
    ) {
    }

    /**
     * @return ResultInterface<Account>
     */
    #[Route('/api/accounts', name: 'api_accounts_create', methods: ['POST'])]
    public function __invoke(
        CreateAccountInput $createAccountInput,
    ): ResultInterface
    {
        $result = $this->createAccountHandler->handle(...[
            'command' => $createAccountInput->toCommand(),
        ]);

        return $result->withGroups(['read']);
    }
}
```

## Console command

```php
<?php

namespace App\Domain\Account\Framework\Command;

use App\Domain\Account\Action\Handler\ReadAccountHandler;
use App\Domain\Account\Action\Input\ReadAccountInput;
use OneToMany\RichBundle\Bridge\Symfony\Console\Output\ResultRenderer;
use OneToMany\RichBundle\Contract\Input\InputParserInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:read-account',
    description: 'Displays account details',
)]
final readonly class ReadAccountCommand
{
    public function __construct(
        private ReadAccountHandler $readAccountHandler,
        private ResultRenderer $resultRenderer,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[MapInput] ReadAccountInput $readAccountInput,
    ): int {
        $io->title('Read Account');

        $result = $this->readAccountHandler->handle(...[
            'command' => $readAccountInput->toCommand(),
        ]);

        $this->resultRenderer->render($io, $result());

        return Command::SUCCESS;
    }
}
```

## Event

```php
<?php

namespace App\Domain\Account\Action\Event;

final readonly class AccountCreatedEvent
{
    public function __construct(
        public int $accountId,
    ) {
    }
}
```
