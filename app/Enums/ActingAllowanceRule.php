<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * What happens to an employee's allowances while they act in another position.
 */
enum ActingAllowanceRule: string implements HasDescription, HasLabel
{
    case Unchanged = 'unchanged';
    case Inherit = 'inherit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unchanged => 'Leave unchanged',
            self::Inherit => 'Inherit from the acting position',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Unchanged => 'Employees keep exactly the allowances they already have. Percentages stay based on their normal salary, not the acting salary.',
            self::Inherit => 'The allowances of the position they are acting in temporarily replace all of their own, including personal ones. Percentages use the acting salary. Their own come back when the acting ends.',
        };
    }
}
