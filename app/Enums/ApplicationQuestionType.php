<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The kinds of question an admin can put on a job opening's application form. */
enum ApplicationQuestionType: string implements HasLabel
{
    case ShortText = 'short_text';
    case LongText = 'long_text';
    case YesNo = 'yes_no';
    case SingleChoice = 'single_choice';
    case MultipleChoice = 'multiple_choice';
    case Number = 'number';
    case Date = 'date';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::ShortText => 'Short answer',
            self::LongText => 'Long answer',
            self::YesNo => 'Yes or No',
            self::SingleChoice => 'Choose one',
            self::MultipleChoice => 'Choose any that apply',
            self::Number => 'Number',
            self::Date => 'Date',
        };
    }

    /** Whether the admin lists the answers to pick from. */
    public function hasChoices(): bool
    {
        return $this === self::SingleChoice || $this === self::MultipleChoice;
    }
}
