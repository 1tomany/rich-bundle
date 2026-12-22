# RICH Bundle for Symfony

This bundle makes it easy to incorporate the RICH architecture into your Symfony application. RICH stands for Request, Input, Command, Handler, and its goal is to make backend web application development as easy, straightforward, and futureproof as possible. RICH applications apply the single responsibility principle to each action a user can take with your application which guarantees that it can mutate over time without unintended consequences.

## RICH philosophy

The central philosophy behind a RICH application is to apply to backend engineering what Tailwind CSS did to frontend engineering without introducing the unnecessary complexity of hexagonal architecture, domain driven design, and CQRS.

Tailwind decoupled CSS into atomic components that you can apply as classes to HTML elements. This essentially undoes the Cascading in Cascading Style Sheets, but for good reason: you can safely modify the style of one element without much fear that it will radically alter the layout of your application. This is incredibly powerful for teams of developers: the tenured team member knows that the CSS class `.btn-blue` renders a full width block level button with a red background, but the developer that started last week doesn't, and he accidentally destroyed the styling of the application with his first PR.

RICH applies these sames principles to backend engineering: each input, command, and handler are separate PHP classes that only have a single responsibility. The naming of these classes should describe an action that can be performed in your application. For example, if your application allows users to be created and updated, you would have `CreateUserInput` and `UpdateUserInput` as your input classes, `CreateUserCommand` and `UpdateUserCommand` as your command classes, and you guessed it, `CreateUserHandler` and `UpdateUserHandler` as your handler classes. Like Tailwind, this may seem redundant and a source of code duplication, but the benefits an architecture like this provide far outweigh the negatives.

## RICH structure

**Request** Everything starts with an action taken by an outside actor. The request is content and metadata associated with that action. Almost anything can generate a request: another system that has integrated with your REST API, a user submitting a form, a developer running a console command, or even another domain from within your application.

**Input** Once sent, the request content and metadata is mapped onto an input object and validated. By default, this bundle uses the Symfony Serializer and Validator components, but you're welcome to manually map data and validate it however you see fit.

Input objects can contain some basic logic, but should generally rely on no additional dependencies outside of the standard PHP library.

In this bundle, all input objects must implement the interface defined in `OneToMany\RichBundle\Contract\Action\InputInterface`.

**Command** The input object creates the command object once the request is successfully mapped and validated. A command object is as simple of a class as you can get in PHP. Ideally, it should be `final`, `readonly`, and use constructor promotion to ensure immutability.

A command object is a POPO - Plain Old PHP Object - and should do its best to use scalar primitives (`null`, `bool`, `int`, `float`, and `string`), basic arrays, standard PHP classes, or other value objects.

In other words, a command object would use an `int` - or a simple `Id` value object - to refer to the primary key of a Doctrine entity rather than the entity itself. Command objects should be so simple they can easily be serialized and deserialized so they can used in an asynchronous message queue.

In this bundle, all command objects must implement the interface defined in `OneToMany\RichBundle\Contract\Action\CommandInterface`.

**Handler** Once created, the command object is passed to the handler. For the vast majority of applications, this can (and should) be done manually; using an asynchronous message queue is not necessary. A handler should hydrate the environment it needs without assuming it already exists. It should not be aware of an HTTP request, session data, cookie data, or that an entity it relies on is already being managed by Doctrine.

The handler that runs synchronously today may need to be placed in a message queue tomorrow for a variety of reason and having the foresight to make it stateless today will save you endless headaches tomorrow. This is also why you want your handlers to rehydrate your entity map: an entity that existed when the command was pushed onto an asynchronous queue may not exist when the handler is executed.

Each handler should contain the business logic necessary to handle the command passed to it. Ideally, handlers should be `final` and `readonly` as well to ensure they don't accidentally rely on any previous state to handle a command.

<img src="https://raw.githubusercontent.com/1tomany/rich-bundle/refs/heads/master/assets/architecture.png">

## Getting started

### Install the bundle

Install the bundle using Composer:

