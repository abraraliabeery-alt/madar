<?php

namespace App\Http\Controllers\Facility;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class TaxRateController extends AccountingResourceController
{
    protected const MODEL = TaxRate::class;
    protected const ROUTES = 'tax-rates';
    protected const TITLE = 'معدلات الضريبة';
    protected const NAME = 'tax_name';

    protected function fields(): array
    {
        return [
            'tax_name'=>['اسم الضريبة'],
            'tax_code' =>['رمز الضريبة'],
            'tax_type' =>['نوع الضريبة',TaxRate::getTaxTypes()],
            'calculation_method' =>['طريقة الحساب',TaxRate::getCalculationMethods()],
            'rate' =>['النسبة العشرية (مثال 0.15)','number'],
            'fixed_amount' =>['المبلغ الثابت','number'],
            'effective_from' =>['يسري من','date'],
            'effective_to' =>['يسري حتى','date'],
            'is_active' =>['الحالة',[1=>'نشط',0=>'غير نشط']],
            'is_inclusive' =>['شمول الضريبة',[0=>'غير شاملة',1=>'شاملة']],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'tax_name'=>'required|string|max:255',
            'tax_code' =>['required','string','max:20',Rule::unique('tax_rates')->ignore($record?->id)],
            'tax_type' =>['required',Rule::in(array_keys(TaxRate::getTaxTypes()))],
            'calculation_method' =>['required',Rule::in(array_keys(TaxRate::getCalculationMethods()))],
            'rate' =>'nullable|required_if:calculation_method,percentage|numeric|between:0,1|decimal:0,4',
            'fixed_amount' =>'nullable|required_if:calculation_method,fixed_amount|numeric|between:0,99999999.99',
            'effective_from' =>'required|date',
            'effective_to' =>'nullable|date|after_or_equal:effective_from',
            'is_active' =>'sometimes|boolean',
            'is_inclusive' =>'sometimes|boolean',
        ];
    }

    protected function removable(Model $record): bool { return $record->canBeDeleted(); }
    protected function prepare(array $data, ?Model $record): array
    {
        if ($data['calculation_method'] === 'fixed_amount') {
            $data['rate'] = 0;
        } else {
            $data['fixed_amount'] = null;
        }
        return $data;
    }
}
