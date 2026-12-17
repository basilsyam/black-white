<?php

namespace App\Http\Requests;

use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGrantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageEmployee', [$this->route('employee'), 'employees.manage_permissions']);
    }

    public function rules(): array
    {
        return [
            'permission_version' => ['required', 'integer', 'min:0'],
            'permissions' => ['sometimes', 'array', 'max:'.count(Permissions::keys())],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_diff(Permissions::keys(), [Permissions::INCLUDED]))],
        ];
    }
}
