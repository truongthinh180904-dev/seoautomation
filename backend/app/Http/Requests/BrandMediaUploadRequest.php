<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BrandMediaUploadRequest extends FormRequest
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
            'images' => ['required', 'array', 'min:1', 'max:15'],
            'images.*' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'pool' => ['nullable', 'string', 'in:brand,stock,ai'],
            'alt' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'images.required' => 'Vui lòng chọn ít nhất 1 hình ảnh để tải lên.',
            'images.*.image' => 'Tệp tải lên phải là hình ảnh hợp lệ (JPG, PNG, WebP).',
            'images.*.mimes' => 'Chỉ hỗ trợ định dạng JPG, PNG hoặc WebP.',
            'images.*.max' => 'Mỗi hình ảnh tối đa 10MB.',
        ];
    }
}
