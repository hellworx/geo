<?php

namespace Geo\Algorithm;

use Geo\Model\Metadata\Bounds;

final class StatisticsResult
{
    private int $featureCount;
    private int $waypointCount;
    private int $routeCount;
    private int $trackCount;
    private int $segmentCount;
    private int $pointCount;
    private float $length;
    /** @var list<float> */
    private array $trackLengths;
    /** @var list<list<float>> */
    private array $segmentLengths;
    /** @var list<float> */
    private array $routeLengths;
    private ?Bounds $bounds;
    private ?\DateTimeImmutable $startTime;
    private ?\DateTimeImmutable $endTime;
    private float $elapsedSeconds;
    private float $movingSeconds;
    private ?float $minElevation;
    private ?float $maxElevation;
    private float $elevationGain;
    private float $elevationLoss;
    private ?float $maxSpeed;
    private ?float $averageSpeed;

    /**
     * @param list<float> $trackLengths
     * @param list<list<float>> $segmentLengths
     * @param list<float> $routeLengths
     */
    public function __construct(
        int $featureCount,
        int $waypointCount,
        int $routeCount,
        int $trackCount,
        int $segmentCount,
        int $pointCount,
        float $length,
        array $trackLengths,
        array $segmentLengths,
        array $routeLengths,
        ?Bounds $bounds,
        ?\DateTimeImmutable $startTime,
        ?\DateTimeImmutable $endTime,
        float $elapsedSeconds,
        float $movingSeconds,
        ?float $minElevation,
        ?float $maxElevation,
        float $elevationGain,
        float $elevationLoss,
        ?float $maxSpeed,
        ?float $averageSpeed
    ) {
        $this->featureCount = $featureCount;
        $this->waypointCount = $waypointCount;
        $this->routeCount = $routeCount;
        $this->trackCount = $trackCount;
        $this->segmentCount = $segmentCount;
        $this->pointCount = $pointCount;
        $this->length = $length;
        $this->trackLengths = $trackLengths;
        $this->segmentLengths = $segmentLengths;
        $this->routeLengths = $routeLengths;
        $this->bounds = $bounds;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->elapsedSeconds = $elapsedSeconds;
        $this->movingSeconds = $movingSeconds;
        $this->minElevation = $minElevation;
        $this->maxElevation = $maxElevation;
        $this->elevationGain = $elevationGain;
        $this->elevationLoss = $elevationLoss;
        $this->maxSpeed = $maxSpeed;
        $this->averageSpeed = $averageSpeed;
    }

    public function getFeatureCount(): int
    {
        return $this->featureCount;
    }

    public function getWaypointCount(): int
    {
        return $this->waypointCount;
    }

    public function getRouteCount(): int
    {
        return $this->routeCount;
    }

    public function getTrackCount(): int
    {
        return $this->trackCount;
    }

    public function getSegmentCount(): int
    {
        return $this->segmentCount;
    }

    public function getPointCount(): int
    {
        return $this->pointCount;
    }

    public function getLength(): float
    {
        return $this->length;
    }

    /**
     * @return list<float>
     */
    public function getTrackLengths(): array
    {
        return $this->trackLengths;
    }

    /**
     * @return list<list<float>>
     */
    public function getSegmentLengths(): array
    {
        return $this->segmentLengths;
    }

    /**
     * @return list<float>
     */
    public function getRouteLengths(): array
    {
        return $this->routeLengths;
    }

    public function getBounds(): ?Bounds
    {
        return $this->bounds;
    }

    public function getStartTime(): ?\DateTimeImmutable
    {
        return $this->startTime;
    }

    public function getEndTime(): ?\DateTimeImmutable
    {
        return $this->endTime;
    }

    public function getElapsedSeconds(): float
    {
        return $this->elapsedSeconds;
    }

    public function getMovingSeconds(): float
    {
        return $this->movingSeconds;
    }

    public function getStoppedSeconds(): float
    {
        return max(0.0, $this->elapsedSeconds - $this->movingSeconds);
    }

    public function getMinElevation(): ?float
    {
        return $this->minElevation;
    }

    public function getMaxElevation(): ?float
    {
        return $this->maxElevation;
    }

    public function getElevationGain(): float
    {
        return $this->elevationGain;
    }

    public function getElevationLoss(): float
    {
        return $this->elevationLoss;
    }

    public function getMaxSpeed(): ?float
    {
        return $this->maxSpeed;
    }

    public function getAverageSpeed(): ?float
    {
        return $this->averageSpeed;
    }
}
