<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ApproverType: string implements HasLabel
{
    case DirectManager = 'direct_manager';
    case Role = 'role';
    case User = 'user';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::DirectManager => 'Employee\'s direct manager',
            self::Role => 'Someone with a role',
            self::User => 'A specific user',
        };
    }

    /** @return array<string, string> value => label */
    public static function labels(): array
    {
        return array_column(
            array_map(fn ($case) => ['key' => $case->value, 'label' => $case->label()], self::cases()),
            'label', 'key'
        );
    }
}
