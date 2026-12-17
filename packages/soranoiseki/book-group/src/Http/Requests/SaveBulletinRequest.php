<?php

namespace Soranoiseki\BookGroup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Soranoiseki\BookGroup\Services\BulletinRecordService;

class SaveBulletinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'content' => ['required', 'array'],
        ];
        foreach (BulletinRecordService::fieldNames() as $name) {
            $rules["content.$name"] = ['nullable', 'string', 'max:20000'];
        }

        return $rules;
    }
}
