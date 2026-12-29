<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Cms;

use App\Enums\CrmLeadSourceType;
use App\Support\PublicFormInputGuard;
use Closure;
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
        $rawFullName = $this->input('full_name');
        $rawPhone = $this->input('phone_number');
        $rawEmail = $this->input('email');
        $rawMessage = $this->input('message');
        $rawSourceType = $this->input('source_type', CrmLeadSourceType::General->value);
        $rawLeadTopicId = $this->input('lead_topic_id');
        $rawUtmSource = $this->input('utm_source');
        $rawUtmCampaign = $this->input('utm_campaign');

        $sourceType = is_string($rawSourceType)
            ? trim(PublicFormInputGuard::stripControlChars($rawSourceType))
            : $rawSourceType;

        $this->merge([
            'full_name' => $this->isScalarText($rawFullName)
                ? PublicFormInputGuard::normalizePersonName((string) $rawFullName)
                : $rawFullName,
            'phone_number' => $this->isScalarText($rawPhone)
                ? PublicFormInputGuard::normalizePhone((string) $rawPhone)
                : $rawPhone,
            'email' => $rawEmail === null
                ? null
                : ($this->isScalarText($rawEmail) ? PublicFormInputGuard::normalizeEmail((string) $rawEmail) : $rawEmail),
            'message' => $this->isScalarText($rawMessage)
                ? PublicFormInputGuard::normalizeMessage((string) $rawMessage)
                : $rawMessage,
            'source_type' => ($sourceType === '' || $sourceType === null) ? CrmLeadSourceType::General->value : $sourceType,
            'lead_topic_id' => ($rawLeadTopicId !== null && $rawLeadTopicId !== '') ? $rawLeadTopicId : null,
            'utm_source' => $rawUtmSource === null
                ? null
                : ($this->isScalarText($rawUtmSource) ? PublicFormInputGuard::normalizeUtm((string) $rawUtmSource) : $rawUtmSource),
            'utm_campaign' => $rawUtmCampaign === null
                ? null
                : ($this->isScalarText($rawUtmCampaign) ? PublicFormInputGuard::normalizeUtm((string) $rawUtmCampaign) : $rawUtmCampaign),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'hp_website' => ['nullable', 'max:0'],
            'full_name' => [
                'required',
                'string',
                'min:2',
                'max:150',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidPersonName($value) || PublicFormInputGuard::containsSqlInjectionSignature($value)) {
                        $fail("Nama lengkap hanya boleh berisi huruf, spasi, dan tanda baca nama umum (., '-).");
                    }
                },
            ],
            'phone_number' => [
                'required',
                'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidPhone($value)) {
                        $fail('Nomor telepon / WhatsApp tidak valid. Sertakan kode area untuk telepon rumah (contoh: 024 8310076) atau kode negara untuk nomor luar negeri (contoh: +65).');
                    }
                },
            ],
            'email' => [
                'nullable',
                'string',
                'max:150',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidEmail($value)) {
                        $fail('Format alamat email tidak valid. Gunakan format seperti nama@domain.com.');
                    }
                },
            ],
            'message' => [
                'required',
                'string',
                'min:5',
                'max:2000',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && PublicFormInputGuard::containsSqlInjectionSignature($value)) {
                        $fail('Input mengandung pola karakter yang tidak diizinkan.');
                    }
                },
            ],
            'source_type' => ['required', 'string', Rule::in(CrmLeadSourceType::values())],
            'source_id' => ['nullable', 'integer', 'min:1'],
            'lead_topic_id' => ['nullable', 'integer', 'min:1'],
            'utm_source' => [
                'nullable',
                'string',
                'max:100',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidUtm($value)) {
                        $fail('Parameter sumber kampanye tidak valid.');
                    }
                },
            ],
            'utm_campaign' => [
                'nullable',
                'string',
                'max:150',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidUtm($value)) {
                        $fail('Parameter nama kampanye tidak valid.');
                    }
                },
            ],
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

    private function isScalarText(mixed $value): bool
    {
        return is_string($value) || is_int($value) || is_float($value);
    }
}
