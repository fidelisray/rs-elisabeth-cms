<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Cms;

use App\Support\PublicFormInputGuard;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class StoreFeedbackApiRequest extends FormRequest
{
    /**
     * Nilai harus sama persis dengan pilihan di formulir Web Frontend
     * (app/Http/Requests/StoreFeedbackRequest.php dan FeedbackController::index).
     */
    public const RELATIONS = [
        'Diri Sendiri',
        'Orang Tua',
        'Suami/Istri',
        'Saudara Kandung',
        'Anak Kandung',
        'Lainnya',
    ];

    public const CATEGORIES = [
        'Pelayanan Medis (Tindakan medis, penegakan diagnosis, penundaan pelayanan, dll)',
        'Pelayanan Non Medis (Prosedur pendaftaran, pembayaran, klaim asuransi, dll)',
        'Fasilitas & Sarana Prasarana',
        'Tarif dan biaya pemeriksaan',
        'Etika dan perilaku petugas',
        'Lainnya',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawReporter = $this->input('reporter_name');
        $rawPatient = $this->input('patient_name');
        $rawPhone = $this->input('phone_number');
        $rawRelationOther = $this->input('relation_other');
        $rawCategoryOther = $this->input('category_other');
        $rawDetail = $this->input('complaint_detail');
        $rawSolution = $this->input('expected_solution');

        $this->merge([
            'reporter_name' => $this->isScalarText($rawReporter)
                ? PublicFormInputGuard::normalizePersonName((string) $rawReporter)
                : $rawReporter,
            'patient_name' => $this->isScalarText($rawPatient)
                ? PublicFormInputGuard::normalizePersonName((string) $rawPatient)
                : $rawPatient,
            'phone_number' => $this->isScalarText($rawPhone)
                ? PublicFormInputGuard::normalizePhone((string) $rawPhone)
                : $rawPhone,
            'relation_other' => $rawRelationOther === null
                ? null
                : ($this->isScalarText($rawRelationOther) ? $this->nullableNormalizedName((string) $rawRelationOther) : $rawRelationOther),
            'category_other' => $rawCategoryOther === null
                ? null
                : ($this->isScalarText($rawCategoryOther) ? $this->nullableNormalizedName((string) $rawCategoryOther) : $rawCategoryOther),
            'complaint_detail' => $this->isScalarText($rawDetail)
                ? PublicFormInputGuard::normalizeMessage((string) $rawDetail)
                : $rawDetail,
            'expected_solution' => $this->isScalarText($rawSolution)
                ? PublicFormInputGuard::normalizeMessage((string) $rawSolution)
                : $rawSolution,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $personNameRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! PublicFormInputGuard::isValidPersonName($value) || PublicFormInputGuard::containsSqlInjectionSignature($value)) {
                $fail("Nama hanya boleh berisi huruf, spasi, dan tanda baca nama umum (., '-).");
            }
        };

        $shortLabelRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! PublicFormInputGuard::isValidShortLabel($value)) {
                $fail('Input mengandung pola karakter yang tidak diizinkan.');
            }
        };

        $sqlGuardRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && PublicFormInputGuard::containsSqlInjectionSignature($value)) {
                $fail('Input mengandung pola karakter yang tidak diizinkan.');
            }
        };

        return [
            'hp_website' => ['nullable', 'max:0'],
            'reporter_name' => ['required', 'string', 'min:2', 'max:150', $personNameRule],
            'relation_to_patient' => ['required', 'string', Rule::in(self::RELATIONS)],
            'relation_other' => ['nullable', 'required_if:relation_to_patient,Lainnya', 'string', 'max:150', $shortLabelRule],
            'patient_name' => ['required', 'string', 'min:2', 'max:150', $personNameRule],
            'phone_number' => [
                'required',
                'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PublicFormInputGuard::isValidPhone($value)) {
                        $fail('Nomor telepon / WhatsApp tidak valid. Sertakan kode area untuk telepon rumah (contoh: 024 8310076) atau kode negara untuk nomor luar negeri (contoh: +65).');
                    }
                },
            ],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'category_other' => ['nullable', 'string', 'max:150', $shortLabelRule],
            'complaint_detail' => ['required', 'string', 'min:10', 'max:3000', $sqlGuardRule],
            'expected_solution' => ['required', 'string', 'min:5', 'max:1500', $sqlGuardRule],
            'locale' => ['nullable', 'string', 'in:id,en'],
            'source' => ['nullable', 'string', 'in:web_public'],
            'submitted_at' => ['nullable', 'date'],
        ];
    }

    /**
     * Respons validasi JSON standar (422), konsisten dengan API CMS lain.
     */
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

    private function nullableNormalizedName(string $value): ?string
    {
        $normalized = PublicFormInputGuard::normalizePersonName($value);

        return $normalized !== '' ? $normalized : null;
    }
}
