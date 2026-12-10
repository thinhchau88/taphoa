<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeCustomerGroupRequest extends FormRequest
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
            'customer_group_id' => ['required', 'integer', 'exists:customer_groups,id'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
