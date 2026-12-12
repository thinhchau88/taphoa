<?php

declare(strict_types=1);

namespace App\Modules\Slider\Http\Requests;

use App\Modules\Slider\Enums\BannerPosition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validation shared by slider and banner forms (the `position` rule applies to banners only). */
final class ContentItemRequest extends FormRequest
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
        $isBanner = $this->routeIs('admin.banners.*');

        return [
            'position' => $isBanner
                ? ['required', Rule::enum(BannerPosition::class)]
                : ['prohibited'],
            'title' => ['required', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:400'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            // Support internal relative paths ("/san-pham", "/khuyen-mai") and http(s) URLs per existing Phase 10 contract;
            // never allow javascript:, data:, ftp:, or protocol-relative "//host".
            'link_url' => ['nullable', 'string', 'max:300', 'regex:~^(https?://[^\s]+|/(?!/)[^\s]*)$~i'],
            'button_text' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'link_url.regex' => 'Liên kết phải là đường dẫn nội bộ (bắt đầu bằng /) hoặc địa chỉ http(s).',
            'image.image' => 'Tệp tải lên phải là hình ảnh.',
            'image.mimes' => 'Ảnh chỉ hỗ trợ JPG, PNG hoặc WEBP.',
            'image.max' => 'Ảnh không được vượt quá 3 MB.',
            'ends_at.after' => 'Ngày kết thúc phải sau ngày bắt đầu.',
        ];
    }
}
