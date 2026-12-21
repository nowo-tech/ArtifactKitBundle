<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The rename form (contract 3.3: the title is not versioned; a change carries the title that was read, and a
 * different one answers 409).
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class RenameType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * The fields.
     *
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->withBuilder($builder, function (): void {
            $this->addTypedField('title', TextType::class, [
                'label'       => 'artifact_kit.form.title',
                'placeholder' => false,
                'help'        => false,
                'required'    => true,
                'constraints' => [new NotBlank(), new Length(max: 200), new Regex(pattern: '/^[^\p{Cc}]*$/u')],
                'attr'        => ['maxlength' => 200, 'autocomplete' => 'off'],
            ]);
            $this->addTypedField('read_title', HiddenType::class, ['label' => false, 'placeholder' => false, 'help' => false, 'constraints' => [new Length(max: 200)]]);
        });
    }

    /**
     * Array data, CSRF on.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => null,
            'csrf_protection'    => true,
            'csrf_token_id'      => FormProfile::CSRF_RENAME,
            'allow_extra_fields' => false,
            'translation_domain' => FormProfile::DOMAIN,
        ]);
    }

    /**
     * Field names `artifact_kit_rename[...]`.
     */
    public function getBlockPrefix(): string
    {
        return 'artifact_kit_rename';
    }
}
