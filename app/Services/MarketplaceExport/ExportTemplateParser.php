<?php

namespace App\Services\MarketplaceExport;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads a marketplace upload template (.xlsx) the way Macy's ships it:
 *   - a "Data" sheet: row 1 = column labels, row 2 = the codes the marketplace imports by, data from row 3;
 *   - a "Columns" sheet: one row per field (code, label, description, example, variant axis) and one column per
 *     category saying REQUIRED / OPTIONAL / not applicable;
 *   - drop-downs on the Data sheet pointing at lists on a "ReferenceData" sheet (through defined names).
 * Templates without a "Columns" sheet still work: every field is then treated as optional for every category.
 */
class ExportTemplateParser
{
    /**
     * @return array{data_sheet: string, first_row: int, fields: list<array<string, mixed>>, categories: list<string>}
     */
    public function parse(string $path): array
    {
        $book = IOFactory::load($path);
        $data = $this->dataSheet($book);

        // Header: label row + code row (the code row is the one with the most single-token cells).
        [$labelRow, $codeRow] = $this->headerRows($data);
        $firstRow = $codeRow + 1;

        $columns = $this->columnsInfo($book);
        $categories = $columns['categories'];

        $options = $this->dropDowns($book, $data, $firstRow);

        $fields = [];
        $highest = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($data->getHighestColumn());
        for ($i = 1; $i <= $highest; $i++) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $code = trim((string) $data->getCell($letter.$codeRow)->getValue());
            $label = trim((string) $data->getCell($letter.$labelRow)->getValue());
            if ($code === '' && $label === '') {
                continue;
            }
            if ($code === '') {
                $code = $label;
            }
            $info = $columns['fields'][$code] ?? [];
            $req = [];
            foreach ($categories as $cat) {
                $req[$cat] = $info['req'][$cat] ?? ($columns['fields'] === [] ? 'O' : 'N');
            }
            $fields[] = [
                'code' => $code,
                'label' => $label !== '' ? $label : ($info['label'] ?? $code),
                'col' => $letter,
                'description' => (string) ($info['description'] ?? ''),
                'example' => (string) ($info['example'] ?? ''),
                'axis' => (string) ($info['axis'] ?? ''),
                'req' => $req,
                'options' => $options[$letter] ?? [],
            ];
        }

        if ($categories === []) {
            // No Columns sheet: categories come from the category drop-down, if there is one.
            foreach ($fields as $f) {
                if (stripos($f['code'], 'categorycode') !== false || stripos($f['label'], 'category') !== false) {
                    $categories = $f['options'];
                    break;
                }
            }
        }

        if ($categories === []) {
            // A flat template (Doba): one set of columns for every product. It becomes a single category; the columns
            // its instructions sheet marks "Required" are required, the others optional.
            $categories = [self::SINGLE_CATEGORY];
            $required = $this->instructionRequired($book);
            foreach ($fields as $i => $f) {
                $isRequired = $required[strtolower($f['label'])] ?? $required[strtolower($f['code'])] ?? false;
                $fields[$i]['req'] = [self::SINGLE_CATEGORY => $isRequired ? 'R' : 'O'];
            }
        }

