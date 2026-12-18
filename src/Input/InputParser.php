<?php

namespace OneToMany\RichBundle\Input;

use OneToMany\RichBundle\Attribute\AbstractMappedProperty;
use OneToMany\RichBundle\Attribute\AbstractMappedRequestProperty;
use OneToMany\RichBundle\Attribute\MapContainerParameter;
use OneToMany\RichBundle\Attribute\MapCurrentUser;
use OneToMany\RichBundle\Attribute\MapNothing;
use OneToMany\RichBundle\Attribute\MapRequestAttribute;
use OneToMany\RichBundle\Attribute\MapRequestClientIp;
use OneToMany\RichBundle\Attribute\MapRequestContent;
use OneToMany\RichBundle\Attribute\MapRequestCookie;
use OneToMany\RichBundle\Attribute\MapRequestFile;
use OneToMany\RichBundle\Attribute\MapRequestHeader;
use OneToMany\RichBundle\Attribute\MapRequestPayload;
use OneToMany\RichBundle\Attribute\MapRequestQuery;
use OneToMany\RichBundle\Attribute\MapRequestServer;
use OneToMany\RichBundle\Attribute\MapRequestUri;
use OneToMany\RichBundle\Attribute\MapRouteParameter;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Contract\Input\InputParserInterface;
use OneToMany\RichBundle\Exception\HttpException;
use OneToMany\RichBundle\Exception\RuntimeException;
use OneToMany\RichBundle\Validator\UninitializedProperties;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Serializer\Encoder\DecoderInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

use function call_user_func;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_callable;
use function is_string;
use function sprintf;
use function strtoupper;
use function trim;

