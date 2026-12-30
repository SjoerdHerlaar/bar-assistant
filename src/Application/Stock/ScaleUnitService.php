<?php

declare(strict_types=1);

namespace BarAssistant\Application\Stock;

use DateTimeImmutable;
use BarAssistant\Domain\Bar\BarId;
use BarAssistant\Domain\Stock\Barcode;
use BarAssistant\Domain\Stock\ScaleUnit;
use BarAssistant\Domain\Stock\ScaleReading;
use BarAssistant\Domain\Stock\ScaleUnitRepository;
use BarAssistant\Domain\Stock\StockSettingsRepository;
use BarAssistant\Application\Stock\DTO\ScaleUnitResult;
use BarAssistant\Application\Exception\EntityNotFoundException;

final readonly class ScaleUnitService
{
    public function __construct(
        private StockSettingsRepository $stockSettingsRepository,
        private ScaleUnitRepository $scaleUnitRepository,
    ) {
    }

    public function getStatus(int $barId, DateTimeImmutable $now): ScaleUnitResult
    {
        $scaleUnit = $this->scaleUnitRepository->findByBarId($this->getBarWithStock($barId));

        return $scaleUnit === null ? ScaleUnitResult::neverSeen() : ScaleUnitResult::fromDomain($scaleUnit, $now);
    }

    public function receiveHeartbeat(int $barId, DateTimeImmutable $now): void
    {
        $barId = $this->getBarWithStock($barId);
        $lastReading = $this->scaleUnitRepository->findByBarId($barId)?->lastReading;

        $this->scaleUnitRepository->save($barId, ScaleUnit::create($now, $lastReading));
    }

    /**
     * Only remembers the reading, the stock stays the same
     */
    public function receiveReading(int $barId, string $barcode, float $weightG, DateTimeImmutable $now): void
    {
        $barId = $this->getBarWithStock($barId);
        $reading = ScaleReading::create(Barcode::fromString($barcode), $weightG, $now);

        $this->scaleUnitRepository->save($barId, ScaleUnit::create($now, $reading));
    }

    private function getBarWithStock(int $barId): BarId
    {
        $barId = new BarId($barId);
        if ($this->stockSettingsRepository->findByBarId($barId)?->isTrackingEnabled !== true) {
            throw new EntityNotFoundException('This bar does not track stock');
        }

        return $barId;
    }
}
