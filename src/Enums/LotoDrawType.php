<?php

namespace LHDev\LotoRo\Enums;

enum LotoDrawType: string
{
    case LOTO_649 = '6/49';
    case LOTO_540 = '5/40';

    /**
     * Accepts both the short (649, 540) and the full (6/49, 5/40) notations.
     */
    public static function fromInput(mixed $value): ?self
    {
        if($value instanceof self) {
            return $value;
        }

        return match(is_scalar($value) ? (string)$value : null) {
            '649', '6/49' => self::LOTO_649,
            '540', '5/40' => self::LOTO_540,
            default => null,
        };
    }

    /**
     * The highest number that can be drawn.
     */
    public function maxNumber(): int
    {
        return match($this) {
            self::LOTO_649 => 49,
            self::LOTO_540 => 40,
        };
    }
}
