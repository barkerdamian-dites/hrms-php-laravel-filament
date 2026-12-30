<?php

namespace App\Enums;

/** Which holders of a role may approve. "Own" means that of the employee, or of the job opening when hiring. */
enum RoleScope: string
{
    case Anyone = 'anyone';
    case Ministry = 'ministry';
    case Department = 'department';

    /** Steps saved before this choice existed have none: anyone with the role. */
    public static function of(mixed $value): self
    {
        return $value instanceof self ? $value : (self::tryFrom((string) $value) ?? self::Anyone);
    }

    /**
     * @param  string  $whose  e.g. "employee" or "job opening"
     * @return array<string, string>
     */
    public static function options(string $whose): array
    {
        return [
            self::Anyone->value => 'Anyone with this role',
            self::Ministry->value => "Only in the {$whose}'s own ministry",
            self::Department->value => "Only in the {$whose}'s own department",
        ];
    }
}
