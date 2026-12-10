<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Requests;

use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class UpdateOwnProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::guard('admin')->check();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var AuthorizableAdmin $admin */
        $admin = Auth::guard('admin')->user();
        $adminId = $admin->adminId();

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('admins', 'email')->ignore($adminId)],
            'phone' => ['nullable', 'string', 'max:20', Rule::unique('admins', 'phone')->ignore($adminId)],
            'avatar' => ['nullable', 'image', 'max:2048'],
        ];
    }
}
