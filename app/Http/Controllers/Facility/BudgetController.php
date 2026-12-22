<?php

namespace App\Http\Controllers\Facility;

use App\Models\Budget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BudgetController extends AccountingResourceController
{
    protected const MODEL = Budget::class;
    protected const ROUTES = 'budgets';
    protected const TITLE = 'الميزانيات';
    protected const NAME = 'budget_name';

    protected function fields(): array
    {
        return [
            'budget_name'=>['اسم الميزانية'],
            'budget_type' =>['نوع الميزانية',Budget::getBudgetTypes()],
            'start_date' =>['تاريخ البداية','date'],
            'end_date' =>['تاريخ النهاية','date'],
            'total_budget' =>['المبلغ الإجمالي','number'],
            'description' =>['الوصف'],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'budget_name'=>'required|string|max:255',
            'budget_type' =>['required',Rule::in(array_keys(Budget::getBudgetTypes()))],
            'start_date' =>'required|date',
            'end_date' =>'required|date|after_or_equal:start_date',
            'total_budget' =>'required|numeric|min:0|max:9999999999999.99|decimal:0,2',
            'description' =>'nullable|string',
        ];
    }

    protected function editable(Model $record): bool { return $record->canBeEdited(); }
    protected function removable(Model $record): bool { return $record->canBeDeleted(); }
    protected function prepare(array $data, ?Model $record): array
    {
        return $data + ['remaining_amount' => $data['total_budget'] - ($record?->spent_amount ?? 0)];
    }
    protected function actions(Model $record): array
    {
        return match ($record->status) {
            'draft' => ['approve'=>'اعتماد','cancel'=>'إلغاء'],
            'approved' => ['activate'=>'تفعيل','cancel'=>'إلغاء'],
            'active' => ['complete'=>'إكمال'],
            default => [],
        };
    }

    public function approve(string $id)
    {
        return $this->transition($id, 'approve');
    }

    public function activate(string $id)
    {
        return $this->transition($id, 'activate');
    }

    public function complete(string $id)
    {
        return $this->transition($id, 'complete');
    }

    public function cancel(string $id)
    {
        return $this->transition($id, 'cancel');
    }
}
