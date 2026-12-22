<?php

namespace OneToMany\RichBundle\Tests;

use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Middleware\TimezoneMiddleware;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\EarthType;
use OneToMany\RichBundle\Bridge\Doctrine\DBAL\Types\InetType;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthBoxFunction;
use OneToMany\RichBundle\Bridge\Doctrine\ORM\Query\AST\Functions\EarthDistanceFunction;
use OneToMany\RichBundle\Bridge\Symfony\Console\Output\ResultRenderer;
use OneToMany\RichBundle\Maker\MakeRichDomain;
use OneToMany\RichBundle\RichBundle;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\MakerBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

use function assert;
use function sys_get_temp_dir;

#[Group('UnitTests')]
#[Group('BundleTests')]
final class RichBundleTest extends TestCase
{
    public function testLoadingExtensionRegistersMakersWhenMakerBundleIsEnabled(): void
    {
        $container = $this->loadExtension([
            'MakerBundle' => MakerBundle::class,
        ]);

        $this->assertTrue($container->hasDefinition(MakeRichDomain::class));

        $definition = $container->getDefinition(MakeRichDomain::class);
        $this->assertTrue($definition->hasTag('maker.command'));

        $fileManager = $definition->getArgument('$fileManager');

        $this->assertInstanceOf(Reference::class, $fileManager);
        $this->assertEquals('maker.file_manager', $fileManager);
    }

    public function testLoadingExtensionDoesNotRegisterMakersWhenMakerBundleIsNotEnabled(): void
    {
        $this->assertFalse($this->loadExtension([])->hasDefinition(MakeRichDomain::class));
    }

    public function testLoadingExtensionRegistersResultRendererWhenConsoleIsInstalled(): void
    {
        $container = $this->loadExtension([]);
        $this->assertTrue($container->hasDefinition(ResultRenderer::class));

        $normalizer = $container
            ->getDefinition(ResultRenderer::class)
            ->getArgument('$normalizer');

        $this->assertInstanceOf(Reference::class, $normalizer);
        $this->assertEquals('serializer', $normalizer);
    }

    public function testLoadingExtensionRegistersTimezoneMiddlewareWhenTimezoneIsConfigured(): void
    {
        $container = $this->loadExtension([], [
            'doctrine' => [
                'timezone' => 'America/Chicago',
            ],
        ]);

        $this->assertTrue($container->hasDefinition(TimezoneMiddleware::class));

        $definition = $container->getDefinition(TimezoneMiddleware::class);

        $this->assertTrue($definition->hasTag('doctrine.middleware'));
        $this->assertEquals('America/Chicago', $definition->getArgument('$timezone'));
    }

    public function testLoadingExtensionRegistersTimezoneMiddlewareWithUtcWhenTimezoneIsNotConfigured(): void
    {
        $container = $this->loadExtension([]);
        $this->assertTrue($container->hasDefinition(TimezoneMiddleware::class));

        $definition = $container->getDefinition(TimezoneMiddleware::class);

        $this->assertTrue($definition->hasTag('doctrine.middleware'));
        $this->assertEquals('UTC', $definition->getArgument('$timezone'));
    }

    public function testLoadingExtensionDoesNotRegisterTimezoneMiddlewareWhenTimezoneIsNull(): void
    {
        $container = $this->loadExtension([], [
            'doctrine' => [
                'timezone' => null,
            ],
        ]);

        $this->assertFalse($container->hasDefinition(TimezoneMiddleware::class));
    }

    public function testLoadingExtensionRequiresValidTimezone(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The timezone "Mars" is not valid.');

        $this->loadExtension([], [
            'doctrine' => [
                'timezone' => 'Mars',
            ],
        ]);
    }

    public function testPrependingExtensionRegistersDoctrineTypesAndFunctionsWhenDoctrineIsEnabled(): void
    {
        $extension = new class extends Extension {
            public function load(
                array $configs,
                ContainerBuilder $container,
            ): void {
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        };

        $container = $this->createContainer([]);
        $container->registerExtension($extension);

        $this->prependExtension($container);

        $config = [
            'dbal' => [
                'types' => [
                    'inet' => InetType::class,
                    'earth' => EarthType::class,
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
        ];

        $this->assertSame([$config], $container->getExtensionConfig('doctrine'));
    }

    public function testPrependingExtensionDoesNotRegisterDoctrineTypesAndFunctionsWhenDoctrineIsNotEnabled(): void
    {
        $container = $this->createContainer([]);

        $this->prependExtension($container);

        $this->assertSame([], $container->getExtensionConfig('doctrine'));
    }

    private function prependExtension(ContainerBuilder $container): void
    {
        $extension = new RichBundle()->getContainerExtension();
        assert($extension instanceof PrependExtensionInterface);

        $extension->prepend($container);
    }

    /**
     * @param array<string, class-string> $bundles
     */
    private function createContainer(array $bundles): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        return $container;
    }

    /**
     * @param array<string, class-string> $bundles
     * @param array<string, mixed> $config
     */
    private function loadExtension(
        array $bundles,
        array $config = [],
    ): ContainerBuilder {
        $container = $this->createContainer($bundles);

        new RichBundle()->getContainerExtension()?->load([$config], $container);

        return $container;
    }
}