```sh
composer require 1tomany/rich-bundle
```

The bundle integrates with the [Symfony Maker Bundle](https://symfony.com/bundles/SymfonyMakerBundle/current/index.html) to generate domains. Install it as well if you haven't already:

```sh
composer require --dev symfony/maker-bundle
```

### Configure the bundle

The bundle works without any configuration. To change the defaults below, create a file named `config/packages/onetomany_rich.yaml`:

```yaml
onetomany_rich:
    doctrine:
        timezone: 'UTC'
    request_listener:
        accept_formats: ['json', 'xml']
        content_type_formats: ['form', 'json']
        serialized_uri_prefix: '/api'
```

- `doctrine.timezone` A Doctrine DBAL middleware sets the timezone of each new PostgreSQL connection to this value by running `SET timezone = 'UTC'`. It can be any valid timezone identifier, like `America/Chicago`. Connections to other databases are not changed. Set the value to `null` to disable the middleware. An invalid timezone throws an exception when the configuration is loaded.
- `request_listener.accept_formats` The formats the server can respond with. A request whose `Accept` header prefers a different format is rejected with a `406 Not Acceptable` response. The first format is used when the client does not prefer any of them.
- `request_listener.content_type_formats` The formats the server can decode. A request whose `Content-Type` header is a different format is rejected with a `415 Unsupported Media Type` response.
- `request_listener.serialized_uri_prefix` The `Accept` and `Content-Type` headers are only checked for requests whose URI starts with this prefix. Exceptions thrown during these requests are also serialized into the response format, and responses include a `Vary: Accept` header. The prefix must start with a forward slash.

Both format options accept a single string or a list of strings. A `ResultInterface` object returned from a controller is always serialized, regardless of the request URI.

#### Doctrine integration

If the [Doctrine Bundle](https://symfony.com/bundles/DoctrineBundle/current/index.html) and the `doctrine/orm` package are installed, the bundle automatically registers the following PostgreSQL types and DQL functions with Doctrine:

- `earth` A DBAL type for the `earth` column type, represented in PHP as a list of three numeric strings. Requires the PostgreSQL `cube` and `earthdistance` extensions.
- `inet` A DBAL type for the `inet` column type, represented in PHP as a string.
- `EARTH_BOX(column, latitude, longitude, size)` A DQL function that compiles to `column <@ earth_box(ll_to_earth(latitude, longitude), size)`.
- `EARTH_DISTANCE(column, latitude, longitude)` A DQL function that compiles to `earth_distance(column, ll_to_earth(latitude, longitude))`.

#### PHPStan integration

PHPStan reports the `$lockFactory` property of a class that uses the `LockTrait` as never read because it does not analyze the trait in your `vendor/` directory. The bundle includes a PHPStan extension that fixes this. It is enabled automatically if you install the [PHPStan extension installer](https://github.com/phpstan/extension-installer):

```sh
composer require --dev phpstan/extension-installer
```

Otherwise, include it in your PHPStan configuration file:

```yaml
includes:
    - vendor/1tomany/rich-bundle/extension.neon
```

### Create the domain structure

Next, you'll need to create the directory structure for your first domain. There is no strict definition on what a domain is, other than a set of features that are closely related.

It's easiest to think of a domain as being related to each of your "primary" entities where a "primary" entity is one that can (mostly) exist without a parent entity. For example, `Invoice` would be a "primary" entity, but `InvoiceLine` would not be because an `InvoiceLine` can't exist without a parent `Invoice`. Again, it's entirely up to you; you're welcome to have an `Invoice` and `InvoiceLine` domain.

Use the following command to create a domain named `Account` in your application:

```sh
php bin/console make:rich-domain Account
```

This generates the following directory structure and classes:

```
src/
  Domain/
    Account/
      Action/
        Command/
          CreateAccountCommand.php
          ReadAccountCommand.php
        Event/
          AccountCreated.php
        Handler/
          Exception/
          CreateAccountHandler.php
          ReadAccountHandler.php
        Input/
          CreateAccountInput.php
          ReadAccountInput.php
      Contract/
        Enum/
        Exception/
          ExceptionInterface.php
        Repository/
          AccountRepositoryInterface.php
      Exception/
        DomainException.php
        RuntimeException.php
      Framework/
        Command/
          ReadAccountCommand.php
        Controller/
          API/
          Web/
```

We'll get into the purpose of each of these soon. The command has the following options:

- `--no-create-repository` Skips generating the `Contract\Repository\AccountRepositoryInterface` interface.
- `--no-create-actions` Skips generating the following classes:
    - `Action\Command\CreateAccountCommand`
    - `Action\Command\ReadAccountCommand`
    - `Action\Event\AccountCreated`
    - `Action\Handler\CreateAccountHandler`
    - `Action\Handler\ReadAccountHandler`
    - `Action\Input\CreateAccountInput`
    - `Action\Input\ReadAccountInput`
    - `Framework\Command\ReadAccountCommand`

Existing files are never overwritten, so you can run the command multiple times to generate any missing classes. The generated handlers throw an `Exception\RuntimeException` and the generated console command prints a warning until you implement them.

Moving forward, lets assume we're working on a domain named `Account` for a Doctrine entity also named `Account` which uses a repository (shockingly) named `AccountRepository`.

### Create the domains's contracts

As the name implies, the `Contract` directory stores contracts to interact with this domain. You should have, at minimum, two contracts to start with: an `AccountRepositoryInterface` and `ExceptionInterface`.

In the `Contract/Repository` directory, you'll find an empty interface in a file named `AccountRepositoryInterface.php`. Add the methods your handlers need to find `Account` entities:

```php
<?php

namespace App\Domain\Account\Contract\Repository;

use App\Entity\Account;

interface AccountRepositoryInterface
{
    public function findOneById(?int $accountId): ?Account;
}
```

Again, a RICH application is flexible by nature so you're not required to create a method named `findOneById()`, but I find it more descriptive and extensible than just `find()`.

A RICH application encourages you to keep your Doctrine entities and repositories in their original locations. There's no reason to fight with the Doctrine configuration to force each entity to reside in a directory or namespace different than what it expects. While domain remain loosely coupled in a RICH application, entities will always remain tightly coupled, so it's best to leave them in `src/Entity`.

Assuming the `Account` entity and `AccountRepository` repository already exist, update the `AccountRepository` class to implement your new `AccountRepositoryInterface`.

Because only a single class will implement the `App\Domain\Account\Contract\Repository\AccountRepositoryInterface` interface, you can use it as a typehint and the Symfony container will know what class to inject.

```php
<?php

namespace App\Repository;

use App\Entity\Account;
use App\Domain\Account\Contract\Repository\AccountRepositoryInterface;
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

We also need an interface that all exceptions from this domain originate from. This makes it easy to capture to catch all thrown exceptions from this domain.

You'll find a file named `ExceptionInterface.php` in the `src/Domain/Account/Contract/Exception` directory with the following code:

```php
<?php

namespace App\Domain\Account\Contract\Exception;

interface ExceptionInterface extends \Throwable
{
}
```

Additionally, two base exceptions, `DomainException` and `RuntimeException` have been created in the `src/Domain/Account/Exception/` directory. I find that generally all handler specific exceptions can extend one of these.

Finally, I'll generally place other value objects and enums in the `Contract` directory for a domain. It loosely indicates they will be used by other domains in your application.

### Create the command class

Though the input class is used first, the command class is shared amongst the input and handler classes, so lets start by creating it. Each command class must implement the `OneToMany\RichBundle\Contract\Action\CommandInterface` interface.

Open the `CreateAccountCommand.php` file generated in the `src/Domain/Account/Action/Command/` directory and populate it with the following code:

```php
<?php

namespace App\Domain\Account\Action\Command;

use OneToMany\RichBundle\Contract\Action\CommandInterface;

final readonly class CreateAccountCommand implements CommandInterface
{
    public function __construct(
        public ?int $authorId,
        public string $name,
        public string $company,
        public string $email,
        public ?string $notes,
        public ?\DateTimeImmutable $founded = null,
        public ?string $ipAddress = null,
    ) {
    }
}
```

### Create the input class

Now that we have a command class, we need an input class that creates the command object after the request has been mapped and validated. Each input class must implement the `OneToMany\RichBundle\Contract\Action\InputInterface` interface.

Open the `CreateAccountInput.php` file generated in the `src/Domain/Account/Action/Input/` directory and populate it with the following code:

```php
<?php

namespace App\Domain\Account\Action\Input;

use App\Entity\User;
use App\Domain\Account\Action\Command\CreateAccountCommand;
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
        public ?User $author,

        #[MapRequestPayload]
        #[Assert\NotBlank]
        #[Assert\Length(min: 4, max: 128)]
        public ?string $name,

        #[MapRequestPayload]
        #[Assert\Length(min: 4, max: 48)]
        public ?string $company,

        #[MapRequestPayload]
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 128)]
        public ?string $email,

        #[MapRequestPayload(nullify: true)]
        #[Assert\Length(max: 1024)]
        public ?string $notes,

        #[MapRequestPayload(nullify: true)]
        #[Assert\Range(
            min: '1900-01-01',
            max: 'today',
        )]
        public ?\DateTimeImmutable $founded = null,

        #[MapRequestClientIp(nullify: true)]
        #[Assert\Ip(version: Assert\Ip::ALL)]
        public ?string $ipAddress = null,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\InputInterface
     */
    #[\Override]
    public function toCommand(): CommandInterface
    {
        return new CreateAccountCommand($this->author?->getId(), (string) $this->name, (string) $this->company, (string) $this->email, $this->notes, $this->founded, $this->ipAddress);
    }
}
```

While the input class is also fairly simple in nature, it accomplishes a lot.

Classes that implement the `OneToMany\RichBundle\Contract\Action\InputInterface` interface should use the `@implements` annotation to indicate the type of command the `toCommand()` method creates.

#### Property sources

You'll also notice some new attributes: `#[MapCurrentUser]`, `#[MapRequestPayload]`, and `#[MapRequestClientIp]`. These allow you to indicate where the data should come from. Symfony's own `#[MapRequestPayload]` attribute introduced in Symfony 6.3 is powerful, but limiting in that it assumes everything comes from the request content. This bundle provides its own set of attributes in the `OneToMany\RichBundle\Attribute` namespace that allow you to specify the source of each property. Attributes prefixed with `MapRequest` map data from the Symfony `Request` object.

