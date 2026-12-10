<?php

declare(strict_types=1);

namespace App\Modules\Product\Enums;

enum AttributeInputType: string
{
    case SELECT = 'SELECT';
    case TEXT = 'TEXT';
    case NUMBER = 'NUMBER';
}
