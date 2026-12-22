# Other bundle features

## Configuration

The bundle works without any configuration. To change the defaults, edit `config/packages/onetomany_rich.yaml`:

```yaml
onetomany_rich:
    doctrine:
        timezone: 'UTC'
    request_listener:
        accept_formats: ['json', 'xml']
        content_type_formats: ['form', 'json']
        serialized_uri_prefix: '/api'
```

- `doctrine.timezone` A valid timezone identifier, e.g. `America/Chicago`. Defaults to `UTC`. A DBAL middleware runs `SET timezone = '...'` on each new PostgreSQL connection and ignores other databases. Set it to `null` to disable the middleware.
- `request_listener.accept_formats` The response formats the server supports. A request whose preferred format isn't in this list gets a 406.
- `request_listener.content_type_formats` The request body formats the server accepts. Any other format gets a 415.
- `request_listener.serialized_uri_prefix` The two header checks above apply only to URIs that start with this prefix. Exceptions thrown on these URIs are serialized into the response format. A `ResultInterface` returned from any controller is always serialized, whatever the URI.

## Request errors raised by the bundle

| Status | Cause                                                                                                                |
| :----: | -------------------------------------------------------------------------------------------------------------------- |
|  400   | Body could not be decoded, denormalization failed, a non-nullable property was nullified, or validation failed       |
|  406   | The `Accept` header prefers a format not in `accept_formats` (routes under the configured prefix, `/api` by default) |
|  415   | The `Content-Type` is not in `content_type_formats` (routes under the same prefix)                                   |
|  422   | A request body was sent without a usable `Content-Type` header                                                       |

## Doctrine types and DQL functions

When DoctrineBundle and `doctrine/orm` are installed, the bundle registers these automatically. They require PostgreSQL, and `earth` also needs the `cube` and `earthdistance` extensions.

- `earth` A DBAL type, represented in PHP as a list of three numeric strings.
- `inet` A DBAL type, represented in PHP as a string.
- `EARTH_BOX(column, latitude, longitude, size)` A DQL function.
- `EARTH_DISTANCE(column, latitude, longitude)` A DQL function.

## Symfony Forms (`OneToMany\RichBundle\Form\InputDataMapper`)

This data mapper builds an Input object from a form's submitted data and the current request, using the same source attributes as the controller value resolver. To use it, set the form type's `data_class` to the Input class and call `$builder->setDataMapper($this->inputDataMapper)`, injecting `InputDataMapper`. Form field names must match the Input property names. Values submitted through the form take precedence over the source attributes.

## Advisory locks (`OneToMany\RichBundle\Bridge\Symfony\Lock\Trait\LockTrait`)

Use this trait in a handler that must not run at the same time as itself for the same resource. It requires `symfony/lock`, and the class must have a `$lockFactory` property holding a `Symfony\Component\Lock\LockFactory`.

```php
$lock = $this->acquireLock(sprintf('account-%d', $command->accountId));
```

Always assign the returned lock to a variable: the method is `#[\NoDiscard]`, and the lock is released when the object is destroyed. Pass `block: false` to fail immediately instead of waiting. If the lock can't be acquired, the method throws `LockAcquiringException`.

If PHPStan reports that `$lockFactory` is never read, enable the bundle's PHPStan extension: install `phpstan/extension-installer`, or add `vendor/1tomany/rich-bundle/extension.neon` to the `includes` in the PHPStan configuration file. Don't ignore the error.

## Authentication failures (`OneToMany\RichBundle\Security\FailureHandlerTrait`)

Use this trait in a custom Symfony authenticator to implement `onAuthenticationFailure()`. It throws a 401 HTTP exception instead of returning a response, so the bundle formats authentication errors the same way as every other API error.

## Error objects

- `OneToMany\RichBundle\Error\HttpError` turns any `\Throwable` into a status, title, message, headers, and validation violations. The bundle uses it to serialize API errors, and you rarely need to use it directly.
- `OneToMany\RichBundle\Error\ConsoleError` takes a non-empty `ConstraintViolationListInterface` and produces one readable message for console output.
