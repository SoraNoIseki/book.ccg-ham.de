<?php

namespace Soranoiseki\BookGroup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Soranoiseki\BookGroup\Services\FinanceRecordService;

class SaveFinanceRequest extends FormRequest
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
            'income' => ['required', 'array', 'size:' . count(FinanceRecordService::INCOME_SLOTS)],
            'expense' => ['required', 'array', 'size:' . count(FinanceRecordService::EXPENSE_SLOTS)],
            'figures' => ['present', 'array'],
            'income.*.note' => ['nullable', 'string', 'max:200'],
            'income.*.amount' => ['nullable', 'numeric', 'between:-100000000,100000000'],
            'expense.*.note' => ['nullable', 'string', 'max:200'],
            'expense.*.amount' => ['nullable', 'numeric', 'between:-100000000,100000000'],
        ];
        foreach (FinanceRecordService::FIGURES as $name) {
            $rules["figures.$name"] = ['nullable', 'numeric', 'between:-1000000000,1000000000'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'income.*.amount' => '进项金额',
            'expense.*.amount' => '支出金额',
            'income.*.note' => '进项名称',
            'expense.*.note' => '支出名称',
        ];
    }
}
