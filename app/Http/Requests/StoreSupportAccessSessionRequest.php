<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupportAccessSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(SystemPermissionCode::ClientsManage->value) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'support_user_id' => ['required', 'integer', 'min:1'],
            'target_user_id' => ['required', 'integer', 'min:1'],
            'module_ids' => ['required', 'array', 'min:1'],
            'module_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'action_ids' => ['sometimes', 'array'],
            'action_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'ticket_reference' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
