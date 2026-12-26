<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StartAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120']];
    }

    public function messages(): array
    {
        return ['name.*' => 'Informe seu nome, com até 120 caracteres.'];
    }
}
