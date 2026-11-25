<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyPhoneContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function contactId(): int
    {
        return $this->integer('contact_id');
    }

    public function code(): string
    {
        return $this->string('code')->toString();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'contact_id' => [
                'required',
                'integer',
                Rule::exists('user_phone_contacts', 'id')
                    ->where('user_id', $this->user()->getAuthIdentifier()),
            ],
            'code' => ['required', 'string', 'regex:/^\d{6}\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Ingresa el código de seis dígitos.',
            'code.regex' => 'El código debe contener seis dígitos.',
        ];
    }
}