readonly class InputParser implements InputParserInterface
{
    private ParameterBag $data;

    public function __construct(
        private ContainerBagInterface|ParameterBagInterface $parameterBag,
        private SerializerInterface&DecoderInterface&DenormalizerInterface $serializer,
        private ValidatorInterface $validator,
        private ?TokenStorageInterface $tokenStorage = null,
    ) {
        $this->data = new ParameterBag([]);
    }

    /**
     * @see OneToMany\RichBundle\Contract\Input\InputParserInterface
     *
     * @template C of CommandInterface
     *
     * @param class-string<InputInterface<C>> $type
     *
     * @return InputInterface<C>
     */
    #[\Override]
    public function parse(
        Request $request,
        string $type,
        array $defaultData = [],
        bool $validateInput = false,
    ): InputInterface {
        // Initialize the data
        $this->data->replace([]);

        // Immediately append all default values so
        // they aren't overwritten during parsing
        foreach ($defaultData as $key => $value) {
            $this->appendValue($key, $value);
        }

        // Decode the content based on the format
        $format = $request->getContentTypeFormat();

        if (in_array($format, ['form'])) {
            // URL encoded form and file data
            $requestData = $request->request->all();
        } else {
            // Raw request payload data
            $content = $request->getContent();

            if ('' !== $content = trim($content)) {
                if ('' === $format = trim((string) $format)) {
                    throw HttpException::create(422, 'Parsing the request failed because the Content-Type header was missing or malformed.');
                }

                try {
                    $requestData = $this->serializer->decode($content, $format);
                } catch (SerializerExceptionInterface $e) {
                }

                if (isset($e) || !isset($requestData) || !is_array($requestData)) {
                    throw HttpException::create(400, sprintf('Parsing the request failed because the content could not be decoded as "%s".', $format), previous: $e ?? null);
                }
            } else {
                $requestData = [];
            }
        }

        $routeParams = $request->attributes->get('_route_params');

        if (!is_array($routeParams)) {
            $routeParams = [];
        }

        $requestData = new ParameterBag($requestData);

        // Read the properties from the class
        $class = new \ReflectionClass($type);

        foreach ($class->getProperties() as $property) {
            // Skip properties that explicitly map nothing
            if ($this->mapsNothing($property)) {
                continue;
            }

            foreach ($this->findSources($property) as $mapping) {
                $name = $mapping->getName($property->getName());

                if ($mapping instanceof AbstractMappedRequestProperty && $mapping->all && !$this->isArrayProperty($property)) {
                    throw new RuntimeException(sprintf('Resolving the property "%s" failed because the "%s" attribute uses the "all" argument but the property is not an array.', $property->getName(), $mapping::class));
                }

                if ($mapping instanceof MapRequestAttribute) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $request->attributes->all());
                    } elseif ($request->attributes->has($name)) {
                        $this->appendProperty($property, $mapping, $request->attributes->get($name));
                    }
                }

                if ($mapping instanceof MapContainerParameter && $this->parameterBag->has($name)) {
                    $this->appendProperty($property, $mapping, $this->parameterBag->get($name));
                }

                if ($mapping instanceof MapRequestContent) {
                    $this->appendProperty($property, $mapping, $request->getContent());
                }

                if ($mapping instanceof MapRequestPayload) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $requestData->all());
                    } elseif ($requestData->has($name)) {
                        $this->appendProperty($property, $mapping, $requestData->get($name));
                    }
                }

                if ($mapping instanceof MapRequestCookie) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $request->cookies->all());
                    } elseif ($request->cookies->has($name)) {
                        $this->appendProperty($property, $mapping, $request->cookies->get($name));
                    }
                }

                if ($mapping instanceof MapRequestFile && $request->files->has($name)) {
                    $this->appendProperty($property, $mapping, $request->files->get($name));
                }

                if ($mapping instanceof MapRequestHeader) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $request->headers->all());
                    } elseif ($request->headers->has($name)) {
                        $this->appendProperty($property, $mapping, $request->headers->get($name));
                    }
                }

                if ($mapping instanceof MapRequestClientIp) {
                    $this->appendProperty($property, $mapping, $request->getClientIp());
                }

                if ($mapping instanceof MapRequestQuery) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $request->query->all());
                    } elseif ($request->query->has($name)) {
                        // @see https://github.com/symfony/symfony/issues/62561
                        $this->appendProperty($property, $mapping, $request->query->all()[$name]);
                    }
                }

                if ($mapping instanceof MapRequestServer) {
                    if ($mapping->all) {
                        $this->appendProperty($property, $mapping, $request->server->all());
                    } elseif ($request->server->has($name = strtoupper($name))) {
                        $this->appendProperty($property, $mapping, $request->server->get($name));
                    }
                }

                if ($mapping instanceof MapRequestUri) {
                    $this->appendProperty($property, $mapping, $request->getUri());
                }

                if ($mapping instanceof MapRouteParameter && isset($routeParams[$name])) {
                    $this->appendProperty($property, $mapping, $routeParams[$name]);
                }

                if ($mapping instanceof MapCurrentUser) {
                    if (null === $this->tokenStorage) {
                        throw new RuntimeException(sprintf('Resolving the property "%s" failed because the Symfony Security Bundle is not installed. Try running "composer require symfony/security-bundle".', $property->getName()));
                    }

                    $this->appendProperty($property, $mapping, $this->tokenStorage->getToken()?->getUser());
                }
            }
        }

        try {
            $input = $this->serializer->denormalize($this->data->all(), $type, null, [
                DateTimeNormalizer::FORMAT_KEY => null,
                ObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => true,
                ObjectNormalizer::FILTER_BOOL => true,
            ]);
        } catch (\Throwable $e) {
            $message = 'Parsing the request failed because it is is malformed and could not be mapped correctly.';

            if ($e instanceof MissingConstructorArgumentsException) {
                $message = sprintf('Parsing the request failed because the following required parameters were missing: "%s".', implode('", "', $e->getMissingConstructorArguments()));
            }

            throw HttpException::create(400, $message, previous: $e);
        }

        // Validate that all class properties are initialized
        $violations = $this->validator->validate($input, [
            new UninitializedProperties(),
        ]);

        if ($violations->count() > 0) {
            throw new ValidationFailedException($input, $violations);
        }

        if ($validateInput) {
            $this->validate($input);
        }

        return $input;
    }

    /**
     * @see OneToMany\RichBundle\Contract\Input\InputParserInterface
     */
    #[\Override]
    public function validate(
        InputInterface $input,
        ?array $groups = null,
    ): void {
        $violations = $this->validator->validate($input, null, $groups);

        if ($violations->count() > 0) {
            throw new ValidationFailedException($input, $violations);
        }
    }

    private function mapsNothing(
        \ReflectionProperty $property,
    ): bool {
        return 0 !== count($property->getAttributes(MapNothing::class));
    }

    private function isArrayProperty(
        \ReflectionProperty $property,
    ): bool {
        $type = $property->getType();

        return $type instanceof \ReflectionNamedType && 'array' === $type->getName();
    }

    /**
     * @return list<AbstractMappedProperty>
     */
    private function findSources(
        \ReflectionProperty $property,
    ): array {
        $propertySources = null;

        foreach ($property->getAttributes(AbstractMappedProperty::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $propertySources[] = $attribute->newInstance();
        }

        return $propertySources ?? [new MapRequestPayload()];
    }

    private function appendProperty(
        \ReflectionProperty $property,
        AbstractMappedProperty $source,
        mixed $value,
    ): void {
        // Ensure nullified sources support null property values
        if ($source->nullify && !$property->getType()?->allowsNull()) {
            throw HttpException::create(400, sprintf('Parsing the request failed because the property "%s" is not nullable.', $property->getName()));
        }

        // Apply any defined callback to the value first
        if (is_callable($callback = $source->callback)) {
            $value = call_user_func($callback, $value);
        }

        // Trim the value if the source indicates to and it is a string
        $value = $source->trim && is_string($value) ? trim($value) : $value;

        // Convert empty strings to NULL if required
        if ($source->nullify && is_string($value)) {
            $value = '' === $value ? null : $value;
        }

        $this->appendValue($property->getName(), $value);
    }

    private function appendValue(
        string $key,
        mixed $value,
    ): void {
        // Ignore values once mapped
        if ($this->data->has($key)) {
            return;
        }

        // Convert BackedEnum values into scalars so the normalizer does not complain
        $this->data->set($key, $value instanceof \BackedEnum ? $value->value : $value);
    }
}
