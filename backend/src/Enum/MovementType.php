<?php

declare(strict_types=1);

namespace App\Enum;

enum MovementType: string
{
    case IN = 'IN';
    case OUT = 'OUT';
    case ADJUSTMENT = 'ADJUSTMENT';
}
