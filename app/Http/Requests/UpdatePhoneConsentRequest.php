<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePhoneConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function contactId(): int
    {
        return $this->integer('contact_id');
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
            'sms_auth_consent' => ['required', 'boolean'],
        ];
    }
}
