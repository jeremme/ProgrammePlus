<?php
/**
 * ProgrammePlus — Classe PDF de base commune (en-tête & pied de page officiels Ianseo OrisPDF)
 * partagée par pdf.php (Programme) et pdf_officials.php (Officiels de la compétition).
 */
require_once('Common/pdf/OrisPDF.inc.php');

class ProgrammeOrisPDF extends OrisPDF {
    public $programmeFooterNote = '';

    public function Header() {
        $LeftStart = 10;
        $RightStart = 10;
        $ImgSizeReq = 20;

        if ($this->ToPaths['ToLeft'] && is_file($this->ToPaths['ToLeft'])) {
            $im = @getimagesize($this->ToPaths['ToLeft']);
            if ($im && $im[1] > 0) {
                $this->Image($this->ToPaths['ToLeft'], 10, 5, 0, $ImgSizeReq);
                $LeftStart += ($im[0] * $ImgSizeReq / $im[1]) + 1;
            }
        }
        if ($this->ToPaths['ToRight'] && is_file($this->ToPaths['ToRight'])) {
            $im = @getimagesize($this->ToPaths['ToRight']);
            if ($im && $im[1] > 0) {
                $this->Image($this->ToPaths['ToRight'], (($this->w - 10) - ($im[0] * $ImgSizeReq / $im[1])), 5, 0, $ImgSizeReq);
                $RightStart += ($im[0] * $ImgSizeReq / $im[1]) + 1;
            }
        }

        // Lieu & Dates
        $this->SetXY($LeftStart, 5);
        $this->SetFont($this->FontStd, '', 10);
        $this->SetTextColor(0, 0, 0);
        $this->MultiCell(35, 5, $this->Where, 0, 'L');
        $this->SetXY($LeftStart, 20);
        $this->MultiCell(35, 5, TournamentDate2StringShort($this->DtFrom, $this->DtTo), 0, 'L');

        // Nom de la compétition
        $this->SetXY($LeftStart + 35, 5);
        $this->SetFont($this->FontStd, 'B', 11);
        $this->Cell($this->w - $LeftStart - $RightStart - 35, 5, preg_replace("/[\r\n]+/sim", ' ', $this->Name), 0, 0, 'L');

        if ($this->Event != '') {
            $this->SetXY($LeftStart + 35, 12.5);
            $this->SetFont($this->FontStd, 'B', 11);
            $this->Cell($this->w - $LeftStart - $RightStart - 35, 5, $this->Event, 0, 0, 'L');
        }
        if ($this->EvPhase != '') {
            $this->SetXY($LeftStart + 35, 19.5);
            $this->SetFont($this->FontStd, 'B', 11);
            $this->Cell($this->w - $LeftStart - $RightStart - 35, 5, $this->EvPhase, 0, 0, 'L');
        }

        // Ligne de séparation officielle
        $this->SetDrawColor(0, 0, 0);
        $this->SetLineWidth(0.3);
        $this->Line(5, 30, $this->w - 5, 30);
        $this->SetLineWidth(0.1);

        // Titre centré sur toute la largeur (Portrait OU Paysage)
        $this->SetXY(10, 30);
        $this->SetFont($this->FontStd, 'B', 12);
        $this->Cell($this->w - 20, 7, mb_convert_case($this->Title, MB_CASE_UPPER, 'UTF-8'), 0, 1, 'C');

        if ($this->EvComment != '') {
            $this->SetXY($this->w - 70, 30);
            $this->SetFont($this->FontStd, 'B', 8);
            $this->Cell(60, 7, $this->EvComment, 0, 1, 'R');
        }

        $this->SetFont($this->FontStd, '', 8);
        $this->lastY = OrisPDF::topStart - 4;
        $this->SetXY(OrisPDF::leftMargin, $this->lastY);
    }

    public function Footer() {
        if ($this->programmeFooterNote !== '') {
            $TopStart = ($this->h - (15 + $this->extraBottomMargin));
            $this->SetFont($this->FontStd, 'I', 7.5);
            $this->SetTextColor(71, 85, 105);
            $noteW = $this->w - 20;
            $lines = max(1, (int)$this->getNumLines($this->programmeFooterNote, $noteW));
            $noteH = $lines * 3.6;
            $this->SetXY(10, $TopStart - $noteH - 1.2);
            $this->MultiCell($noteW, 3.6, $this->programmeFooterNote, 0, 'C', false);
            $this->SetTextColor(0, 0, 0);
        }
        parent::Footer();
    }
}

/**
 * Convertit une couleur hexadécimale (#rrggbb) en [r, g, b].
 */
function pp_hex_rgb($hex) {
    $hex = ltrim((string)$hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    if (strlen($hex) !== 6) return array(27, 73, 101);
    return array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
}
