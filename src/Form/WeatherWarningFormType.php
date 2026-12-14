<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\WeatherWarning;
use App\Enum\Country;
use App\Twig\RegionExtension;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Formularz ostrzeżenia pogodowego w panelu administratora (WF-21).
 * Region wybieramy z regionów miejscowości danego kraju (te same nazwy co na mapie);
 * brak regionu = ostrzeżenie dla całego kraju. Godziny wpisujemy w czasie polskim, w bazie są w UTC.
 */
final class WeatherWarningFormType extends AbstractType
{
    public const TYPES = ['storm', 'wind', 'rain', 'snow', 'frost', 'heat', 'fog', 'flood'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, list<string>> $regions */
        $regions = $options['regions'];
        $grouped = [];
        foreach (Country::cases() as $c) {
            $list = $regions[$c->value] ?? [];
            // Etykieta w języku panelu (PL: „zachodniopomorskie”), wartość = nazwa z bazy.
            $labels = array_map(static fn (string $r) => RegionExtension::label($r, $options['locale']), $list);
            $group = array_combine($labels, $list);
            uksort($group, (new \Collator($options['locale']))->compare(...));
            $grouped[$c->label($options['locale'])] = $group;
        }

        $time = [
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'model_timezone' => 'UTC',
            'view_timezone' => 'Europe/Warsaw',
            'with_seconds' => false,
            'constraints' => [new Assert\NotNull()],
        ];

        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'admin.warnings.field.type',
                'choices' => array_combine(array_map(static fn (string $t) => 'warn.type.'.$t, self::TYPES), self::TYPES),
            ])
            ->add('level', ChoiceType::class, [
                'label' => 'admin.warnings.field.level',
                'choices' => ['warn.level_1' => 1, 'warn.level_2' => 2, 'warn.level_3' => 3],
            ])
            ->add('country', EnumType::class, [
                'class' => Country::class,
                'label' => 'admin.warnings.field.country',
                'choice_label' => static fn (Country $c) => 'country.'.$c->value,
            ])
            ->add('region', ChoiceType::class, [
                'label' => 'admin.warnings.field.region',
                'help' => 'admin.warnings.help.region',
                'required' => false,
                'placeholder' => 'admin.warnings.field.whole_country',
                'choices' => $grouped,
                'choice_translation_domain' => false,
            ])
            ->add('startsAt', DateTimeType::class, ['label' => 'admin.warnings.field.starts_at'] + $time)
            ->add('endsAt', DateTimeType::class, ['label' => 'admin.warnings.field.ends_at'] + $time)
            ->add('titlePl', TextType::class, [
                'label' => 'admin.warnings.field.title_pl',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 160)],
            ])
            ->add('titleEn', TextType::class, [
                'label' => 'admin.warnings.field.title_en',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 160)],
            ])
            ->add('descriptionPl', TextareaType::class, [
                'label' => 'admin.warnings.field.description_pl',
                'empty_data' => '',
                'attr' => ['rows' => 4],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 2000)],
            ])
            ->add('descriptionEn', TextareaType::class, [
                'label' => 'admin.warnings.field.description_en',
                'empty_data' => '',
                'attr' => ['rows' => 4],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 2000)],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('regions');
        $resolver->setAllowedTypes('regions', 'array');
        $resolver->setDefaults([
            'locale' => 'pl',
            'data_class' => WeatherWarning::class,
            'constraints' => [
                new Assert\Callback(static function (WeatherWarning $w, ExecutionContextInterface $context): void {
                    if ($w->getEndsAt() <= $w->getStartsAt()) {
                        $context->buildViolation('admin.warnings.error.ends_before')->atPath('endsAt')->addViolation();
                    }
                    $regions = $context->getRoot()->getConfig()->getOption('regions');
                    if ($w->getRegion() !== null && !\in_array($w->getRegion(), $regions[$w->getCountry()->value] ?? [], true)) {
                        $context->buildViolation('admin.warnings.error.region')->atPath('region')->addViolation();
                    }
                }),
            ],
        ]);
    }
}
