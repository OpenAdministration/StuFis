<?php

namespace framework;

class CSVBuilder
{
    public const LANG_DE = 1;

    public const LANG_EN = 2;

    private $data;

    private $header;

    private $csvString;

    private $cellEscape;

    private $cellSeparator;

    private $escapeFormulas;

    private $lang;

    public const ROW_SEPARATOR = PHP_EOL;

    /**
     * CSVBuilder constructor.
     *
     * @param  array  $header  if header is empty() data will be printed without checking
     */
    public function __construct(
        array $data, array $header, string $cellSeparator = ';', bool $escapeFormulars = false,
        string $cellEscape = '"', int $lang = self::LANG_DE
    ) {
        $this->data = $data;
        $this->header = $header;
        $this->cellSeparator = $cellSeparator;
        $this->cellEscape = $cellEscape;
        $this->escapeFormulas = $escapeFormulars;
        $this->lang = $lang;
        $this->csvString = $this->buildCSV();
    }

    private function buildCSV(): string
    {
        $ret = [];
        foreach ($this->data as $row) {
            $ret[] = $this->buildRow($row);
        }

        return implode(self::ROW_SEPARATOR, $ret);
    }

    public function echoCSV($fileName = '', $withRowHeader = true, $encoding = 'WINDOWS-1252'): void
    {
        if (! empty($fileName)) {
            header('Content-type: text/csv');
            header("Content-disposition: attachment;filename=$fileName.csv");
        }
        echo $this->getCSV($withRowHeader, $encoding);
        exit();
    }

    public function getCSV($withRowHeader = true, $encoding = 'WINDOWS-1252'): string
    {
        if ($withRowHeader === true) {
            $ret = implode($this->cellSeparator, $this->header).self::ROW_SEPARATOR.$this->csvString;
        } else {
            $ret = $this->csvString;
        }

        return mb_convert_encoding($ret, $encoding, 'UTF-8');
    }

    private function buildRow($row): string
    {
        $rowArray = [];
        if (! empty($this->header)) {
            foreach ($this->header as $key => $name) {
                if (array_key_exists($key, $row)) {
                    $rowArray[] = $this->escapeCell($row[$key]);
                } elseif (DEV) {
                    $rowArray[] = $this->escapeCell(var_export($row, true));
                } else {
                    $rowArray[] = $this->escapeCell('error-by-export');
                }
            }
        } else {
            foreach ($row as $cell) {
                $rowArray[] = $this->escapeCell($cell);
            }
        }

        return implode($this->cellSeparator, $rowArray);
    }

    /**
     * Neutralize a user-supplied text cell so spreadsheet programs show it as text instead of
     * evaluating it (CSV formula injection: `=HYPERLINK(…)`, `@cmd`, …). Only for free-text
     * columns — the builder deliberately emits its own `=SUM(…)` cells raw.
     */
    public static function neutralizeFormula(?string $text): string
    {
        $text ??= '';
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    private function escapeCell(string $cell): string
    {
        if (is_numeric($cell) && $this->lang === self::LANG_DE) {
            return $this->cellEscape.str_replace('.', ',', strip_tags($cell)).$this->cellEscape;
        }
        if (! empty($cell) && $cell[0] === '=') {
            switch ($this->lang) {
                case self::LANG_DE:
                    $cell = strtolower($cell);
                    $cell = str_replace(['if(', 'sum(', 'sumif(', 'count(', 'countif('], ['wenn(', 'summe(', 'summewenn(', 'zählen(', 'zählenwenn('], $cell);
                    break;
                case self::LANG_EN:
                default:
            }
            if (! $this->escapeFormulas) {
                return strip_tags($cell);
            }
        }

        return $this->cellEscape.strip_tags($cell).$this->cellEscape;
    }
}
