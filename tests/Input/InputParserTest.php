<?php

namespace OneToMany\RichBundle\Tests\Input;

use OneToMany\RichBundle\Attribute\MapCurrentUser;
use OneToMany\RichBundle\Attribute\MapRequestAttribute;
use OneToMany\RichBundle\Attribute\MapRequestContent;
use OneToMany\RichBundle\Attribute\MapRequestCookie;
use OneToMany\RichBundle\Attribute\MapRequestHeader;
use OneToMany\RichBundle\Attribute\MapRequestPayload;
use OneToMany\RichBundle\Attribute\MapRequestQuery;
use OneToMany\RichBundle\Attribute\MapRequestServer;
use OneToMany\RichBundle\Attribute\MapRouteParameter;
use OneToMany\RichBundle\Attribute\PropertyIgnored;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Contract\Input\InputParserInterface;
use OneToMany\RichBundle\Exception\HttpException;
use OneToMany\RichBundle\Exception\RuntimeException;
use OneToMany\RichBundle\Input\InputParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PropertyInfo\Extractor\ConstructorExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Encoder\XmlEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\UnwrappingDenormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function json_encode;
use function random_int;
use function str_rot13;
use function uniqid;

use const JSON_THROW_ON_ERROR;

#[Group('UnitTests')]
#[Group('InputTests')]
final class InputParserTest extends TestCase
{
    private static Serializer $serializer;
    private static ValidatorInterface $validator;

