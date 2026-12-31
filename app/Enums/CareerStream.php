<?php

namespace App\Enums;

/** The letter of an employee's career stream, which is followed by a level, e.g. "T2". */
enum CareerStream: string
{
    case Management = 'M';
    case Executive = 'E';
    case Technical = 'T';
    case Support = 'S';

    /** A letter from this list and one digit. Levels usually run from 1 to 4. */
    public const PATTERN = '/^[METS][1-9]$/i';

    public function label(): string
    {
        return $this->name;
    }

    /** What a code such as "T2" stands for: "Technical, level 2". */
    public static function describe(?string $code): ?string
    {
        return preg_match(self::PATTERN, (string) $code) === 1
            ? self::from(strtoupper($code[0]))->label().", level {$code[1]}"
            : null;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $stream): array => [$stream->value, "{$stream->value} – {$stream->label()}"], self::cases()), 1, 0);
    }

    /** @return array<int, string> */
    public static function commonCodes(): array
    {
        return array_merge(...array_map(fn (self $stream): array => array_map(fn (int $level): string => $stream->value.$level, range(1, 4)), self::cases()));
    }
}
