---
name: rich-bundle
description: Builds and changes RICH (Request, Input, Command, Handler) domains in Symfony applications that use the 1tomany/rich-bundle package. Use when asked to explain the RICH architecture, create or scaffold a domain, or write or modify Input, Command, Handler, controller, console command, or domain exception classes.
license: MIT
---

# RICH Bundle

RICH stands for Request, Input, Command, Handler. Every action a user can take gets its own small, single-purpose classes, named after the action: `CreateAccountInput`, `CreateAccountCommand`, `CreateAccountHandler`. The `1tomany/rich-bundle` package provides the contracts, the request mapping, error handling, and a maker command. It requires PHP 8.5 and Symfony 7.4 or 8.2+.

Before you change anything, read one or two existing domains in `src/Domain/` and match their style exactly. Use the rules below where the app has no existing convention.

## Request flow

1. A **controller** or **console command** receives the request.
2. An **Input** object is built from the request and validated.
    - Controllers type-hint the Input class as an argument. The bundle's value resolver maps the request, denormalizes it, and validates it automatically.
    - Console commands construct the Input object directly and call `InputParserInterface::validate()`.
3. `Input::toCommand()` returns an immutable **Command** object.
4. A **Handler** runs the business logic for that Command and returns a **Result** (`HandlerResult`), which usually wraps an entity.
5. The controller returns the Result, and the bundle serializes it into the response. A console command renders it instead, usually as a table.

## Domain layout

Code is grouped by domain. Each domain lives in `src/Domain/{Domain}/`:

```
src/Domain/Account/
  Action/
    Command/      CreateAccountCommand.php, ReadAccountCommand.php
    Event/        AccountCreated.php
    Handler/      CreateAccountHandler.php, ReadAccountHandler.php
      Exception/  One exception class per failure, e.g. AccountNotFoundException.php
    Input/        CreateAccountInput.php, ReadAccountInput.php
  Contract/
    Enum/         Enums and value objects shared with other domains
    Exception/    ExceptionInterface.php
    Repository/   AccountRepositoryInterface.php
  Exception/      DomainException.php, RuntimeException.php
  Framework/
    Command/      Console commands, e.g. ReadAccountCommand.php
    Controller/
      API/        JSON/XML controllers
      Web/        HTML controllers
```

Doctrine entities stay in `src/Entity/` and repositories stay in `src/Repository/`. Each repository implements the interface in its domain's `Contract/Repository/`, and handlers type-hint that interface, not the concrete repository.

`Action\Command\ReadAccountCommand` (the RICH command) and `Framework\Command\ReadAccountCommand` (the console command) share a short name. When one file needs both, alias one of them in its `use` statement.

## Create a domain

To create a domain, or to add missing files to one, run the maker command. Don't create the directories by hand:

```shell
php bin/console make:rich-domain Account
```

- It requires `symfony/maker-bundle`.
- It never overwrites existing files, so it is safe to run again.
- `--no-create-actions` skips the Create/Read Input, Command, and Handler classes, the `{Domain}Created` event, and the console command.
- `--no-create-repository` skips the repository interface.

The generated handlers throw the domain's `RuntimeException('Not implemented!')`, and the generated console command only prints a warning. Replace both with real code.

For other actions (update, delete, list, and so on), write the Input, Command, and Handler classes by hand in the same directories, following the rules below.

## Rules for each class

Full examples of every class type are in [references/examples.md](references/examples.md).

### Command (`Action/Command/{Action}Command.php`)

- `final readonly class`, implements `OneToMany\RichBundle\Contract\Action\CommandInterface`.
- Uses public promoted constructor properties only, with no methods or logic.
- Properties are scalars, arrays, enums, `\DateTimeImmutable`, or simple value objects. Refer to entities by ID (`int $accountId`), never by the entity object. A Command must be serializable so it can go on a message queue later.

### Input (`Action/Input/{Action}Input.php`)

- `final readonly class`, implements `OneToMany\RichBundle\Contract\Action\InputInterface`, with a `@implements InputInterface<{Action}Command>` docblock.
- Uses public promoted constructor properties. Each one has a source attribute that says where the value comes from, plus Symfony Validator constraints (`use Symfony\Component\Validator\Constraints as Assert;`).
- Make every request-sourced property nullable (`?string`, `?int`) and enforce required values with `#[Assert\NotBlank]` or `#[Assert\NotNull]`. Missing or empty values then become 400 validation errors instead of type errors.
- `toCommand()` has `#[\Override]` and a `@see` docblock. It casts the values into the Command's constructor, e.g. `(string) $this->name`.
- No services or dependencies; only plain PHP logic.
- A property with no source attribute is read from the request body (`#[MapRequestPayload]`).
- After mapping, a property that is still unset and has no default fails validation. Give optional properties a default, or mark them `#[MapNothing]` and give them a default.

The source attributes are `#[MapRequestPayload]`, `#[MapRequestQuery]`, `#[MapRouteParameter]`, `#[MapCurrentUser]`, `#[MapRequestFile]`, and others. Their arguments are `name`, `trim`, `nullify`, `callback`, and `all`.

Before you write or change an Input class, read these sections of the bundle's README, which document every source attribute, its arguments, and how mapping and validation work:

