<?php

namespace App\Exports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class AlirReportExport implements Export, WithMultipleSheets
{
    /** @param array<int, array{nama: string, query: Builder, headings: array<int, string>, map: Closure}> $sheets
     * @param  array<string, string>  $filter
     */
    public function __construct(
        private readonly array $sheets,
        private readonly string $judul,
        private readonly array $filter,
        private readonly string $namaPengguna,
        private readonly string $waktuEkspor,
    ) {}

    public function sheets(): array
    {
        $sheets = [];
        foreach ($this->sheets as $lembar) {
            $sheets[] = new AlirReportSheet($lembar, [
                'judul' => $this->judul,
                'filter' => $this->filter,
                'pengguna' => $this->namaPengguna,
                'waktu' => $this->waktuEkspor,
            ]);
        }

        return $sheets;
    }
}

/** @internal */
class AlirReportSheet extends DefaultValueBinder implements Export, FromQuery, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private readonly array $lembar,
        private readonly array $metadata,
    ) {}

    public function query(): Builder
    {
        return $this->lembar['query'];
    }

    public function map($baris): array
    {
        return array_values(($this->lembar['map'])($baris));
    }

    public function headings(): array
    {
        return $this->lembar['headings'];
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $this->lembar['nama']), 0, 31);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]/u', $value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->insertNewRowBefore(1, 4);
                $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($this->headings())));
                $sheet->setCellValueExplicit('A1', 'ALIR - '.$this->metadata['judul'], DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('A2', 'Filter: '.($this->metadata['filter'] === [] ? 'Semua data' : collect($this->metadata['filter'])->map(fn ($nilai, $label) => $label.': '.$nilai)->implode(', ')), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('A3', 'Diekspor: '.$this->metadata['waktu'], DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('A4', 'Dibuat oleh: '.$this->metadata['pengguna'], DataType::TYPE_STRING);
                foreach (range(1, 4) as $row) {
                    $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
                }
                $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle("A5:{$lastColumn}5")->getFont()->setBold(true);
            },
        ];
    }
}
