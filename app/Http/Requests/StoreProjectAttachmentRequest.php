<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,csv,txt,png,jpg,jpeg,webp'],
            'file_kind' => ['required', Rule::in(['project', 'work', 'process_diagram', 'requirement'])],
            'project_requirement_id' => ['nullable', 'integer', Rule::exists('project_requirements', 'id')],
        ];
    }
}
