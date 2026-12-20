<?php
/**
 * ProgrammePlus — Générateur PDF multi-mises en page avec en-tête officiel Ianseo (OrisPDF).
 * Supporte :
 *  - Périmètres : complet, par jour (ou 1 page/jour), par départ (ou 1 page/départ)
 *  - Styles : Tableau structuré | Timeline (verticale ou horizontale)
 *  - Orientations : Vertical (Portrait A4) | Horizontal (Paysage A4)
 *  - Densités : Standard | Compact, 1 ou 2 colonnes côte à côte
 */
require_once(dirname(__FILE__, 4) . '/config.php');
require_once(dirname(__FILE__) . '/inc/lib.php');
require_once(dirname(__FILE__) . '/inc/pdf_base.php');

CheckTourSession(true);
checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$tourId = (int)$_SESSION['TourId'];

// Charger les données : priorité au payload POST (aperçu live), sinon données sauvegardées, sinon import natif
$data = null;
if (!empty($_POST['payload'])) {
    $decoded = json_decode((string)$_POST['payload'], true);
    if (is_array($decoded)) {
        $data = pp_normalize_data($decoded, $tourId);
    }
}
if ($data === null) {
    $data = pp_load_schedule($tourId);
}
if ($data === null) {
    $data = pp_import_native_schedule($tourId, 'simplified');
}

// Overrides éventuels via GET/POST
$overrides = array();
foreach (array('scope', 'scope_day', 'scope_depart', 'style', 'orientation', 'density', 'group_by', 'theme') as $k) {
    if (isset($_REQUEST[$k]) && $_REQUEST[$k] !== '') {
        $overrides[$k] = (string)$_REQUEST[$k];
    }
}
if (isset($_REQUEST['columns']) && $_REQUEST['columns'] !== '') {
    $overrides['columns'] = ((int)$_REQUEST['columns'] === 2) ? 2 : 1;
}

$plan = pp_build_render_plan($data, $overrides);
$settings = $plan['settings'];
$sections = $plan['sections'];

/**
 * Moteur de rendu PDF ProgrammePlus.
 */
class ProgrammePdfRenderer {
    /** @var ProgrammeOrisPDF */
    private $pdf;
    private $settings;
    private $theme;
    private $itemTypes;
    private $officials = array();
    private $departsMap = array();
    private $isCompact;
    private $isBw;
    private $orientation;
    private $topY;
    private $bottomY;
    private $marginL = 10;
    private $marginR = 10;

    // Tailles typographiques adaptées à la densité
    private $fsDay;
    private $fsDep;
    private $fsDepCat;
    private $fsTitle;
    private $fsSub;
    private $fsTime;
    private $fsBadge;
    private $rowPad;

    public function __construct(ProgrammeOrisPDF $pdf, array $settings, array $officials = array(), array $departsMap = array()) {
        $this->pdf = $pdf;
        $this->settings = $settings;
        $this->officials = $officials;
        $this->departsMap = $departsMap;
        $themes = pp_themes();
        $this->theme = isset($themes[$settings['theme']]) ? $themes[$settings['theme']] : $themes['navy'];
        $this->itemTypes = pp_item_types();
        $this->isCompact = ($settings['density'] === 'compact');
        $this->isBw = ($settings['theme'] === 'bw');
        $this->orientation = $settings['orientation'];

        if ($this->isCompact) {
            $this->fsDay    = 9.0;
            $this->fsDep    = 8.5;
            $this->fsDepCat = 7.0;
            $this->fsTitle  = 7.8;
            $this->fsSub    = 6.9;
            $this->fsTime   = 7.6;
            $this->fsBadge  = 6.2;
            $this->rowPad   = 1.1;
        } else {
            $this->fsDay    = 10.5;
            $this->fsDep    = 9.5;
            $this->fsDepCat = 7.8;
            $this->fsTitle  = 8.8;
            $this->fsSub    = 7.7;
            $this->fsTime   = 8.5;
            $this->fsBadge  = 6.8;
            $this->rowPad   = 1.8;
        }
    }

    private function pageW() {
        return $this->pdf->getPageWidth() - $this->marginL - $this->marginR;
    }

