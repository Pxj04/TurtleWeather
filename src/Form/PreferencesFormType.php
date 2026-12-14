<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/** Jednostki, język i żółw użytkownika (WF-32, WF-18). */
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
            ])
            ->add('turtleName', TextType::class, [
                'label' => 'account.prefs.turtle_name',
                'required' => false,
                'constraints' => [new Length(max: 60)],
            ])
            ->add('turtleColor', ChoiceType::class, [
                'label' => 'account.prefs.shell',
                'choices' => ['green', 'blue', 'yellow', 'orange', 'red', 'purple'],
                'choice_label' => static fn (string $color): string => 'account.prefs.'.$color,
                'expanded' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class]);
    }
}
