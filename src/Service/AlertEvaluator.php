<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AlertRule;
use App\Entity\City;
use App\Entity\Notification;
use App\Entity\Station;
use App\Repository\AlertRuleRepository;
use App\Repository\NotificationRepository;
use App\Repository\StationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Sprawdza aktywne reguly alertow na najblizsze 24 h (z cooldownem 24 h) i czysci stare powiadomienia.
 */
final class AlertEvaluator
{
    public const COOLDOWN_HOURS = 24;
    public const WINDOW_HOURS = 24;
    public const RETENTION_DAYS = 30;

    public function __construct(
        private readonly AlertRuleRepository $rules,
        private readonly NotificationRepository $notifications,
        private readonly StationRepository $stations,
        private readonly WeatherInterpolator $interpolator,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{checked: int, triggered: int, cleaned: int}
     */
    public function evaluateAll(?\DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        $activeRules = $this->rules->findAllActive();
        $activeStations = $activeRules !== [] ? $this->stations->findAllActive() : [];

        /** @var array<int, list<array{at: \DateTimeImmutable, temperature: float, precipitation: float, windSpeed: float}>> $forecastCache */
        $forecastCache = [];
        $triggered = 0;

        foreach ($activeRules as $rule) {
            $city = $rule->getCity();
            $cid = $city->getId();
            if (!isset($forecastCache[$cid])) {
                $forecastCache[$cid] = $this->upcomingWindow($city, $activeStations, $now);
            }

            if ($this->triggerIfMatched($rule, $forecastCache[$cid], $now) !== null) {
                ++$triggered;
            }
        }

        if ($triggered > 0) {
            $this->em->flush();
        }

        $cleaned = $this->cleanup($now);

        return [
            'checked' => \count($activeRules),
            'triggered' => $triggered,
            'cleaned' => $cleaned,
        ];
    }

    /**
     * Natychmiastowe sprawdzenie jednej reguły (np. tuż po jej dodaniu przez użytkownika).
     */
    public function evaluateSingle(AlertRule $rule, ?\DateTimeImmutable $now = null): ?Notification
    {
        if (!$rule->isActive()) {
            return null;
        }

        $now = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        $steps = $this->upcomingWindow($rule->getCity(), null, $now);
        $notification = $this->triggerIfMatched($rule, $steps, $now);

        if ($notification !== null) {
            $this->em->flush();
        }

        return $notification;
    }

    /** Usuwa powiadomienia starsze niz RETENTION_DAYS dni. */
    public function cleanup(?\DateTimeImmutable $now = null): int
    {
        $now = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));

        return $this->notifications->deleteOlderThan($now->modify(sprintf('-%d days', self::RETENTION_DAYS)));
    }

    /**
     * @param list<Station>|null $activeStations
     *
     * @return list<array{at: \DateTimeImmutable, temperature: float, precipitation: float, windSpeed: float}>
     */
    private function upcomingWindow(City $city, ?array $activeStations, \DateTimeImmutable $now): array
    {
        $nearest = $this->interpolator->nearestStations($city->getLatitude(), $city->getLongitude(), $activeStations);
        $steps = $this->interpolator->forecastFor($nearest, $now);
        $horizon = $now->modify(sprintf('+%d hours', self::WINDOW_HOURS));

        return array_values(array_filter(
            $steps,
            static fn (array $s): bool => $s['at'] <= $horizon,
        ));
    }

    /**
     * @param list<array{at: \DateTimeImmutable, temperature: float, precipitation: float, windSpeed: float}> $steps
     */
    private function triggerIfMatched(AlertRule $rule, array $steps, \DateTimeImmutable $now): ?Notification
    {
        $last = $rule->getLastTriggeredAt();
        if ($last !== null && $last > $now->modify(sprintf('-%d hours', self::COOLDOWN_HOURS))) {
            return null;
        }

        $bestStep = null;
        $bestValue = null;

        foreach ($steps as $step) {
            $value = match ($rule->getMetric()) {
                AlertRule::METRIC_PRECIPITATION => $step['precipitation'],
                AlertRule::METRIC_WIND => $step['windSpeed'],
                default => $step['temperature'],
            };

            if (!$rule->matches($value)) {
                continue;
            }

            // Bierzemy najbardziej skrajna wartosc w oknie 24 h (min dla <, max dla >).
            $isMoreExtreme = $bestValue === null
                || ($rule->getOperator() === AlertRule::OP_LT ? $value < $bestValue : $value > $bestValue);

            if ($isMoreExtreme) {
                $bestValue = $value;
                $bestStep = $step;
            }
        }

        if ($bestStep === null || $bestValue === null) {
            return null;
        }

        $notification = new Notification(
            user: $rule->getUser(),
            alertRule: $rule,
            city: $rule->getCity(),
            metric: $rule->getMetric(),
            operator: $rule->getOperator(),
            threshold: $rule->getThreshold(),
            measuredValue: $bestValue,
            forecastAt: $bestStep['at'],
        );

        $rule->setLastTriggeredAt($now);
        $this->em->persist($notification);

        return $notification;
    }
}
