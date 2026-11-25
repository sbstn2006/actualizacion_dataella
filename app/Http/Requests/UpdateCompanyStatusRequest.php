<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(RecordStatus::class)],
            'reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
