<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreStockConversionRequest extends FormRequest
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
            'batch_id' => ['required', 'integer', 'exists:inventory_batches,id'],
            'source_variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id'],
            'target_variant_unit_id' => ['required', 'integer', 'exists:product_variant_units,id', 'different:source_variant_unit_id'],
            'source_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_id.required' => 'Vui lòng chọn lô hàng cần chuyển đổi.',
            'source_variant_unit_id.required' => 'Vui lòng chọn đơn vị nguồn.',
            'target_variant_unit_id.required' => 'Vui lòng chọn đơn vị đích.',
            'target_variant_unit_id.different' => 'Đơn vị đích phải khác đơn vị nguồn.',
            'source_quantity.required' => 'Vui lòng nhập số lượng chuyển đổi.',
            'source_quantity.min' => 'Số lượng chuyển đổi phải lớn hơn hoặc bằng 1.',
            'reason.required' => 'Vui lòng nhập lý do chuyển đổi đơn vị.',
            'reason.min' => 'Lý do chuyển đổi tối thiểu 3 ký tự.',
        ];
    }
}