    private function refreshBounds() {
        $this->topY = OrisPDF::topStart - 5;
        $noteReserve = 0;
        if (!empty($this->settings['footer_note'])) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', 7.5);
            $noteH = max(3.8, $this->pdf->getStringHeight($this->pageW(), $this->settings['footer_note']));
            $noteReserve = $noteH + 3.0;
        }
        $this->bottomY = $this->pdf->getPageHeight() - (OrisPDF::bottomMargin + $this->pdf->extraBottomMargin + 2 + $noteReserve);
    }

    private function addNewPage($reuseExistingNext = false) {
        if ($reuseExistingNext && $this->pdf->getPage() < $this->pdf->getNumPages()) {
            $this->pdf->setPage($this->pdf->getPage() + 1);
        } else {
            $this->pdf->AddPage($this->orientation);
        }
        $this->refreshBounds();
        $this->pdf->SetY($this->topY);
    }

    private function ensureSpace($neededH, $reuseExistingNext = false) {
        if ($this->pdf->GetY() + $neededH > $this->bottomY) {
            $this->addNewPage($reuseExistingNext);
            return true;
        }
        return false;
    }

    private function setFillHex($hex) {
        list($r, $g, $b) = pp_hex_rgb($hex);
        $this->pdf->SetFillColor($r, $g, $b);
    }

    private function setDrawHex($hex) {
        list($r, $g, $b) = pp_hex_rgb($hex);
        $this->pdf->SetDrawColor($r, $g, $b);
    }

    private function setTextHex($hex) {
        list($r, $g, $b) = pp_hex_rgb($hex);
        $this->pdf->SetTextColor($r, $g, $b);
    }

    private function typeColors($type) {
        $info = isset($this->itemTypes[$type]) ? $this->itemTypes[$type] : $this->itemTypes['info'];
        if ($this->isBw) {
            return array('short' => $info['short'], 'color' => '#222222', 'bg' => '#e5e7eb');
        }
        return $info;
    }

    private function formatTimeRange($it) {
        $s = trim((string)($it['time_start'] ?? ''));
        $e = trim((string)($it['time_end'] ?? ''));
        if ($s === '') return '—';
        if (!empty($this->settings['show_end_time']) && $e !== '') {
            return $s . '–' . $e;
        }
        return $s;
    }

    public function render(array $sections) {
        $this->addNewPage();

        if (empty($sections)) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', 10);
            $this->setTextHex('#64748b');
            $this->pdf->Cell(0, 10, 'Aucun élément dans le programme pour le périmètre sélectionné.', 0, 1, 'C');
            return;
        }

        // Collecter les IDs de départs affichés dans ce périmètre (pour filtrer les officiels en bloc global)
        $renderedDepartIds = array();
        foreach ($sections as $sec) {
            foreach ($sec['blocks'] as $blk) {
                if (!empty($blk['id'])) $renderedDepartIds[] = $blk['id'];
            }
        }
        $showOffGlobal = (!empty($this->settings['show_officials_in_programme']) && !empty($this->officials));
        $offPos = $this->settings['officials_in_prog_pos'] ?? 'depart';

        if ($showOffGlobal && $offPos === 'top') {
            $this->drawGlobalOfficialsBox($renderedDepartIds);
            $this->pdf->Ln($this->isCompact ? 2.0 : 3.5);
        }

        $wantTwoCols = ((int)$this->settings['columns'] === 2);
        $isHorizTimeline = ($this->settings['style'] === 'timeline' && $this->orientation === 'L' && !$wantTwoCols);

        // Cas spécial 2 colonnes : si chaque journée ne comporte qu'un seul bloc et qu'il y a plusieurs journées,
        // on peut placer les journées elles-mêmes en 2 colonnes côte à côte (sauf si saut de page entre journées demandé)
        $allSingleBlock = true;
        foreach ($sections as $sec) {
            if (count($sec['blocks']) > 1 || !empty($sec['page_break'])) {
                $allSingleBlock = false;
                break;
            }
        }

        if ($wantTwoCols && $allSingleBlock && count($sections) > 1 && empty($this->settings['page_break_day'])) {
            $this->renderDaysTwoColumns($sections);
        } else {
            foreach ($sections as $sIdx => $sec) {
                if ($sIdx > 0 && !empty($sec['page_break'])) {
                    $this->addNewPage();
                } elseif ($sIdx > 0) {
                    $this->pdf->Ln($this->isCompact ? 2.5 : 4.5);
                }

                // Vérifier place pour bannière jour + éviter de couper un bloc entier qui tient sur la page suivante
                $firstBlkH = !empty($sec['blocks']) ? $this->estimateBlockHeight($this->pageW(), $sec['blocks'][0]) : 16;
                $dayHeadH = ($this->isCompact ? 8.0 : 10.0);
                $availNow = $this->bottomY - $this->pdf->GetY();
                $fullPageH = $this->bottomY - $this->topY;
                if ($sIdx > 0 && ($dayHeadH + $firstBlkH) <= $fullPageH && ($dayHeadH + $firstBlkH) > $availNow) {
                    $this->addNewPage();
                } else {
                    $this->ensureSpace($this->isCompact ? 22 : 28);
                }
                $this->drawDayBanner($this->marginL, $this->pageW(), $sec['day_label'], $sec['day_note']);

                if ($wantTwoCols && count($sec['blocks']) > 1 && empty($this->settings['page_break_depart'])) {
                    $this->renderBlocksTwoColumns($sec['blocks']);
                } else {
                    foreach ($sec['blocks'] as $bIdx => $blk) {
                        if ($bIdx > 0 && !empty($blk['page_break'])) {
                            $this->addNewPage();
                            $this->drawDayBanner($this->marginL, $this->pageW(), $sec['day_label'] . ' (suite)', '');
                        } elseif ($bIdx > 0) {
                            $this->pdf->Ln($this->isCompact ? 2.0 : 3.5);
                        }

                        if ($isHorizTimeline) {
                            $this->renderHorizontalTimelineBlock($blk);
                        } elseif ($this->settings['style'] === 'timeline') {
                            $this->renderVerticalTimelineBlock($this->marginL, $this->pageW(), $blk, true);
                        } else {
                            $this->renderTableBlock($this->marginL, $this->pageW(), $blk, true);
                        }
                    }
                }
            }
        }

        if ($showOffGlobal && $offPos === 'bottom') {
            $this->pdf->Ln($this->isCompact ? 2.5 : 4.0);
            $this->drawGlobalOfficialsBox($renderedDepartIds);
        }
    }

    // =========================================================================
    // OFFICIELS INTÉGRÉS AU PROGRAMME (en-tête de départ ou encadré récapitulatif)
    // =========================================================================
    private function formatOfficialsSummaryLines(array $list) {
        if (empty($list)) return array();
        $groups = pp_official_groups();
        $types  = pp_get_official_types();
        usort($list, function($a, $b) use ($groups, $types) {
            $ga = isset($groups[$a['group_key']]) ? $groups[$a['group_key']]['order'] : 99;
            $gb = isset($groups[$b['group_key']]) ? $groups[$b['group_key']]['order'] : 99;
            if ($ga !== $gb) return $ga <=> $gb;
            $ta = isset($types[$a['type_id']]) ? $types[$a['type_id']]['order'] : 999;
            $tb = isset($types[$b['type_id']]) ? $types[$b['type_id']]['order'] : 999;
            if ($ta !== $tb) return $ta <=> $tb;
            return strcmp($a['family_name'] . ' ' . $a['given_name'], $b['family_name'] . ' ' . $b['given_name']);
        });

        $byKey = array();
        $byGroup = (($this->settings['officials_in_prog_group'] ?? 'role') === 'group');
        $showCode = !empty($this->settings['officials_in_prog_code']);
        $showClub = !empty($this->settings['officials_in_prog_club']);

        foreach ($list as $of) {
            $label = $byGroup ? ($groups[$of['group_key']]['label'] ?? 'Officiels') : $of['type_label'];
            $name = pp_format_official_name($of, $showCode, $showClub);
            if ($byGroup && $of['type_label'] !== '') {
                $name .= ' [' . $of['type_label'] . ']';
            }
            $byKey[$label][] = $name;
        }

        $lines = array();
        foreach ($byKey as $lbl => $names) {
            $lines[] = array('label' => $lbl, 'names' => implode(', ', $names));
        }
        return $lines;
    }

    private function filterOfficialsForProgramme(array $list) {
        $allowed = isset($this->settings['officials_in_prog_types']) && is_array($this->settings['officials_in_prog_types'])
            ? array_map('intval', $this->settings['officials_in_prog_types'])
            : pp_default_programme_official_type_ids();
        if (empty($allowed)) return array();
        return array_values(array_filter($list, function($of) use ($allowed) {
            return in_array((int)($of['type_id'] ?? 0), $allowed, true);
        }));
    }

    private function officialsTextForDepart($departId) {
        if (empty($this->settings['show_officials_in_programme']) || ($this->settings['officials_in_prog_pos'] ?? 'depart') !== 'depart' || empty($this->officials)) {
            return '';
        }
        if ($departId === '' || substr($departId, -4) === '_all') {
            $list = $this->officials;
        } else {
            $list = pp_filter_officials_for_departs($this->officials, array($departId));
        }
        $list = $this->filterOfficialsForProgramme($list);
        $lines = $this->formatOfficialsSummaryLines($list);
        if (empty($lines)) return '';
        $parts = array();
        foreach ($lines as $ln) {
            $parts[] = $ln['label'] . ' : ' . $ln['names'];
        }
        return implode('  ·  ', $parts);
    }

    private function drawGlobalOfficialsBox(array $departIds) {
        $list = !empty($departIds) ? pp_filter_officials_for_departs($this->officials, $departIds) : $this->officials;
        $list = $this->filterOfficialsForProgramme($list);
        $lines = $this->formatOfficialsSummaryLines($list);
        if (empty($lines)) return;

        $x = $this->marginL;
        $w = $this->pageW();
        $padY = $this->isCompact ? 1.5 : 2.2;
        $labelW = $this->isCompact ? 42 : 50;
        $valW = $w - $labelW - 6;

        $boxH = ($padY * 2) + ($this->isCompact ? 4.5 : 5.5);
        foreach ($lines as $ln) {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsSub);
            $lh = $this->pdf->getStringHeight($labelW, $ln['label'] . ' :');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $vh = $this->pdf->getStringHeight($valW, $ln['names']);
            $boxH += max($lh, $vh) + 0.8;
        }

        $this->ensureSpace($boxH + 2);
        $y = $this->pdf->GetY();

        $this->setFillHex($this->theme['soft']);
        $this->setDrawHex($this->theme['border']);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->RoundedRect($x, $y, $w, $boxH, 1.2, '1111', 'DF');
        $this->setFillHex($this->theme['primary']);
        $this->pdf->Rect($x, $y + 0.2, 1.8, $boxH - 0.4, 'F');

        $curY = $y + $padY;
        $this->pdf->SetXY($x + 3.5, $curY);
        $this->setTextHex($this->theme['primary']);
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsDep);
        $this->pdf->Cell($w - 6, $this->isCompact ? 4.0 : 4.8, 'Officiels de la compétition', 0, 1, 'L');
        $curY += ($this->isCompact ? 4.4 : 5.2);

        foreach ($lines as $ln) {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsSub);
            $lh = $this->pdf->getStringHeight($labelW, $ln['label'] . ' :');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $vh = $this->pdf->getStringHeight($valW, $ln['names']);
            $rowH = max($lh, $vh);

            $this->pdf->SetXY($x + 3.5, $curY);
            $this->setTextHex('#334155');
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsSub);
            $this->pdf->MultiCell($labelW, $this->isCompact ? 3.2 : 3.6, $ln['label'] . ' :', 0, 'L', false);

            $this->pdf->SetXY($x + 4.5 + $labelW, $curY);
            $this->setTextHex('#0f172a');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $this->pdf->MultiCell($valW, $this->isCompact ? 3.2 : 3.6, $ln['names'], 0, 'L', false);

            $curY += $rowH + 0.8;
        }

        $this->pdf->SetY($y + $boxH + 1.0);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    // =========================================================================
    // BANNIÈRES JOUR & DÉPART
    // =========================================================================
    private function drawDayBanner($x, $w, $label, $note = '') {
        $h = $this->isCompact ? 6.0 : 7.5;
        $y = $this->pdf->GetY();
        $this->setFillHex($this->theme['primary']);
        $this->pdf->SetTextColor(255, 255, 255);
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsDay);
        $this->pdf->RoundedRect($x, $y, $w, $h, 1.2, '1111', 'F');
        $this->pdf->SetXY($x + 2.5, $y + 0.3);
        $this->pdf->Cell($w - 5, $h - 0.6, $label, 0, 0, 'L', false);
        if ($note !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $this->pdf->SetXY($x + 2.5, $y + 0.3);
            $this->pdf->Cell($w - 5, $h - 0.6, $note, 0, 0, 'R', false);
        }
        $this->pdf->SetY($y + $h + ($this->isCompact ? 1.5 : 2.2));
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function measureDepartHeader($w, $blk) {
        $offTxt = (!empty($blk['id']) && empty($blk['is_continuation'])) ? $this->officialsTextForDepart($blk['id']) : '';
        if ($blk['name'] === '' && $blk['categories'] === '' && $blk['subtitle'] === '' && $offTxt === '') {
            return 0;
        }
        $padY = $this->isCompact ? 1.2 : 1.8;
        $h = $padY * 2;
        if ($blk['name'] !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsDep);
            $txt = $blk['name'] . ($blk['subtitle'] !== '' ? '  —  ' . $blk['subtitle'] : '');
            $h += $this->pdf->getStringHeight($w - 5, $txt);
        }
        if (!empty($this->settings['show_categories']) && $blk['categories'] !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsDepCat);
            $h += 0.6 + $this->pdf->getStringHeight($w - 5, 'Catégories : ' . $blk['categories']);
        }
        if ($offTxt !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsDepCat);
            $h += 0.7 + $this->pdf->getStringHeight($w - 5, $offTxt);
        }
        return $h;
    }

    private function drawDepartHeader($x, $w, $blk) {
        $h = $this->measureDepartHeader($w, $blk);
        if ($h <= 0) return;

        $offTxt = (!empty($blk['id']) && empty($blk['is_continuation'])) ? $this->officialsTextForDepart($blk['id']) : '';
        $y = $this->pdf->GetY();
        $padY = $this->isCompact ? 1.2 : 1.8;

        // Fond doux + bordure gauche accentuée
        $this->setFillHex($this->theme['soft']);
        $this->setDrawHex($this->theme['border']);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->Rect($x, $y, $w, $h, 'DF');

        $this->setFillHex($this->theme['primary']);
        $this->pdf->Rect($x, $y, 1.6, $h, 'F');

        $curY = $y + $padY;
        if ($blk['name'] !== '') {
            $this->pdf->SetXY($x + 3.2, $curY);
            $this->setTextHex($this->theme['primary']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsDep);
            $txt = $blk['name'] . ($blk['subtitle'] !== '' ? '  —  ' . $blk['subtitle'] : '');
            $lineH = $this->pdf->getStringHeight($w - 5, $txt);
            $this->pdf->MultiCell($w - 5, $this->isCompact ? 3.8 : 4.4, $txt, 0, 'L', false);
            $curY += $lineH + 0.5;
        }

        if (!empty($this->settings['show_categories']) && $blk['categories'] !== '') {
            $this->pdf->SetXY($x + 3.2, $curY);
            $this->setTextHex('#334155');
            $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsDepCat);
            $catH = $this->pdf->getStringHeight($w - 5, 'Catégories : ' . $blk['categories']);
            $this->pdf->MultiCell($w - 5, $this->isCompact ? 3.2 : 3.6, 'Catégories : ' . $blk['categories'], 0, 'L', false);
            $curY += $catH + 0.5;
        }

        if ($offTxt !== '') {
            $this->pdf->SetXY($x + 3.2, $curY);
            $this->setTextHex('#1e293b');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsDepCat);
            $this->pdf->MultiCell($w - 5, $this->isCompact ? 3.2 : 3.6, $offTxt, 0, 'L', false);
        }

        $this->pdf->SetY($y + $h + ($this->isCompact ? 0.8 : 1.4));
        $this->pdf->SetTextColor(0, 0, 0);
    }

    // =========================================================================
    // BLOC TITRE / DESCRIPTION INTERCALAIRE (H1 / H2 / H3 — titre & description optionnels)
    // =========================================================================
    private function sectionStyles($level, $isHl) {
        $lv = in_array((int)$level, array(1, 2, 3), true) ? (int)$level : 2;
        if ($lv === 1) {
            return array(
                'level'      => 1,
                'title_fs'   => $this->isCompact ? 9.4 : 10.6,
                'desc_fs'    => $this->isCompact ? 7.3 : 8.2,
                'pad_y'      => $this->isCompact ? 1.8 : 2.4,
                'margin_top' => $this->isCompact ? 1.4 : 2.2,
                'margin_bot' => $this->isCompact ? 1.0 : 1.5,
                'bar_w'      => 2.4,
                'bg'         => ($isHl && !$this->isBw) ? '#fef3c7' : $this->theme['soft'],
                'border'     => ($isHl && !$this->isBw) ? '#f59e0b' : $this->theme['border'],
                'bar'        => ($isHl && !$this->isBw) ? '#d97706' : $this->theme['primary'],
                'title_col'  => ($isHl && !$this->isBw) ? '#92400e' : $this->theme['primary'],
                'desc_col'   => '#1e293b',
                'desc_style' => '',
            );
        }
        if ($lv === 3) {
            return array(
                'level'      => 3,
                'title_fs'   => $this->isCompact ? 7.6 : 8.4,
                'desc_fs'    => $this->isCompact ? 6.9 : 7.6,
                'pad_y'      => $this->isCompact ? 1.1 : 1.5,
                'margin_top' => $this->isCompact ? 0.8 : 1.2,
                'margin_bot' => $this->isCompact ? 0.8 : 1.2,
                'bar_w'      => 1.0,
                'bg'         => ($isHl && !$this->isBw) ? '#fffbeb' : '#ffffff',
                'border'     => ($isHl && !$this->isBw) ? '#fcd34d' : '#e2e8f0',
                'bar'        => ($isHl && !$this->isBw) ? '#d97706' : '#94a3b8',
                'title_col'  => '#334155',
                'desc_col'   => '#475569',
                'desc_style' => 'I',
            );
        }
        // Niveau 2 (défaut : sous-titre)
        return array(
            'level'      => 2,
            'title_fs'   => $this->isCompact ? 8.4 : 9.4,
            'desc_fs'    => $this->isCompact ? 7.1 : 7.9,
            'pad_y'      => $this->isCompact ? 1.4 : 1.9,
            'margin_top' => $this->isCompact ? 1.1 : 1.6,
            'margin_bot' => $this->isCompact ? 0.9 : 1.3,
            'bar_w'      => 1.6,
            'bg'         => ($isHl && !$this->isBw) ? '#fffbeb' : '#f8fafc',
            'border'     => ($isHl && !$this->isBw) ? '#f59e0b' : '#cbd5e1',
            'bar'        => ($isHl && !$this->isBw) ? '#d97706' : $this->theme['primary'],
            'title_col'  => ($isHl && !$this->isBw) ? '#92400e' : $this->theme['primary'],
            'desc_col'   => '#334155',
            'desc_style' => '',
        );
    }

    private function measureSectionBanner($w, $it) {
        $title = trim((string)($it['title'] ?? ''));
        $desc  = trim((string)($it['subtitle'] ?? ''));
        if ($title === '' && $desc === '') return 0;

        $st = $this->sectionStyles($it['heading_level'] ?? 2, !empty($it['highlight']));
        $innerW = $w - ($st['bar_w'] + 5.0);
        $boxH = $st['pad_y'] * 2;
        if ($title !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $st['title_fs']);
            $boxH += $this->pdf->getStringHeight($innerW, $title);
        }
        if ($desc !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, $st['desc_style'], $st['desc_fs']);
            $boxH += ($title !== '' ? 0.8 : 0) + $this->pdf->getStringHeight($innerW, $desc);
        }
        return $st['margin_top'] + $boxH + $st['margin_bot'];
    }

    private function drawSectionBanner($x, $w, $it) {
        $title = trim((string)($it['title'] ?? ''));
        $desc  = trim((string)($it['subtitle'] ?? ''));
        if ($title === '' && $desc === '') return;

        $st = $this->sectionStyles($it['heading_level'] ?? 2, !empty($it['highlight']));
        $innerW = $w - ($st['bar_w'] + 5.0);
        $boxH = $st['pad_y'] * 2;
        $titleH = 0;
        if ($title !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $st['title_fs']);
            $titleH = $this->pdf->getStringHeight($innerW, $title);
            $boxH += $titleH;
        }
        if ($desc !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, $st['desc_style'], $st['desc_fs']);
            $boxH += ($title !== '' ? 0.8 : 0) + $this->pdf->getStringHeight($innerW, $desc);
        }

        $y = $this->pdf->GetY() + $st['margin_top'];
        $this->setFillHex($st['bg']);
        $this->setDrawHex($st['border']);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->RoundedRect($x, $y, $w, $boxH, 1.0, '1111', 'DF');

        $this->setFillHex($st['bar']);
        $this->pdf->Rect($x, $y + 0.2, $st['bar_w'], $boxH - 0.4, 'F');

        $textX = $x + $st['bar_w'] + 2.6;
        $curY = $y + $st['pad_y'];
        if ($title !== '') {
            $this->pdf->SetXY($textX, $curY);
            $this->setTextHex($st['title_col']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $st['title_fs']);
            $lineH = $st['level'] === 1 ? ($this->isCompact ? 4.2 : 4.8) : ($this->isCompact ? 3.7 : 4.2);
            $this->pdf->MultiCell($innerW, $lineH, $title, 0, 'L', false);
            $curY += $titleH + 0.8;
        }
        if ($desc !== '') {
            $this->pdf->SetXY($textX, $curY);
            $this->setTextHex($st['desc_col']);
            $this->pdf->SetFont($this->pdf->FontStd, $st['desc_style'], $st['desc_fs']);
            $this->pdf->MultiCell($innerW, $this->isCompact ? 3.3 : 3.8, $desc, 0, 'L', false);
        }

        $this->pdf->SetY($y + $boxH + $st['margin_bot']);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    // =========================================================================
    // MODE 1 : TABLEAU STRUCTURÉ (avec regroupement visuel des créneaux parallèles)
    // =========================================================================
    private function tableColWidths($w) {
        $showEnd = !empty($this->settings['show_end_time']);
        $showDur = !empty($this->settings['show_duration']);

        if ($w < 120) {
            // Colonne étroite (mode 2 colonnes portrait)
            $wTime = $showEnd ? 21 : 13;
            $wDur  = $showDur ? 12 : 0;
        } else {
            $wTime = $showEnd ? ($this->isCompact ? 24 : 28) : ($this->isCompact ? 15 : 18);
            $wDur  = $showDur ? ($this->isCompact ? 14 : 17) : 0;
        }
        $wMain = $w - $wTime - $wDur;
        return array($wTime, $wDur, $wMain);
    }

    private function measureItemInnerHeight($innerW, $it) {
        $badgeOffset = 0;
        if (!empty($this->settings['show_badges'])) {
            $tInfo = $this->typeColors($it['type']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsBadge);
            $badgeOffset = $this->pdf->GetStringWidth($tInfo['short']) + 4.5;
        }

        $titleText = (string)$it['title'];
        if (!empty($it['depart_tag'])) {
            $titleText .= ' [' . $it['depart_tag'] . ']';
        }
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTitle);
        $titleH = $this->pdf->getStringHeight(max(20, $innerW - $badgeOffset), $titleText !== '' ? $titleText : ' ');

        $subH = 0;
        if (!empty($it['subtitle'])) {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $subH = 0.4 + $this->pdf->getStringHeight($innerW, $it['subtitle']);
        }
        $catH = 0;
        if (!empty($this->settings['show_categories']) && !empty($it['categories'])) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsSub);
            $catH = 0.4 + $this->pdf->getStringHeight($innerW, 'Catégories : ' . $it['categories']);
        }
        $noteH = 0;
        if (!empty($it['note'])) {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $noteH = 0.4 + $this->pdf->getStringHeight($innerW, $it['note']);
        }

        return max($this->isCompact ? 3.8 : 4.5, $titleH + $subH + $catH + $noteH);
    }

    private function drawItemInner($x, $y, $innerW, $it, $leftBarColor = '') {
        $tInfo = $this->typeColors($it['type']);
        $contentX = $x;
        $contentW = $innerW;
        $startY = $y;
        $itemH = $this->measureItemInnerHeight($leftBarColor !== '' ? ($innerW - 2.6) : $innerW, $it);

        if ($leftBarColor !== '') {
            $this->setFillHex($leftBarColor);
            $this->pdf->Rect($x, $y + 0.3, 1.0, max(3.2, $itemH - 0.5), 'F');
            $contentX = $x + 2.4;
            $contentW = $innerW - 2.4;
        }

        $curY = $y;
        $badgeOffset = 0;
        if (!empty($this->settings['show_badges'])) {
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsBadge);
            $bw = $this->pdf->GetStringWidth($tInfo['short']) + 3.2;
            $bh = $this->isCompact ? 3.2 : 3.8;
            $this->setFillHex($tInfo['bg']);
            $this->setTextHex($tInfo['color']);
            $this->pdf->RoundedRect($contentX, $curY + 0.15, $bw, $bh, 1.0, '1111', 'F');
            $this->pdf->SetXY($contentX, $curY + 0.15);
            $this->pdf->Cell($bw, $bh, $tInfo['short'], 0, 0, 'C', false);
            $badgeOffset = $bw + 1.6;
        }

        $titleText = (string)$it['title'];
        if (!empty($it['depart_tag'])) {
            $titleText .= ' [' . $it['depart_tag'] . ']';
        }
        $this->setTextHex('#0f172a');
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTitle);
        $this->pdf->SetXY($contentX + $badgeOffset, $curY);
        $titleW = max(20, $contentW - $badgeOffset);
        $titleH = $this->pdf->getStringHeight($titleW, $titleText !== '' ? $titleText : ' ');
        $this->pdf->MultiCell($titleW, $this->isCompact ? 3.5 : 4.0, $titleText, 0, 'L', false);
        $curY += $titleH;

        if (!empty($it['subtitle'])) {
            $curY += 0.4;
            $this->pdf->SetXY($contentX, $curY);
            $this->setTextHex('#334155');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $sh = $this->pdf->getStringHeight($contentW, $it['subtitle']);
            $this->pdf->MultiCell($contentW, $this->isCompact ? 3.2 : 3.6, $it['subtitle'], 0, 'L', false);
            $curY += $sh;
        }

        if (!empty($this->settings['show_categories']) && !empty($it['categories'])) {
            $curY += 0.4;
            $this->pdf->SetXY($contentX, $curY);
            $this->setTextHex('#475569');
            $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsSub);
            $ch = $this->pdf->getStringHeight($contentW, 'Catégories : ' . $it['categories']);
            $this->pdf->MultiCell($contentW, $this->isCompact ? 3.2 : 3.6, 'Catégories : ' . $it['categories'], 0, 'L', false);
            $curY += $ch;
        }

        if (!empty($it['note'])) {
            $curY += 0.4;
            $this->pdf->SetXY($contentX, $curY);
            $this->setTextHex('#475569');
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
            $nh = $this->pdf->getStringHeight($contentW, $it['note']);
            $this->pdf->MultiCell($contentW, $this->isCompact ? 3.2 : 3.6, $it['note'], 0, 'L', false);
            $curY += $nh;
        }

        return max($itemH, $curY - $startY);
    }

    private function measureTableSlot($wMain, $slot) {
        $items = $slot['items'];
        $isParallel = count($items) > 1;
        $innerW = $wMain - 3.0;
        $subGap = $this->isCompact ? 1.8 : 2.6;
        $totalH = $this->rowPad * 2;

        foreach ($items as $k => $it) {
            if ($k > 0) $totalH += $subGap;
            $wCalc = $isParallel ? ($innerW - 2.6) : $innerW;
            $totalH += $this->measureItemInnerHeight($wCalc, $it);
        }

        $minH = $isParallel ? ($this->isCompact ? 10.5 : 12.5) : ($this->isCompact ? 4.8 : 6.0);
        return max($minH, $totalH);
    }

    private function drawTableHeader($x, $w) {
        list($wTime, $wDur, $wMain) = $this->tableColWidths($w);
        $h = $this->isCompact ? 4.6 : 5.6;
        $y = $this->pdf->GetY();

        $this->setFillHex('#f1f5f9');
        $this->setDrawHex($this->theme['border']);
        $this->setTextHex('#475569');
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->Rect($x, $y, $w, $h, 'F');
        $this->pdf->Line($x, $y + $h, $x + $w, $y + $h);

        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->isCompact ? 6.6 : 7.4);
        $this->pdf->SetXY($x + 1.5, $y + 0.3);
        $this->pdf->Cell($wTime - 2, $h - 0.6, 'HORAIRE', 0, 0, 'L');
        if ($wDur > 0) {
            $this->pdf->SetXY($x + $wTime + 1, $y + 0.3);
            $this->pdf->Cell($wDur - 2, $h - 0.6, 'DURÉE', 0, 0, 'C');
        }
        $this->pdf->SetXY($x + $wTime + $wDur + 1.5, $y + 0.3);
        $this->pdf->Cell($wMain - 3, $h - 0.6, 'ACTIVITÉ & DÉTAILS', 0, 0, 'L');

        $this->pdf->SetY($y + $h);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function renderTableBlock($x, $w, $blk, $allowPageBreak = true, $reuseNextPage = false) {
        list($wTime, $wDur, $wMain) = $this->tableColWidths($w);
        $slots = pp_group_simultaneous_items($blk['items']);

        // Éviter un en-tête de départ orphelin ou une coupure inutile si tout le bloc tient sur 1 page
        $headH = $this->measureDepartHeader($w, $blk) + ($this->isCompact ? 5 : 6);
        $firstRowH = 6;
        if (!empty($slots)) {
            $firstRowH = !empty($slots[0]['is_section'])
                ? $this->measureSectionBanner($w, $slots[0]['items'][0])
                : $this->measureTableSlot($wMain, $slots[0]);
        }
        if ($allowPageBreak) {
            $fullBlkH = $this->estimateBlockHeight($w, $blk);
            $availNow = $this->bottomY - $this->pdf->GetY();
            $fullPageH = $this->bottomY - $this->topY;
            if (!$reuseNextPage && $fullBlkH <= $fullPageH && $fullBlkH > $availNow && ($availNow / max(1, $fullBlkH)) < 0.75) {
                $this->addNewPage(false);
            } else {
                $this->ensureSpace($headH + $firstRowH + 2, $reuseNextPage);
            }
        }

        $this->drawDepartHeader($x, $w, $blk);

        if (empty($slots)) {
            $this->pdf->SetX($x);
            $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsSub);
            $this->setTextHex('#94a3b8');
            $this->pdf->Cell($w, 5, 'Aucune étape définie.', 0, 1, 'L');
            return;
        }

        // Ne dessiner l'en-tête du tableau que s'il y a au moins une étape normale
        $hasRegular = false;
        foreach ($slots as $sl) { if (empty($sl['is_section'])) { $hasRegular = true; break; } }
        if ($hasRegular) {
            $this->drawTableHeader($x, $w);
        }

        $rowVisualIdx = 0;
        foreach ($slots as $idx => $slot) {
            if (!empty($slot['is_section'])) {
                $secIt = $slot['items'][0];
                $secH = $this->measureSectionBanner($w, $secIt);
                if ($allowPageBreak && ($this->pdf->GetY() + $secH > $this->bottomY)) {
                    $this->addNewPage($reuseNextPage);
                    if ($blk['name'] !== '') {
                        $contBlk = $blk;
                        $contBlk['name'] = $blk['name'] . ' (suite)';
                        $contBlk['categories'] = '';
                        $this->drawDepartHeader($x, $w, $contBlk);
                    }
                    if ($hasRegular) $this->drawTableHeader($x, $w);
                }
                $this->drawSectionBanner($x, $w, $secIt);
                continue;
            }

            $rowH = $this->measureTableSlot($wMain, $slot);
            if ($allowPageBreak && ($this->pdf->GetY() + $rowH > $this->bottomY)) {
                $this->addNewPage($reuseNextPage);
                if ($blk['name'] !== '') {
                    $contBlk = $blk;
                    $contBlk['name'] = $blk['name'] . ' (suite)';
                    $contBlk['categories'] = '';
                    $contBlk['is_continuation'] = true;
                    $this->drawDepartHeader($x, $w, $contBlk);
                }
                $this->drawTableHeader($x, $w);
            }

            $y = $this->pdf->GetY();
            $items = $slot['items'];
            $isParallel = count($items) > 1;
            $isHl = false;
            foreach ($items as $it) {
                if (!empty($it['highlight'])) { $isHl = true; break; }
            }

            // Fond de ligne (surligné, parallèle ou zébrage discret)
            if ($isHl && !$this->isBw) {
                $this->setFillHex('#fffbeb');
                $this->pdf->Rect($x, $y, $w, $rowH, 'F');
            } elseif ($isParallel && !$this->isBw) {
                $this->setFillHex('#f8fafc');
                $this->pdf->Rect($x, $y, $w, $rowH, 'F');
            } elseif ($rowVisualIdx % 2 === 1) {
                $this->setFillHex('#fafcff');
                $this->pdf->Rect($x, $y, $w, $rowH, 'F');
            }
            $rowVisualIdx++;

            // Barre verticale discrète sur le bord gauche pour les créneaux en parallèle
            if ($isParallel) {
                $this->setFillHex($this->theme['primary']);
                $this->pdf->Rect($x, $y + 0.3, 1.0, $rowH - 0.6, 'F');
            }

            // Trait de séparation fin en bas
            $this->setDrawHex('#e2e8f0');
            $this->pdf->SetLineWidth(0.15);
            $this->pdf->Line($x, $y + $rowH, $x + $w, $y + $rowH);

            // Colonne Horaire (affichée UNE seule fois pour tout le créneau)
            $timeX = $x + ($isParallel ? 2.0 : 1.5);
            $this->pdf->SetXY($timeX, $y + $this->rowPad);
            $this->setTextHex($this->theme['primary']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTime);
            $this->pdf->Cell($wTime - 2.5, 4, $this->formatTimeRange($slot), 0, 1, 'L');

            if ($isParallel) {
                $tagW = min($wTime - 3.0, $this->isCompact ? 16.5 : 18.5);
                $tagH = $this->isCompact ? 3.2 : 3.6;
                $tagY = $y + $this->rowPad + 4.0;
                $this->setFillHex($this->isBw ? '#e5e7eb' : $this->theme['soft']);
                $this->setDrawHex($this->isBw ? '#9ca3af' : $this->theme['border']);
                $this->setTextHex($this->theme['primary']);
                $this->pdf->SetLineWidth(0.15);
                $this->pdf->RoundedRect($timeX, $tagY, $tagW, $tagH, 0.9, '1111', 'DF');
                $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->isCompact ? 5.6 : 6.1);
                $this->pdf->SetXY($timeX, $tagY);
                $this->pdf->Cell($tagW, $tagH, 'En parallèle', 0, 0, 'C', false);
            }

            // Colonne Durée
            if ($wDur > 0) {
                $this->pdf->SetXY($x + $wTime + 0.5, $y + $this->rowPad);
                $this->setTextHex('#64748b');
                $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
                $this->pdf->Cell($wDur - 1, 4, pp_format_duration($slot['duration']), 0, 0, 'C');
            }

            // Colonne Contenu (1 étape ou plusieurs activités simultanées reliées)
            $mainX = $x + $wTime + $wDur + 1.5;
            $innerW = $wMain - 3.0;
            $curY = $y + $this->rowPad;
            $subGap = $this->isCompact ? 1.8 : 2.6;

            foreach ($items as $k => $it) {
                if ($k > 0) {
                    // Séparateur pointillé entre activités simultanées
                    $sepY = $curY + ($subGap / 2);
                    $this->setDrawHex('#cbd5e1');
                    $this->pdf->SetLineStyle(array('width' => 0.18, 'dash' => '1.5,1.2'));
                    $this->pdf->Line($mainX, $sepY, $mainX + $innerW, $sepY);
                    $this->pdf->SetLineStyle(array('width' => 0.15, 'dash' => 0));
                    $curY += $subGap;
                }
                $tInfo = $this->typeColors($it['type']);
                $usedH = $this->drawItemInner($mainX, $curY, $innerW, $it, $isParallel ? $tInfo['color'] : '');
                $curY += $usedH;
            }

            $this->pdf->SetY($y + $rowH);
        }
    }

    // =========================================================================
    // MODE 2 : TIMELINE VERTICALE (avec cartes groupées pour créneaux parallèles)
    // =========================================================================
    private function measureTimelineSlot($cardW, $slot) {
        $items = $slot['items'];
        $isParallel = count($items) > 1;
        $sideBySide = ($isParallel && count($items) === 2 && $cardW >= 125);

        if ($sideBySide) {
            $subW = ($cardW - 9.0) / 2;
            $h0 = $this->measureItemInnerHeight($subW - 2.6, $items[0]);
            $h1 = $this->measureItemInnerHeight($subW - 2.6, $items[1]);
            return max($this->isCompact ? 9.5 : 11.5, max($h0, $h1) + ($this->rowPad * 2));
        }

        $innerW = $cardW - 5.0;
        $subGap = $this->isCompact ? 2.0 : 2.8;
        $totalH = $this->rowPad * 2;
        foreach ($items as $k => $it) {
            if ($k > 0) $totalH += $subGap;
            $totalH += $this->measureItemInnerHeight($isParallel ? ($innerW - 2.6) : $innerW, $it);
        }
        $minH = $isParallel ? ($this->isCompact ? 10.5 : 12.5) : ($this->isCompact ? 6.2 : 7.8);
        return max($minH, $totalH);
    }

    private function renderVerticalTimelineBlock($x, $w, $blk, $allowPageBreak = true, $reuseNextPage = false) {
        $timeColW = !empty($this->settings['show_end_time']) ? ($w < 120 ? 21 : 27) : ($w < 120 ? 13 : 18);
        $axisX    = $x + $timeColW + 3.5;
        $cardX    = $axisX + 4.5;
        $cardW    = $w - ($cardX - $x);
        $gapY     = $this->isCompact ? 1.4 : 2.2;
        $slots    = pp_group_simultaneous_items($blk['items']);

        $headH = $this->measureDepartHeader($w, $blk);
        $firstH = 8;
        if (!empty($slots)) {
            $firstH = !empty($slots[0]['is_section'])
                ? $this->measureSectionBanner($w, $slots[0]['items'][0])
                : $this->measureTimelineSlot($cardW, $slots[0]);
        }
        if ($allowPageBreak) {
            $fullBlkH = $this->estimateBlockHeight($w, $blk);
            $availNow = $this->bottomY - $this->pdf->GetY();
            $fullPageH = $this->bottomY - $this->topY;
            if (!$reuseNextPage && $fullBlkH <= $fullPageH && $fullBlkH > $availNow && ($availNow / max(1, $fullBlkH)) < 0.75) {
                $this->addNewPage(false);
            } else {
                $this->ensureSpace($headH + $firstH + 3, $reuseNextPage);
            }
        }

        $this->drawDepartHeader($x, $w, $blk);

        if (empty($slots)) return;

        $count = count($slots);
        foreach ($slots as $idx => $slot) {
            if (!empty($slot['is_section'])) {
                $secIt = $slot['items'][0];
                $secH = $this->measureSectionBanner($w, $secIt);
                if ($allowPageBreak && ($this->pdf->GetY() + $secH > $this->bottomY)) {
                    $this->addNewPage($reuseNextPage);
                    if ($blk['name'] !== '') {
                        $contBlk = $blk;
                        $contBlk['name'] = $blk['name'] . ' (suite)';
                        $contBlk['categories'] = '';
                        $this->drawDepartHeader($x, $w, $contBlk);
                    }
                }
                $this->drawSectionBanner($x, $w, $secIt);
                continue;
            }

            $cardH = $this->measureTimelineSlot($cardW, $slot);
            if ($allowPageBreak && ($this->pdf->GetY() + $cardH > $this->bottomY)) {
                $this->addNewPage($reuseNextPage);
                if ($blk['name'] !== '') {
                    $contBlk = $blk;
                    $contBlk['name'] = $blk['name'] . ' (suite)';
                    $contBlk['categories'] = '';
                    $contBlk['is_continuation'] = true;
                    $this->drawDepartHeader($x, $w, $contBlk);
                }
            }

            $y = $this->pdf->GetY();
            $items = $slot['items'];
            $isParallel = count($items) > 1;
            $firstType = $this->typeColors($items[0]['type']);
            $dotY = $y + min(3.8, $cardH / 2);

            // Ligne verticale de la frise (s'interrompt proprement avant/après un bloc Titre/Section)
            $prevIsSection = ($idx === 0) || !empty($slots[$idx - 1]['is_section']);
            $nextIsSection = ($idx === $count - 1) || !empty($slots[$idx + 1]['is_section']);
            $this->setDrawHex($this->theme['border']);
            $this->pdf->SetLineWidth(0.45);
            $lineTop = $prevIsSection ? $dotY : $y - $gapY;
            $lineBot = $nextIsSection ? $dotY : $y + $cardH + $gapY;
            if ($lineBot > $lineTop) {
                $this->pdf->Line($axisX, $lineTop, $axisX, $lineBot);
            }

            // Pastille colorée (double anneau pour créneau en parallèle)
            if ($isParallel) {
                $this->setFillHex('#ffffff');
                $this->setDrawHex($this->theme['primary']);
                $this->pdf->SetLineWidth(0.45);
                $this->pdf->Circle($axisX, $dotY, $this->isCompact ? 1.9 : 2.2, 0, 360, 'DF');
                $this->setFillHex($this->theme['primary']);
                $this->pdf->Circle($axisX, $dotY, $this->isCompact ? 0.9 : 1.1, 0, 360, 'F');
            } else {
                $this->setFillHex($firstType['color']);
                $this->pdf->SetDrawColor(255, 255, 255);
                $this->pdf->SetLineWidth(0.4);
                $this->pdf->Circle($axisX, $dotY, $this->isCompact ? 1.4 : 1.7, 0, 360, 'DF');
            }

            // Horaire, durée et mention En parallèle à gauche de l'axe
            $this->pdf->SetXY($x, $y + $this->rowPad - 0.2);
            $this->setTextHex($this->theme['primary']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTime);
            $this->pdf->Cell($timeColW, 3.8, $this->formatTimeRange($slot), 0, 1, 'R');
            if (!empty($this->settings['show_duration']) && (int)$slot['duration'] > 0) {
                $this->pdf->SetX($x);
                $this->setTextHex('#64748b');
                $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsBadge);
                $this->pdf->Cell($timeColW, 3.0, pp_format_duration($slot['duration']), 0, 1, 'R');
            }
            if ($isParallel) {
                $this->pdf->SetX($x);
                $this->setTextHex($this->theme['primary']);
                $this->pdf->SetFont($this->pdf->FontStd, 'BI', $this->isCompact ? 5.8 : 6.4);
                $this->pdf->Cell($timeColW, 3.0, 'En parallèle', 0, 0, 'R');
            }

            // Carte à droite de l'axe
            $isHl = false;
            foreach ($items as $it) { if (!empty($it['highlight'])) { $isHl = true; break; } }
            $this->setFillHex(($isHl && !$this->isBw) ? '#fffbeb' : '#ffffff');
            $this->setDrawHex($isParallel ? $this->theme['border'] : (($isHl && !$this->isBw) ? '#f59e0b' : '#dbe4ee'));
            $this->pdf->SetLineWidth($isParallel ? 0.3 : 0.2);
            $this->pdf->RoundedRect($cardX, $y, $cardW, $cardH, 1.2, '1111', 'DF');

            // Barre d'accent gauche sur la carte
            $this->setFillHex($isParallel ? $this->theme['primary'] : $firstType['color']);
            $this->pdf->Rect($cardX, $y + 0.4, 1.1, $cardH - 0.8, 'F');

            $sideBySide = ($isParallel && count($items) === 2 && $cardW >= 125);
            if ($sideBySide) {
                $subW = ($cardW - 9.0) / 2;
                $t0 = $this->typeColors($items[0]['type']);
                $t1 = $this->typeColors($items[1]['type']);
                $leftX = $cardX + 2.8;
                $midX  = $leftX + $subW + 1.8;
                $rightX = $midX + 1.8;

                $this->drawItemInner($leftX, $y + $this->rowPad, $subW, $items[0], $t0['color']);

                // Séparateur vertical pointillé entre les deux activités parallèles
                $this->setDrawHex('#cbd5e1');
                $this->pdf->SetLineStyle(array('width' => 0.2, 'dash' => '1.5,1.2'));
                $this->pdf->Line($midX, $y + 1.5, $midX, $y + $cardH - 1.5);
                $this->pdf->SetLineStyle(array('width' => 0.15, 'dash' => 0));

                $this->drawItemInner($rightX, $y + $this->rowPad, $subW, $items[1], $t1['color']);
            } else {
                $mainX = $cardX + 2.8;
                $innerW = $cardW - 4.5;
                $curY = $y + $this->rowPad;
                $subGap = $this->isCompact ? 2.0 : 2.8;

                foreach ($items as $k => $it) {
                    if ($k > 0) {
                        $sepY = $curY + ($subGap / 2);
                        $this->setDrawHex('#cbd5e1');
                        $this->pdf->SetLineStyle(array('width' => 0.18, 'dash' => '1.5,1.2'));
                        $this->pdf->Line($mainX, $sepY, $mainX + $innerW, $sepY);
                        $this->pdf->SetLineStyle(array('width' => 0.15, 'dash' => 0));
                        $curY += $subGap;
                    }
                    $tInfo = $this->typeColors($it['type']);
                    $usedH = $this->drawItemInner($mainX, $curY, $innerW, $it, $isParallel ? $tInfo['color'] : '');
                    $curY += $usedH;
                }
            }

            $this->pdf->SetY($y + $cardH + $gapY);
        }
    }

    // =========================================================================
    // MODE 3 : TIMELINE HORIZONTALE (PAYSAGE — cartes groupées pour parallèles)
    // =========================================================================
    private function measureHorizSlot($cardW, $slot) {
        $innerW = $cardW - 3.6;
        $items = $slot['items'];
        $isParallel = count($items) > 1;
        $h = 2.5 + 4.2; // barre top + horaire

        foreach ($items as $k => $it) {
            if ($k > 0) $h += 2.2;
            if (!empty($this->settings['show_badges'])) $h += 4.0;
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTitle);
            $h += $this->pdf->getStringHeight($innerW, $it['title'] !== '' ? $it['title'] : ' ') + 0.6;
            if (!empty($it['subtitle'])) {
                $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
                $h += $this->pdf->getStringHeight($innerW, $it['subtitle']) + 0.5;
            }
            if (!empty($this->settings['show_categories']) && !empty($it['categories'])) {
                $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsSub);
                $h += $this->pdf->getStringHeight($innerW, $it['categories']) + 0.5;
            }
            if (!empty($it['note'])) {
                $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
                $h += $this->pdf->getStringHeight($innerW, $it['note']) + 0.5;
            }
        }
        return max($isParallel ? 24 : 18, $h + 2.0);
    }

    private function renderHorizontalTimelineBlock($blk) {
        $x0 = $this->marginL;
        $w  = $this->pageW();
        $perRow = $this->isCompact ? 5 : 4;
        $gapX = 3.0;
        $cardW = ($w - ($gapX * ($perRow - 1))) / $perRow;
        $slots = pp_group_simultaneous_items($blk['items']);

        $headH = $this->measureDepartHeader($w, $blk);
        $firstRowH = 26;
        if (!empty($slots)) {
            if (!empty($slots[0]['is_section'])) {
                $firstRowH = $this->measureSectionBanner($w, $slots[0]['items'][0]) + 4;
            } else {
                $firstChunk = array();
                foreach ($slots as $sl) {
                    if (!empty($sl['is_section']) || count($firstChunk) >= $perRow) break;
                    $firstChunk[] = $sl;
                }
                $maxC = 18;
                foreach ($firstChunk as $sl) {
                    $maxC = max($maxC, $this->measureHorizSlot($cardW, $sl));
                }
                $firstRowH = 5.5 + $maxC + 2;
            }
        }
        $this->ensureSpace($headH + $firstRowH);
        $this->drawDepartHeader($x0, $w, $blk);

        if (empty($slots)) return;

        // Découper en séquences : soit un bloc section pleine largeur, soit des rangées de cartes
        $segments = array();
        $curCards = array();
        foreach ($slots as $sl) {
            if (!empty($sl['is_section'])) {
                if (!empty($curCards)) {
                    $segments[] = array('kind' => 'cards', 'slots' => $curCards);
                    $curCards = array();
                }
                $segments[] = array('kind' => 'section', 'item' => $sl['items'][0]);
            } else {
                $curCards[] = $sl;
            }
        }
        if (!empty($curCards)) {
            $segments[] = array('kind' => 'cards', 'slots' => $curCards);
        }

        foreach ($segments as $seg) {
            if ($seg['kind'] === 'section') {
                $secH = $this->measureSectionBanner($w, $seg['item']);
                if ($this->pdf->GetY() + $secH > $this->bottomY) {
                    $this->addNewPage();
                    if ($blk['name'] !== '') {
                        $contBlk = $blk;
                        $contBlk['name'] = $blk['name'] . ' (suite)';
                        $contBlk['categories'] = '';
                        $this->drawDepartHeader($x0, $w, $contBlk);
                    }
                }
                $this->drawSectionBanner($x0, $w, $seg['item']);
                continue;
            }

            $chunks = array_chunk($seg['slots'], $perRow);
            foreach ($chunks as $cIdx => $rowSlots) {
            $rowCardH = 18;
            foreach ($rowSlots as $sl) {
                $rowCardH = max($rowCardH, $this->measureHorizSlot($cardW, $sl));
            }
            $axisSpace = 5.5;
            if ($this->pdf->GetY() + $axisSpace + $rowCardH > $this->bottomY) {
                $this->addNewPage();
                if ($blk['name'] !== '') {
                    $contBlk = $blk;
                    $contBlk['name'] = $blk['name'] . ' (suite)';
                    $contBlk['categories'] = '';
                    $contBlk['is_continuation'] = true;
                    $this->drawDepartHeader($x0, $w, $contBlk);
                }
            }

            $axisY = $this->pdf->GetY() + 2.4;
            $cardY = $axisY + 3.0;
            $n = count($rowSlots);

            if ($n > 1) {
                $this->setDrawHex($this->theme['border']);
                $this->pdf->SetLineWidth(0.5);
                $startLineX = $x0 + ($cardW / 2);
                $endLineX   = $x0 + (($n - 1) * ($cardW + $gapX)) + ($cardW / 2);
                $this->pdf->Line($startLineX, $axisY, $endLineX, $axisY);
            }

            foreach ($rowSlots as $j => $slot) {
                $cx = $x0 + $j * ($cardW + $gapX);
                $centerX = $cx + ($cardW / 2);
                $items = $slot['items'];
                $isParallel = count($items) > 1;
                $firstType = $this->typeColors($items[0]['type']);
                $isHl = false;
                foreach ($items as $it) { if (!empty($it['highlight'])) { $isHl = true; break; } }

                $this->setDrawHex($this->theme['border']);
                $this->pdf->SetLineWidth(0.3);
                $this->pdf->Line($centerX, $axisY, $centerX, $cardY);

                if ($isParallel) {
                    $this->setFillHex('#ffffff');
                    $this->setDrawHex($this->theme['primary']);
                    $this->pdf->SetLineWidth(0.5);
                    $this->pdf->Circle($centerX, $axisY, 2.2, 0, 360, 'DF');
                    $this->setFillHex($this->theme['primary']);
                    $this->pdf->Circle($centerX, $axisY, 1.0, 0, 360, 'F');
                } else {
                    $this->setFillHex($firstType['color']);
                    $this->pdf->SetDrawColor(255, 255, 255);
                    $this->pdf->SetLineWidth(0.4);
                    $this->pdf->Circle($centerX, $axisY, 1.8, 0, 360, 'DF');
                }

                // Carte
                $this->setFillHex(($isHl && !$this->isBw) ? '#fffbeb' : '#ffffff');
                $this->setDrawHex($isParallel ? $this->theme['border'] : (($isHl && !$this->isBw) ? '#f59e0b' : '#cbd5e1'));
                $this->pdf->SetLineWidth($isParallel ? 0.3 : 0.2);
                $this->pdf->RoundedRect($cx, $cardY, $cardW, $rowCardH, 1.3, '1111', 'DF');

                // Bandeau haut coloré
                $this->setFillHex($isParallel ? $this->theme['primary'] : $firstType['color']);
                $this->pdf->Rect($cx + 0.2, $cardY + 0.2, $cardW - 0.4, 1.3, 'F');

                $curY = $cardY + 2.3;
                $innerX = $cx + 1.8;
                $innerW = $cardW - 3.6;

                // Horaire (+ durée ou En parallèle à droite)
                $this->pdf->SetXY($innerX, $curY);
                $this->setTextHex($this->theme['primary']);
                $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTime);
                $this->pdf->Cell($innerW, 3.8, $this->formatTimeRange($slot), 0, 0, 'L');
                $rightLabel = $isParallel ? 'En parallèle' : ((!empty($this->settings['show_duration']) && (int)$slot['duration'] > 0) ? pp_format_duration($slot['duration']) : '');
                if ($rightLabel !== '') {
                    $this->setTextHex($isParallel ? $this->theme['primary'] : '#64748b');
                    $this->pdf->SetFont($this->pdf->FontStd, $isParallel ? 'BI' : '', $this->fsBadge);
                    $this->pdf->SetXY($innerX, $curY);
                    $this->pdf->Cell($innerW, 3.8, $rightLabel, 0, 0, 'R');
                }
                $curY += 4.1;

                foreach ($items as $k => $it) {
                    if ($k > 0) {
                        $sepY = $curY + 0.9;
                        $this->setDrawHex('#cbd5e1');
                        $this->pdf->SetLineStyle(array('width' => 0.18, 'dash' => '1.3,1.0'));
                        $this->pdf->Line($innerX, $sepY, $innerX + $innerW, $sepY);
                        $this->pdf->SetLineStyle(array('width' => 0.15, 'dash' => 0));
                        $curY += 2.2;
                    }
                    $tInfo = $this->typeColors($it['type']);

                    if (!empty($this->settings['show_badges'])) {
                        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsBadge);
                        $bw = min($innerW, $this->pdf->GetStringWidth($tInfo['short']) + 3.2);
                        $bh = 3.3;
                        $this->setFillHex($tInfo['bg']);
                        $this->setTextHex($tInfo['color']);
                        $this->pdf->RoundedRect($innerX, $curY, $bw, $bh, 0.9, '1111', 'F');
                        $this->pdf->SetXY($innerX, $curY);
                        $this->pdf->Cell($bw, $bh, $tInfo['short'], 0, 0, 'C', false);
                        $curY += 3.9;
                    }

                    $this->pdf->SetXY($innerX, $curY);
                    $this->setTextHex('#0f172a');
                    $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsTitle);
                    $th = $this->pdf->getStringHeight($innerW, $it['title'] !== '' ? $it['title'] : ' ');
                    $this->pdf->MultiCell($innerW, $this->isCompact ? 3.3 : 3.7, $it['title'], 0, 'L', false);
                    $curY += $th + 0.5;

                    if (!empty($it['subtitle'])) {
                        $this->pdf->SetXY($innerX, $curY);
                        $this->setTextHex('#334155');
                        $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
                        $sh = $this->pdf->getStringHeight($innerW, $it['subtitle']);
                        $this->pdf->MultiCell($innerW, $this->isCompact ? 3.0 : 3.4, $it['subtitle'], 0, 'L', false);
                        $curY += $sh + 0.4;
                    }

                    if (!empty($this->settings['show_categories']) && !empty($it['categories'])) {
                        $this->pdf->SetXY($innerX, $curY);
                        $this->setTextHex('#475569');
                        $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsSub);
                        $ch = $this->pdf->getStringHeight($innerW, $it['categories']);
                        $this->pdf->MultiCell($innerW, $this->isCompact ? 3.0 : 3.3, $it['categories'], 0, 'L', false);
                        $curY += $ch + 0.4;
                    }

                    if (!empty($it['note'])) {
                        $this->pdf->SetXY($innerX, $curY);
                        $this->setTextHex('#475569');
                        $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsSub);
                        $nh = $this->pdf->getStringHeight($innerW, $it['note']);
                        $this->pdf->MultiCell($innerW, $this->isCompact ? 3.0 : 3.3, $it['note'], 0, 'L', false);
                        $curY += $nh + 0.4;
                    }
                }
            }

            $this->pdf->SetY($cardY + $rowCardH + ($this->isCompact ? 2.5 : 4.0));
            }
        }
    }

    // =========================================================================
    // MODE 4 : 2 COLONNES CÔTE À CÔTE (DÉPARTS OU JOURNÉES)
    // =========================================================================
    private function estimateBlockHeight($w, $blk) {
        $h = $this->measureDepartHeader($w, $blk) + 2;
        if (empty($blk['items'])) return $h + 6;
        $slots = pp_group_simultaneous_items($blk['items']);
        if ($this->settings['style'] === 'timeline') {
            $timeColW = !empty($this->settings['show_end_time']) ? ($w < 120 ? 21 : 27) : ($w < 120 ? 13 : 18);
            $cardW = $w - ($timeColW + 8.0);
            $gapY = $this->isCompact ? 1.4 : 2.2;
            foreach ($slots as $sl) {
                $h += !empty($sl['is_section'])
                    ? $this->measureSectionBanner($w, $sl['items'][0])
                    : ($this->measureTimelineSlot($cardW, $sl) + $gapY);
            }
        } else {
            list($wTime, $wDur, $wMain) = $this->tableColWidths($w);
            $h += ($this->isCompact ? 4.6 : 5.6);
            foreach ($slots as $sl) {
                $h += !empty($sl['is_section'])
                    ? $this->measureSectionBanner($w, $sl['items'][0])
                    : $this->measureTableSlot($wMain, $sl);
            }
        }
        return $h;
    }

    private function renderBlocksTwoColumns(array $blocks) {
        $gap = 5.0;
        $colW = ($this->pageW() - $gap) / 2;
        $pairs = array_chunk($blocks, 2);

        foreach ($pairs as $pIdx => $pair) {
            $maxH = 0;
            foreach ($pair as $blk) {
                $maxH = max($maxH, $this->estimateBlockHeight($colW, $blk));
            }
            // Si la paire tient sur une page mais pas sur le reste de la page courante, sauter avant
            // (uniquement si on n'est pas déjà tout en haut d'une nouvelle page juste sous la bannière du jour !)
            $avail = $this->bottomY - $this->pdf->GetY();
            $usedOnPage = $this->pdf->GetY() - $this->topY;
            if ($usedOnPage > 18 && $maxH > $avail && $maxH <= ($this->bottomY - $this->topY)) {
                $this->addNewPage();
            }

            $startY = $this->pdf->GetY();
            $startPage = $this->pdf->getPage();

            // Colonne gauche
            $this->pdf->SetY($startY);
            if ($this->settings['style'] === 'timeline') {
                $this->renderVerticalTimelineBlock($this->marginL, $colW, $pair[0], true);
            } else {
                $this->renderTableBlock($this->marginL, $colW, $pair[0], true);
            }
            $endPageL = $this->pdf->getPage();
            $endYL    = $this->pdf->GetY();

            // Colonne droite (si présente)
            $endPageR = $endPageL;
            $endYR    = $endYL;
            if (isset($pair[1])) {
                $this->pdf->setPage($startPage);
                $this->pdf->SetY($startY);
                $rightX = $this->marginL + $colW + $gap;
                if ($this->settings['style'] === 'timeline') {
                    $this->renderVerticalTimelineBlock($rightX, $colW, $pair[1], true, true);
                } else {
                    $this->renderTableBlock($rightX, $colW, $pair[1], true, true);
                }
                $endPageR = $this->pdf->getPage();
                $endYR    = $this->pdf->GetY();
            }

            // Repositionner le curseur sur la page et la hauteur les plus basses des 2 colonnes
            if ($endPageR > $endPageL) {
                $this->pdf->setPage($endPageR);
                $this->pdf->SetY($endYR + ($this->isCompact ? 2.5 : 4.0));
            } elseif ($endPageL > $endPageR) {
                $this->pdf->setPage($endPageL);
                $this->pdf->SetY($endYL + ($this->isCompact ? 2.5 : 4.0));
            } else {
                $this->pdf->setPage($endPageL);
                $this->pdf->SetY(max($endYL, $endYR) + ($this->isCompact ? 2.5 : 4.0));
            }
        }
    }

    private function renderDaysTwoColumns(array $sections) {
        $gap = 5.0;
        $colW = ($this->pageW() - $gap) / 2;
        $pairs = array_chunk($sections, 2);

        foreach ($pairs as $pair) {
            $maxH = 0;
            foreach ($pair as $sec) {
                $h = ($this->isCompact ? 8.0 : 10.0) + $this->estimateBlockHeight($colW, $sec['blocks'][0]);
                $maxH = max($maxH, $h);
            }
            $avail = $this->bottomY - $this->pdf->GetY();
            if ($maxH > $avail && $maxH <= ($this->bottomY - $this->topY)) {
                $this->addNewPage();
            }

            $startY = $this->pdf->GetY();
            $startPage = $this->pdf->getPage();

            // Colonne gauche
            $this->pdf->SetY($startY);
            $this->drawDayBanner($this->marginL, $colW, $pair[0]['day_label'], $pair[0]['day_note']);
            if ($this->settings['style'] === 'timeline') {
                $this->renderVerticalTimelineBlock($this->marginL, $colW, $pair[0]['blocks'][0], true);
            } else {
                $this->renderTableBlock($this->marginL, $colW, $pair[0]['blocks'][0], true);
            }
            $endPageL = $this->pdf->getPage();
            $endYL    = $this->pdf->GetY();

            $endPageR = $endPageL;
            $endYR    = $endYL;
            if (isset($pair[1])) {
                $this->pdf->setPage($startPage);
                $this->pdf->SetY($startY);
                $rightX = $this->marginL + $colW + $gap;
                $this->drawDayBanner($rightX, $colW, $pair[1]['day_label'], $pair[1]['day_note']);
                if ($this->settings['style'] === 'timeline') {
                    $this->renderVerticalTimelineBlock($rightX, $colW, $pair[1]['blocks'][0], true, true);
                } else {
                    $this->renderTableBlock($rightX, $colW, $pair[1]['blocks'][0], true, true);
                }
                $endPageR = $this->pdf->getPage();
                $endYR    = $this->pdf->GetY();
            }

            if ($endPageR > $endPageL) {
                $this->pdf->setPage($endPageR);
                $this->pdf->SetY($endYR + 3);
            } elseif ($endPageL > $endPageR) {
                $this->pdf->setPage($endPageL);
                $this->pdf->SetY($endYL + 3);
            } else {
                $this->pdf->setPage($endPageL);
                $this->pdf->SetY(max($endYL, $endYR) + 3);
            }
        }
    }
}