- `#### Property sources`
- `#### Additional property source arguments`
- `#### Input denormalization`
- `#### Input validation`

In an application, the README is at `vendor/1tomany/rich-bundle/README.md`, relative to the project root. It matches the installed version of the bundle, so prefer it. In the bundle's own repository, it is `README.md` at the root. If neither file exists, read https://github.com/1tomany/rich-bundle/blob/master/README.md.

### Handler (`Action/Handler/{Action}Handler.php`)

- `final readonly class`, implements `OneToMany\RichBundle\Contract\Action\HandlerInterface`, with a `@implements HandlerInterface<{Action}Command, ResultInterface<{Entity}>>` docblock.
- `handle(CommandInterface $command): ResultInterface` has `#[\Override]` and a `@see` docblock.
- Dependencies are injected through the constructor: repository interfaces, `EntityManagerInterface`, the message bus, and so on.
- Keep handlers stateless and unaware of their context: never use the `Request`, session, cookies, or security token. Load entities again by the IDs in the Command, even when the caller already has them loaded, so the handler works the same from a controller, a console command, or a queue worker.
- Return `OneToMany\RichBundle\Action\Result\HandlerResult::ok($entity)` (200) or `HandlerResult::created($entity)` (201). For other statuses, chain `->withStatus($status)`.
- If a nullable Command property has a value that can't be resolved (for example, an ID with no matching row), throw an exception. Don't silently ignore it.

### Domain exceptions (`Action/Handler/Exception/{Reason}Exception.php`)

- Create one specifically named `final class` per failure, e.g. `AccountNotFoundForUpdatingException`.
- Extend the domain's `Exception\DomainException` for 4xx failures, or `Exception\RuntimeException` for 5xx failures. Both implement the domain's `Contract\Exception\ExceptionInterface`.
- Build a fixed message in the constructor with `sprintf()`. Pass an HTTP status code as the exception code, e.g. `404`, and accept a `?\Throwable $previous = null`.
- Add `#[OneToMany\RichBundle\Attribute\HasUserMessage]` if the message is safe to show to API clients. Without it, the client sees "An unexpected error occurred." unless the exception is an HTTP exception or has Symfony's `#[WithHttpStatus]`.
- If the exception code is not a valid HTTP status code, the response status is 500.

### Controller (`Framework/Controller/API/{Action}Controller.php`)

- `#[AsController] final readonly class` with a single `__invoke()` method and a `#[Route]` attribute, matching the app's routing style.
- Inject the Handler and type-hint the Input as an `__invoke()` argument. The bundle maps and validates it before your code runs.
- Return the `ResultInterface` from the handler, and set serialization groups with `->withGroups(['read'])`. The bundle serializes any returned `ResultInterface` into the response format the client negotiated (JSON or XML by default).
- Don't catch domain exceptions to build error responses. The bundle turns exceptions into error responses for routes under `/api`.

### Console command (`Framework/Command/{Action}Command.php`)

- An invokable `#[AsCommand] final readonly class` whose `__invoke()` uses `#[Argument]`/`#[Option]` parameters.
- Construct the Input from the arguments, then call `InputParserInterface::validate($input)`. Catch `ValidationFailedException` and print `new ConsoleError($e->getViolations())->getMessage()`.
- Call the handler with `$input->toCommand()` and render the result with `OneToMany\RichBundle\Bridge\Symfony\Console\Output\ResultRenderer`. The bundle registers `ResultRenderer` as a service when the Symfony Console component is installed, so inject it into the command. It normalizes with the `read` and `read:console` groups unless you pass others.

### Events (`Action/Event/{Domain}{PastTenseVerb}.php`)

- `final readonly class` with promoted public properties that carry IDs, not entities.

## Doctrine entities

You may create or change entities in `src/Entity/`. Match the style of the existing entities, which usually means:

- `@var`, `@param`, and `@return` PHPDoc types on properties and methods.
- Nullable string setters that store `null` instead of empty strings, e.g. `$this->notes = ($notes = trim((string) $notes)) ? $notes : null;`.
- Symfony Serializer `#[Groups]` (e.g. `read`, `read:console`) and `#[Ignore]` attributes on properties.

Create a Doctrine repository only when a handler needs one. When you do, implement the domain's repository interface and mark each implemented method with `#[\Override]`.

## Other bundle features

Configuration, the PostgreSQL connection timezone (UTC by default), the Doctrine `earth`/`inet` types and DQL functions, Symfony Form integration, `LockTrait`, and `FailureHandlerTrait` are described in [references/bundle-features.md](references/bundle-features.md).

## Checklist before finishing

- Every new class is `final readonly`, except exceptions, which are `final`, and Doctrine entities.
- Inputs, Handlers, and Results carry their `@implements` generics, and overridden methods have `#[\Override]`.
- Commands contain no entities or services.
- Handlers (generally) don't touch the HTTP request or security context, but exceptions thrown by handlers should use standard HTTP 4xx and 5xx error codes.
- Run the project's static analysis, coding standards fixer, and tests if they exist (e.g. `composer stan`, `composer fix`, `composer test`, or `vendor/bin/phpstan`).
