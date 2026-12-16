<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ApplicantStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Screening = 'screening';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Screening => 'Screening',
            self::Interview => 'Interview',
            self::Offer => 'Offer',
            self::Hired => 'Hired',
            self::Rejected => 'Rejected',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Screening => 'gray',
            self::Interview => 'warning',
            self::Offer => 'primary',
            self::Hired => 'success',
            self::Rejected => 'danger',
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

    /** @return array<string, string> value => color */
    public static function colors(): array
    {
        return array_column(
            array_map(fn ($case) => ['key' => $case->value, 'color' => $case->color()], self::cases()),
            'color', 'key'
        );
    }
}
