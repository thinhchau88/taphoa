<?php

declare(strict_types=1);

namespace App\Modules\Slider\Contracts;

use App\Modules\Slider\DTOs\SliderData;

interface SliderDirectory
{
    /**
     * @return list<SliderData>
     */
    public function listActive(): array;
}
