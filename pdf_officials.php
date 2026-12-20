<?php
/**
 * ProgrammePlus — Générateur PDF dédié aux Officiels de la compétition
 * (en-tête et pied de page officiels Ianseo OrisPDF).
 * Supporte :
 *  - Regroupement : Par catégorie de fonction | Par fonction exacte | Par Départ
 *  - Périmètre : Tous | 1 page par départ | Un seul départ
 *  - Orientation Portrait / Paysage, Standard / Compact, 1 ou 2 colonnes
 */
require_once(dirname(__FILE__, 4) . '/config.php');
require_once(dirname(__FILE__) . '/inc/lib.php');
require_once(dirname(__FILE__) . '/inc/pdf_base.php');

CheckTourSession(true);
checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$tourId = (int)$_SESSION['TourId'];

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

$offSettings = $data['officials_settings'];
$progThemeKey = $data['settings']['theme'] ?? 'navy';
$onlyGroup = isset($_REQUEST['only_group']) ? trim((string)$_REQUEST['only_group']) : '';
$validGroups = pp_official_groups();
if ($onlyGroup !== '' && !isset($validGroups[$onlyGroup])) {
    $onlyGroup = '';
}
$officials = array_values(array_filter($data['officials'], function($o) use ($onlyGroup) {
    if ($o['family_name'] === '' && $o['given_name'] === '') return false;
    if ($onlyGroup !== '' && ($o['group_key'] ?? '') !== $onlyGroup) return false;
    return true;
}));
$departsMap = pp_collect_departs_flat($data);

class OfficialsPdfRenderer {
    /** @var ProgrammeOrisPDF */
    private $pdf;
    private $cfg;
    private $theme;
    private $groups;
    private $types;
    private $departsMap;
    private $isCompact;
    private $isBw;
    private $orientation;
    private $topY;
    private $bottomY;
    private $marginL = 10;
    private $marginR = 10;

    private $fsSection;
    private $fsRole;
    private $fsName;
    private $fsMeta;
    private $rowPad;

    public function __construct(ProgrammeOrisPDF $pdf, array $cfg, $themeKey, array $departsMap) {
        $this->pdf = $pdf;
        $this->cfg = $cfg;
        $themes = pp_themes();
        $this->theme = isset($themes[$themeKey]) ? $themes[$themeKey] : $themes['navy'];
        $this->groups = pp_official_groups();
        $this->types = pp_get_official_types();
        $this->departsMap = $departsMap;
        $this->isCompact = ($cfg['density'] === 'compact');
        $this->isBw = ($themeKey === 'bw');
        $this->orientation = $cfg['orientation'];

        if ($this->isCompact) {
            $this->fsSection = 8.8;
            $this->fsRole    = 8.0;
            $this->fsName    = 8.2;
            $this->fsMeta    = 7.0;
            $this->rowPad    = 1.2;
        } else {
            $this->fsSection = 10.2;
            $this->fsRole    = 8.8;
            $this->fsName    = 9.2;
            $this->fsMeta    = 7.8;
            $this->rowPad    = 1.9;
        }
    }

    private function pageW() {
        return $this->pdf->getPageWidth() - $this->marginL - $this->marginR;
    }

