<?php

declare(strict_types=1);

/**
 * Rector configuration for Artifact Kit Bundle.
 *
 * @see https://getrector.com/documentation
 */
use Rector\Config\RectorConfig;
use Rector\Symfony\CodeQuality\Rector\Class_\EventSubscriberToAttributeRector;
use Rector\Symfony\Symfony72\Rector\StmtsAwareInterface\PushRequestToRequestStackConstructorRector;
use Rector\Symfony\Symfony73\Rector\Class_\GetFiltersAndFunctionsToAsTwigAttributeRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withComposerBased(symfony: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
    )
    ->withSkip([
        // Hosts may run a twig/twig older than 3.21 (no #[AsTwigFunction]); the extension stays an AbstractExtension.
        GetFiltersAndFunctionsToAsTwigAttributeRector::class,
        // The kit registers its own services (no autoconfiguration in a host): the subscribers keep
        // EventSubscriberInterface, which works without #[AsEventListener] discovery.
        EventSubscriberToAttributeRector::class,
        // The worker-request tests push / pop requests on one stack on purpose.
        PushRequestToRequestStackConstructorRector::class => [__DIR__ . '/tests'],
        __DIR__ . '/demo',
        __DIR__ . '/vendor',
    ]);
