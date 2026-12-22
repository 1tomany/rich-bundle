<?php

namespace OneToMany\RichBundle;

use Doctrine\DBAL\Driver\Middleware as MiddlewareInterface;
use Doctrine\ORM\EntityManagerInterface;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware\TimezoneMiddleware;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\EarthType;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\InetType;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthBoxFunction;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthDistanceFunction;
use OneToMany\RichBundle\Bridge\Symfony\Console\Output\ResultRenderer;
use OneToMany\RichBundle\Contract\Action\CommandInterface;
use OneToMany\RichBundle\Contract\Action\InputInterface;
use OneToMany\RichBundle\Contract\Action\ResultInterface;
use OneToMany\RichBundle\Contract\Input\InputParserInterface;
use OneToMany\RichBundle\DependencyInjection\Compiler\RemoveActionTagsPass;
use OneToMany\RichBundle\EventListener\RequestListener;
use OneToMany\RichBundle\Form\InputDataMapper;
use OneToMany\RichBundle\Input\InputParser;
use OneToMany\RichBundle\Maker\MakeRichDomain;
use OneToMany\RichBundle\Serializer\HttpErrorNormalizer;
use OneToMany\RichBundle\ValueResolver\InputValueResolver;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function class_exists;
use function in_array;
use function interface_exists;
use function is_array;
use function str_starts_with;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function timezone_identifiers_list;

class RichBundle extends AbstractBundle
{
    protected string $extensionAlias = 'onetomany_rich';

    /**
     * @see Symfony\Component\HttpKernel\Bundle\BundleInterface
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container
            ->registerForAutoconfiguration(CommandInterface::class)
            ->addTag(RemoveActionTagsPass::ACTION_CLASS_TAG);

        $container
            ->registerForAutoconfiguration(InputInterface::class)
            ->addTag(RemoveActionTagsPass::ACTION_CLASS_TAG);

        $container
            ->registerForAutoconfiguration(ResultInterface::class)
            ->addTag(RemoveActionTagsPass::ACTION_CLASS_TAG);

        $container->addCompilerPass(new RemoveActionTagsPass());
    }

    /**
     * @see Symfony\Component\Config\Definition\ConfigurableInterface
     *
     * @param DefinitionConfigurator<'array'> $definition
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition
            ->rootNode()
                ->children()
                    ->arrayNode('doctrine')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->scalarNode('timezone')
                                ->defaultValue('UTC')
                                ->validate()
                                    ->ifTrue(static fn (?string $v): bool => null !== $v && !in_array($v, timezone_identifiers_list(), true))
                                    ->thenInvalid('The timezone %s is not valid.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('request_listener')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->arrayNode('accept_formats')
                                ->acceptAndWrap(['string'])
                                    ->defaultValue(['json', 'xml'])
                                    ->stringPrototype()
                                ->end()
                            ->end()
                            ->arrayNode('content_type_formats')
                                ->acceptAndWrap(['string'])
                                    ->defaultValue(['form', 'json'])
                                    ->stringPrototype()
                                ->end()
                            ->end()
                            ->stringNode('serialized_uri_prefix')
                                ->cannotBeEmpty()
                                ->defaultValue('/api')
                                ->validate()
                                    ->ifFalse(static fn (string $v): bool => str_starts_with($v, '/'))
                                    ->thenInvalid('Prefix must start with a forward slash.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface
     */
    public function prependExtension(
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        // Register DBAL types and DQL functions
        if ($builder->hasExtension('doctrine')) {
            if (interface_exists(EntityManagerInterface::class)) {
                $builder->prependExtensionConfig('doctrine', [
                    'dbal' => [
                        'types' => [
                            InetType::NAME => InetType::class,
                            EarthType::NAME => EarthType::class,
                        ],
                    ],
                    'orm' => [
                        'dql' => [
                            'numeric_functions' => [
                                'EARTH_BOX' => EarthBoxFunction::class,
                                'EARTH_DISTANCE' => EarthDistanceFunction::class,
                            ],
                        ],
                    ],
                ]);
            }
        }
    }

    /**
     * @see Symfony\Component\DependencyInjection\Extension\ConfigurableExtensionInterface
     *
     * @param array{
     *   doctrine: array{
     *     timezone: ?non-empty-string,
     *   },
     *   request_listener: array{
     *     accept_formats: non-empty-list<non-empty-lowercase-string>,
     *     content_type_formats: non-empty-list<non-empty-lowercase-string>,
     *     serialized_uri_prefix: non-empty-string,
     *   },
     * } $config
     */
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $container
            ->services()
                // Input Parsers
                ->set(InputParser::class)
                    ->arg('$parameterBag', service('parameter_bag'))
                    ->arg('$serializer', service('serializer'))
                    ->arg('$validator', service('validator'))
                    ->arg('$tokenStorage', service('security.token_storage')->nullOnInvalid())
                    ->alias(InputParserInterface::class, service(InputParser::class))

                // Event Subscribers
                ->set(RequestListener::class)
                    ->tag('kernel.event_subscriber')
                    ->arg('$serializer', service('serializer'))
                    ->arg('$acceptFormats', $config['request_listener']['accept_formats'])
                    ->arg('$contentTypeFormats', $config['request_listener']['content_type_formats'])
                    ->arg('$serializedUriPrefix', $config['request_listener']['serialized_uri_prefix'])

                // Forms
                ->set(InputDataMapper::class)
                    ->arg('$requestStack', service('request_stack'))
                    ->arg('$inputParser', service(InputParser::class))

                // Normalizers
                ->set(HttpErrorNormalizer::class)
                    ->tag('serializer.normalizer')
                    ->arg('$debug', param('kernel.debug'))

                // Value Resolvers
                ->set(InputValueResolver::class)
                    ->tag('controller.argument_value_resolver')
                    ->arg('$inputParser', service(InputParser::class))
        ;

        // Register the DBAL TimezoneMiddleware
        if (null !== $config['doctrine']['timezone']) {
            if (interface_exists(MiddlewareInterface::class)) {
                $container
                    ->services()
                        ->set(TimezoneMiddleware::class)
                            ->tag('doctrine.middleware')
                            ->arg('$timezone', $config['doctrine']['timezone'])
                ;
            }
        }

        // Register the console ResultRenderer
        if (class_exists(Table::class)) {
            $container
                ->services()
                    ->set(ResultRenderer::class)
                        ->arg('$normalizer', service('serializer'))
            ;
        }

        try {
            // Makers are registered when the MakerBundle is enabled
            $bundles = $builder->getParameter('kernel.bundles');
        } catch (ParameterNotFoundException) {
        }

        if (
            isset($bundles)
            && is_array($bundles)
            && in_array(MakerBundle::class, $bundles, true)
        ) {
            $container
                ->services()
                    ->set(MakeRichDomain::class)
                        ->tag('maker.command')
                        ->arg('$fileManager', service('maker.file_manager'))
            ;
        }
    }
}