    private function refreshBounds() {
        $this->topY = OrisPDF::topStart - 5;
        $noteReserve = 0;
        if (!empty($this->cfg['footer_note'])) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', 7.5);
            $lines = max(1, (int)$this->pdf->getNumLines($this->cfg['footer_note'], $this->pageW()));
            $noteReserve = ($lines * 3.6) + 3.0;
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

    private function ensureSpace($h, $reuseNext = false) {
        if ($this->pdf->GetY() + $h > $this->bottomY) {
            $this->addNewPage($reuseNext);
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

    private function groupColor($gKey) {
        if ($this->isBw) return array('color' => '#222222', 'bg' => '#e5e7eb', 'label' => $this->groups[$gKey]['label'] ?? 'Officiels');
        return isset($this->groups[$gKey]) ? $this->groups[$gKey] : array('color' => $this->theme['primary'], 'bg' => $this->theme['soft'], 'label' => 'Officiels');
    }

    private function sortOfficialsList(array $list) {
        $groups = $this->groups;
        $types  = $this->types;
        usort($list, function($a, $b) use ($groups, $types) {
            $ga = isset($groups[$a['group_key']]) ? $groups[$a['group_key']]['order'] : 99;
            $gb = isset($groups[$b['group_key']]) ? $groups[$b['group_key']]['order'] : 99;
            if ($ga !== $gb) return $ga <=> $gb;
            $ta = isset($types[$a['type_id']]) ? $types[$a['type_id']]['order'] : 999;
            $tb = isset($types[$b['type_id']]) ? $types[$b['type_id']]['order'] : 999;
            if ($ta !== $tb) return $ta <=> $tb;
            $cmpR = strcmp($a['type_label'], $b['type_label']);
            if ($cmpR !== 0) return $cmpR;
            return strcmp(mb_strtoupper($a['family_name'], 'UTF-8') . ' ' . $a['given_name'], mb_strtoupper($b['family_name'], 'UTF-8') . ' ' . $b['given_name']);
        });
        return $list;
    }

    /**
     * Construit les sections à afficher selon scope & group_by :
     *  [ ['title' => ..., 'subtitle' => ..., 'accent' => '#...', 'page_break' => bool, 'rows' => [ ['role' => ..., 'group_key' => ..., 'officials' => [...]] ] ] ]
     */
    private function buildSections(array $officials) {
        $scope   = $this->cfg['scope'];
        $groupBy = $this->cfg['group_by'];
        $showDepartsCol = !empty($this->cfg['show_departs']) && ($groupBy !== 'depart') && ($scope !== 'depart');

        // Si un seul départ est ciblé, filtrer d'abord les officiels
        if ($scope === 'depart' && $this->cfg['scope_depart'] !== '') {
            $officials = pp_filter_officials_for_departs($officials, array($this->cfg['scope_depart']));
        }
        $officials = $this->sortOfficialsList($officials);
        $sections = array();

        if ($groupBy === 'depart' || $scope === 'depart_split') {
            $targetDeparts = $this->departsMap;
            if ($scope === 'depart' && $this->cfg['scope_depart'] !== '' && isset($this->departsMap[$this->cfg['scope_depart']])) {
                $targetDeparts = array($this->cfg['scope_depart'] => $this->departsMap[$this->cfg['scope_depart']]);
            }
            if (empty($targetDeparts)) {
                $targetDeparts = array('ALL' => array('id' => 'ALL', 'name' => 'Compétition complète', 'day_label' => ''));
            }
            $sIdx = 0;
            foreach ($targetDeparts as $did => $dInfo) {
                $sub = ($did === 'ALL') ? $officials : pp_filter_officials_for_departs($officials, array($did));
                if (empty($sub)) continue;
                $rows = $this->groupByRole($sub);
                $sections[] = array(
                    'title'        => $dInfo['name'],
                    'subtitle'     => $dInfo['day_label'],
                    'accent'       => $this->theme['primary'],
                    'page_break'   => ($scope === 'depart_split' && $sIdx > 0),
                    'show_departs' => false,
                    'rows'         => $rows,
                );
                $sIdx++;
            }
        } elseif ($groupBy === 'role') {
            $rows = $this->groupByRole($officials);
            if (!empty($rows)) {
                $sections[] = array(
                    'title'        => '',
                    'subtitle'     => '',
                    'accent'       => $this->theme['primary'],
                    'page_break'   => false,
                    'show_departs' => $showDepartsCol,
                    'rows'         => $rows,
                );
            }
        } else {
            // Par catégorie de fonction (les 4 groupes de ManStaffField.php)
            foreach ($this->groups as $gKey => $gMeta) {
                $sub = array_values(array_filter($officials, function($o) use ($gKey) {
                    return $o['group_key'] === $gKey;
                }));
                if (empty($sub)) continue;
                $gCol = $this->groupColor($gKey);
                $sections[] = array(
                    'title'        => $gMeta['label'],
                    'subtitle'     => count($sub) . ' officiel' . (count($sub) > 1 ? 's' : ''),
                    'accent'       => $gCol['color'],
                    'page_break'   => false,
                    'show_departs' => $showDepartsCol,
                    'rows'         => $this->groupByRole($sub),
                );
            }
        }

        return $sections;
    }

    private function groupByRole(array $list) {
        $byRole = array();
        foreach ($list as $of) {
            $rk = $of['group_key'] . '|' . $of['type_label'];
            if (!isset($byRole[$rk])) {
                $byRole[$rk] = array(
                    'role'      => $of['type_label'],
                    'group_key' => $of['group_key'],
                    'officials' => array(),
                );
            }
            $byRole[$rk]['officials'][] = $of;
        }
        return array_values($byRole);
    }

    private function measureSectionBanner($w, $sec) {
        if ($sec['title'] === '') return 0;
        return ($this->isCompact ? 6.4 : 7.8) + ($this->isCompact ? 1.2 : 1.8);
    }

    private function drawSectionBanner($x, $w, $sec) {
        if ($sec['title'] === '') return;
        $h = $this->isCompact ? 6.0 : 7.4;
        $y = $this->pdf->GetY();
        $this->setFillHex($sec['accent']);
        $this->pdf->RoundedRect($x, $y, $w, $h, 1.2, '1111', 'F');
        $this->pdf->SetTextColor(255, 255, 255);
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsSection);
        $this->pdf->SetXY($x + 2.6, $y + 0.3);
        $this->pdf->Cell($w - 5.2, $h - 0.6, $sec['title'], 0, 0, 'L', false);
        if ($sec['subtitle'] !== '') {
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsMeta);
            $this->pdf->SetXY($x + 2.6, $y + 0.3);
            $this->pdf->Cell($w - 5.2, $h - 0.6, $sec['subtitle'], 0, 0, 'R', false);
        }
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->SetY($y + $h + ($this->isCompact ? 1.2 : 1.8));
    }

    private function colWidths($w, $showDeparts) {
        if ($w < 125) {
            $wRole = round($w * 0.34, 1);
            $wDep  = $showDeparts ? round($w * 0.25, 1) : 0;
        } else {
            $wRole = $this->isCompact ? 50 : 58;
            $wDep  = $showDeparts ? ($this->isCompact ? 46 : 54) : 0;
        }
        $wName = $w - $wRole - $wDep;
        return array($wRole, $wName, $wDep);
    }

    private function measureOfficialLine($wName, $wDep, array $of, $showDeparts) {
        $nameStr = pp_format_official_name($of, !empty($this->cfg['show_code']), !empty($this->cfg['show_club']));
        $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsName);
        $hName = $this->pdf->getStringHeight(max(18, $wName - 3), $nameStr);
        if (!empty($of['note'])) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsMeta);
            $hName += 0.3 + $this->pdf->getStringHeight(max(18, $wName - 3), $of['note']);
        }
        $hDep = 0;
        if ($showDeparts && $wDep > 0) {
            $depStr = pp_format_official_departs($of, $this->departsMap);
            $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsMeta);
            $hDep = $this->pdf->getStringHeight(max(14, $wDep - 2.5), $depStr);
        }
        return max($this->isCompact ? 4.2 : 5.0, max($hName, $hDep));
    }

    private function measureRoleRow($w, $row, $showDeparts) {
        list($wRole, $wName, $wDep) = $this->colWidths($w, $showDeparts);
        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsRole);
        $roleH = $this->pdf->getStringHeight(max(16, $wRole - 3), $row['role']);

        $linesH = 0;
        $subGap = $this->isCompact ? 0.9 : 1.4;
        foreach ($row['officials'] as $k => $of) {
            if ($k > 0) $linesH += $subGap;
            $linesH += $this->measureOfficialLine($wName, $wDep, $of, $showDeparts);
        }
        return max($roleH, $linesH) + ($this->rowPad * 2);
    }

    private function estimateSectionHeight($w, $sec) {
        $h = $this->measureSectionBanner($w, $sec) + ($this->isCompact ? 5.0 : 6.0);
        foreach ($sec['rows'] as $row) {
            $h += $this->measureRoleRow($w, $row, $sec['show_departs']);
        }
        return $h + 3;
    }

    private function drawTableHead($x, $w, $showDeparts) {
        list($wRole, $wName, $wDep) = $this->colWidths($w, $showDeparts);
        $h = $this->isCompact ? 4.6 : 5.5;
        $y = $this->pdf->GetY();
        $this->setFillHex('#f1f5f9');
        $this->setDrawHex($this->theme['border']);
        $this->setTextHex('#475569');
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->Rect($x, $y, $w, $h, 'F');
        $this->pdf->Line($x, $y + $h, $x + $w, $y + $h);

        $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->isCompact ? 6.6 : 7.4);
        $this->pdf->SetXY($x + 1.8, $y + 0.3);
        $this->pdf->Cell($wRole - 2.5, $h - 0.6, 'FONCTION', 0, 0, 'L');
        $this->pdf->SetXY($x + $wRole + 1.5, $y + 0.3);
        $this->pdf->Cell($wName - 3, $h - 0.6, 'OFFICIEL', 0, 0, 'L');
        if ($showDeparts && $wDep > 0) {
            $this->pdf->SetXY($x + $wRole + $wName + 1.2, $y + 0.3);
            $this->pdf->Cell($wDep - 2.4, $h - 0.6, 'DÉPART(S)', 0, 0, 'L');
        }
        $this->pdf->SetY($y + $h);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function renderSection($x, $w, $sec, $reuseNext = false) {
        $showDeparts = $sec['show_departs'];
        list($wRole, $wName, $wDep) = $this->colWidths($w, $showDeparts);

        $fullH = $this->estimateSectionHeight($w, $sec);
        $avail = $this->bottomY - $this->pdf->GetY();
        $pageH = $this->bottomY - $this->topY;
        if (!$reuseNext && $fullH <= $pageH && $fullH > $avail && ($avail / max(1, $fullH)) < 0.7) {
            $this->addNewPage(false);
        } else {
            $firstH = !empty($sec['rows']) ? $this->measureRoleRow($w, $sec['rows'][0], $showDeparts) : 8;
            $this->ensureSpace($this->measureSectionBanner($w, $sec) + 6 + $firstH, $reuseNext);
        }

        $this->drawSectionBanner($x, $w, $sec);
        $this->drawTableHead($x, $w, $showDeparts);

        $subGap = $this->isCompact ? 0.9 : 1.4;
        foreach ($sec['rows'] as $idx => $row) {
            $rowH = $this->measureRoleRow($w, $row, $showDeparts);
            if ($this->pdf->GetY() + $rowH > $this->bottomY) {
                $this->addNewPage($reuseNext);
                if ($sec['title'] !== '') {
                    $cont = $sec;
                    $cont['title'] = $sec['title'] . ' (suite)';
                    $cont['subtitle'] = '';
                    $this->drawSectionBanner($x, $w, $cont);
                }
                $this->drawTableHead($x, $w, $showDeparts);
            }

            $y = $this->pdf->GetY();
            if ($idx % 2 === 1) {
                $this->setFillHex('#fafcff');
                $this->pdf->Rect($x, $y, $w, $rowH, 'F');
            }

            // Fine barre couleur de catégorie à gauche
            $gCol = $this->groupColor($row['group_key']);
            $this->setFillHex($gCol['color']);
            $this->pdf->Rect($x, $y + 0.3, 1.0, $rowH - 0.6, 'F');

            $this->setDrawHex('#e2e8f0');
            $this->pdf->SetLineWidth(0.15);
            $this->pdf->Line($x, $y + $rowH, $x + $w, $y + $rowH);

            // Colonne Fonction
            $this->pdf->SetXY($x + 2.4, $y + $this->rowPad);
            $this->setTextHex($this->theme['primary']);
            $this->pdf->SetFont($this->pdf->FontStd, 'B', $this->fsRole);
            $this->pdf->MultiCell($wRole - 3.4, $this->isCompact ? 3.5 : 4.0, $row['role'], 0, 'L', false);

            // Colonnes Officiels & Départs
            $curY = $y + $this->rowPad;
            foreach ($row['officials'] as $k => $of) {
                if ($k > 0) $curY += $subGap;
                $lineH = $this->measureOfficialLine($wName, $wDep, $of, $showDeparts);

                $nameStr = pp_format_official_name($of, !empty($this->cfg['show_code']), !empty($this->cfg['show_club']));
                $this->pdf->SetXY($x + $wRole + 1.5, $curY);
                $this->setTextHex('#0f172a');
                $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsName);
                $nh = $this->pdf->getStringHeight(max(18, $wName - 3), $nameStr);
                $this->pdf->MultiCell($wName - 3, $this->isCompact ? 3.5 : 4.1, $nameStr, 0, 'L', false);

                if (!empty($of['note'])) {
                    $this->pdf->SetXY($x + $wRole + 1.5, $curY + $nh + 0.2);
                    $this->setTextHex('#64748b');
                    $this->pdf->SetFont($this->pdf->FontStd, 'I', $this->fsMeta);
                    $this->pdf->MultiCell($wName - 3, $this->isCompact ? 3.1 : 3.5, $of['note'], 0, 'L', false);
                }

                if ($showDeparts && $wDep > 0) {
                    $depStr = pp_format_official_departs($of, $this->departsMap);
                    $this->pdf->SetXY($x + $wRole + $wName + 1.2, $curY);
                    $this->setTextHex('#475569');
                    $this->pdf->SetFont($this->pdf->FontStd, '', $this->fsMeta);
                    $this->pdf->MultiCell($wDep - 2.4, $this->isCompact ? 3.2 : 3.6, $depStr, 0, 'L', false);
                }

                $curY += $lineH;
            }

            $this->pdf->SetY($y + $rowH);
        }
    }

    public function render(array $officials) {
        $this->addNewPage();

        $sections = $this->buildSections($officials);
        if (empty($sections)) {
            $this->pdf->SetFont($this->pdf->FontStd, 'I', 10);
            $this->setTextHex('#64748b');
            $this->pdf->Cell(0, 12, 'Aucun officiel renseigné pour le périmètre sélectionné.', 0, 1, 'C');
            return;
        }

        $twoCols = ((int)$this->cfg['columns'] === 2 && count($sections) > 1 && $this->cfg['scope'] !== 'depart_split');

        if ($twoCols) {
            $gap = 5.0;
            $colW = ($this->pageW() - $gap) / 2;
            $pairs = array_chunk($sections, 2);
            foreach ($pairs as $pair) {
                $maxH = 0;
                foreach ($pair as $sec) $maxH = max($maxH, $this->estimateSectionHeight($colW, $sec));
                $avail = $this->bottomY - $this->pdf->GetY();
                if ($maxH > $avail && $maxH <= ($this->bottomY - $this->topY)) {
                    $this->addNewPage();
                }

                $startY = $this->pdf->GetY();
                $startPage = $this->pdf->getPage();

                $this->pdf->SetY($startY);
                $this->renderSection($this->marginL, $colW, $pair[0], false);
                $endPageL = $this->pdf->getPage();
                $endYL    = $this->pdf->GetY();

                $endPageR = $endPageL;
                $endYR    = $endYL;
                if (isset($pair[1])) {
                    $this->pdf->setPage($startPage);
                    $this->pdf->SetY($startY);
                    $this->renderSection($this->marginL + $colW + $gap, $colW, $pair[1], true);
                    $endPageR = $this->pdf->getPage();
                    $endYR    = $this->pdf->GetY();
                }

                if ($endPageR > $endPageL) {
                    $this->pdf->setPage($endPageR);
                    $this->pdf->SetY($endYR + 3.5);
                } elseif ($endPageL > $endPageR) {
                    $this->pdf->setPage($endPageL);
                    $this->pdf->SetY($endYL + 3.5);
                } else {
                    $this->pdf->setPage($endPageL);
                    $this->pdf->SetY(max($endYL, $endYR) + 3.5);
                }
            }
        } else {
            foreach ($sections as $idx => $sec) {
                if ($idx > 0 && !empty($sec['page_break'])) {
                    $this->addNewPage();
                } elseif ($idx > 0) {
                    $this->pdf->Ln($this->isCompact ? 3.0 : 4.5);
                }
                $this->renderSection($this->marginL, $this->pageW(), $sec, false);
            }
        }
    }
}

