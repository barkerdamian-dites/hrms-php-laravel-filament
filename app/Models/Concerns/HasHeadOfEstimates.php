<?php

namespace App\Models\Concerns;

use App\Models\Department;
use App\Models\Ministry;
use App\Models\Unit;

/**
 * The head of estimates is the number of the budget that staff are paid from. A unit without its own uses its
 * department's, and a department without its own uses its ministry's.
 */
trait HasHeadOfEstimates
{
    /** @return array<int, Ministry|Department|Unit|null> Where to look for the number, nearest first. */
    abstract protected function headOfEstimatesPlaces(): array;

    /** The unit, department or ministry whose number applies here. */
    public function headOfEstimatesSource(): Ministry|Department|Unit|null
    {
        return collect($this->headOfEstimatesPlaces())->first(fn (Ministry|Department|Unit|null $place): bool => filled($place?->head_of_estimates));
    }

    public function effectiveHeadOfEstimates(): ?string
    {
        return $this->headOfEstimatesSource()?->head_of_estimates;
    }
}
