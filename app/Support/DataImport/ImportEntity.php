<?php

namespace App\Support\DataImport;

/**
 * One kind of data the wizard can load (accounts, customers, open invoices…).
 * Rows reaching validate()/commit() are already mapped to field keys and normalized by type.
 */
abstract class ImportEntity
{
    abstract public function key(): string;

    abstract public function label(): string;

    /**
     * field => ['label' => …, 'required' => bool, 'type' => string|number|date|bool|enum,
     *           'values' => [enum value => [aliases…]], 'aliases' => [header names…], 'example' => …]
     */
    abstract public function fields(): array;

    /** Extra choices on the mapping screen: name => ['label', 'type' => date|select, 'options' => [...], 'required']. */
    public function options(ImportContext $ctx): array
    {
        return [];
    }

    /** @return array<int, string[]> row number (1-based, as in the sheet) => messages */
    abstract public function validate(array $rows, ImportContext $ctx): array;

    /** Creates the records (inside the batch transaction); call $ctx->track() for each. */
    abstract public function commit(array $rows, ImportContext $ctx): array;

    /** Short help shown with the template. */
    public function notes(): string
    {
        return '';
    }

    /** Duplicate values of $field inside the file: row => message. */
    protected function duplicatesInFile(array $rows, string $field, string $label): array
    {
        $seen = [];
        $errors = [];
        foreach ($rows as $n => $r) {
            $v = mb_strtolower(trim((string) ($r[$field] ?? '')));
            if ($v === '') {
                continue;
            }
            if (isset($seen[$v])) {
                $errors[$n][] = __(':f مكرر في الملف (السطر :r).', ['f' => $label, 'r' => $seen[$v]]);
            } else {
                $seen[$v] = $n;
            }
        }

        return $errors;
    }

    protected static function merge(array ...$lists): array
    {
        $out = [];
        foreach ($lists as $l) {
            foreach ($l as $n => $msgs) {
                foreach ((array) $msgs as $m) {
                    $out[$n][] = $m;
                }
            }
        }
        ksort($out);

        return $out;
    }
}
