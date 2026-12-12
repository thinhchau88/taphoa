<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Requests;

use App\Modules\Promotion\Enums\DiscountType;
use App\Shared\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveProductDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_unit_id' => ['nullable', 'integer', 'exists:product_variant_units,id'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($this->input('discount_type') === DiscountType::PERCENT->value && (float) $this->input('discount_value') > 100) {
                $v->errors()->add('discount_value', 'Phần trăm giảm giá không được vượt quá 100%.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function discountAttributes(BusinessTime $time): array
    {
        $data = $this->validated();
        $data['product_variant_unit_id'] = filled($data['product_variant_unit_id'] ?? null)
            ? (int) $data['product_variant_unit_id']
            : null;
        $data['is_active'] = $this->boolean('is_active');
        $data['starts_at'] = filled($data['starts_at'] ?? null) ? $time->fromDisplay((string) $data['starts_at']) : null;
        $data['ends_at'] = filled($data['ends_at'] ?? null) ? $time->fromDisplay((string) $data['ends_at']) : null;

        return $data;
    }
}
