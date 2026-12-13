<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function is_string;

/**
 * The Join form: a CSRF token bound to the link id (`nowo_join_link_kit_accept/<linkId>`, option `link_id`) and a
 * marker. It never carries the token: the accept reads the session entry.
 *
 * @extends AbstractType<mixed>
 */
#[FormKitConfig(FormProfile::NAME)]
final class JoinAcceptType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * Adds the marker field (a named form is "submitted" only when its name is in the request).
     *
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->withBuilder($builder, function (): void {
            $this->addTypedField('confirm', HiddenType::class, ['data' => '1', 'label' => false, 'placeholder' => false, 'help' => false]);
        });
    }

    /**
     * Array data, CSRF bound to the link (`link_id` option, required).
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('link_id');
        $resolver->setAllowedTypes('link_id', 'string');
        $resolver->setDefaults([
            'data_class'         => null,
            'csrf_protection'    => true,
            'csrf_token_id'      => static fn (Options $options): string => FormProfile::CSRF_ACCEPT . (is_string($options['link_id']) ? $options['link_id'] : ''),
            'allow_extra_fields' => false,
            'translation_domain' => FormProfile::DOMAIN,
        ]);
    }

    /**
     * Field names `join_link_kit_accept[...]`.
     */
    public function getBlockPrefix(): string
    {
        return 'join_link_kit_accept';
    }
}
