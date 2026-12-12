<?php

declare(strict_types=1);

namespace App\Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateVariantUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'conversion_factor' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'sku' => ['nullable', 'string', 'max:64'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_sellable_online' => ['nullable', 'boolean'],
            'is_sellable_pos' => ['nullable', 'boolean'],
            'is_purchasable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'conversion_factor.integer' => 'Hệ số quy đổi phải là số nguyên dương.',
            'conversion_factor.min' => 'Hệ số quy đổi phải lớn hơn hoặc bằng 1.',
        ];
    }
}
