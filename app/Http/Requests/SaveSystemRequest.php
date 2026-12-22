<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSystemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('development_system')->ignore($this->route('system'))],
            'owner' => ['required', 'string', 'max:32'],
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => '该系统已登记，请勿重复添加。',
            'name.*' => '请输入不超过 100 个字的系统名称。',
            'owner.*' => '请选择系统 Owner。',
            'enabled.*' => '请选择启用状态。',
        ];
    }
}
