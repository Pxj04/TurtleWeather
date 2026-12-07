<?php

declare(strict_types=1);

namespace App\Form;

use App\Admin\ForecastData;
use App\Entity\Station;
use App\Enum\WeatherCondition;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Formularz prognozy w panelu administratora (WF-35).
 * Godzina w UTC — tak jak zapisujemy prognozy w bazie (SRS 7), co 3 godziny (00, 03, 06 … 21).
 * Źródło ustawia kontroler (zawsze „administrator”), więc nie ma go w formularzu.
 */
final class ForecastFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('station', EntityType::class, [
                'class' => Station::class,
                'label' => 'admin.forecasts.field.station',
                'placeholder' => 'admin.forecasts.field.station_placeholder',
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('s')->orderBy('s.country')->addOrderBy('s.name'),
                'choice_label' => static fn (Station $s) => \sprintf('%s · %s (%s)', $s->getCountry()->value, $s->getName(), $s->getCode()),
                'constraints' => [new Assert\NotNull()],
            ])
            ->add('forecastAt', DateTimeType::class, [
                'label' => 'admin.forecasts.field.forecast_at',
                'help' => 'admin.forecasts.help.forecast_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
                'with_seconds' => false,
                'attr' => ['step' => 10800],
                'constraints' => [
                    new Assert\NotNull(),
                    new Assert\Callback(static function (?\DateTimeImmutable $at, ExecutionContextInterface $context): void {
                        if ($at !== null && ((int) $at->format('G') % 3 !== 0 || $at->format('i') !== '00')) {
                            $context->buildViolation('admin.forecasts.error.hour')->setTranslationDomain('messages')->addViolation();
                        }
                    }),
                ],
            ])
            ->add('condition', EnumType::class, [
                'class' => WeatherCondition::class,
                'label' => 'admin.forecasts.field.condition',
                'choice_label' => static fn (WeatherCondition $c) => $c->translationKey(),
            ])
            ->add('temperature', NumberType::class, [
                'label' => 'admin.forecasts.field.temperature',
                'scale' => 1, 'html5' => true, 'attr' => ['step' => 0.1],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -60, max: 60)],
            ])
            ->add('feelsLike', NumberType::class, [
                'label' => 'admin.forecasts.field.feels_like',
                'scale' => 1, 'html5' => true, 'attr' => ['step' => 0.1],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: -70, max: 70)],
            ])
            ->add('windSpeed', NumberType::class, [
                'label' => 'admin.forecasts.field.wind',
                'scale' => 1, 'html5' => true, 'attr' => ['step' => 0.1, 'min' => 0],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 250)],
            ])
            ->add('precipitation', NumberType::class, [
                'label' => 'admin.forecasts.field.precipitation',
                'scale' => 2, 'html5' => true, 'attr' => ['step' => 0.1, 'min' => 0],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 300)],
            ])
            ->add('humidity', IntegerType::class, [
                'label' => 'admin.forecasts.field.humidity',
                'attr' => ['min' => 0, 'max' => 100],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 100)],
            ])
            ->add('pressure', IntegerType::class, [
                'label' => 'admin.forecasts.field.pressure',
                'attr' => ['min' => 870, 'max' => 1085],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 870, max: 1085)],
            ])
            ->add('isLocked', CheckboxType::class, [
                'label' => 'admin.forecasts.field.locked',
                'help' => 'admin.forecasts.help.locked',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ForecastData::class]);
    }
}