        return [
            'data_sheet' => $data->getTitle(),
            'first_row' => $firstRow,
            'fields' => $fields,
            'categories' => array_values($categories),
        ];
    }

    /** Name of the one category of a template that has no categories. */
    public const SINGLE_CATEGORY = 'All products';

    /**
     * Required columns according to an instructions sheet ("Field | Required | ..."), by lower case column name.
     *
     * @return array<string, bool>
     */
    private function instructionRequired(Spreadsheet $book): array
    {
        $out = [];
        foreach ($book->getAllSheets() as $sheet) {
            if (stripos($sheet->getTitle(), 'instruction') === false) {
                continue;
            }
            $head = null;
            $last = min(15, $sheet->getHighestRow());
            for ($r = 1; $r <= $last; $r++) {
                if (strcasecmp(trim((string) $sheet->getCell('B'.$r)->getValue()), 'Required') === 0 && trim((string) $sheet->getCell('A'.$r)->getValue()) !== '') {
                    $head = $r;
                    break;
                }
            }
            if ($head === null) {
                continue;
            }
            for ($r = $head + 1; $r <= $sheet->getHighestRow(); $r++) {
                $label = strtolower(trim((string) $sheet->getCell('A'.$r)->getValue()));
                if ($label !== '') {
                    $out[$label] = strcasecmp(trim((string) $sheet->getCell('B'.$r)->getValue()), 'Yes') === 0;
                }
            }

            return $out;
        }

        return $out;
    }

    private function dataSheet(Spreadsheet $book): Worksheet
    {
        foreach ($book->getAllSheets() as $sheet) {
            if (strcasecmp($sheet->getTitle(), 'Data') === 0) {
                return $sheet;
            }
        }

        return $book->getSheet(0);
    }

    /** @return array{0: int, 1: int} */
    private function headerRows(Worksheet $data): array
    {
        // Macy's: row 1 = labels, row 2 = codes. Other layouts: row 1 only (labels double as codes).
        $row2 = 0;
        $highest = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($data->getHighestColumn());
        for ($i = 1; $i <= $highest; $i++) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            if (trim((string) $data->getCell($letter.'2')->getValue()) !== '') {
                $row2++;
            }
        }

        return $row2 >= max(3, (int) floor($highest / 2)) ? [1, 2] : [1, 1];
    }

    /**
     * @return array{categories: list<string>, fields: array<string, array<string, mixed>>}
     */
    private function columnsInfo(Spreadsheet $book): array
    {
        $sheet = null;
        foreach ($book->getAllSheets() as $candidate) {
            if (strcasecmp($candidate->getTitle(), 'Columns') === 0) {
                $sheet = $candidate;
                break;
            }
        }
        if (! $sheet) {
            return ['categories' => [], 'fields' => []];
        }

        $categories = [];
        $catCols = [];
        $highest = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
        // Columns A..E are Code, Label, Description, Value example, Variant axis; the rest are categories.
        for ($i = 6; $i <= $highest; $i++) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $name = trim((string) $sheet->getCell($letter.'1')->getValue());
            if ($name !== '') {
                $categories[] = $name;
                $catCols[$name] = $letter;
            }
        }

        $fields = [];
        for ($r = 2; $r <= $sheet->getHighestRow(); $r++) {
            $code = trim((string) $sheet->getCell('A'.$r)->getValue());
            if ($code === '') {
                continue;
            }
            $req = [];
            foreach ($catCols as $name => $letter) {
                $flag = strtoupper(trim((string) $sheet->getCell($letter.$r)->getValue()));
                $req[$name] = str_starts_with($flag, 'R') ? 'R' : (str_starts_with($flag, 'O') ? 'O' : 'N');
            }
            $fields[$code] = [
                'label' => trim((string) $sheet->getCell('B'.$r)->getValue()),
                'description' => trim((string) $sheet->getCell('C'.$r)->getValue()),
                'example' => trim((string) $sheet->getCell('D'.$r)->getValue()),
                'axis' => trim((string) $sheet->getCell('E'.$r)->getValue()),
                'req' => $req,
            ];
        }

        return ['categories' => $categories, 'fields' => $fields];
    }

    /**
     * Drop-down values per Data sheet column letter.
     *
     * @return array<string, list<string>>
     */
    private function dropDowns(Spreadsheet $book, Worksheet $data, int $firstRow): array
    {
        $out = [];
        foreach ($data->getDataValidationCollection() as $range => $validation) {
            if (strtolower((string) $validation->getType()) !== 'list') {
                continue;
            }
            if (! preg_match('/^([A-Z]+)'.$firstRow.'\b/', (string) $range, $m)) {
                continue;
            }
            $values = $this->listValues($book, trim((string) $validation->getFormula1()));
            if ($values !== []) {
                $out[$m[1]] = $values;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function listValues(Spreadsheet $book, string $formula): array
    {
        $formula = ltrim($formula, '=');
        if ($formula === '') {
            return [];
        }
        if ($formula[0] === '"') {
            $items = array_map('trim', explode(',', trim($formula, '"')));

            return array_values(array_unique(array_filter($items, static fn ($v) => $v !== '')));
        }

        $target = $formula;
        $defined = $book->getDefinedName($formula);
        if ($defined) {
            $target = ltrim((string) $defined->getValue(), '=');
        }
        if (! preg_match('/^(?:\'?([^\'!]+)\'?!)?\$?([A-Z]+)\$?(\d+)(?::\$?([A-Z]+)\$?(\d+))?$/', $target, $m)) {
            return [];
        }
        $sheet = ($m[1] ?? '') !== '' ? $book->getSheetByName($m[1]) : null;
        if (! $sheet) {
            return [];
        }
        $rangeText = $m[2].$m[3].(isset($m[4]) && $m[4] !== '' ? ':'.$m[4].$m[5] : '');

        $values = [];
        foreach ($sheet->rangeToArray($rangeText, null, true, false, false) as $row) {
            foreach ($row as $cell) {
                $v = trim((string) $cell);
                if ($v !== '') {
                    $values[$v] = true;
                }
            }
        }

        return array_map('strval', array_keys($values));
    }
}
