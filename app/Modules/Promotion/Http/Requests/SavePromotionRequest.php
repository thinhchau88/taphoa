<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Http\Requests;

use App\Modules\Promotion\Enums\DiscountType;
use App\Modules\Promotion\Enums\PromotionScope;
use App\Shared\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create and update share these rules; `promotionId` route parameter marks an update. */
final class SavePromotionRequest extends FormRequest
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
        $id = $this->route('promotionId');

        return [
            'code' => [$id === null ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('promotions', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'scope' => ['required', Rule::enum(PromotionScope::class)],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'is_stackable' => ['nullable', 'boolean'],
            'applies_to_all_groups' => ['nullable', 'boolean'],
            'customer_group_ids' => ['nullable', 'array'],
            'customer_group_ids.*' => ['integer', 'exists:customer_groups,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'usage_limit_total' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($this->input('discount_type') === DiscountType::PERCENT->value && (float) $this->input('discount_value') > 100) {
                $v->errors()->add('discount_value', 'Phần trăm giảm không được vượt quá 100.');
            }
            $scope = $this->input('scope');
            if ($scope === PromotionScope::PRODUCT->value && (array) $this->input('product_ids', []) === []) {
                $v->errors()->add('product_ids', 'Hãy chọn ít nhất một sản phẩm.');
            }
            if ($scope === PromotionScope::CATEGORY->value && (array) $this->input('category_ids', []) === []) {
                $v->errors()->add('category_ids', 'Hãy chọn ít nhất một danh mục.');
            }
            if (! $this->boolean('applies_to_all_groups') && (array) $this->input('customer_group_ids', []) === []) {
                $v->errors()->add('customer_group_ids', 'Hãy chọn ít nhất một nhóm khách hàng hoặc áp dụng cho tất cả nhóm.');
            }
        });
    }

    /**
     * Validated data with booleans normalised and dates converted from shop time to UTC.
     *
     * @return array<string, mixed>
     */
    public function promotionAttributes(BusinessTime $time): array
    {
        $data = $this->validated();
        $data['is_stackable'] = $this->boolean('is_stackable');
        $data['applies_to_all_groups'] = $this->boolean('applies_to_all_groups');
        $data['is_active'] = $this->boolean('is_active');
        $data['starts_at'] = filled($data['starts_at'] ?? null) ? $time->fromDisplay((string) $data['starts_at']) : null;
        $data['ends_at'] = filled($data['ends_at'] ?? null) ? $time->fromDisplay((string) $data['ends_at']) : null;
        $data['min_order_amount'] = $data['min_order_amount'] ?? '0';

        return $data;
    }
}
