<?php

namespace App\Http\Requests;

use App\Services\PhoneVerification\ColombianMobileNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePhoneContactRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone)) {
            $this->merge(['phone' => ColombianMobileNumber::clean($phone)]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function phone(): string
    {
        return $this->string('phone')->toString();
    }

    public function replaceContactId(): ?int
    {
        return $this->filled('replace_contact_id')
            ? $this->integer('replace_contact_id')
            : null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:16', 'regex:/^(?:\+?57)?3\d{9}\z/'],
            'sms_auth_consent' => ['accepted'],
            'replace_contact_id' => [
                'nullable',
                'integer',
                Rule::exists('user_phone_contacts', 'id')
                    ->where('user_id', $this->user()->getAuthIdentifier()),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => 'Ingresa un número celular colombiano.',
            'phone.regex' => 'Usa un celular colombiano de 10 dígitos que comience por 3.',
            'sms_auth_consent.accepted' => 'Debes autorizar el envío de códigos de autenticación por SMS.',
        ];
    }
}
