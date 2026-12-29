<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum AllowanceIcon: string implements HasIcon, HasLabel
{
    case Housing = 'housing';
    case Transport = 'transport';
    case Phone = 'phone';
    case Meals = 'meals';
    case Travel = 'travel';
    case Duty = 'duty';
    case Risk = 'risk';
    case Education = 'education';
    case Location = 'location';
    case Other = 'other';

    public function getLabel(): string
    {
        return $this->name;
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Housing => 'heroicon-o-home',
            self::Transport => 'heroicon-o-truck',
            self::Phone => 'heroicon-o-phone',
            self::Meals => 'heroicon-o-cake',
            self::Travel => 'heroicon-o-paper-airplane',
            self::Duty => 'heroicon-o-briefcase',
            self::Risk => 'heroicon-o-shield-exclamation',
            self::Education => 'heroicon-o-academic-cap',
            self::Location => 'heroicon-o-map-pin',
            self::Other => 'heroicon-o-banknotes',
        };
    }

    /** The icon that fits an allowance's English name. */
    public static function guess(string $name): self
    {
        $words = [
            [self::Housing, ['hous', 'rent', 'accommodation']],
            [self::Transport, ['transport', 'car ', 'vehicle', 'fuel', 'mileage']],
            [self::Phone, ['phone', 'mobile', 'telephone', 'internet']],
            [self::Meals, ['meal', 'food', 'subsistence']],
            [self::Travel, ['travel', 'flight']],
            [self::Duty, ['duty', 'acting', 'responsibility', 'management', 'entertainment']],
            [self::Risk, ['risk', 'hazard', 'danger']],
            [self::Education, ['education', 'school', 'training']],
            [self::Location, ['site', 'location', 'field', 'remote']],
        ];

        foreach ($words as [$icon, $needles]) {
            if (Str::contains(Str::lower($name).' ', $needles)) {
                return $icon;
            }
        }

        return self::Other;
    }
}
