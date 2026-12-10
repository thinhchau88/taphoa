<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class UpdateCustomerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::guard('customer')->check();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customerId = (int) Auth::guard('customer')->id();

        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20', Rule::unique('customers', 'phone')->ignore($customerId)],
            'email' => ['nullable', 'string', 'email', 'max:191', Rule::unique('customers', 'email')->ignore($customerId)],
        ];
    }
}
