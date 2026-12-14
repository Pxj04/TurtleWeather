<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Station;
use App\Enum\Country;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Formularz stacji pomiarowej w panelu administratora (WF-34). */
final class StationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, [
                'label' => 'admin.stations.field.code',
                'help' => 'admin.stations.help.code',
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 32),
                    new Assert\Regex('/^[A-Za-z0-9_-]+$/', message: 'admin.stations.error.code'),
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'admin.stations.field.name',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)],
            ])
            ->add('country', EnumType::class, [
                'class' => Country::class,
                'label' => 'admin.stations.field.country',
                'choice_label' => static fn (Country $c) => 'country.'.$c->value,
            ])
            ->add('region', TextType::class, [
                'label' => 'admin.stations.field.region',
                'empty_data' => '',
                'attr' => ['list' => 'regions'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 120)],
            ])
            ->add('latitude', NumberType::class, [
                'label' => 'admin.stations.field.latitude',
                'scale' => 5, 'html5' => true, 'attr' => ['step' => 'any'],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -90, max: 90)],
            ])
            ->add('longitude', NumberType::class, [
                'label' => 'admin.stations.field.longitude',
                'scale' => 5, 'html5' => true, 'attr' => ['step' => 'any'],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -180, max: 180)],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'admin.stations.field.active',
                'help' => 'admin.stations.help.active',
                'required' => false,
            ]);

        // Kody stacji trzymamy wielkimi literami (np. PL-WAW) — także przy sprawdzaniu unikalności.
        $builder->get('code')->addModelTransformer(new CallbackTransformer(
            static fn (?string $v) => $v,
            static fn (?string $v) => strtoupper(trim((string) $v)),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Station::class,
            'constraints' => [new UniqueEntity(fields: ['code'], message: 'admin.stations.error.duplicate', errorPath: 'code')],
        ]);
    }
}
