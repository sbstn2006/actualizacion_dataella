<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContractProductItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:65535'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'required_with:currency'],
            'currency' => [
                'nullable',
                'string',
                'size:3',
                Rule::in(config('currencies.codes')),
                'required_with:unit_price',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'currency.in' => 'Selecciona una moneda válida de la lista.',
            'currency.required_with' => 'Selecciona una moneda cuando ingreses un precio.',
            'unit_price.required_with' => 'Ingresa un precio cuando selecciones una moneda.',
        ];
    }
}