// =============================================================================
// GÉNÉRATION DU PDF
// =============================================================================
$docTitle = $settings['doc_title'] !== '' ? $settings['doc_title'] : 'PROGRAMME';
$pdf = new ProgrammeOrisPDF('C08', $docTitle);
$pdf->EvPhase = $settings['doc_phase'];
$pdf->programmeFooterNote = $settings['footer_note'];

// Si le périmètre cible un seul jour ou un seul départ, l'indiquer proprement dans l'en-tête officiel
if ($settings['scope'] === 'day' && count($sections) === 1) {
    $pdf->Event = $sections[0]['day_label'];
} elseif ($settings['scope'] === 'depart' && count($sections) === 1 && count($sections[0]['blocks']) === 1) {
    $pdf->Event = $sections[0]['blocks'][0]['name'];
}

$pdf->SetTopMargin(OrisPDF::topStart - 5);
$pdf->SetAutoPageBreak(false);
$pdf->startPageGroup();

$departsMap = pp_collect_departs_flat($data);
$renderer = new ProgrammePdfRenderer($pdf, $settings, $data['officials'] ?? array(), $departsMap);
$renderer->render($sections);

$fileName = 'Programme_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($_SESSION['TourCode'] ?? 'Competition')) . '.pdf';
$dest = !empty($_REQUEST['download']) ? 'D' : 'I';
$pdf->Output($fileName, $dest);
