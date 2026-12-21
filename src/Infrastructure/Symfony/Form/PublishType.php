<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

use function max;

/**
 * The publish form (contract 3.2, 8): the title (new artifacts only; it comes from the form, there is no HTML
 * parser), the file, and the base version (new versions only, contract 3.3). The kind is decided by the server from
 * the bytes; the size is checked again by the operation.
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class PublishType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * The fields.
     *
     * @param array{with_title: bool, with_base: bool, max_bytes: int} $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->withBuilder($builder, function () use ($options): void {
            if ($options['with_title']) {
                $this->addTypedField('title', TextType::class, [
                    'label'       => 'artifact_kit.form.title',
                    'placeholder' => false,
                    'help'        => false,
                    'required'    => true,
                    'constraints' => [new NotBlank(), new Length(max: 200), new Regex(pattern: '/^[^\p{Cc}]*$/u')],
                    'attr'        => ['maxlength' => 200, 'autocomplete' => 'off'],
                ]);
            }
            $this->addTypedField('file', FileType::class, [
                'label'       => 'artifact_kit.form.file',
                'placeholder' => false,
                'required'    => true,
                'help'        => 'artifact_kit.form.file_help',
                'constraints' => [new NotBlank(), new File(maxSize: max(1, $options['max_bytes']))],
                'attr'        => ['accept' => '.html,.htm,.svg,.md,.markdown,.txt,text/html,image/svg+xml,text/markdown,text/plain'],
            ]);
            if ($options['with_base']) {
                $this->addTypedField('base', HiddenType::class, ['label' => false, 'placeholder' => false, 'help' => false, 'constraints' => [new NotBlank(), new Regex(pattern: '/^[1-9][0-9]{0,8}$/D')]]);
            }
        });
    }

    /**
     * Array data, CSRF on.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => null,
            'with_title'         => false,
            'with_base'          => false,
            'max_bytes'          => 1048576,
            'csrf_protection'    => true,
            'csrf_token_id'      => FormProfile::CSRF_PUBLISH,
            'allow_extra_fields' => false,
            'translation_domain' => FormProfile::DOMAIN,
        ]);
        $resolver->setAllowedTypes('with_title', 'bool');
        $resolver->setAllowedTypes('with_base', 'bool');
        $resolver->setAllowedTypes('max_bytes', 'int');
    }

    /**
     * Field names `artifact_kit_publish[...]`.
     */
    public function getBlockPrefix(): string
    {
        return 'artifact_kit_publish';
    }
}
