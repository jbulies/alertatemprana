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

/**
 * Export of the risk file to editable Word (.docx) and to PDF, with the institution's template.
 *
 * It is an official document of the institution: the fixed text is in the site language, whatever the language of
 * whoever exports it (with Moodle's own rules: a variant uses its base language and, if the plugin has no
 * translation, English is used).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expediente_export {
    /** @var int Height of the rows of the measures plan, in mm: room for a signature or two or three handwritten lines. */
    private const ROWHEIGHT = 14;
    /** @var int Rows the measures plan has at least. */
    private const MINROWS = 5;
    /** @var int Blank rows always left to write measures by hand. */
    private const BLANKROWS = 3;

    /**
     * Plugin string in the site language.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function text(string $key, $a = null): string {
        global $CFG;
        return get_string_manager()->get_string($key, 'local_alertatemprana', $a, $CFG->lang);
    }

    /**
     * Fecha dd/mm/aaaa.
     *
     * @param int $time
     * @return string
     */
    private static function date(int $time): string {
        return $time > 0 ? userdate($time, '%d/%m/%Y', 99, false) : '';
    }

    /**
     * Suggested file name (without extension).
     *
     * @param array $doc
     * @return string
     */
    public static function filename(array $doc): string {
        $title = self::text('exp_title') . (empty($doc['continuation']) ? '' : ' ' . self::text('exp_cont_suffix'));
        return clean_filename(str_replace(' ', '_', $title) . '_' . $doc['student']);
    }

    /**
     * Continuation sheet: the same document with only some measures, to print them without repeating the signed ones.
     *
     * @param array $doc Data of expedientes::document().
     * @param int[] $ids Measures.
     * @return array
     */
    public static function continuation(array $doc, array $ids): array {
        $doc['measures'] = array_values(array_filter($doc['measures'], fn($m) => in_array($m['id'], $ids)));
        $doc['continuation'] = true;
        return $doc;
    }

    /**
     * Neutral structure of the document (blocks) from the risk file data.
     *
     * @param array $doc Data of expedientes::document().
     * @return array
     */
    public static function layout(array $doc): array {
        $blank = fn(string $v, int $n = 6): string => $v !== '' ? $v : str_repeat('_', $n);
        // With the Cuban profile, the official template; otherwise, without its own fields (number in the list, absences per
        // type of class and frequent and partial assessments).
        $cuba = !empty($doc['cuba']);
        $blocks = [];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => mb_strtoupper($doc['faculty']), 'b' => true]], 'align' => 'center',
            'after' => 4];
        $blocks[] = ['type' => 'p', 'runs' => [
            ['t' => self::text('exp_pdf_colectivo') . ' ', 'b' => true],
            ['t' => $blank(mb_strtoupper($doc['colectivo']), 28), 'b' => true, 'u' => true],
        ], 'align' => 'center', 'after' => 4];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_pdf_curso') . ' ' . $doc['curso'], 'b' => true]], 'align' =>
            'center', 'after' => 10];
        $title = ($doc['seq'] ?? '') !== '' ? self::text('exp_title_caps_seq', $doc['seq']) : self::text('exp_title_caps');
        $continuation = !empty($doc['continuation']);
        if ($continuation) {
            $title .= ' (' . \core_text::strtoupper(self::text('exp_cont_suffix')) . ')';
        }
        $blocks[] = ['type' => 'p', 'runs' => [['t' => $title, 'b' => true]], 'after' => 6];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_l_student') . ' ', 'b' => true], ['t' => $doc['student'],
            'b' => true, 'u' => true]], 'after' => 4];
        $runs = [['t' => self::text('exp_l_brigade') . ' ', 'b' => true], ['t' => $blank($doc['brigade'], 4), 'u' => true]];
        if ($cuba) {
            $runs[] = ['t' => '      ' . self::text('exp_l_number') . ' ', 'b' => true];
            $runs[] = ['t' => $blank($doc['number'], 4), 'u' => true];
        }
        $blocks[] = ['type' => 'p', 'runs' => $runs, 'after' => 4];
        // The official template has no class tutor: the line only appears if the student has one.
        if (($doc['guide'] ?? '') !== '') {
            $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_l_guide') . ' ', 'b' => true],
                ['t' => $doc['guide'], 'u' => true]], 'after' => 4];
        }
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_l_datemade') . ' ', 'b' => true], ['t' =>
            self::date($doc['datemade']), 'b' => true]], 'after' => 8];
        // The continuation sheet has no attendance or assessments: they are on the first one.
        if (!$continuation) {
            $blocks = array_merge($blocks, self::situation_blocks($doc, $cuba, $blank));
        }
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_plan'), 'b' => true]], 'align' => 'center', 'after' => 6];
        return array_merge($blocks, self::plan_blocks($doc));
    }

    /**
     * Attendance and assessments.
     *
     * @param array $doc Data of expedientes::document().
     * @param bool $cuba With the fields of the official Cuban template.
     * @param callable $blank Value or a line to fill in.
     * @return array Blocks.
     */
    private static function situation_blocks(array $doc, bool $cuba, callable $blank): array {
        $blocks = [];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_current'), 'b' => true]], 'align' => 'center', 'after' => 6];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_attendance'), 'u' => true]], 'after' => 4];
        $blocks[] = ['type' => 'p', 'runs' => [
            ['t' => self::text('exp_l_hours') . ' '], ['t' => $blank($doc['hours_total'], 4), 'u' => true],
            ['t' => '   20%: '], ['t' => $blank($doc['hours_20'], 3), 'u' => true],
        ], 'after' => 4];
        $blocks[] = ['type' => 'p', 'runs' => [
            ['t' => self::text('exp_l_absences') . ' '], ['t' => $blank($doc['abs_total'], 4), 'u' => true],
            ['t' => '  ' . self::text('exp_l_unjust') . ' '], ['t' => $blank($doc['abs_unjust'], 4), 'u' => true],
        ], 'after' => 4];
        if ($cuba) {
            $blocks = array_merge($blocks, self::fod_blocks($doc['fod']));
        }
        $blocks[] = ['type' => 'gap', 'height' => 8];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_evaluation'), 'u' => true]], 'after' => 4];
        $blocks[] = ['type' => 'p', 'runs' => [
            ['t' => self::text('exp_l_evals') . ' '], ['t' => $blank($doc['eval_total'], 3), 'u' => true],
            ['t' => '   ' . self::text('exp_l_evalfail') . ' '], ['t' => $blank($doc['eval_fail'], 3), 'u' => true],
        ], 'after' => 3];
        foreach ($cuba ? [['exp_l_freq', 'freq'], ['exp_l_part', 'part']] : [] as [$label, $key]) {
            $blocks[] = ['type' => 'p', 'bullet' => true, 'runs' => [
                ['t' => self::text($label) . ' '], ['t' => $blank($doc[$key . '_total'], 3), 'u' => true],
                ['t' => '   ' . self::text('exp_l_with2') . ' '], ['t' => $blank($doc[$key . '_fail'], 3), 'u' => true],
            ], 'after' => 3];
        }
        $blocks[] = ['type' => 'gap', 'height' => 8];
        return $blocks;
    }

    /**
     * Absences per type of class (official Cuban template).
     *
     * @param array $f Hours per type: conf, taller, practice, seminar, et.
     * @return array Blocks.
     */
    private static function fod_blocks(array $f): array {
        $blocks = [];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_fod')]], 'after' => 3];
        $blocks[] = ['type' => 'table', 'widths' => [16, 16, 10, 20, 16, 22], 'rows' => [
            [
                ['t' => self::text('exp_l_absencehours'), 'b' => true, 'rowspan' => 3, 'align' => 'center', 'valign' => 'center'],
                ['t' => self::text('exp_fod_abbr'), 'b' => true, 'span' => 5, 'align' => 'center'],
            ],
            [
                ['t' => self::text('exp_fod_conf'), 'align' => 'center'],
                ['t' => self::text('exp_fod_taller'), 'align' => 'center'],
                ['t' => self::text('exp_fod_practice'), 'align' => 'center'],
                ['t' => self::text('exp_fod_seminar'), 'align' => 'center'],
                ['t' => self::text('exp_fod_et'), 'align' => 'center'],
            ],
            [
                ['t' => $f['conf'], 'align' => 'center'], ['t' => $f['taller'], 'align' => 'center'], ['t' => $f['practice'],
                    'align' => 'center'],
                ['t' => $f['seminar'], 'align' => 'center'], ['t' => $f['et'], 'align' => 'center'],
            ],
        ], 'rowheight' => 0];
        return $blocks;
    }

    /**
     * Measures plan, footnote and observations.
     *
     * @param array $doc Data of expedientes::document().
     * @return array Blocks.
     */
    private static function plan_blocks(array $doc): array {
        $blocks = [];
        $rows = [[
            ['t' => self::text('exp_p_measure'), 'b' => true, 'align' => 'center', 'shade' => 'F2F2F2'],
            ['t' => self::text('exp_p_date'), 'b' => true, 'align' => 'center', 'shade' => 'F2F2F2'],
            ['t' => self::text('exp_p_assessment'), 'b' => true, 'align' => 'center', 'shade' => 'F2F2F2'],
            ['t' => self::text('exp_p_studentsign'), 'b' => true, 'align' => 'center', 'shade' => 'F2F2F2'],
            ['t' => self::text('exp_p_teachersign'), 'b' => true, 'align' => 'center', 'shade' => 'F2F2F2'],
        ]];
        foreach ($doc['measures'] as $m) {
            $measure = [['t' => '[' . self::text('mtype_' . $m['typecode']) . '] ', 'b' => true], ['t' => $m['measure']]];
            $extra = [];
            if ($m['result'] !== '') {
                $extra[] = self::text('exp_m_result') . ': ' . $m['result'];
            }
            if ($m['outcome'] !== 'pending') {
                $extra[] = self::text('moutcome_' . $m['outcome']);
            }
            if ($extra) {
                $measure[] = ['t' => "\n" . implode(' · ', $extra), 'i' => true];
            }
            $assessment = [];
            if ($m['progress'] !== '') {
                $assessment[] = ['t' => self::text('mprogress_' . $m['progress']) . ($m['assessment'] !== '' ? ': ' : ''), 'b' =>
                    true];
            }
            if ($m['assessment'] !== '') {
                $assessment[] = ['t' => $m['assessment']];
            }
            $rows[] = [
                ['runs' => $measure], ['t' => self::date($m['duedate']), 'align' => 'center'], ['runs' => $assessment],
                ['t' => ''], ['t' => ''],
            ];
        }
        $empty = max(self::BLANKROWS, self::MINROWS - count($doc['measures']));
        for ($i = 0; $i < $empty; $i++) {
            $rows[] = [['t' => ''], ['t' => ''], ['t' => ''], ['t' => ''], ['t' => '']];
        }
        $blocks[] = ['type' => 'table', 'widths' => [31, 14, 27, 14, 14], 'rows' => $rows, 'rowheight' => self::ROWHEIGHT,
            'header' => true];
        $blocks[] = ['type' => 'gap', 'height' => 8];
        $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_footnote_pdf'), 'b' => true]], 'align' => 'both', 'after' =>
            6];
        if ($doc['notes'] !== '' && empty($doc['continuation'])) {
            $blocks[] = ['type' => 'p', 'runs' => [['t' => self::text('exp_f_notes') . ': ', 'b' => true], ['t' => $doc['notes']]],
                'after' => 4];
        }
        return $blocks;
    }

    /**
     * Safe XML text (with line breaks as w:br).
     *
     * @param string $text
     * @return string
     */
    private static function wtext(string $text): string {
        $parts = explode("\n", $text);
        $out = '';
        foreach ($parts as $i => $part) {
            if ($i > 0) {
                $out .= '<w:br/>';
            }
            $out .= '<w:t xml:space="preserve">' . htmlspecialchars($part, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>';
        }
        return $out;
    }

    /**
     * Runs (w:r) of a list of fragments.
     *
     * @param array $runs
     * @return string
     */
    private static function wruns(array $runs): string {
        $xml = '';
        foreach ($runs as $run) {
            $props = '';
            if (!empty($run['b'])) {
                $props .= '<w:b/>';
            }
            if (!empty($run['i'])) {
                $props .= '<w:i/>';
            }
            if (!empty($run['u'])) {
                $props .= '<w:u w:val="single"/>';
            }
            $xml .= '<w:r>' . ($props ? '<w:rPr>' . $props . '</w:rPr>' : '') . self::wtext((string) ($run['t'] ?? '')) . '</w:r>';
        }
        return $xml;
    }

    /**
     * Word paragraph.
     *
     * @param array $runs
     * @param string $align
     * @param int $after Space after, in points.
     * @param bool $bullet
     * @return string
     */
    private static function wpara(array $runs, string $align = 'left', int $after = 0, bool $bullet = false): string {
        $jc = ['left' => 'left', 'center' => 'center', 'both' => 'both', 'right' => 'right'][$align] ?? 'left';
        $ppr = '<w:pPr><w:spacing w:before="0" w:after="' . ($after * 20) . '"/>'
            . ($bullet ? '<w:ind w:left="720" w:hanging="360"/>' : '') . '<w:jc w:val="' . $jc . '"/></w:pPr>';
        if ($bullet) {
            array_unshift($runs, ['t' => "•\t"]);
        }
        return '<w:p>' . $ppr . self::wruns($runs) . '</w:p>';
    }

    /**
     * Word table with merged cells.
     *
     * @param array $block
     * @return string
     */
    private static function wtable(array $block): string {
        $total = 9638;
        $widths = array_map(fn($w) => (int) round($total * $w / array_sum($block['widths'])), $block['widths']);
        $line = 'w:val="single" w:sz="4" w:space="0" w:color="000000"';
        $border = '<w:top ' . $line . '/><w:left ' . $line . '/>'
            . '<w:bottom ' . $line . '/><w:right ' . $line . '/>'
            . '<w:insideH ' . $line . '/><w:insideV ' . $line . '/>';
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="' . $total . '" w:type="dxa"/><w:tblBorders>' . $border . '</w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/>'
            . '<w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $xml .= '<w:gridCol w:w="' . $w . '"/>';
        }
        $xml .= '</w:tblGrid>';
        $carry = array_fill(0, count($widths), 0); // Rows still covered by a vertically merged cell.
        $height = (int) ($block['rowheight'] ?? 0);
        foreach ($block['rows'] as $i => $row) {
            // The heading repeats if the table goes on to another page, and no row is split between two.
            $trpr = $height ? '<w:cantSplit/><w:trHeight w:val="' . ($height * 57) . '" w:hRule="atLeast"/>' : '';
            if ($i === 0 && !empty($block['header'])) {
                $trpr = '<w:cantSplit/><w:tblHeader/>';
            }
            $xml .= '<w:tr>' . ($trpr ? '<w:trPr>' . $trpr . '</w:trPr>' : '');
            $col = 0;
            $cells = $row;
            while ($col < count($widths)) {
                if ($carry[$col] > 0) {
                    // Continuation of a cell merged downwards.
                    $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $widths[$col] . '" w:type="dxa"/><w:vMerge/></w:tcPr><w:p/></w:tc>';
                    $carry[$col]--;
                    $col++;
                    continue;
                }
                $cell = array_shift($cells);
                if ($cell === null) {
                    break;
                }
                $span = (int) ($cell['span'] ?? 1);
                $rowspan = (int) ($cell['rowspan'] ?? 1);
                $w = array_sum(array_slice($widths, $col, $span));
                $tcpr = '<w:tcW w:w="' . $w . '" w:type="dxa"/>' . ($span > 1 ? '<w:gridSpan w:val="' . $span . '"/>' : '')
                    . ($rowspan > 1 ? '<w:vMerge w:val="restart"/>' : '')
                    . (!empty($cell['shade']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $cell['shade'] . '"/>' : '')
                    . (($cell['valign'] ?? '') === 'center' ? '<w:vAlign w:val="center"/>' : '');
                $runs = $cell['runs'] ?? [['t' => (string) ($cell['t'] ?? ''), 'b' => !empty($cell['b'])]];
                $xml .= '<w:tc><w:tcPr>' . $tcpr . '</w:tcPr>' . self::wpara($runs, $cell['align'] ?? 'left', 0) . '</w:tc>';
                if ($rowspan > 1) {
                    for ($k = 0; $k < $span; $k++) {
                        $carry[$col + $k] = $rowspan - 1;
                    }
                }
                $col += $span;
            }
            $xml .= '</w:tr>';
        }
        return $xml . '</w:tbl>';
    }

    /**
     * Generates the .docx file and returns its content.
     *
     * @param array $doc Data of expedientes::document().
     * @return string
     */
    public static function docx(array $doc): string {
        $body = '';
        foreach (self::layout($doc) as $block) {
            if ($block['type'] === 'table') {
                $body .= self::wtable($block);
            } else if ($block['type'] === 'gap') {
                $body .= '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="' . ($block['height'] * 20)
                    . '" w:lineRule="exact"/></w:pPr></w:p>';
            } else {
                $body .= self::wpara(
                    $block['runs'],
                    $block['align'] ?? 'left',
                    (int) ($block['after'] ?? 0),
                    !empty($block['bullet'])
                );
            }
        }
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="794" w:right="1134" w:bottom="794" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/>'
            . '</w:sectPr>'
            . '</w:body></w:document>';
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles ' . $ns .
            '><w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>'
            . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="es-ES"/>'
            . '</w:rPr></w:rPrDefault></w:docDefaults></w:styles>';
        $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>';
        $relshead = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $reltype = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        $rels = $relshead
            . '<Relationship Id="rId1" Type="' . $reltype . 'officeDocument" Target="word/document.xml"/></Relationships>';
        $docrels = $relshead
            . '<Relationship Id="rId1" Type="' . $reltype . 'styles" Target="styles.xml"/></Relationships>';

        $tmp = make_request_directory() . '/expediente.docx';
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \moodle_exception('cannotcreatezip', 'error');
        }
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->addFromString('word/_rels/document.xml.rels', $docrels);
        $zip->close();
        return file_get_contents($tmp);
    }

    /**
     * HTML of a set of fragments.
     *
     * @param array $runs
     * @return string
     */
    private static function hruns(array $runs): string {
        $html = '';
        foreach ($runs as $run) {
            $text = nl2br(s((string) ($run['t'] ?? '')));
            $text = str_replace('  ', '&nbsp; ', $text);
            if (!empty($run['u'])) {
                $text = '<u>' . $text . '</u>';
            }
            if (!empty($run['i'])) {
                $text = '<i>' . $text . '</i>';
            }
            if (!empty($run['b'])) {
                $text = '<b>' . $text . '</b>';
            }
            $html .= $text;
        }
        return $html;
    }

    /**
     * Generates the PDF and returns its content.
     *
     * @param array $doc Data of expedientes::document().
     * @return string
     */
    public static function pdf(array $doc): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $html = '';
        foreach (self::layout($doc) as $block) {
            if ($block['type'] === 'gap') {
                $html .= '<span style="font-size:' . $block['height'] . 'pt"><br/></span>';
                continue;
            }
            if ($block['type'] === 'p') {
                $align = $block['align'] ?? 'left';
                $style = 'text-align:' . ($align === 'both' ? 'justify' : $align) . ';';
                $runs = $block['runs'];
                if (!empty($block['bullet'])) {
                    array_unshift($runs, ['t' => '•   ']);
                }
                $left = !empty($block['bullet']) ? 'margin-left:8mm;' : '';
                $gap = max(2, (int) round(($block['after'] ?? 0) * 1.7));
                $html .= '<div style="' . $style . $left . '">' . self::hruns($runs) . '</div>'
                    . '<span style="font-size:' . $gap . 'pt"><br/></span>';
                continue;
            }
            $sum = array_sum($block['widths']);
            $height = (int) ($block['rowheight'] ?? 0);
            $table = '<table border="1" cellpadding="3" cellspacing="0" width="100%" style="font-size:9pt">';
            $busy = [];
            $header = !empty($block['header']);
            foreach ($block['rows'] as $i => $row) {
                $table .= $header && $i === 0 ? '<thead>' : '';
                $table .= '<tr' . ($height ? ' nobr="true"' : '') . '>';
                $col = 0;
                $next = [];
                foreach ($busy as $c => $left) {
                    if ($left > 1) {
                        $next[$c] = $left - 1;
                    }
                }
                foreach ($row as $cell) {
                    while (isset($busy[$col])) {
                        $col++;
                    }
                    if (!empty($cell['rowspan'])) {
                        $next[$col] = (int) $cell['rowspan'] - 1;
                    }
                    $span = (int) ($cell['span'] ?? 1);
                    $w = round(100 * array_sum(array_slice($block['widths'], $col, $span)) / $sum, 2);
                    $attrs = ($span > 1 || !empty($cell['rowspan']) || $busy ? '' : ' width="' . $w . '%"')
                        . ($span > 1 ? ' colspan="' . $span . '"' : '')
                        . (!empty($cell['rowspan']) ? ' rowspan="' . $cell['rowspan'] . '"' : '')
                        . ' align="' . ($cell['align'] ?? 'left') . '"' . (!empty($cell['shade']) ? ' bgcolor="#' .
                            $cell['shade'] . '"' : '')
                        . (($cell['valign'] ?? '') === 'center' ? ' valign="middle"' : '');
                    $runs = $cell['runs'] ?? [['t' => (string) ($cell['t'] ?? ''), 'b' => !empty($cell['b'])]];
                    $content = self::hruns($runs);
                    if ($height && trim(strip_tags($content)) === '') {
                        $content = '<span style="font-size:' . ($height * 2) . 'pt"> </span>';
                    }
                    $table .= '<td' . $attrs . '>' . $content . '</td>';
                    $col += $span;
                }
                $busy = $next;
                $table .= '</tr>' . ($header && $i === 0 ? '</thead>' : '');
            }
            $html .= $table . '</table>';
        }
        $html = preg_replace('~<span style="font-size:\d+pt"><br/></span>$~', '', $html);
        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('Alerta temprana');
        $pdf->SetTitle(self::text('exp_title') . ': ' . $doc['student']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(18, 14, 18);
        $pdf->SetAutoPageBreak(true, 13);
        $pdf->setCellHeightRatio(1.15);
        $pdf->setHtmlVSpace(['div' => [['h' => 0, 'n' => 0], ['h' => 0, 'n' => 0]], 'span' => [['h' => 0, 'n' => 0], ['h' => 0,
            'n' => 0]]]);
        $pdf->SetFont('freesans', '', 10);
        $pdf->AddPage();
        $pdf->writeHTML('<div style="font-family:freesans">' . $html . '</div>', true, false, true, false, '');
        return $pdf->Output('', 'S');
    }
}