All source attributes extend from a common base attribute named `AbstractMappedProperty`, which has a constructor with the following arguments:

| Argument   | Type        | Default | Description                                                                                                      |
| ---------- | ----------- | ------- | ---------------------------------------------------------------------------------------------------------------- |
| `name`     | `?string`   | `null`  | The name of the _key_ to find in the request data. The `InputParser` uses the property name when this is `null`. |
| `trim`     | `bool`      | `true`  | Trims string values: `'Vic '` becomes `'Vic'`.                                                                   |
| `nullify`  | `bool`      | `false` | Converts empty strings to `null`: `''` becomes `null`. Combined with `trim`, `'   '` also becomes `null`.        |
| `callback` | `?callable` | `null`  | A callback applied to the value before it is injected. Any valid arguments to `call_user_func()` are allowed.    |

The `#[MapRequestAttribute]`, `#[MapRequestCookie]`, `#[MapRequestHeader]`, `#[MapRequestPayload]`, `#[MapRequestQuery]`, and `#[MapRequestServer]` attributes extend the `AbstractMappedRequestProperty` attribute, which adds a fifth argument:

| Argument | Type   | Default | Description                                                                                                                                                                                                                               |
| -------- | ------ | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `all`    | `bool` | `false` | Maps the entire request bag to the property as an array, and ignores the `name` argument. The property **must** be type hinted as `array` or `?array`, otherwise a `OneToMany\RichBundle\Exception\RuntimeException` exception is thrown. |

