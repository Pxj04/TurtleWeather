<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use App\Enum\Country;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Formularz miejscowości w panelu administratora (WF-33). */
final class CityFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('namePl', TextType::class, [
                'label' => 'admin.cities.field.name_pl',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)],
            ])
            ->add('nameEn', TextType::class, [
                'label' => 'admin.cities.field.name_en',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)],
            ])
            ->add('country', EnumType::class, [
                'class' => Country::class,
                'label' => 'admin.cities.field.country',
                'choice_label' => static fn (Country $c) => 'country.'.$c->value,
            ])
            ->add('region', TextType::class, [
                'label' => 'admin.cities.field.region',
                'empty_data' => '',
                'attr' => ['list' => 'regions'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)],
            ])
            ->add('latitude', NumberType::class, [
                'label' => 'admin.cities.field.latitude',
                'scale' => 5, 'html5' => true, 'attr' => ['step' => 'any'],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -90, max: 90)],
            ])
            ->add('longitude', NumberType::class, [
                'label' => 'admin.cities.field.longitude',
                'scale' => 5, 'html5' => true, 'attr' => ['step' => 'any'],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -180, max: 180)],
            ])
            ->add('population', IntegerType::class, [
                'label' => 'admin.cities.field.population',
                'attr' => ['min' => 0],
                'constraints' => [new Assert\NotNull(), new Assert\PositiveOrZero()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => City::class]);
    }
}
