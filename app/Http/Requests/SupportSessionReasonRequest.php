<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use Illuminate\Foundation\Http\FormRequest;

class SupportSessionReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(SystemPermissionCode::ClientsManage->value)
            || $this->user()?->can(SystemPermissionCode::SupportSessionsOpen->value)
            || false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