    public static function setUpBeforeClass(): void
    {
        $normalizers = [
            new BackedEnumNormalizer(),
            new DateTimeNormalizer(),
            new ArrayDenormalizer(),
            new UnwrappingDenormalizer(),
            new ObjectNormalizer(
                null,
                null,
                null,
                new PropertyInfoExtractor([], [
                    new ReflectionExtractor(),
                    new ConstructorExtractor([
                        new PhpDocExtractor(),
                        new PhpStanExtractor(),
                        new ReflectionExtractor(),
                    ]),
                ]),
            ),
        ];

        self::$serializer = new Serializer($normalizers, [
            new JsonEncoder(), new XmlEncoder(),
        ]);

        self::$validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testParsingRequestRequiresContentTypeHeaderWithNonEmptyBody(): void
    {
        $this->expectExceptionObject(HttpException::create(422, 'Parsing the request failed because the Content-Type header was missing or malformed.'));

        $request = new Request(content: '{"id":10,"name":"Vic"}');
        $this->assertFalse($request->headers->has('Content-Type'));

        $this->createInputParser()->parse($request, InputInterface::class);
    }

    public function testParsingRequestRequiresValidFormatAndDecoder(): void
    {
        $this->expectExceptionObject(HttpException::create(400, 'Parsing the request failed because the content could not be decoded as "txt".'));

        $request = new Request(
            server: [
                'CONTENT_TYPE' => 'text/plain',
            ],
            content: 'Pipe|delmited|format',
        );

        $this->assertNotEmpty($request->getContent());
        $this->assertNotEmpty($request->getContentTypeFormat());

        $this->createInputParser()->parse($request, InputInterface::class);
    }

    #[DoesNotPerformAssertions]
    public function testParsingRequestDoesNotAttemptToDeserializeEmptyRequestContent(): void
    {
        $class = new class implements InputInterface {
            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $this->createInputParser()->parse(new Request(), $class::class);
    }

    #[DataProvider('providerContentTypeAndMalformedContent')]
    public function testParsingRequestRequiresNonMalformedContent(
        string $contentType,
        string $content,
    ): void {
        $request = new Request(
            server: [
                'CONTENT_TYPE' => $contentType,
            ],
            content: $content,
        );

        $this->assertNotEmpty($request->getContent());
        $this->assertNotEmpty($request->getContentTypeFormat());

        $this->expectExceptionObject(HttpException::create(400, 'Parsing the request failed because the content could not be decoded as "'.$request->getContentTypeFormat().'".'));

        $this->createInputParser()->parse($request, InputInterface::class);
    }

    /**
     * @return non-empty-list<non-empty-list<non-empty-string>>
     */
    public static function providerContentTypeAndMalformedContent(): array
    {
        $provider = [
            ['text/xml', '<?xml version="1.0" encoding="UTF-8"?><root><id>10</id>'],
            ['application/xml', '<?xml><root><id>10</root>'],
            ['application/json', '{"id": 10, "name: "Marcus Wolffe"}'],
        ];

        return $provider;
    }

    public function testParsingRequestRequiresDefaultValueIfValueNotMapped(): void
    {
        $this->expectException(ValidationFailedException::class);

        $class = new class implements InputInterface {
            #[MapRequestQuery]
            public string $name;

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $this->createInputParser()->parse(new Request(query: []), $class::class);
    }

    public function testParsingRequestUsesDefaultValueIfNotMapped(): void
    {
        $requestQueryId = random_int(1, 100);

        $class = new class implements InputInterface {
            public function __construct(
                #[MapRequestQuery]
                public int $id = 0,

                #[MapRequestQuery]
                public string $name = 'Modesto',
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(query: [
            'id' => $requestQueryId,
        ]);

        $this->assertTrue($request->query->has('id'));
        $this->assertFalse($request->query->has('name'));

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($requestQueryId, $input->id);
        $this->assertEquals($class->name, $input->name);
    }

    public function testParsingRequestOverwritesDefaultValueIfMapped(): void
    {
        $class = new class implements InputInterface {
            public function __construct(
                #[MapRequestQuery]
                public int $id = 0,

                #[MapRequestQuery]
                public string $name = 'Modesto',
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(query: [
            'id' => random_int(1, 100),
            'name' => 'Vic Cherubini',
        ]);

        $this->assertNotEquals($class->id, $request->query->get('id'));
        $this->assertNotEquals($class->name, $request->query->get('name'));

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->query->get('id'), $input->id);
        $this->assertEquals($request->query->get('name'), $input->name);
    }

    public function testParsingRequestDoesNotOverwriteIgnoredPropertyWithDefaultValue(): void
    {
        $class = new class implements InputInterface {
            public function __construct(
                #[PropertyIgnored]
                public string $name = 'Modesto',
            ) {
            }

            public function toCommand(): CommandInterface
            {
                return new class implements CommandInterface {};
            }
        };

        $request = new Request(query: [
            'name' => 'Vic',
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($class->name, $input->name);
    }

    public function testMappingRequestQueryAllowsNameToDifferFromPropertyName(): void
    {
        $class = new class(id: 0) implements InputInterface {
            public function __construct(
                #[MapRequestQuery(
                    name: 'userId',
                )]
                public int $id,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(query: [
            'userId' => random_int(1, 100),
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->query->get('userId'), $input->id);
    }

    public function testMappingRequestQueryAllowsArrayValues(): void
    {
        $class = new class(tags: null) implements InputInterface {
            public function __construct(
                /**
                 * @var ?list<non-empty-string>
                 */
                #[MapRequestQuery]
                public ?array $tags,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(query: [
            'tags' => ['a', 'b', 'c'],
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertSame($request->query->all()['tags'], $input->tags);
    }

    public function testParsingRequestCallsDefinedCallbackFunction(): void
    {
        $class = new class(name: '') implements InputInterface {
            public function __construct(
                #[MapRequestQuery(
                    callback: 'str_rot13',
                )]
                public string $name,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $name = 'Vic Cherubini';
        $nameRot13 = str_rot13($name);

        $query = [
            'name' => $name,
        ];

        $request = new Request(query: $query);
        $this->assertTrue($request->query->has('name'));

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($nameRot13, $input->name);
    }

    public function testParsingRequestTrimsNonNullScalarValues(): void
    {
        $class = new class(
            id: 0,
            name: '',
            dob: new \DateTimeImmutable(),
            notes: '',
        ) implements InputInterface {
            public function __construct(
                #[MapRequestQuery(
                    trim: true,
                )]
                public int $id,

                #[MapRequestQuery(
                    trim: true,
                )]
                public string $name,

                #[MapRequestQuery(
                    trim: true,
                )]
                public \DateTimeImmutable $dob,

                #[MapRequestQuery(
                    trim: false,
                )]
                public string $notes,
            ) {
            }

            #[PropertyIgnored]
            public string $birthday {
                get => $this->dob->format('F d, Y');
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $query = [
            'id' => random_int(1, 100),
            'name' => 'Vic Cherubini',
            'dob' => 'August 25, 1984',
            'notes' => ' Great programmer ',
        ];

        $this->assertStringStartsWith(' ', $query['notes']);
        $this->assertStringEndsWith(' ', $query['notes']);

        $request = new Request(query: [
            'id' => " {$query['id']} ",
            'name' => " {$query['name']} ",
            'dob' => " {$query['dob']} ",
            'notes' => $query['notes'],
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($query['id'], $input->id);
        $this->assertEquals($query['name'], $input->name);
        $this->assertEquals($query['dob'], $input->birthday);
        $this->assertEquals($query['notes'], $input->notes);
    }

    public function testParsingRequestRequiresPropertiesToAllowNullsIfNullified(): void
    {
        $this->expectExceptionObject(HttpException::create(400, 'Parsing the request failed because the property "name" is not nullable.'));

        $class = new class(name: '') implements InputInterface {
            public function __construct(
                #[MapRequestQuery(
                    trim: true,
                    nullify: true,
                )]
                public string $name,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(query: [
            'name' => ' ',
        ]);

        $this->createInputParser()->parse($request, $class::class);
    }

    public function testParsingRequestDoesNotNullifyEmptyIntegerProperties(): void
    {
        $class = new class(uId: null) implements InputInterface {
            public function __construct(
                #[MapRequestQuery(
                    nullify: true,
                )]
                public ?int $uId,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $query = [
            'uId' => 0,
        ];

        $request = new Request(query: $query);
        $this->assertTrue($request->query->has('uId'));

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertSame($query['uId'], $input->uId);
    }

    public function testParsingRequestNullifiesNullablePropertiesIfValueIsEmptyString(): void
    {
        $class = new class(
            id: 0,
            age: null,
            name: null,
            color: null,
        ) implements InputInterface {
            public function __construct(
                #[MapRequestQuery]
                public int $id,

                #[MapRequestQuery(
                    nullify: true,
                )]
                public ?int $age,

                #[MapRequestQuery(
                    nullify: true,
                )]
                public ?string $name,

                #[MapRequestQuery(
                    nullify: true,
                )]
                public ?string $color,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $query = [
            'id' => 10,
            'age' => null,
            'name' => '',
            'color' => ' ',
        ];

        $input = $this->createInputParser()->parse(new Request(query: $query), $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertNull($input->age);
        $this->assertNull($input->name);
        $this->assertNull($input->color);
    }

    public function testParsingRequestDoesNotOverwriteDefaultData(): void
    {
        $defaultData = [
            'age' => random_int(1, 100),
        ];

        $class = new class(name: '', age: 0) implements InputInterface {
            public function __construct(
                #[MapRequestPayload]
                public string $name,

                #[MapRequestPayload]
                public int $age,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $requestData = [
            'name' => 'Vic Cherubini',
            'age' => random_int(101, 200),
        ];

        $this->assertNotEquals($defaultData['age'], $requestData['age']);

        $request = new Request(request: $requestData, server: [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $input = $this->createInputParser()->parse($request, $class::class, $defaultData);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($defaultData['age'], $input->age);
        $this->assertEquals($requestData['name'], $input->name);
    }

    public function testMappingRequestContent(): void
    {
        $class = new class(content: '') implements InputInterface {
            public function __construct(
                #[MapRequestContent]
                public string $content,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $content = json_encode(['name' => 'Vic'], JSON_THROW_ON_ERROR);

        $request = new Request(
            server: [
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $content,
        );

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($content, $input->content);
    }

    public function testMappingRequestHeader(): void
    {
        $class = new class(
            accept: null,
            type: null,
            userId: null,
        ) implements InputInterface {
            public function __construct(
                #[MapRequestHeader(
                    name: 'ACCEPT',
                )]
                public ?string $accept,

                #[MapRequestHeader(
                    name: 'content-type',
                )]
                public ?string $type,

                #[MapRequestHeader(
                    name: 'x-user',
                )]
                public ?string $userId,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(server: [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/xml',
            'HTTP_X_USER' => random_int(1, 100),
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->server->get('HTTP_ACCEPT'), $input->accept);
        $this->assertEquals($request->server->get('CONTENT_TYPE'), $input->type);
        $this->assertEquals($request->server->get('HTTP_X_USER'), $input->userId);
    }

    public function testMappingCurrentUserRequiresSymfonySecurityBundle(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Symfony Security Bundle is not installed');

        $class = new class implements InputInterface {
            public function __construct(
                #[MapCurrentUser]
                public ?UserInterface $user = null,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                return new class implements CommandInterface {};
            }
        };

        $this->createInputParser()->parse(new Request(), $class::class);
    }

    public function testMappingRequestPayloadUsingFormData(): void
    {
        $class = new class(
            name: '',
            email: '',
        ) implements InputInterface {
            public function __construct(
                #[MapRequestPayload]
                public string $name,

                #[MapRequestPayload]
                public string $email,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $payload = [
            'name' => 'Vic Cherubini',
            'email' => 'vcherubini@gmail.com',
        ];

        $request = new Request(request: $payload, server: [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($payload['name'], $input->name);
        $this->assertEquals($payload['email'], $input->email);
    }

    public function testMappingRequestPayloadUsingJsonData(): void
    {
        $class = new class(
            name: '',
            email: '',
        ) implements InputInterface {
            public function __construct(
                #[MapRequestPayload]
                public string $name,

                #[MapRequestPayload]
                public string $email,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $data = [
            'name' => 'Vic Cherubini',
            'email' => 'vcherubini@gmail.com',
        ];

        /**
         * @var non-empty-string
         */
        $content = json_encode($data);

        $request = new Request(content: $content);
        $request->headers->set('Content-Type', 'application/json');

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($data['name'], $input->name);
        $this->assertEquals($data['email'], $input->email);
    }

    public function testMappingAllValuesFromRequestBags(): void
    {
        $class = new class(
            attributes: [],
            cookies: [],
            headers: [],
            query: [],
            request: [],
            server: [],
        ) implements InputInterface {
            public function __construct(
                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestAttribute(all: true)]
                public array $attributes,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestCookie(all: true)]
                public array $cookies,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestHeader(all: true)]
                public array $headers,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestQuery(all: true)]
                public array $query,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestPayload(all: true)]
                public array $request,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestServer(all: true)]
                public array $server,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $attributes = [
            '_route_params' => [
                'id' => random_int(1, 1024),
            ],
            '_token' => uniqid(),
        ];

        $cookies = [
            '_user_id' => uniqid(),
            '_session' => uniqid(),
        ];

        $query = [
            'id' => random_int(1, 1024),
            'name' => 'Modesto Herman',
        ];

        $requestData = [
            'action' => 'update',
            'name' => 'Vic Cherubini',
        ];

        $server = [
            'SERVER_NAME' => '1tomany.com',
            'REQUEST_URI' => '/rich-bundle',
            'HTTP_METHOD' => 'POST',
            'HTTP_ACCEPT' => 'application/xml',
            'CONTENT_TYPE' => 'multipart/form-data',
        ];

        $request = new Request($query, $requestData, $attributes, $cookies, [], $server);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertSame($request->attributes->all(), $input->attributes);
        $this->assertSame($request->cookies->all(), $input->cookies);
        $this->assertSame($request->headers->all(), $input->headers);
        $this->assertSame($request->query->all(), $input->query);
        $this->assertSame($request->request->all(), $input->request);
        $this->assertSame($request->server->all(), $input->server);
    }

    public function testMappingRequestPayloadAllUsingJsonData(): void
    {
        $class = new class(data: []) implements InputInterface {
            public function __construct(
                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestPayload(all: true)]
                public array $data,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $data = [
            'name' => 'Vic Cherubini',
            'age' => random_int(1, 100),
        ];

        $content = json_encode($data, JSON_THROW_ON_ERROR);

        $request = new Request(
            server: [
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $content,
        );

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertSame($data, $input->data);
    }

    public function testMappingRequestAttribute(): void
    {
        $class = new class implements InputInterface {
            public function __construct(
                #[MapRequestAttribute(
                    name: '_token',
                )]
                public ?string $token = null,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestAttribute(all: true)]
                public array $attributes = [],
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(attributes: [
            '_token' => uniqid(),
            '_route' => 'app_index',
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->attributes->get('_token'), $input->token);
        $this->assertSame($request->attributes->all(), $input->attributes);
    }

    public function testMappingRequestCookie(): void
    {
        $class = new class implements InputInterface {
            public function __construct(
                #[MapRequestCookie(
                    name: '_user_id',
                )]
                public ?string $uid = null,

                /**
                 * @var array<string, mixed>
                 */
                #[MapRequestCookie(all: true)]
                public array $cookies = [],
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(cookies: [
            '_user_id' => uniqid(),
            '_session' => uniqid(),
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->cookies->get('_user_id'), $input->uid);
        $this->assertSame($request->cookies->all(), $input->cookies);
    }

    /**
     * @param class-string<InputInterface<CommandInterface>> $type
     */
    #[DataProvider('providerInputWithAllArgumentOnNonArrayProperty')]
    public function testMappingRequestPropertyRequiresArrayPropertyWhenAllIsTrue(string $type): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('uses the "all" argument but the property is not an array');

        $this->createInputParser()->parse(new Request(), $type);
    }

    /**
     * @return \Generator<non-empty-string, list<class-string<InputInterface<CommandInterface>>>>
     */
    public static function providerInputWithAllArgumentOnNonArrayProperty(): \Generator
    {
        yield 'MapRequestAttribute' => [
            new class(value: false) implements InputInterface {
                public function __construct(
                    #[MapRequestAttribute(all: true)]
                    public bool $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];

        yield 'MapRequestCookie' => [
            new class(value: '') implements InputInterface {
                public function __construct(
                    #[MapRequestCookie(all: true)]
                    public string $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];

        yield 'MapRequestHeader' => [
            new class(value: null) implements InputInterface {
                public function __construct(
                    #[MapRequestHeader(all: true)]
                    public ?string $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];

        yield 'MapRequestPayload' => [
            new class(value: 0) implements InputInterface {
                public function __construct(
                    #[MapRequestPayload(all: true)]
                    public int $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];

        yield 'MapRequestQuery' => [
            new class(value: []) implements InputInterface {
                public function __construct(
                    /**
                     * @var array<string, mixed>|string
                     */
                    #[MapRequestQuery(all: true)]
                    public array|string $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];

        yield 'MapRequestServer' => [
            new class(value: new \ArrayObject()) implements InputInterface {
                public function __construct(
                    /**
                     * @var \ArrayObject<string, mixed>
                     */
                    #[MapRequestServer(all: true)]
                    public \ArrayObject $value,
                ) {
                }

                public function toCommand(): CommandInterface
                {
                    throw new \Exception('Not implemented!');
                }
            }::class,
        ];
    }

    public function testMappingRouteParameter(): void
    {
        $class = new class implements InputInterface {
            public function __construct(
                #[MapRouteParameter]
                public int $id = 0,

                #[MapRouteParameter]
                public string $name = '',
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $routeParams = [
            'id' => random_int(1, 1024),
            'name' => 'Modesto Herman',
        ];

        $request = new Request(attributes: [
            '_route_params' => $routeParams,
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($routeParams['id'], $input->id);
        $this->assertEquals($routeParams['name'], $input->name);
    }

    public function testMappingRequestServer(): void
    {
        $class = new class(
            request_uri: '',
            serverName: '',
        ) implements InputInterface {
            public function __construct(
                #[MapRequestServer]
                public string $request_uri,

                #[MapRequestServer(
                    name: 'SERVER_NAME',
                )]
                public string $serverName,
            ) {
            }

            public function toCommand(): CommandInterface
            {
                throw new \Exception('Not implemented!');
            }
        };

        $request = new Request(server: [
            'REQUEST_URI' => '/rich-bundle',
            'SERVER_NAME' => '1tomany.com',
        ]);

        $input = $this->createInputParser()->parse($request, $class::class);

        $this->assertInstanceOf($class::class, $input);
        $this->assertEquals($request->server->get('REQUEST_URI'), $input->request_uri);
        $this->assertEquals($request->server->get('SERVER_NAME'), $input->serverName);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function createInputParser(array $parameters = []): InputParserInterface
    {
        return new InputParser(new ContainerBag(new Container(new ParameterBag($parameters))), self::$serializer, self::$validator);
    }
}