// =============================================================================
// GÉNÉRATION DU PDF OFFICIELS (ou PDF filtré ex. Jury d'Appel)
// =============================================================================
if ($onlyGroup === 'jury') {
    $docTitle = "JURY D'APPEL";
    $docPhase = 'Jury d’Appel';
    $filePrefix = 'Jury_Appel_';
} elseif ($onlyGroup !== '' && isset($validGroups[$onlyGroup])) {
    $docTitle = mb_strtoupper($validGroups[$onlyGroup]['label'], 'UTF-8');
    $docPhase = $validGroups[$onlyGroup]['label'];
    $filePrefix = 'Officiels_' . $onlyGroup . '_';
} else {
    $docTitle = $offSettings['doc_title'] !== '' ? $offSettings['doc_title'] : 'OFFICIELS DE LA COMPÉTITION';
    $docPhase = $offSettings['doc_phase'];
    $filePrefix = 'Officiels_';
}

$pdf = new ProgrammeOrisPDF('C08', $docTitle);
$pdf->EvPhase = $docPhase;
$pdf->programmeFooterNote = $offSettings['footer_note'];

if ($offSettings['scope'] === 'depart' && $offSettings['scope_depart'] !== '' && isset($departsMap[$offSettings['scope_depart']])) {
    $pdf->Event = $departsMap[$offSettings['scope_depart']]['name'];
}

$pdf->SetTopMargin(OrisPDF::topStart - 5);
$pdf->SetAutoPageBreak(false);
$pdf->startPageGroup();

$renderer = new OfficialsPdfRenderer($pdf, $offSettings, $progThemeKey, $departsMap);
$renderer->render($officials);

$fileName = $filePrefix . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($_SESSION['TourCode'] ?? 'Competition')) . '.pdf';
$dest = !empty($_REQUEST['download']) ? 'D' : 'I';
$pdf->Output($fileName, $dest);
