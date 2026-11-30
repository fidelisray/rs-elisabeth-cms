<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Cms;

use App\Enums\CrmLeadSourceType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class StoreCrmLeadApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone_number' => preg_replace('/[^0-9+]/', '', (string) $this->input('phone_number', '')),
            'source_type' => trim((string) $this->input('source_type', CrmLeadSourceType::General->value)) ?: CrmLeadSourceType::General->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'hp_website' => ['nullable', 'max:0'],
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone_number' => ['required', 'string', 'min:10', 'max:15', 'regex:/^\+?[0-9]{10,15}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'source_type' => ['required', 'string', Rule::in(CrmLeadSourceType::values())],
            'source_id' => ['nullable', 'integer', 'min:1'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:150'],
            'locale' => ['nullable', 'string', 'in:id,en'],
            'source_channel' => ['nullable', 'string', 'in:web_public,qr_barcode,whatsapp_cta'],
            'submitted_at' => ['nullable', 'date'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'status_code' => 422,
            'message' => 'Data tidak valid.',
            'errors' => $validator->errors(),
        ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY));
    }
}
