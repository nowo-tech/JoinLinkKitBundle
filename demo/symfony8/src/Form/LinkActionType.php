<?php

declare(strict_types=1);

namespace App\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * REQ-DEMO-015 / REQ-TWIG-005: the one-button FormKit forms of the board page (create a link, rotate, revoke), CSRF
 * bound to the action (`csrf_token_id`, required).
 *
 * @extends AbstractType<null>
 */
#[FormKitConfig('demo')]
final class LinkActionType extends AbstractType
{
    use FormOptionsTrait;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->addWithDefaults($builder, 'confirm', HiddenType::class, ['data' => '1', 'label' => false, 'placeholder' => false, 'help' => false]);
        $builder->add('submit', SubmitType::class, ['label' => $options['button'], 'attr' => ['class' => $options['button_class'], 'data-testid' => $options['testid']]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['csrf_token_id', 'button', 'testid']);
        $resolver->setDefaults([
            'data_class'      => null,
            'csrf_protection' => true,
            'button_class'    => 'nowo-ui-btn nowo-ui-btn--sm nowo-ui-btn--outline',
        ]);
        $resolver->setAllowedTypes('button', 'string');
        $resolver->setAllowedTypes('testid', 'string');
        $resolver->setAllowedTypes('button_class', 'string');
    }
}