The following attributes are available. `Request` refers to the `Symfony\Component\HttpFoundation\Request` class.

| Attribute                                        | Source                                                                                                       | Repeatable | Supports `all` | Notes                                                                                                                                                                                                                                                             |
| ------------------------------------------------ | ------------------------------------------------------------------------------------------------------------ | ---------- | -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `#[MapContainerParameter('app.config_setting')]` | The container parameter named `app.config_setting`                                                           | Yes        | No             | Provide the `name` argument unless the container parameter is named identically to the class property.                                                                                                                                                            |
| `#[MapCurrentUser]`                              | The authenticated user, either `null` or an instance of `Symfony\Component\Security\Core\User\UserInterface` | No         | No             | The `name`, `trim`, and `nullify` arguments are ignored. Requires the Symfony Security Bundle.                                                                                                                                                                    |
| `#[MapNothing]`                                  | Nothing                                                                                                      | No         | No             | The property is never mapped, so it must have a default value.                                                                                                                                                                                                    |
| `#[MapRequestAttribute('_route')]`               | The request attribute named `_route`                                                                         | Yes        | Yes            | `all: true` maps the request [`attributes`](https://symfony.com/doc/current/components/http_foundation.html#accessing-request-data).                                                                                                                              |
| `#[MapRequestClientIp]`                          | `Request::getClientIp()`                                                                                     | No         | No             | The `name` argument is ignored.                                                                                                                                                                                                                                   |
| `#[MapRequestContent]`                           | The raw request content                                                                                      | No         | No             |                                                                                                                                                                                                                                                                   |
| `#[MapRequestCookie('_fbc')]`                    | The cookie named `_fbc`                                                                                      | Yes        | Yes            | `all: true` maps the request [`cookies`](https://symfony.com/doc/current/components/http_foundation.html#accessing-request-data).                                                                                                                                 |
| `#[MapRequestFile('avatar')]`                    | The uploaded file named `avatar`                                                                             | Yes        | No             | Type hint the property with `Symfony\Component\HttpFoundation\File\UploadedFile`. The `trim` and `nullify` arguments are ignored.                                                                                                                                 |
| `#[MapRequestHeader('Content-Type')]`            | The `Content-Type` header                                                                                    | Yes        | Yes            | The name is not case-sensitive, and underscores and dashes are interchangeable: `CONTENT_TYPE` returns the same value. `all: true` maps the request [`headers`](https://symfony.com/doc/current/components/http_foundation.html#accessing-request-data).          |
| `#[MapRequestPayload('user')]`                   | The value named `user` in the request content                                                                | Yes        | Yes            | The content is decoded based on the `Content-Type` header. A standard Symfony installation supports the `form`, `json`, and `xml` formats. `all: true` maps the entire decoded request content.                                                                   |
| `#[MapRequestQuery('id')]`                       | The query string value named `id`                                                                            | Yes        | Yes            | `all: true` maps the request [`query`](https://symfony.com/doc/current/components/http_foundation.html#accessing-request-data).                                                                                                                                   |
| `#[MapRequestServer('REQUEST_URI')]`             | The server parameter named `REQUEST_URI`                                                                     | Yes        | Yes            | The name is converted to uppercase, but unlike `#[MapRequestHeader]`, underscores and dashes are not interchangeable. `all: true` maps the request [`server`](https://symfony.com/doc/current/components/http_foundation.html#accessing-request-data) parameters. |
| `#[MapRequestUri]`                               | `Request::getUri()`                                                                                          | No         | No             | The `name` argument is ignored.                                                                                                                                                                                                                                   |
| `#[MapRouteParameter('productId')]`              | The route parameter named `productId`                                                                        | Yes        | No             |                                                                                                                                                                                                                                                                   |

For example:

```php
<?php

public function __construct(
    // Maps the "age" key from the request content
    #[MapRequestPayload]
    public int $age,

    // Maps the entire decoded request content
    #[MapRequestPayload(all: true)]
    public array $data,

    // Maps the cookie named "_user_id"
    #[MapRequestCookie(name: '_user_id')]
    public ?string $uid = null,

    // Maps all cookies
    #[MapRequestCookie(all: true)]
    public array $cookies = [],
) {
}
```

If a property has neither a `#[MapNothing]` attribute nor a mapping attribute, the value resolver will assume it uses the `#[MapRequestPayload]` attribute.

Several source attributes are also repeatable. This allows you to support multiple versions of an API without having to change the underlying input object. For example, the first version if your API might use a key named `email` but the second version of your API changed that to `username`. The attributes `#[MapCurrentUser]`, `#[MapRequestClientIp]`, `#[MapRequestContent]`, and `#[MapRequestUri]` are not repeatable.

In the example below, the `$username` property could be mapped from either of the following URLs:

- `/api/v1/accounts?email=vic@1tomany.com`
- `/api/v2/accounts?username=vic@1tomany.com`

```php
<?php

namespace App\Domain\Account\Action\Input;

use App\Domain\Account\Action\Command\ReadAccountCommand;
use OneToMany\RichBundle\Attribute\MapRequestQuery;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @implements InputInterface<ReadAccountCommand>
 */
final readonly class ReadAccountInput implements InputInterface
{
    public function __construct(
        #[MapRequestQuery('email')]
        #[MapRequestQuery('username')]
        #[Assert\Email]
        #[Assert\NotBlank]
        #[Assert\Length(max: 128)]
        public string $username,
    ) {
    }

    /**
     * @see OneToMany\RichBundle\Contract\Action\InputInterface
     */
    #[\Override]
    public function toCommand(): CommandInterface
    {
        return new ReadAccountCommand($this->username);
    }
}
```

The value resolver will attempt to extract a value from all configured sources until it finds one. Behind the scenes, `array_key_exists()` is used to determine if a value was found for a property, so `NULL` or falsy values are still considered "found".

For instance, given the query string `email=&username=vic@1tomany.com`, the resolver would map an empty string to the `$username` property because the key `email` is present and comes before the `username` key.

You can also combine chained sources. For example, you can have both a `#[MapRequestPayload]` and `#[MapContainerParameter]` attribute on a property: if the value wasn't found in the request content, then it would be retrieved from the container parameters.

#### Additional property source arguments

Each source attribute has `trim` and `nullify` arguments as well. By default, `trim` is `true` and `nullify` is `false`. When `trim` is `true`, the resolver will run the `trim()` function on any string value. The value will then be coerced to the type specified by the property of the input class during denormalization.

When `nullify` is `true`, the resolver will convert a string value to `null` if the value is exactly an empty string. The underlying property must also allow null values, otherwise a `OneToMany\RichBundle\Exception\HttpException` exception with a `400` status code is thrown.

Take the following input class as an example:

```php
<?php

namespace App\Domain\Account\Action\Input;

use OneToMany\RichBundle\Attribute\MapRequestPayload;
use OneToMany\RichBundle\Contract\Action\InputInterface;

final readonly class UpdateAccountInput implements InputInterface
{
    public function __construct(
        #[MapRequestPayload(
            trim: true,
            nullify: true,
        )]
        public string $name,

        #[MapRequestPayload(
            trim: true,
            nullify: true,
        )]
        public ?string $email,

        #[MapRequestPayload(
            trim: false,
            nullify: false,
        )]
        public string $notes,

        #[MapRequestPayload(
            trim: true,
            nullify: false,
        )]
        public int $pin,

        #[MapRequestPayload(
            trim: true,
            nullify: true,
        )]
        public ?\DateTimeImmutable $birth,
    ) {
    }
}
```

The following request content would be decoded correctly.

```json
{
    "name": "Modesto Herman   ",
    "email": " mh@example.com  ",
    "notes": " Please call back! \n",
    "pin": "  8891",
    "birth": ""
}
```

1. `UpdateAccountInput::$name` would have the value `string(14) "Modesto Herman"` because `trim` is `true`.
2. `UpdateAccountInput::$email` would have the value `string(14) "mh@example.com"` because `trim` is `true`.
3. `UpdateAccountInput::$notes` would have the value `string(20) " Please call back! \n"` because `trim` is `false`.
4. `UpdateAccountInput::$pin` would have the value `int(8891)` because `trim` is `true`.
5. `UpdateAccountInput::$birth` would have the value `NULL` because `trim` and `nullify` are true. After being trimmed, the value is identical to an empty string and is nullified.

However, if an empty string was used for the value of the key `name` the request, a `OneToMany\RichBundle\Exception\HttpException` would be thrown because the `name` property is not nullable, yet the source was explicitly set to nullify the value.

You should only set `nullify` to `true` on properties that are nullable, and `nullify` is `false` by default.

#### Input denormalization

Once the data from the request has been extracted, it is denormalized and used to construct an object of type `OneToMany\RichBundle\Contract\Action\InputInterface`. If any exception is thrown during the denormalization process, it is captured and wrapped in an exception that implements the `OneToMany\RichBundle\Contract\Exception\ExceptionInterface` interface.

#### Input validation

The final step when resolving the input class is validating it. Each class goes through two rounds of validation. The first uses an internal validation constraint named `OneToMany\RichBundle\Validator\UninitializedProperties`. This constraint ensures that there are no uninitialized properties in the input object.

A property is uninitialized if it uses the `#[MapNothing]` attribute or was not mapped, and does not have a default value.

If all properties are initialized, the resolver then validates the hydrated input object.

The value resolver will throw a `Symfony\Component\Validator\Exception\ValidationFailedException` exception if the input object has uninitialized properties or validation fails, whichever happens first.

### Create the handler class

The **R**equest has been decoded, the **I**nput has been validated, and the **C**ommand can be created. It's now time to **H**andle the command with the handler class.

Each handler class must implement the `OneToMany\RichBundle\Contract\Action\HandlerInterface` interface. This requires creating a method named `handle()` that takes an object of type `OneToMany\RichBundle\Contract\Action\CommandInterface` as it's argument and returns an object of type `OneToMany\RichBundle\Contract\Action\ResultInterface`.

Let's see what this class looks like:

```php
<?php

namespace App\Domain\Account\Action\Handler;

use App\Entity\Account;
use App\Domain\Account\Action\Command\CreateAccountCommand;
use App\Domain\Account\Action\Handler\Exception\CreatingAccountFailedUserNotFoundException;
use App\Domain\User\Contract\Repository\UserRepositoryInterface;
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
        // Create the Account entity
        $account = Account::create(
            $command->name,
            $command->company,
            $command->email,
            $command->notes,
            $command->founded,
            $command->ipAddress,
        );

        // Attempt to find author
        if (null !== $command->authorId) {
            $author = $this->userRepository->findOneById(...[
                'userId' => $command->authorId,
            ]);

            if (null === $author) {
                throw new CreatingAccountFailedUserNotFoundException($account, $command->authorId);
            }

            $account->setAuthor($author);
        }

        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return HandlerResult::created($account);
    }
}
```

Classes that implement the `OneToMany\RichBundle\Contract\Action\HandlerInterface` should use the `@implements` annotation to indicate the type of command the handler handles and the type of result the handler returns.

Next, if an author was provided, the handler attempts to find that record. If not found, an exception is thrown. This is personal preference: my feeling is that if a nullable property has a value and that value isn't valid, an exception should be thrown rather than silently discarding the value.

Finally, the new `App\Entity\Account` object is persisted, flushed, and returned. If there were other actions that needed to be taken, such as creating a record in another system, you could easily inject the Symfony message bus and enqueue a command to create a new customer record in Stripe, for instance.

#### Unnecessary queries

The query to find the author user may seem unnecessary - if the request was previously authenticated by Symfony and we _know_ the author user, why query for them again?

Your intuition is right, in a simple environment, this is likely a redundant query that returns the same user object that was already loaded and hydrated by the Symfony security system. However, we want to build robust systems that can operate in a variety of different contexts, so you can't always make that assumption:

- This handler may be placed behind a message queue on a server unaware of the HTTP request.
- This handler may be used from the command line which is unaware of any authenticated users.
- This handler may be used for bulk data imports where each row in a CSV file can have a different author.

In each of these scenarios, the handler is unaware of the HTTP context, so it can't rely on it to exist to function properly. Ensuring each handler can operate in isolation also makes them easier to test: you can write a functional test without worrying about bootstrapping an HTTP environment.

#### Handler exceptions

A very specifically named exception `App\Domain\Account\Action\Handler\Exception\CreatingAccountFailedUserNotFoundException` is thrown when the author user can't be found. I prefer to create a new exception class for each exception state. From just the name of the class, any developer can quickly tell what caused it to be thrown. A unique class for each exception also lets you standardize the error message and exception code.

```php
<?php

namespace App\Domain\Account\Action\Handler\Exception;

use App\Domain\Account\Exception\DomainException;
use App\Entity\Account;
use OneToMany\RichBundle\Attribute\HasUserMessage;

use function sprintf;

#[HasUserMessage]
final class CreatingAccountFailedUserNotFoundException extends DomainException
{
    public function __construct(
        Account $account,
        int $userId,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(sprintf('Creating the account "%s" failed because user #%d could not be found.', $account->getName(), $userId), 404, $previous);
    }
}
```

Despite what I said about writing handlers that are not HTTP aware, I typically make the `code` argument of my exceptions mirror HTTP status codes:

1. Most handlers _are_ called in an HTTP context, so it's easiest if any exception they throw easily provides the correct HTTP status code.
2. HTTP has a very well defined list of standard [response status codes](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Status) that aren't likely to change.
3. Any non-HTTP environment or context can simply ignore the exception's code or map it to one of their own.

In general, your handler exceptions should extend the domain's `DomainException` if the error code is in the 4xx range, and `RuntimeException` if the error code is in the 5xx range.

### Create the controller

One beautiful result of the RICH architecture is your controllers are usually very small. Because Symfony treats a controller as any other service, you can place them wherever you like. We'll take advantage of that and place them in the same root directory and namespace that the input, command, handler, and result classes live.

```php
<?php

namespace App\Domain\Account\Framework\Controller\API;

use App\Entity\Account;
use App\Domain\Account\Action\Handler\CreateAccountHandler;
use App\Domain\Account\Action\Input\CreateAccountInput;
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
    #[Route('/api/accounts', methods: ['POST'])]
    public function __invoke(
        CreateAccountInput $createAccountInput,
    ): ResultInterface {
        $result = $this->createAccountHandler->handle(...[
            'command' => $createAccountInput->toCommand(),
        ]);

        return $result->withGroups(['read']);
    }
}
```

It's that simple! You can now start the Symfony development server and make a request to your API:

```bash
curl --location 'https://localhost:8000/api/accounts' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "name": "Modesto Herman",
    "company": "Flurp Plumbing, LLC",
    "email": "modesto@flurpplumbing.com",
    "notes": "Plumbing company based out of Dallas, TX",
    "founded": "2002-08-25"
  }'
```

## `SKILL.md` file

This bundle ships an agent skill in [`skills/rich-bundle`](skills/rich-bundle/SKILL.md) that teaches coding agents how to build RICH domains. It is declared as a [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate/skills.html) extension, so applications using Mate install it as `mate-rich-bundle` when they run `vendor/bin/mate discover`:

```sh
composer require --dev symfony/ai-mate
vendor/bin/mate init
vendor/bin/mate discover
```

## Conclusion

I've been using this bundle (or rather, the code in this bundle) in production applications for more than three years, and it's provided a delightful developer experience. Each class has a single purpose, I can easily throw a long running handler into a message queue, testing is much simpler, and most importantly, I can change individual components without fear they'll break something unrelated.

It's time to make your application RICH!
