<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/** One financial statement as a right-to-left worksheet: company header, title, period, then the table. */
class StatementSheet implements FromArray, WithTitle, ShouldAutoSize, WithEvents
{
    public function __construct(private array $table, private array $header)
    {
    }

    public function array(): array
    {
        $rows = [
            [$this->header['company']],
            [$this->table['title']],
            [$this->header['period']],
            [],
            $this->table['columns'],
        ];
        foreach ($this->table['rows'] as $r) {
            $rows[] = array_map(fn ($v) => is_float($v) || is_int($v) ? round((float) $v, 2) : $v, $r);
        }

        return $rows;
    }

    public function title(): string
    {
        // Excel sheet names: max 31 chars, no []:*?/\
        return mb_substr(str_replace(['[', ']', ':', '*', '?', '/', chr(92)], ' ', $this->table['sheet'] ?? $this->table['title']), 0, 31);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A5:Z5')->getFont()->setBold(true);
                $sheet->getStyle('B6:Z' . (5 + count($this->table['rows'])))->getNumberFormat()->setFormatCode('#,##0.00');
            },
        ];
    }
}
