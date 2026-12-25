<?php

namespace Soranoiseki\BookGroup\Http\Requests;

/**
 * Like saving, but the paragraphs of the bulletin must not be empty.
 */
class GenerateBulletinRequest extends SaveBulletinRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        foreach (['year_scripture', 'month_scripture', 'reports', 'pray_items'] as $field) {
            $rules["content.$field"] = ['required', 'string', 'max:20000'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'content.year_scripture' => '年度主题和经文',
            'content.month_scripture' => '本月金句',
            'content.reports' => '报告事项',
            'content.pray_items' => '代祷事项',
        ];
    }
}
