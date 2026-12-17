<?php

namespace App\Http\Requests;

use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function rules(): array
    {
        $budgetRules = ['nullable', 'integer'];

        if (Schema::hasTable('presupuestos') && Schema::hasColumn('presupuestos', 'idEmpresa')) {
            $budgetRules[] = Rule::exists('presupuestos', 'id')
                ->where('idEmpresa', $this->integer('company_id'));
        } else {
            $budgetRules = ['prohibited'];
        }

        return [
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'priority' => ['required', Rule::enum(ProjectPriority::class)],
            'starts_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'legacy_budget_id' => $budgetRules,
            'manager_user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('idEstado', User::ACTIVE_STATE_ID),
            ],
            'company_product_ids' => ['nullable', 'array', 'max:50'],
            'company_product_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('company_products', 'id')
                    ->where('company_id', $this->integer('company_id'))
                    ->where('status', 'active'),
            ],
        ];
    }
}
