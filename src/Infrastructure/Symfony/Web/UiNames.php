<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web;

/**
 * The names the pages share with the bundle class: translation domain and Twig namespace (the UI layer does not
 * depend on the composition root).
 */
final class UiNames
{
    /** Translation domain of every text of the kit. */
    public const TRANSLATION_DOMAIN = 'NowoArtifactKitBundle';

    /** Twig namespace of the kit's templates (host overrides in templates/bundles/NowoArtifactKitBundle/). */
    public const TWIG_NAMESPACE = 'NowoArtifactKitBundle';
}
