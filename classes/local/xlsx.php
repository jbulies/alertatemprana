<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_alertatemprana\local;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

/**
 * Constructor de libros de Excel (.xlsx) con tablas y gráficos nativos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class xlsx {
    /** @var string Color de los encabezados. */
    private const HEADER = '0F6A73';

    /** @var Spreadsheet */
    private Spreadsheet $book;

    /** @var bool Si todavía no se ha usado la hoja inicial. */
    private bool $fresh = true;

    /** @var int Contador para dar nombre único a los gráficos. */
    private int $charts = 0;

    /**
     * Crea un libro vacío.
     *
     * @param string $title Título del libro.
     */
    public function __construct(string $title) {
        $this->book = new Spreadsheet();
        $this->book->getProperties()->setCreator('Alerta temprana')->setTitle($title);
    }

    /**
     * Crea una hoja.
     *
     * @param string $name
     * @return Worksheet
     */
    public function sheet(string $name): Worksheet {
        $name = trim(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name));
        $name = \core_text::substr($name === '' ? 'Hoja' : $name, 0, 31);
        if ($this->fresh) {
            $ws = $this->book->getActiveSheet();
            $this->fresh = false;
        } else {
            $ws = $this->book->createSheet();
        }
        $base = $name;
        $n = 2;
        while ($this->book->sheetNameExists($name)) {
            $name = \core_text::substr($base, 0, 28) . ' ' . $n++;
        }
        $ws->setTitle($name);
        $ws->setShowGridlines(false);
        return $ws;
    }

    /**
     * Escribe un valor (las cadenas siempre como texto, nunca como fórmula).
     *
     * @param Worksheet $ws
     * @param int $col Columna (1 = A).
     * @param int $row
     * @param mixed $value
     * @return void
     */
    public function put(Worksheet $ws, int $col, int $row, $value): void {
        $address = Coordinate::stringFromColumnIndex($col) . $row;
        if ($value === null || $value === '') {
            return;
        }
        if (is_int($value) || is_float($value)) {
            $ws->setCellValue($address, $value);
        } else if (is_bool($value)) {
            $ws->setCellValue($address, $value ? 1 : 0);
        } else {
            $ws->setCellValueExplicit($address, (string) $value, DataType::TYPE_STRING);
        }
    }

    /**
     * Título de la hoja y líneas de contexto. Devuelve la primera fila libre.
     *
     * @param Worksheet $ws
     * @param string $title
     * @param string[] $lines
     * @return int
     */
    public function heading(Worksheet $ws, string $title, array $lines = []): int {
        $this->put($ws, 1, 1, $title);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::HEADER);
        $row = 2;
        foreach ($lines as $line) {
            $this->put($ws, 1, $row, $line);
            $ws->getStyle('A' . $row)->getFont()->getColor()->setRGB('5F6B7A');
            $row++;
        }
        return $row + 1;
    }

    /**
     * Escribe una tabla con encabezado. Devuelve [fila del encabezado, primera fila de datos, última fila].
     *
     * @param Worksheet $ws
     * @param int $row Fila del encabezado.
     * @param string[] $header
     * @param array[] $rows
     * @param int $firstcol Columna inicial.
     * @param string[] $formats Formato de número por columna (índice de columna 0..n).
     * @return int[]
     */
    public function table(Worksheet $ws, int $row, array $header, array $rows, int $firstcol = 1, array $formats = []): array {
        foreach ($header as $i => $text) {
            $this->put($ws, $firstcol + $i, $row, $text);
        }
        $lastcol = $firstcol + count($header) - 1;
        $range = Coordinate::stringFromColumnIndex($firstcol) . $row . ':' . Coordinate::stringFromColumnIndex($lastcol) . $row;
        $ws->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' =>
                true],
        ]);
        $r = $row;
        foreach ($rows as $values) {
            $r++;
            foreach (array_values($values) as $i => $value) {
                $this->put($ws, $firstcol + $i, $r, $value);
            }
        }
        if ($r > $row) {
            $body = Coordinate::stringFromColumnIndex($firstcol) . ($row + 1) . ':' . Coordinate::stringFromColumnIndex($lastcol) .
                $r;
            $ws->getStyle($body)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D5DAE0');
            foreach ($formats as $i => $format) {
                $letter = Coordinate::stringFromColumnIndex($firstcol + $i);
                $ws->getStyle($letter . ($row + 1) . ':' . $letter . $r)->getNumberFormat()->setFormatCode($format);
            }
        }
        return [$row, $row + 1, $r];
    }

    /**
     * Escribe un texto con hipervínculo.
     *
     * @param Worksheet $ws
     * @param int $col
     * @param int $row
     * @param string $url
     * @param string $text
     * @return void
     */
    public function link(Worksheet $ws, int $col, int $row, string $url, string $text): void {
        $address = Coordinate::stringFromColumnIndex($col) . $row;
        $ws->setCellValueExplicit($address, $text, DataType::TYPE_STRING);
        $ws->getCell($address)->getHyperlink()->setUrl($url);
        $ws->getStyle($address)->getFont()->getColor()->setRGB('0F6A73');
        $ws->getStyle($address)->getFont()->setUnderline(true);
    }

    /**
     * Párrafo de texto en una celda combinada con ajuste de línea.
     *
     * @param Worksheet $ws
     * @param int $row
     * @param string $text
     * @param int $lastcol Última columna de la combinación.
     * @param int $height Alto de la fila (0 = automático según la longitud).
     * @param bool $bold
     * @return int Siguiente fila.
     */
    public function paragraph(Worksheet $ws, int $row, string $text, int $lastcol = 8, int $height = 0, bool $bold = false): int {
        $this->put($ws, 1, $row, $text);
        $ws->mergeCells('A' . $row . ':' . Coordinate::stringFromColumnIndex($lastcol) . $row);
        $ws->getStyle('A' . $row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        if ($bold) {
            $ws->getStyle('A' . $row)->getFont()->setBold(true);
        }
        $ws->getRowDimension($row)->setRowHeight($height ?: max(16, 16 * (int) ceil(\core_text::strlen($text) / (11 * $lastcol))));
        return $row + 1;
    }

    /**
     * Título de sección dentro de una hoja.
     *
     * @param Worksheet $ws
     * @param int $row
     * @param string $text
     * @param int $lastcol
     * @return int Siguiente fila.
     */
    public function section(Worksheet $ws, int $row, string $text, int $lastcol = 8): int {
        $this->put($ws, 1, $row, $text);
        $range = 'A' . $row . ':' . Coordinate::stringFromColumnIndex($lastcol) . $row;
        $ws->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => self::HEADER]],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::HEADER]]],
        ]);
        return $row + 1;
    }

    /**
     * Colorea una celda según el nivel de riesgo (1 verde, 2 ámbar, 3 rojo).
     *
     * @param Worksheet $ws
     * @param string $range
     * @param int $level
     * @return void
     */
    public function level_fill(Worksheet $ws, string $range, int $level): void {
        $colors = [1 => '2F8F5B', 2 => 'E8A317', 3 => 'C8372D'];
        if (!isset($colors[$level])) {
            return;
        }
        $ws->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colors[$level]);
        $ws->getStyle($range)->getFont()->setBold(true)->getColor()->setRGB($level === 2 ? '000000' : 'FFFFFF');
    }

    /**
     * Formato condicional: colorea en rojo, ámbar o verde claro según umbrales numéricos.
     * Si $higherisworse es falso, los valores bajos son los malos (notas); si es verdadero, los altos (riesgo).
     *
     * @param Worksheet $ws
     * @param string $range
     * @param float $low Umbral inferior.
     * @param float $high Umbral superior.
     * @param bool $higherisworse
     * @return void
     */
    public function traffic(Worksheet $ws, string $range, float $low, float $high, bool $higherisworse = false): void {
        $rules = $higherisworse
            ? [
                [Conditional::OPERATOR_GREATERTHANOREQUAL, $high, 'F6C9C4'],
                [Conditional::OPERATOR_GREATERTHANOREQUAL, $low, 'FBE7B5'],
                [Conditional::OPERATOR_LESSTHAN, $low, 'CDEBD8'],
            ]
            : [[Conditional::OPERATOR_LESSTHAN, $low, 'F6C9C4'], [Conditional::OPERATOR_LESSTHAN, $high, 'FBE7B5'],
                [Conditional::OPERATOR_GREATERTHANOREQUAL, $high, 'CDEBD8']];
        $conds = [];
        foreach ($rules as [$op, $value, $color]) {
            $c = new Conditional();
            $c->setConditionType(Conditional::CONDITION_CELLIS);
            $c->setOperatorType($op);
            $c->addCondition((string) $value);
            $c->setStopIfTrue(true);
            $c->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB($color);
            $conds[] = $c;
        }
        $ws->getStyle($range)->setConditionalStyles($conds);
    }

    /**
     * Fila de totales o estadísticas con fórmulas (promedio, mínimo, etc.) bajo una tabla.
     *
     * @param Worksheet $ws
     * @param int $row Fila donde escribir.
     * @param string $label Etiqueta (columna A).
     * @param string $function SUM, AVERAGE, MIN, MAX, MEDIAN, COUNT...
     * @param int[] $cols Columnas a las que se aplica.
     * @param int $first Primera fila de datos.
     * @param int $last Última fila de datos.
     * @param string $format Formato de número.
     * @return void
     */
    public function statrow(
        Worksheet $ws,
        int $row,
        string $label,
        string $function,
        array $cols,
        int $first,
        int $last,
        string $format = '0.0'
    ): void {
        $this->put($ws, 1, $row, $label);
        foreach ($cols as $col) {
            $letter = Coordinate::stringFromColumnIndex($col);
            $ws->setCellValue($letter . $row, '=IFERROR(' . $function . '(' . $letter . $first . ':' . $letter . $last . '),"")');
            $ws->getStyle($letter . $row)->getNumberFormat()->setFormatCode($format);
        }
        $range = 'A' . $row . ':' . Coordinate::stringFromColumnIndex(max($cols)) . $row;
        $ws->getStyle($range)->getFont()->setBold(true);
        $ws->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9F3F4');
    }

    /**
     * Ajusta el ancho de las columnas al contenido (con un máximo).
     *
     * @param Worksheet $ws
     * @param int $cols
     * @param int $max
     * @return void
     */
    public function widths(Worksheet $ws, int $cols, int $max = 45): void {
        for ($c = 1; $c <= $cols; $c++) {
            $dim = $ws->getColumnDimensionByColumn($c);
            $dim->setAutoSize(true);
        }
        $ws->calculateColumnWidths();
        for ($c = 1; $c <= $cols; $c++) {
            $dim = $ws->getColumnDimensionByColumn($c);
            $width = min($max, max(9, $dim->getWidth()));
            $dim->setAutoSize(false);
            $dim->setWidth($width);
        }
    }

    /**
     * Referencia de rango absoluta ('Hoja'!$A$1:$A$5).
     *
     * @param Worksheet $ws
     * @param int $col
     * @param int $row1
     * @param int $row2
     * @return string
     */
    private function range(Worksheet $ws, int $col, int $row1, int $row2 = 0): string {
        $letter = Coordinate::stringFromColumnIndex($col);
        $name = "'" . str_replace("'", "''", $ws->getTitle()) . "'!";
        return $name . '$' . $letter . '$' . $row1 . ($row2 ? ':$' . $letter . '$' . $row2 : '');
    }

    /**
     * Añade un gráfico nativo de Excel.
     *
     * @param Worksheet $ws Hoja donde se coloca el gráfico y de donde salen los datos.
     * @param string $kind column, stacked, bar, line, pie o scatter.
     * @param string $title
     * @param int $headerrow Fila del encabezado de la tabla.
     * @param int $firstrow Primera fila de datos.
     * @param int $lastrow Última fila de datos.
     * @param int $catcol Columna de categorías (eje X en dispersión).
     * @param int[] $valuecols Columnas de valores (una serie por columna).
     * @param string $from Celda superior izquierda.
     * @param string $to Celda inferior derecha.
     * @param string[] $colors Colores RGB de cada serie (o de cada porción en el gráfico circular).
     * @return void
     */
    public function chart(
        Worksheet $ws,
        string $kind,
        string $title,
        int $headerrow,
        int $firstrow,
        int $lastrow,
        int $catcol,
        array $valuecols,
        string $from,
        string $to,
        array $colors = []
    ): void {
        $count = $lastrow - $firstrow + 1;
        if ($count < 1) {
            return;
        }
        $labels = [];
        $values = [];
        foreach ($valuecols as $i => $col) {
            $labels[] = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_STRING,
                $this->range($ws, $col, $headerrow),
                null,
                1
            );
            $series = new DataSeriesValues(
                DataSeriesValues::DATASERIES_TYPE_NUMBER,
                $this->range($ws, $col, $firstrow, $lastrow),
                null,
                $count
            );
            if (!empty($colors[$i]) && $kind !== 'pie') {
                $series->setFillColor($colors[$i]);
            }
            $values[] = $series;
        }
        if ($kind === 'pie' && $colors) {
            $values[0]->setFillColor($colors);
        }
        $cattype = $kind === 'scatter' ? DataSeriesValues::DATASERIES_TYPE_NUMBER : DataSeriesValues::DATASERIES_TYPE_STRING;
        $categories = [new DataSeriesValues($cattype, $this->range($ws, $catcol, $firstrow, $lastrow), null, $count)];

        switch ($kind) {
            case 'line':
                $type = DataSeries::TYPE_LINECHART;
                $grouping = DataSeries::GROUPING_STANDARD;
                break;
            case 'pie':
                $type = DataSeries::TYPE_PIECHART;
                $grouping = DataSeries::GROUPING_STANDARD;
                break;
            case 'scatter':
                $type = DataSeries::TYPE_SCATTERCHART;
                $grouping = DataSeries::GROUPING_STANDARD;
                break;
            case 'stacked':
                $type = DataSeries::TYPE_BARCHART;
                $grouping = DataSeries::GROUPING_STACKED;
                break;
            default:
                $type = DataSeries::TYPE_BARCHART;
                $grouping = DataSeries::GROUPING_CLUSTERED;
        }
        $data = new DataSeries($type, $grouping, range(0, count($values) - 1), $labels, $categories, $values);
        if ($type === DataSeries::TYPE_BARCHART) {
            $data->setPlotDirection($kind === 'bar' ? DataSeries::DIRECTION_BAR : DataSeries::DIRECTION_COL);
        }
        if ($kind === 'scatter') {
            $data->setPlotStyle('lineMarker');
        }
        $legend = count($values) > 1 || $kind === 'pie' ? new Legend(Legend::POSITION_BOTTOM, null, false) : null;
        $chart = new Chart('lat' . (++$this->charts), new Title($title), $legend, new PlotArea(null, [$data]), true);
        $chart->setTopLeftPosition($from);
        $chart->setBottomRightPosition($to);
        $ws->addChart($chart);
    }

    /**
     * Devuelve el libro terminado como contenido binario.
     *
     * @return string
     */
    public function content(): string {
        $this->book->setActiveSheetIndex(0);
        $writer = new XlsxWriter($this->book);
        $writer->setIncludeCharts(true);
        $tmp = make_request_directory() . '/libro.xlsx';
        $writer->save($tmp);
        return file_get_contents($tmp);
    }

    /**
     * Envía el libro al navegador.
     *
     * @param string $filename Sin extensión.
     * @return void
     */
    public function send(string $filename): void {
        send_file(
            $this->content(),
            clean_filename($filename) . '.xlsx',
            0,
            0,
            true,
            true,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    }
}
