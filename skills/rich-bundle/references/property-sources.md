# Input property sources

Source attributes live in the `OneToMany\RichBundle\Attribute` namespace. They tell the bundle's `InputParser` where to read each Input property from.

## Arguments

Every source attribute accepts these arguments:

| Argument   | Default | Effect                                                                                                                                                     |
| ---------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `name`     | `null`  | The key to read. When `null`, the property name is used.                                                                                                   |
| `trim`     | `true`  | Trims string values.                                                                                                                                       |
| `nullify`  | `false` | Converts an empty string (after trimming) to `null`. The property must be nullable, or the request fails with a 400 error.                                 |
| `callback` | `null`  | A callable applied to the raw value before trimming, e.g. `'strtolower'` or `[Foo::class, 'bar']`. It must be callable, or a `RuntimeException` is thrown. |

These attributes also accept `all: true`, which maps the whole bag as an array and ignores `name`: `MapRequestAttribute`, `MapRequestCookie`, `MapRequestHeader`, `MapRequestPayload`, `MapRequestQuery`, and `MapRequestServer`. A property that uses `all: true` must be typed `array` or `?array`.

## Attributes

| Attribute                  | Reads                                                                      | Notes                                                               |
| -------------------------- | -------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| `#[MapRequestPayload]`     | `$request->request` or the result of deserializing `Request::getContent()` | The default when a property has no source attribute.                |
| `#[MapRequestQuery]`       | `$request->query`                                                          |                                                                     |
| `#[MapRouteParameter]`     | `$request->attributes->get('_route_params')`                               |                                                                     |
| `#[MapRequestAttribute]`   | `$request->attributes`                                                     |                                                                     |
| `#[MapRequestHeader]`      | `$request->headers`                                                        | Case-insensitive; `_` and `-` are interchangeable.                  |
| `#[MapRequestCookie]`      | `$request->cookies`                                                        |                                                                     |
| `#[MapRequestServer]`      | `$request->server`                                                         | The name is uppercased.                                             |
| `#[MapRequestFile]`        | `$request->files`                                                          | Type the property as `?UploadedFile`.                               |
| `#[MapRequestContent]`     | `Request::getContent()`                                                    | Not repeatable.                                                     |
| `#[MapRequestClientIp]`    | `Request::getClientIp()`                                                   | `name` is ignored. Not repeatable.                                  |
| `#[MapRequestUri]`         | `Request::getUri()`                                                        | `name` is ignored. Not repeatable.                                  |
| `#[MapCurrentUser]`        | The authenticated `UserInterface`, or `null`                               | Requires `symfony/security-bundle`. Not repeatable.                 |
| `#[MapContainerParameter]` | A container parameter                                                      | Pass `name` unless the parameter has the same name as the property. |
| `#[PropertyIgnored]`       | Nothing                                                                    | The property is never mapped, so it needs a default value.          |

## Multiple sources

All attributes except the ones marked "Not repeatable" can be repeated on a property, and different source attributes can be combined. Sources are tried in order, and the first one whose key exists wins. Existence is checked with `array_key_exists()`, so an empty string or `null` value still counts as found.

```php
#[MapRequestQuery('email')]    // v1 of the API
#[MapRequestQuery('username')] // v2 of the API
#[Assert\NotBlank]
#[Assert\Email]
public ?string $username,
```

```php
#[MapRequestPayload]
#[MapContainerParameter('app.default_locale')] // fallback when the body has no "locale" key
public ?string $locale,
```

## Mapping and validation order

1. Values are collected from the sources. When the Input is built through a Symfony Form, the form data is used first (see `InputDataMapper` in [bundle-features.md](bundle-features.md)).
2. The values are denormalized into the Input with the Symfony Serializer, with type enforcement disabled. If a constructor argument is missing or the data is malformed, the request fails with a 400 error.
3. Any property that is still uninitialized fails validation. A property is uninitialized when it was not mapped and has no default.
4. The Input is validated with its `Assert` constraints. A failure throws `ValidationFailedException`, which becomes a 400 response.

## Request errors raised by the bundle

| Status | Cause                                                                                                                |
| :----: | -------------------------------------------------------------------------------------------------------------------- |
|  400   | Body could not be decoded, denormalization failed, a non-nullable property was nullified, or validation failed       |
|  406   | The `Accept` header prefers a format not in `accept_formats` (routes under the configured prefix, `/api` by default) |
|  415   | The `Content-Type` is not in `content_type_formats` (routes under the same prefix)                                   |
|  422   | A request body was sent without a usable `Content-Type` header                                                       |
