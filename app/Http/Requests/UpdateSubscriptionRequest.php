<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }

    public function messages(): array
    {
        return ['enabled.*' => '请选择是否登记为开发人员。'];
    }
}
