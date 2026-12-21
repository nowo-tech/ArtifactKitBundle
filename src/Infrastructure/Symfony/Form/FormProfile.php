<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form;

/**
 * FormKit profile of the bundle's forms (REQ-TWIG-005 rule 11, REQ-DEMO-015), prepended by the bundle when the host
 * does not declare it (labels in the `NowoArtifactKitBundle` domain).
 */
final class FormProfile
{
    /** The profile name. */
    public const NAME = 'artifact_kit';

    /** CSRF token id of the publish forms. */
    public const CSRF_PUBLISH = 'nowo_artifact_kit_publish';

    /** CSRF token id of the rename form. */
    public const CSRF_RENAME = 'nowo_artifact_kit_rename';

    /** Translation domain of the labels. */
    public const DOMAIN = 'NowoArtifactKitBundle';
}
