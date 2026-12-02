<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageCompany() ?? false;
    }

    public function rules(): array
    {
        return [
            'logo' => ['nullable', 'image', 'max:2048'],
            'pdf_header' => [
                'nullable',
                'image',
                'mimes:png,jpg,jpeg',
                'max:2048',
                Rule::dimensions()->width(Company::PDF_HEADER_WIDTH)->height(Company::PDF_HEADER_HEIGHT),
            ],
            'pdf_footer' => [
                'nullable',
                'image',
                'mimes:png,jpg,jpeg',
                'max:2048',
                Rule::dimensions()->width(Company::PDF_FOOTER_WIDTH)->height(Company::PDF_FOOTER_HEIGHT),
            ],
            'remove_pdf_header' => ['nullable', 'boolean'],
            'remove_pdf_footer' => ['nullable', 'boolean'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'pic_email' => ['nullable', 'email', 'max:255'],
            'pic_phone' => ['nullable', 'string', 'max:50'],
            'invoice_number_prefix' => ['nullable', 'string', 'max:20'],
            'invoice_number_format' => ['nullable', 'string', 'max:100'],
            'invoice_number_padding' => ['nullable', 'integer', 'min:1', 'max:10'],
            'invoice_next_number' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'pdf_header.dimensions' => 'Resolusi gambar Header PDF harus tepat '.Company::PDF_HEADER_WIDTH.' × '.Company::PDF_HEADER_HEIGHT.' piksel.',
            'pdf_footer.dimensions' => 'Resolusi gambar Footer PDF harus tepat '.Company::PDF_FOOTER_WIDTH.' × '.Company::PDF_FOOTER_HEIGHT.' piksel.',
        ];
    }
}
