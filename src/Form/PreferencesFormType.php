<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Jednostki i język użytkownika (WF-32). */
final class PreferencesFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('tempUnit', ChoiceType::class, [
                'label' => 'account.prefs.temp',
                'choices' => ['°C' => 'C', '°F' => 'F'],
                'expanded' => true,
                'choice_translation_domain' => false,
            ])
            ->add('windUnit', ChoiceType::class, [
                'label' => 'account.prefs.wind',
                'choices' => ['km/h' => 'kmh', 'm/s' => 'ms'],
                'expanded' => true,
                'choice_translation_domain' => false,
            ])
            ->add('locale', ChoiceType::class, [
                'label' => 'account.prefs.locale',
                'choices' => ['Polski' => 'pl', 'English' => 'en'],
                'expanded' => true,
                'choice_translation_domain' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
