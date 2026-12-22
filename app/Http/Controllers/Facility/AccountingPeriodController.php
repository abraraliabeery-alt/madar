<?php

namespace App\Http\Controllers\Facility;

use App\Models\AccountingPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class AccountingPeriodController extends AccountingResourceController
{
    protected const MODEL = AccountingPeriod::class;
    protected const ROUTES = 'periods';
    protected const TITLE = 'الفترات المحاسبية';
    protected const NAME = 'period_name';
    protected const TRANSLATED = ['period_name', 'notes'];

    protected function fields(): array
    {
        return [
            'period_name' => ['اسم الفترة'],
            'period_type' => ['نوع الفترة', AccountingPeriod::getPeriodTypes()],
            'start_date' => ['تاريخ البداية','date'],
            'end_date' => ['تاريخ النهاية','date'],
            'notes' => ['ملاحظات'],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'period_name'=>'required|string|max:255',
            'period_type' =>['required',Rule::in(array_keys(AccountingPeriod::getPeriodTypes()))],
            'start_date' =>'required|date',
            'end_date' =>'required|date|after_or_equal:start_date',
            'notes' =>'nullable|string',
        ];
    }

    protected function editable(Model $record): bool { return $record->status === 'open'; }
    protected function removable(Model $record): bool { return $this->editable($record) && !$record->accountingEntries()->exists(); }
    protected function actions(Model $record): array
    {
        return match ($record->status) {
            'open' => $record->canBeClosed() ? ['close'=>'إغلاق'] : [],
            'closed' => ['lock'=>'قفل'],
            'locked' => ['unlock'=>'فك القفل'],
            default => [],
        };
    }

    public function close(string $id)
    {
        return $this->transition($id, 'close');
    }

    public function lock(string $id)
    {
        return $this->transition($id, 'lock');
    }

    public function unlock(string $id)
    {
        return $this->transition($id, 'unlock');
    }
}
