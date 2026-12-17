<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(RecordStatus::class)],
        ];
    }
}
