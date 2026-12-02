<?php

namespace OneToMany\RichBundle\Input;

use OneToMany\RichBundle\Attribute\PropertyIgnored;
use OneToMany\RichBundle\Attribute\PropertySource;
use OneToMany\RichBundle\Attribute\SourceAttributesBag;
use OneToMany\RichBundle\Attribute\SourceContainer;
use OneToMany\RichBundle\Attribute\SourceContent;
use OneToMany\RichBundle\Attribute\SourceCookie;
use OneToMany\RichBundle\Attribute\SourceCookieBag;
use OneToMany\RichBundle\Attribute\SourceFile;
use OneToMany\RichBundle\Attribute\SourceHeader;
use OneToMany\RichBundle\Attribute\SourceHeadersBag;
use OneToMany\RichBundle\Attribute\SourceIpAddress;
use OneToMany\RichBundle\Attribute\SourceQuery;
use OneToMany\RichBundle\Attribute\SourceQueryBag;
use OneToMany\RichBundle\Attribute\SourceRequest;
use OneToMany\RichBundle\Attribute\SourceRequestBag;
use OneToMany\RichBundle\Attribute\SourceRequestUri;
use OneToMany\RichBundle\Attribute\SourceRoute;
use OneToMany\RichBundle\Attribute\SourceServer;
use OneToMany\RichBundle\Attribute\SourceServerBag;
use OneToMany\RichBundle\Attribute\SourceUser;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Contract\Input\InputParserInterface;
use OneToMany\RichBundle\Exception\HttpException;
use OneToMany\RichBundle\Exception\RuntimeException;
use OneToMany\RichBundle\Validator\UninitializedProperties;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Serializer\Encoder\DecoderInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Serializer\Exception\MissingConstructorArgumentsException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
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
        private ContainerBagInterface $containerBag,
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
            // Content types: application/x-www-form-urlencoded, multipart/form-data
            $requestData = $request->request->all();
        } else {
            // Content types: application/json, application/xml
            if ($content = trim($request->getContent())) {
                if (!$format) {
                    throw HttpException::create(422, 'Parsing the request failed because the Content-Type header was missing or malformed.');
                }

                try {
                    $requestData = $this->serializer->decode($content, $format);
                } catch (SerializerExceptionInterface $e) {
                }

                if (!is_array($requestData ?? null) || (($e ?? null) instanceof \Throwable)) {
                    throw HttpException::create(400, sprintf('Parsing the request failed because the content could not be decoded as "%s".', $format), previous: $e ?? null);
                }
            } else {
                $requestData = [];
            }
        }

        $requestData = new ParameterBag($requestData);

        if ($request->attributes->has('_route_params')) {
            $routeParams = $request->attributes->get('_route_params');
        }

        if (!is_array($routeParams ?? null)) {
            $routeParams = [];
        }

        // Read the properties from the class
        $class = new \ReflectionClass($type);

        foreach ($class->getProperties() as $property) {
            // Skip explicitly ignored properties
            if ($this->isPropertyIgnored($property)) {
                continue;
            }

            foreach ($this->findSources($property) as $source) {
                $name = $source->getName($property->getName());

                if ($source instanceof SourceAttributesBag) {
                    $this->appendProperty($property, $source, $request->attributes->all());
                }

                if ($source instanceof SourceContainer && $this->containerBag->has($name)) {
                    $this->appendProperty($property, $source, $this->containerBag->get($name));
                }

                if ($source instanceof SourceContent) {
                    $this->appendProperty($property, $source, $request->getContent());
                }

                if ($source instanceof SourceCookie && $request->cookies->has($name)) {
                    $this->appendProperty($property, $source, $request->cookies->get($name));
                }

                if ($source instanceof SourceCookieBag) {
                    $this->appendProperty($property, $source, $request->cookies->all());
                }

                if ($source instanceof SourceFile && $request->files->has($name)) {
                    $this->appendProperty($property, $source, $request->files->get($name));
                }

                if ($source instanceof SourceHeader && $request->headers->has($name)) {
                    $this->appendProperty($property, $source, $request->headers->get($name));
                }

                if ($source instanceof SourceHeadersBag) {
                    $this->appendProperty($property, $source, $request->headers->all());
                }

                if ($source instanceof SourceIpAddress) {
                    $this->appendProperty($property, $source, $request->getClientIp());
                }

                // @see https://github.com/symfony/symfony/issues/62561
                if ($source instanceof SourceQuery && $request->query->has($name)) {
                    $this->appendProperty($property, $source, $request->query->all()[$name]);
                }

                if ($source instanceof SourceQueryBag) {
                    $this->appendProperty($property, $source, $request->query->all());
                }

                if ($source instanceof SourceRequest && $requestData->has($name)) {
                    $this->appendProperty($property, $source, $requestData->get($name));
                }

                if ($source instanceof SourceRequestBag) {
                    $this->appendProperty($property, $source, $request->request->all());
                }

                if ($source instanceof SourceRequestUri) {
                    $this->appendProperty($property, $source, $request->getUri());
                }

                if ($source instanceof SourceRoute && isset($routeParams[$name])) {
                    $this->appendProperty($property, $source, $routeParams[$name]);
                }

                if ($source instanceof SourceServer) {
                    $name = strtoupper($name);

                    if ($request->server->has($name)) {
                        $this->appendProperty($property, $source, $request->server->get($name));
                    }
                }

                if ($source instanceof SourceServerBag) {
                    $this->appendProperty($property, $source, $request->server->all());
                }

                if ($source instanceof SourceUser) {
                    if (null === $this->tokenStorage) {
                        throw new RuntimeException(sprintf('Resolving the property "%s" failed because the Symfony Security Bundle is not installed. Try running "composer require symfony/security-bundle".', $property->getName()));
                    }

                    $this->appendProperty($property, $source, $this->tokenStorage->getToken()?->getUser());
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

    private function isPropertyIgnored(
        \ReflectionProperty $property,
    ): bool {
        return 0 !== count($property->getAttributes(PropertyIgnored::class));
    }

    /**
     * @return list<PropertySource>
     */
    private function findSources(
        \ReflectionProperty $property,
    ): array {
        $propertySources = null;

        foreach ($property->getAttributes(PropertySource::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $propertySources[] = $attribute->newInstance();
        }

        return $propertySources ?? [new SourceRequest()];
    }

    private function appendProperty(
        \ReflectionProperty $property,
        PropertySource $source,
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
