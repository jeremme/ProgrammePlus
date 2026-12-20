<?php
/**
 * ProgrammePlus — Bibliothèque métier : stockage, modèle de données,
 * import intelligent du programme natif Ianseo et helpers de formatage.
 */

if (!defined('PP_MODULE_KEY')) {
    define('PP_MODULE_KEY', 'ProgrammePlus');
    define('PP_VERSION', '1.0');
}

function pp_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function pp_url($file = '') {
    global $CFG;
    return $CFG->ROOT_DIR . 'Modules/Custom/' . basename(dirname(__DIR__)) . '/' . $file;
}

/**
 * Types d'étapes disponibles dans le programme (libellés et couleurs).
 */
function pp_item_types() {
    return array(
        'greffe' => array('label' => 'Greffe / Accueil', 'short' => 'Greffe', 'color' => '#0284c7', 'bg' => '#e0f2fe'),
        'warmup' => array('label' => 'Échauffement / Essais', 'short' => 'Essais', 'color' => '#d97706', 'bg' => '#fef3c7'),
        'qualif' => array('label' => 'Qualifications', 'short' => 'Qualifs', 'color' => '#1d4ed8', 'bg' => '#dbeafe'),
        'duel'   => array('label' => 'Duels / Finales', 'short' => 'Duels', 'color' => '#7c3aed', 'bg' => '#ede9fe'),
        'podium' => array('label' => 'Podium / Récompenses', 'short' => 'Podium', 'color' => '#b45309', 'bg' => '#fef9c3'),
        'pause'  => array('label' => 'Pause / Buvette', 'short' => 'Pause', 'color' => '#059669', 'bg' => '#d1fae5'),
        'info'   => array('label' => 'Information / Divers', 'short' => 'Info', 'color' => '#475569', 'bg' => '#f1f5f9'),
    );
}

/**
 * Palettes d'accent disponibles pour le PDF.
 */
function pp_themes() {
    return array(
        'navy'  => array('label' => 'Bleu FFTA / Ianseo', 'primary' => '#1b4965', 'soft' => '#edf4f8', 'border' => '#bdd3e0', 'text' => '#1e293b'),
        'slate' => array('label' => 'Ardoise moderne',    'primary' => '#334155', 'soft' => '#f1f5f9', 'border' => '#cbd5e1', 'text' => '#0f172a'),
        'forest'=> array('label' => 'Vert Tir à l’Arc',   'primary' => '#166534', 'soft' => '#f0fdf4', 'border' => '#bbf7d0', 'text' => '#14532d'),
        'crimson'=>array('label' => 'Bordeaux / Or',      'primary' => '#881337', 'soft' => '#fff1f2', 'border' => '#fecdd3', 'text' => '#1f2937'),
        'bw'    => array('label' => 'Noir & Blanc (Laser)','primary'=> '#222222', 'soft' => '#f3f4f6', 'border' => '#9ca3af', 'text' => '#111111'),
    );
}

/**
 * Options de mise en page par défaut.
 */
function pp_default_settings() {
    return array(
        'doc_title'         => 'PROGRAMME',
        'doc_phase'         => 'Programme',
        'scope'             => 'all',        // all | day | day_split | depart | depart_split
        'scope_day'         => '',           // YYYY-MM-DD when scope=day
        'scope_depart'      => '',           // depart id when scope=depart
        'style'             => 'table',      // table | timeline
        'orientation'       => 'P',          // P | L
        'density'           => 'normal',     // normal | compact
        'columns'           => 1,            // 1 | 2 (useful in compact / landscape)
        'group_by'          => 'depart',     // depart | day
        'theme'             => 'navy',       // navy | slate | forest | crimson | bw
        'show_duration'     => true,
        'show_badges'       => true,
        'show_categories'   => true,
        'show_end_time'     => true,
        'page_break_day'    => false,
        'page_break_depart' => false,
        'footer_note'       => 'Horaires indicatifs susceptibles d’être ajustés selon le déroulement de la compétition.',
    );
}

/**
 * Formate une date YYYY-MM-DD en français lisible (ex. "Samedi 6 Février 2027").
 */
function pp_format_date_fr($dateStr) {
    $dateStr = trim((string)$dateStr);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateStr, $m)) {
        return $dateStr ?: 'Journée';
    }
    $ts = mktime(12, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]);
    $days = array('Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi');
    $months = array('', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre');
    return $days[(int)date('w', $ts)] . ' ' . (int)$m[3] . ' ' . $months[(int)$m[2]] . ' ' . $m[1];
}

/**
 * Formate une date courte (ex. "Sam. 6 Fév.").
 */
function pp_format_date_short_fr($dateStr) {
    $dateStr = trim((string)$dateStr);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateStr, $m)) {
        return $dateStr;
    }
    $ts = mktime(12, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]);
    $days = array('Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.');
    $months = array('', 'Janv.', 'Fév.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.');
    return $days[(int)date('w', $ts)] . ' ' . (int)$m[3] . ' ' . $months[(int)$m[2]];
}

/**
 * Convertit HH:MM en minutes depuis minuit.
 */
function pp_time_to_min($hhmm) {
    if (!preg_match('/^(\d{1,2}):(\d{2})/', trim((string)$hhmm), $m)) {
        return -1;
    }
    return ((int)$m[1]) * 60 + (int)$m[2];
}

/**
 * Ajoute des minutes à HH:MM et renvoie HH:MM.
 */
function pp_add_minutes($hhmm, $minutes) {
    $base = pp_time_to_min($hhmm);
    $dur = (int)$minutes;
    if ($base < 0 || $dur <= 0) return '';
    $tot = ($base + $dur) % (24 * 60);
    return sprintf('%02d:%02d', intdiv($tot, 60), $tot % 60);
}

/**
 * Formate une durée en minutes (ex. 30 -> "30 min", 90 -> "1h30").
 */
function pp_format_duration($minutes) {
    $m = (int)$minutes;
    if ($m <= 0) return '';
    if ($m < 60) return $m . ' min';
    $h = intdiv($m, 60);
    $r = $m % 60;
    return $r > 0 ? sprintf('%dh%02d', $h, $r) : ($h . 'h');
}

/**
 * Génère un identifiant court unique.
 */
function pp_uid($prefix = 'id') {
    return $prefix . '_' . substr(md5(uniqid('', true) . mt_rand()), 0, 8);
}

/**
 * Informations de la compétition courante (dates, sessions, catégories par session).
 */
function pp_get_tournament_context($tourId) {
    $tourId = (int)$tourId;
    $ctx = array(
        'tour_id'    => $tourId,
        'code'       => '',
        'name'       => '',
        'where'      => '',
        'date_from'  => date('Y-m-d'),
        'date_to'    => date('Y-m-d'),
        'days'       => array(),
        'sessions'   => array(),
        'events'     => array(),
    );

    $q = safe_r_sql("SELECT ToCode, ToName, ToWhere, ToWhenFrom, ToWhenTo FROM Tournament WHERE ToId={$tourId}");
    if ($r = safe_fetch($q)) {
        $ctx['code'] = (string)$r->ToCode;
        $ctx['name'] = (string)$r->ToName;
        $ctx['where'] = (string)$r->ToWhere;
        if (!empty($r->ToWhenFrom) && $r->ToWhenFrom !== '0000-00-00') $ctx['date_from'] = $r->ToWhenFrom;
        if (!empty($r->ToWhenTo) && $r->ToWhenTo !== '0000-00-00') $ctx['date_to'] = $r->ToWhenTo;
    }

    // Journées entre date_from et date_to
    $dFrom = strtotime($ctx['date_from']);
    $dTo   = strtotime($ctx['date_to']);
    if ($dFrom && $dTo && $dTo >= $dFrom && ($dTo - $dFrom) <= 14 * 86400) {
        for ($t = $dFrom; $t <= $dTo; $t += 86400) {
            $d = date('Y-m-d', $t);
            $ctx['days'][] = array('date' => $d, 'label' => pp_format_date_fr($d));
        }
    } else {
        $ctx['days'][] = array('date' => $ctx['date_from'], 'label' => pp_format_date_fr($ctx['date_from']));
    }

    // Sessions de qualification + catégories inscrites par session
    $catBySes = array();
    $qc = safe_r_sql("SELECT q.QuSession, CONCAT(e.EnDivision, e.EnClass) AS Cat, COUNT(*) AS Cnt
        FROM Entries e
        INNER JOIN Qualifications q ON q.QuId = e.EnId
        WHERE e.EnTournament={$tourId} AND q.QuSession > 0 AND e.EnAthlete = 1
        GROUP BY q.QuSession, e.EnDivision, e.EnClass
        ORDER BY q.QuSession, e.EnDivision, e.EnClass");
    while ($rc = safe_fetch($qc)) {
        $catBySes[(int)$rc->QuSession][] = $rc->Cat;
    }

    $qs = safe_r_sql("SELECT SesOrder, SesName FROM Session WHERE SesTournament={$tourId} AND SesType='Q' ORDER BY SesOrder");
    while ($rs = safe_fetch($qs)) {
        $ord = (int)$rs->SesOrder;
        $ctx['sessions'][] = array(
            'order'      => $ord,
            'name'       => trim((string)$rs->SesName) !== '' ? trim((string)$rs->SesName) : ('Départ ' . $ord),
            'categories' => isset($catBySes[$ord]) ? implode(', ', $catBySes[$ord]) : '',
        );
    }

    // Épreuves (Events)
    $qe = safe_r_sql("SELECT EvCode, EvEventName, EvTeamEvent, EvWinnerFinalRank FROM Events WHERE EvTournament={$tourId} ORDER BY EvTeamEvent, EvProgr");
    while ($re = safe_fetch($qe)) {
        $ctx['events'][] = array(
            'code'       => (string)$re->EvCode,
            'name'       => (string)$re->EvEventName,
            'team'       => (int)$re->EvTeamEvent,
            'first_rank' => (int)$re->EvWinnerFinalRank,
        );
    }

    return $ctx;
}

/**
 * Normalise et nettoie la structure complète d'un programme.
 */
function pp_normalize_data($raw, $tourId = 0) {
    $defaults = pp_default_settings();
    if (!is_array($raw)) {
        $raw = array();
    }

    $settings = isset($raw['settings']) && is_array($raw['settings'])
        ? array_merge($defaults, $raw['settings'])
        : $defaults;

    // Coercition propre des paramètres
    $settings['scope'] = in_array($settings['scope'], array('all', 'day', 'day_split', 'depart', 'depart_split'), true) ? $settings['scope'] : 'all';
    $settings['style'] = in_array($settings['style'], array('table', 'timeline'), true) ? $settings['style'] : 'table';
    $settings['orientation'] = in_array($settings['orientation'], array('P', 'L'), true) ? $settings['orientation'] : 'P';
    $settings['density'] = in_array($settings['density'], array('normal', 'compact'), true) ? $settings['density'] : 'normal';
    $settings['columns'] = ((int)$settings['columns'] === 2) ? 2 : 1;
    $settings['group_by'] = in_array($settings['group_by'], array('depart', 'day'), true) ? $settings['group_by'] : 'depart';
    $themes = pp_themes();
    if (!isset($themes[$settings['theme']])) $settings['theme'] = 'navy';
    foreach (array('show_duration', 'show_badges', 'show_categories', 'show_end_time', 'page_break_day', 'page_break_depart') as $bk) {
        $settings[$bk] = !empty($settings[$bk]);
    }
    $settings['doc_title']   = trim((string)$settings['doc_title']) !== '' ? trim((string)$settings['doc_title']) : 'PROGRAMME';
    $settings['doc_phase']   = trim((string)$settings['doc_phase']);
    $settings['footer_note'] = trim((string)$settings['footer_note']);

    $validTypes = pp_item_types();
    $days = array();
    if (!empty($raw['days']) && is_array($raw['days'])) {
        foreach ($raw['days'] as $day) {
            if (!is_array($day)) continue;
            $dDate = trim((string)($day['date'] ?? ''));
            $dLabel = trim((string)($day['label'] ?? ''));
            if ($dLabel === '' && $dDate !== '') $dLabel = pp_format_date_fr($dDate);
            if ($dLabel === '') $dLabel = 'Journée';

            $departs = array();
            if (!empty($day['departs']) && is_array($day['departs'])) {
                foreach ($day['departs'] as $dep) {
                    if (!is_array($dep)) continue;
                    $items = array();
                    if (!empty($dep['items']) && is_array($dep['items'])) {
                        foreach ($dep['items'] as $it) {
                            if (!is_array($it)) continue;
                            $type = (string)($it['type'] ?? 'info');
                            if (!isset($validTypes[$type])) $type = 'info';
                            $start = trim((string)($it['time_start'] ?? ''));
                            $dur   = max(0, (int)($it['duration'] ?? 0));
                            $end   = trim((string)($it['time_end'] ?? ''));
                            if ($end === '' && $start !== '' && $dur > 0) {
                                $end = pp_add_minutes($start, $dur);
                            }
                            $items[] = array(
                                'id'         => !empty($it['id']) ? (string)$it['id'] : pp_uid('it'),
                                'time_start' => $start,
                                'time_end'   => $end,
                                'duration'   => $dur,
                                'type'       => $type,
                                'title'      => trim((string)($it['title'] ?? '')),
                                'subtitle'   => trim((string)($it['subtitle'] ?? '')),
                                'categories' => trim((string)($it['categories'] ?? '')),
                                'note'       => trim((string)($it['note'] ?? '')),
                                'highlight'  => !empty($it['highlight']),
                            );
                        }
                    }

                    $departs[] = array(
                        'id'                => !empty($dep['id']) ? (string)$dep['id'] : pp_uid('dep'),
                        'name'              => trim((string)($dep['name'] ?? 'Programme général')),
                        'subtitle'          => trim((string)($dep['subtitle'] ?? '')),
                        'categories'        => trim((string)($dep['categories'] ?? '')),
                        'session_order'     => isset($dep['session_order']) ? (int)$dep['session_order'] : 0,
                        'page_break_before' => !empty($dep['page_break_before']),
                        'items'             => $items,
                    );
                }
            }

            $days[] = array(
                'id'                => !empty($day['id']) ? (string)$day['id'] : pp_uid('day'),
                'date'              => $dDate,
                'label'             => $dLabel,
                'note'              => trim((string)($day['note'] ?? '')),
                'page_break_before' => !empty($day['page_break_before']),
                'departs'           => $departs,
            );
        }
    }

    return array(
        'version'    => PP_VERSION,
        'updated_at' => !empty($raw['updated_at']) ? (string)$raw['updated_at'] : date('Y-m-d H:i:s'),
        'source'     => !empty($raw['source']) ? (string)$raw['source'] : 'custom',
        'settings'   => $settings,
        'days'       => $days,
    );
}

/**
 * Charge le programme sauvegardé pour la compétition (ou null s'il n'existe pas encore).
 */
function pp_load_schedule($tourId) {
    require_once('Common/Lib/Fun_Modules.php');
    $stored = getModuleParameter(PP_MODULE_KEY, 'schedule_json', '', (int)$tourId, true);
    if (is_string($stored) && $stored !== '') {
        $decoded = json_decode($stored, true);
        if (is_array($decoded)) {
            return pp_normalize_data($decoded, $tourId);
        }
    }
    return null;
}

/**
 * Sauvegarde le programme pour la compétition dans ModulesParameters.
 */
function pp_save_schedule($tourId, $data) {
    require_once('Common/Lib/Fun_Modules.php');
    $norm = pp_normalize_data($data, $tourId);
    $norm['updated_at'] = date('Y-m-d H:i:s');
    $json = json_encode($norm, JSON_UNESCAPED_UNICODE);
    setModuleParameter(PP_MODULE_KEY, 'schedule_json', $json, (int)$tourId);
    return $norm;
}

/**
 * Crée un squelette de programme vierge (ou modèle rapide) pour démarrer de zéro.
 */
function pp_create_empty_schedule($tourId, $template = 'blank') {
    $ctx = pp_get_tournament_context($tourId);
    $days = array();

    if ($template === 'classic') {
        $sessions = $ctx['sessions'];
        if (empty($sessions)) {
            $sessions = array(
                array('order' => 1, 'name' => 'Départ 1', 'categories' => ''),
                array('order' => 2, 'name' => 'Départ 2', 'categories' => ''),
            );
        }
        $dayDate = $ctx['days'][0]['date'];
        $departs = array();
        foreach ($sessions as $idx => $ses) {
            $baseH = ($idx % 2 === 0) ? 8 : 13;
            $departs[] = array(
                'id' => pp_uid('dep'),
                'name' => $ses['name'],
                'subtitle' => '',
                'categories' => $ses['categories'],
                'session_order' => $ses['order'],
                'page_break_before' => false,
                'items' => array(
                    array(
                        'id' => pp_uid('it'),
                        'time_start' => sprintf('%02d:00', $baseH),
                        'time_end' => sprintf('%02d:45', $baseH),
                        'duration' => 45,
                        'type' => 'greffe',
                        'title' => 'Ouverture du greffe & contrôle matériel',
                        'subtitle' => '',
                        'categories' => '',
                        'note' => '',
                        'highlight' => false,
                    ),
                    array(
                        'id' => pp_uid('it'),
                        'time_start' => sprintf('%02d:45', $baseH),
                        'time_end' => sprintf('%02d:15', $baseH + 1),
                        'duration' => 30,
                        'type' => 'warmup',
                        'title' => 'Échauffement — 3 volées d’essais',
                        'subtitle' => 'Rythme AB/CD',
                        'categories' => '',
                        'note' => '',
                        'highlight' => false,
                    ),
                    array(
                        'id' => pp_uid('it'),
                        'time_start' => sprintf('%02d:15', $baseH + 1),
                        'time_end' => sprintf('%02d:15', $baseH + 4),
                        'duration' => 180,
                        'type' => 'qualif',
                        'title' => 'Tirs de qualification',
                        'subtitle' => '2 séries de 10 volées de 3 flèches',
                        'categories' => '',
                        'note' => '',
                        'highlight' => true,
                    ),
                    array(
                        'id' => pp_uid('it'),
                        'time_start' => sprintf('%02d:30', $baseH + 4),
                        'time_end' => '',
                        'duration' => 0,
                        'type' => 'podium',
                        'title' => 'Remise des récompenses & Podiums',
                        'subtitle' => '',
                        'categories' => '',
                        'note' => '',
                        'highlight' => true,
                    ),
                ),
            );
        }
        $days[] = array(
            'id' => pp_uid('day'),
            'date' => $dayDate,
            'label' => pp_format_date_fr($dayDate),
            'note' => '',
            'page_break_before' => false,
            'departs' => $departs,
        );
    } else {
        // Programme minimaliste prêt à remplir
        foreach ($ctx['days'] as $d) {
            $days[] = array(
                'id' => pp_uid('day'),
                'date' => $d['date'],
                'label' => $d['label'],
                'note' => '',
                'page_break_before' => false,
                'departs' => array(
                    array(
                        'id' => pp_uid('dep'),
                        'name' => 'Programme de la journée',
                        'subtitle' => '',
                        'categories' => '',
                        'session_order' => 0,
                        'page_break_before' => false,
                        'items' => array(),
                    ),
                ),
            );
        }
    }

    return pp_normalize_data(array(
        'source' => $template === 'classic' ? 'template' : 'blank',
        'settings' => pp_default_settings(),
        'days' => $days,
    ), $tourId);
}

/**
 * Traduit un libellé de phase Ianseo en français propre.
 */
function pp_translate_phase_fr($text, $isTeam = false) {
    $t = trim((string)$text);
    $map = array(
        'Gold'       => 'Finale Or',
        'Bronze'     => 'Finale Bronze',
        'Gold Medal' => 'Finale Or',
        'Bronze Medal'=> 'Finale Bronze',
        '1/2'        => 'Demi-finales (1/2)',
        '1/4'        => 'Quarts de finale (1/4)',
        '1/8'        => 'Huitièmes de finale (1/8)',
        '1/16'       => 'Seizièmes de finale (1/16)',
        '1/24'       => '1/24 de finale',
        '1/32'       => '1/32 de finale',
        '1/48'       => '1/48 de finale',
    );
    if (isset($map[$t])) {
        return $map[$t] . ($isTeam ? ' (Équipes)' : '');
    }
    if (stripos($t, 'Finale Or') !== false || stripos($t, 'Finale Bronze') !== false) {
        return $t . ($isTeam ? ' (Équipes)' : '');
    }
    return $t . ($isTeam ? ' (Équipes)' : '');
}

/**
 * Détecte le type d'étape à partir des champs natifs Ianseo.
 */
function pp_guess_item_type($nativeType, $title, $sub, $text) {
    if ($nativeType === 'Q') return 'qualif';
    if ($nativeType === 'I' || $nativeType === 'T' || $nativeType === 'E' || $nativeType === 'R') return 'duel';

    $hay = mb_strtolower($title . ' ' . $sub . ' ' . $text, 'UTF-8');
    if (preg_match('/greffe|accueil|contr[oô]le|v[ée]rification|ouverture/u', $hay)) return 'greffe';
    if (preg_match('/podium|r[ée]compense|m[ée]daille|c[ée]r[ée]monie|remise/u', $hay)) return 'podium';
    if (preg_match('/[ée]chauffement|essai|vol[ée]e d/u', $hay)) return 'warmup';
    if (preg_match('/pause|buvette|repas|d[ée]jeuner|collation/u', $hay)) return 'pause';
    if (preg_match('/duel|finale|match|1\/4|1\/2|1\/8/u', $hay)) return 'duel';
    return 'info';
}

/**
 * Extrait un numéro de départ (ex. "Départ 2 - Samedi 1530" -> 2) si présent.
 */
function pp_extract_depart_number($str) {
    if (preg_match('/d[ée]part\s*#?\s*(\d+)/iu', (string)$str, $m)) {
        return (int)$m[1];
    }
    if (preg_match('/session\s*#?\s*(\d+)/iu', (string)$str, $m)) {
        return (int)$m[1];
    }
    return 0;
}

/**
 * Importe le programme natif Ianseo (Scheduler + DistanceInformation + FinSchedule + FinWarmup)
 * dans la structure propre ProgrammePlus.
 *
 * @param int    $tourId
 * @param string $duelMode        'simplified' | 'main_only' | 'detailed'
 * @param bool   $includeWarmups  Inclure les échauffements duels de FinWarmup (Final/ManTraining.php)
 * @return array
 */
function pp_import_native_schedule($tourId, $duelMode = 'simplified', $includeWarmups = true) {
    require_once('Common/Lib/Fun_Scheduler.php');

    $tourId = (int)$tourId;
    if (!in_array($duelMode, array('simplified', 'main_only', 'detailed'), true)) {
        $duelMode = 'simplified';
    }

    // 1. Sessions de qualification & dates/heures associées
    $sessionsByOrder = array();
    $qs = safe_r_sql("SELECT s.SesOrder, s.SesName,
            MIN(NULLIF(d.DiDay, '0000-00-00')) AS FirstDay,
            MIN(NULLIF(d.DiStart, '00:00:00')) AS FirstStart
        FROM Session s
        LEFT JOIN DistanceInformation d
            ON d.DiTournament = s.SesTournament AND d.DiSession = s.SesOrder AND d.DiType = 'Q'
        WHERE s.SesTournament = {$tourId} AND s.SesType = 'Q'
        GROUP BY s.SesOrder, s.SesName
        ORDER BY s.SesOrder");
    while ($rs = safe_fetch($qs)) {
        $ord = (int)$rs->SesOrder;
        $sessionsByOrder[$ord] = array(
            'order'      => $ord,
            'name'       => trim((string)$rs->SesName) !== '' ? trim((string)$rs->SesName) : ('Départ ' . $ord),
            'day'        => (string)($rs->FirstDay ?? ''),
            'start'      => $rs->FirstStart ? substr((string)$rs->FirstStart, 0, 5) : '',
            'categories' => '',
        );
    }

    // Map EvCode -> QuSession (pour rattacher automatiquement les duels au bon Départ !)
    $eventToSession = array();
    $qes = safe_r_sql("SELECT ev.EvCode, ev.EvTeamEvent, q.QuSession, COUNT(*) AS Cnt
        FROM Entries e
        INNER JOIN Qualifications q ON q.QuId = e.EnId AND q.QuSession > 0
        INNER JOIN EventClass ec ON ec.EcTournament = e.EnTournament
            AND ec.EcDivision = e.EnDivision AND ec.EcClass = e.EnClass
            AND (ec.EcSubClass = '' OR ec.EcSubClass = e.EnSubClass)
        INNER JOIN Events ev ON ev.EvTournament = ec.EcTournament
            AND ev.EvCode = ec.EcCode AND ev.EvTeamEvent = IF(ec.EcTeamEvent != 0, 1, 0)
        WHERE e.EnTournament = {$tourId}
        GROUP BY ev.EvCode, ev.EvTeamEvent, q.QuSession
        ORDER BY Cnt DESC");
    while ($res = safe_fetch($qes)) {
        $k = $res->EvCode;
        if (!isset($eventToSession[$k])) {
            $eventToSession[$k] = (int)$res->QuSession;
        }
    }

    // 2. Lecture du programme natif via Scheduler::GetSchedule()
    $schedObj = new Scheduler($tourId);
    $native = $schedObj->GetSchedule();

    $daysOut = array();
    $dayIndexByDate = array();

    // Helper pour créer ou récupérer une journée
    $ensureDay = function($date) use (&$daysOut, &$dayIndexByDate) {
        if (!isset($dayIndexByDate[$date])) {
            $dayIndexByDate[$date] = count($daysOut);
            $daysOut[] = array(
                'id'                => pp_uid('day'),
                'date'              => $date,
                'label'             => pp_format_date_fr($date),
                'note'              => '',
                'page_break_before' => false,
                'departs'           => array(),
            );
        }
        return $dayIndexByDate[$date];
    };

    // Helper pour créer ou récupérer un départ dans une journée
    $departIdxMap = array(); // "$date|$depKey" => idx
    $ensureDepart = function($date, $depKey, $depName, $sessionOrder = 0) use (&$daysOut, &$departIdxMap, $ensureDay) {
        $dIdx = $ensureDay($date);
        $fullKey = $date . '|' . $depKey;
        if (!isset($departIdxMap[$fullKey])) {
            $departIdxMap[$fullKey] = count($daysOut[$dIdx]['departs']);
            $daysOut[$dIdx]['departs'][] = array(
                'id'                => pp_uid('dep'),
                'name'              => $depName,
                'subtitle'          => '',
                'categories'        => '',
                'session_order'     => (int)$sessionOrder,
                'page_break_before' => false,
                'items'             => array(),
            );
        }
        return array($dIdx, $departIdxMap[$fullKey]);
    };

    // Pré-création des départs connus par journée dans leur ordre de session
    foreach ($sessionsByOrder as $ord => $sInfo) {
        if ($sInfo['day'] !== '') {
            $ensureDepart($sInfo['day'], 'S' . $ord, $sInfo['name'], $ord);
        }
    }

    // 3. Traitement jour par jour
    ksort($native);
    foreach ($native as $date => $sesGroups) {
        if (!$date || $date === '0000-00-00') continue;

        // Aplatir les éléments bruts de la journée
        $rawItems = array();
        foreach ($sesGroups as $sesGroup => $times) {
            ksort($times);
            foreach ($times as $time => $sessions) {
                foreach ($sessions as $ses => $dists) {
                    foreach ($dists as $dist => $items) {
                        foreach ($items as $it) {
                            $rawItems[] = array(
                                'time'     => substr((string)$time, 0, 5),
                                'item'     => $it,
                                'sesGroup' => (string)$sesGroup,
                            );
                        }
                    }
                }
            }
        }

        // Déterminer quel est le départ "courant" si une ligne n'a pas de session explicite
        $sessionsOfDay = array();
        foreach ($sessionsByOrder as $ord => $sInfo) {
            if ($sInfo['day'] === $date) {
                $sessionsOfDay[] = $sInfo;
            }
        }
        usort($sessionsOfDay, function($a, $b) {
            return strcmp($a['start'], $b['start']);
        });

        // Séparer les duels (I/T) pour pouvoir les regrouper par (départ, créneau horaire, équipe/indiv)
        $duelBuckets = array(); // key => bucket
        $nonDuelEntries = array();

        $lastActiveSessionOrder = !empty($sessionsOfDay) ? $sessionsOfDay[0]['order'] : 0;

        foreach ($rawItems as $entry) {
            $time = $entry['time'];
            $it = $entry['item'];
            $t = (string)$it->Type;
            $dur = max(0, (int)$it->Duration);

            // Déterminer le départ cible
            $targetSes = 0;

            if ($t === 'Q' || $t === 'E') {
                $targetSes = (int)$it->Session;
                $lastActiveSessionOrder = $targetSes;
            } elseif ($t === 'Z') {
                // Texte divers : regarder si le Titre mentionne un départ (ex. "Départ 2 - Samedi 1530")
                $num = pp_extract_depart_number($it->Title);
                if ($num > 0 && isset($sessionsByOrder[$num])) {
                    $targetSes = $num;
                } else {
                    // Sinon rattacher au dernier départ actif avant cette heure
                    $tMin = pp_time_to_min($time);
                    $best = $lastActiveSessionOrder;
                    foreach ($sessionsOfDay as $sInfo) {
                        $sMin = pp_time_to_min($sInfo['start']);
                        if ($sMin >= 0 && $tMin >= ($sMin - 90)) {
                            $best = $sInfo['order'];
                        }
                    }
                    // Cas particulier : un podium qui arrive juste avant le départ suivant reste dans le départ précédent !
                    $guessedType = pp_guess_item_type($t, $it->Title, $it->SubTitle, $it->Text);
                    if ($guessedType === 'podium') {
                        $bestPod = $lastActiveSessionOrder;
                        foreach ($sessionsOfDay as $sInfo) {
                            $sMin = pp_time_to_min($sInfo['start']);
                            if ($sMin >= 0 && $tMin > $sMin) {
                                $bestPod = $sInfo['order'];
                            }
                        }
                        $best = $bestPod;
                    }
                    $targetSes = $best;
                }
            } elseif ($t === 'I' || $t === 'T') {
                // Duels : essayer de deviner le départ via les codes d'épreuves (Events)
                $evCodes = array_filter(array_map('trim', explode(',', (string)$it->Events)));
                $votes = array();
                foreach ($evCodes as $code) {
                    // Retirer suffixes de classement (ex. S3FCL5-8 -> S3FCL)
                    $baseCode = preg_replace('/\d+-\d+$/', '', $code);
                    if (isset($eventToSession[$code])) {
                        $s = $eventToSession[$code];
                        $votes[$s] = ($votes[$s] ?? 0) + 1;
                    } elseif (isset($eventToSession[$baseCode])) {
                        $s = $eventToSession[$baseCode];
                        $votes[$s] = ($votes[$s] ?? 0) + 1;
                    }
                }
                if (!empty($votes)) {
                    arsort($votes);
                    $targetSes = (int)array_key_first($votes);
                } else {
                    // Sinon dernier départ dont le tir de qualif a commencé avant ce duel
                    $tMin = pp_time_to_min($time);
                    $best = $lastActiveSessionOrder;
                    foreach ($sessionsOfDay as $sInfo) {
                        $sMin = pp_time_to_min($sInfo['start']);
                        if ($sMin >= 0 && $tMin > $sMin) {
                            $best = $sInfo['order'];
                        }
                    }
                    $targetSes = $best;
                }
            } else {
                $targetSes = $lastActiveSessionOrder;
            }

            if ($targetSes > 0 && isset($sessionsByOrder[$targetSes])) {
                $depKey = 'S' . $targetSes;
                $depName = $sessionsByOrder[$targetSes]['name'];
            } else {
                $depKey = 'GEN';
                $depName = 'Programme de la journée';
            }

            if ($t === 'I' || $t === 'T') {
                // Les échauffements de duels (FinWarmup) sont importés directement depuis la table FinWarmup
                // afin de récupérer aussi ceux dont FwMatchTime ne correspond pas à FsScheduledTime ainsi que les cibles.
                if (!empty($it->Warmup)) {
                    continue;
                }
                $isTeam = ($t === 'T');
                $isSecondary = ((float)$it->Order >= 100.0) || (stripos((string)$it->Text, 'Match ') === 0);
                $bucketKey = $depKey . '|' . $time . '|' . $dur . '|' . ($isTeam ? 'T' : 'I');
                if (!isset($duelBuckets[$bucketKey])) {
                    $duelBuckets[$bucketKey] = array(
                        'depKey'   => $depKey,
                        'depName'  => $depName,
                        'depSes'   => $targetSes,
                        'time'     => $time,
                        'duration' => $dur,
                        'isTeam'   => $isTeam,
                        'warmup'   => !empty($it->Warmup),
                        'main'     => array(),
                        'ranking'  => array(),
                        'all'      => array(),
                    );
                }
                $rowInfo = array(
                    'phase_raw' => trim((string)$it->Text),
                    'phase_fr'  => pp_translate_phase_fr($it->Text, $isTeam),
                    'events'    => trim((string)$it->Events),
                    'comments'  => trim((string)$it->Comments),
                    'secondary' => $isSecondary,
                    'order'     => (float)$it->Order,
                );
                $duelBuckets[$bucketKey]['all'][] = $rowInfo;
                if ($isSecondary) {
                    $duelBuckets[$bucketKey]['ranking'][] = $rowInfo;
                } else {
                    $duelBuckets[$bucketKey]['main'][] = $rowInfo;
                }
                continue;
            }

            // Éléments non-duels (Z, Q, E, R, RA)
            $nonDuelEntries[] = array(
                'depKey'  => $depKey,
                'depName' => $depName,
                'depSes'  => $targetSes,
                'time'    => $time,
                'dur'     => $dur,
                'item'    => $it,
            );
        }

        // Insérer les éléments non-duels dans les départs
        $seenQualif = array();
        foreach ($nonDuelEntries as $entry) {
            $it = $entry['item'];
            $t = (string)$it->Type;
            list($dIdx, $pIdx) = $ensureDepart($date, $entry['depKey'], $entry['depName'], $entry['depSes']);

            if ($t === 'Q') {
                // Éviter les doublons Distance 1 / Distance 2 à la même heure
                $qKey = $entry['depKey'] . '|' . $entry['time'] . '|' . ($it->Warmup ? 'W' : 'Q');
                if (isset($seenQualif[$qKey])) continue;
                $seenQualif[$qKey] = true;

                $isWarm = !empty($it->Warmup);
                $title = $isWarm ? 'Échauffement / Essais' : 'Tirs de qualification';
                $sub = trim((string)$it->Comments);
                if ($sub === '' && !$isWarm && !empty($it->DistanceName)) {
                    // Ne pas répéter le nom du départ !
                    $sub = '';
                }
                $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                    'id'         => pp_uid('it'),
                    'time_start' => $entry['time'],
                    'time_end'   => $entry['dur'] > 0 ? pp_add_minutes($entry['time'], $entry['dur']) : '',
                    'duration'   => $entry['dur'],
                    'type'       => $isWarm ? 'warmup' : 'qualif',
                    'title'      => $title,
                    'subtitle'   => $sub,
                    'categories' => '',
                    'note'       => '',
                    'highlight'  => !$isWarm,
                );
            } elseif ($t === 'Z') {
                $rawTitle = trim((string)$it->Title);
                $rawSub   = trim((string)$it->SubTitle);
                $rawText  = trim((string)$it->Text);
                $type = pp_guess_item_type('Z', $rawTitle, $rawSub, $rawText);

                // Nettoyage intelligent des champs natifs Ianseo qui sont souvent inversés/mal placés !
                $cleanTitle = '';
                $cleanSub   = '';
                $cleanCats  = '';

                // Cas 1 : Le titre est le nom du départ (ex. "Départ 1 - Samedi 8h30")
                if ($rawTitle !== '' && pp_extract_depart_number($rawTitle) > 0) {
                    // Si le sous-titre contient "Catégorie(s) : ...", le placer sur l'en-tête du Départ !
                    if (preg_match('/^cat[ée]gories?\s*:\s*(.+)$/iu', $rawSub, $cm)) {
                        if ($daysOut[$dIdx]['departs'][$pIdx]['categories'] === '') {
                            $daysOut[$dIdx]['departs'][$pIdx]['categories'] = trim($cm[1]);
                        }
                    } elseif ($rawSub !== '') {
                        $cleanSub = $rawSub;
                    }
                    $cleanTitle = $rawText !== '' ? $rawText : $rawTitle;
                }
                // Cas 2 : Titre vide, Sous-titre = "Podium" (ou autre titre), Texte = "Catégorie : ..."
                elseif ($rawTitle === '' && $rawSub !== '') {
                    $cleanTitle = $rawSub;
                    if (preg_match('/^cat[ée]gories?\s*:\s*(.+)$/iu', $rawText, $cm)) {
                        $cleanCats = trim($cm[1]);
                    } else {
                        $cleanSub = $rawText;
                    }
                }
                // Cas 3 : Classique
                else {
                    $cleanTitle = $rawTitle !== '' ? $rawTitle : ($rawText !== '' ? $rawText : $rawSub);
                    if ($rawTitle !== '' && $rawText !== '') {
                        if (preg_match('/^cat[ée]gories?\s*:\s*(.+)$/iu', $rawText, $cm)) {
                            $cleanCats = trim($cm[1]);
                            $cleanSub  = $rawSub;
                        } elseif (preg_match('/^cat[ée]gories?\s*:\s*(.+)$/iu', $rawSub, $cm)) {
                            $cleanCats = trim($cm[1]);
                            $cleanSub  = $rawText;
                        } else {
                            $cleanSub = trim($rawSub . ($rawSub && $rawText ? ' — ' : '') . $rawText);
                        }
                    }
                }

                if ($type === 'podium' && strcasecmp($cleanTitle, 'Podium') === 0) {
                    $cleanTitle = 'Remise des récompenses';
                }

                $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                    'id'         => pp_uid('it'),
                    'time_start' => $entry['time'],
                    'time_end'   => $entry['dur'] > 0 ? pp_add_minutes($entry['time'], $entry['dur']) : '',
                    'duration'   => $entry['dur'],
                    'type'       => $type,
                    'title'      => $cleanTitle,
                    'subtitle'   => $cleanSub,
                    'categories' => $cleanCats,
                    'note'       => '',
                    'highlight'  => ($type === 'podium'),
                );
            } else {
                // Autres types natifs (E, R, RA)
                $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                    'id'         => pp_uid('it'),
                    'time_start' => $entry['time'],
                    'time_end'   => $entry['dur'] > 0 ? pp_add_minutes($entry['time'], $entry['dur']) : '',
                    'duration'   => $entry['dur'],
                    'type'       => pp_guess_item_type($t, $it->Title, $it->SubTitle, $it->Text),
                    'title'      => trim((string)$it->Text) ?: trim((string)$it->Title),
                    'subtitle'   => trim((string)$it->Comments),
                    'categories' => trim((string)$it->Events),
                    'note'       => '',
                    'highlight'  => false,
                );
            }
        }

        // Insérer les duels selon le mode choisi
        foreach ($duelBuckets as $bucket) {
            list($dIdx, $pIdx) = $ensureDepart($date, $bucket['depKey'], $bucket['depName'], $bucket['depSes']);
            $timeEnd = $bucket['duration'] > 0 ? pp_add_minutes($bucket['time'], $bucket['duration']) : '';

            if ($duelMode === 'detailed') {
                // Une ligne par phase/match
                foreach ($bucket['all'] as $row) {
                    $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                        'id'         => pp_uid('it'),
                        'time_start' => $bucket['time'],
                        'time_end'   => $timeEnd,
                        'duration'   => $bucket['duration'],
                        'type'       => $bucket['warmup'] ? 'warmup' : 'duel',
                        'title'      => $row['phase_fr'],
                        'subtitle'   => $row['comments'],
                        'categories' => $row['events'],
                        'note'       => '',
                        'highlight'  => (!$row['secondary'] && (stripos($row['phase_fr'], 'Finale Or') !== false || stripos($row['phase_fr'], 'Finale Bronze') !== false)),
                    );
                }
            } elseif ($duelMode === 'main_only') {
                // Uniquement les phases principales (regroupement Bronze + Or si même horaire)
                $mains = $bucket['main'];
                if (empty($mains)) continue;

                $phases = array();
                $cats   = array();
                foreach ($mains as $m) {
                    $phases[] = $m['phase_fr'];
                    foreach (array_filter(array_map('trim', explode(',', $m['events']))) as $ev) {
                        $cats[$ev] = true;
                    }
                }
                $phases = array_values(array_unique($phases));
                $title = pp_combine_phase_titles($phases, $bucket['isTeam']);

                $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                    'id'         => pp_uid('it'),
                    'time_start' => $bucket['time'],
                    'time_end'   => $timeEnd,
                    'duration'   => $bucket['duration'],
                    'type'       => $bucket['warmup'] ? 'warmup' : 'duel',
                    'title'      => $title,
                    'subtitle'   => '',
                    'categories' => implode(', ', array_keys($cats)),
                    'note'       => '',
                    'highlight'  => (stripos($title, 'Finale') !== false && stripos($title, '1/') === false),
                );
            } else {
                // Mode 'simplified' (recommandé) : fusionne phases principales du même créneau + mention propre des matchs de classement
                $mains = $bucket['main'];
                $ranks = $bucket['ranking'];

                $phases = array();
                $cats   = array();
                foreach ($mains as $m) {
                    $phases[] = $m['phase_fr'];
                    foreach (array_filter(array_map('trim', explode(',', $m['events']))) as $ev) {
                        $cats[$ev] = true;
                    }
                }
                $phases = array_values(array_unique($phases));

                $subNote = '';
                if (!empty($ranks)) {
                    $rankLabels = array();
                    foreach ($ranks as $rk) {
                        $rankLabels[] = $rk['phase_raw'];
                        if (empty($mains)) {
                            foreach (array_filter(array_map('trim', explode(',', $rk['events']))) as $ev) {
                                $cats[$ev] = true;
                            }
                        }
                    }
                    $rankLabels = array_values(array_unique($rankLabels));
                    if (count($rankLabels) <= 2) {
                        $subNote = '+ ' . implode(', ', $rankLabels);
                    } else {
                        $subNote = '+ Matchs de classement (places 5 à 16)';
                    }
                }

                $title = !empty($phases)
                    ? pp_combine_phase_titles($phases, $bucket['isTeam'])
                    : 'Matchs de classement' . ($bucket['isTeam'] ? ' (Équipes)' : '');

                $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                    'id'         => pp_uid('it'),
                    'time_start' => $bucket['time'],
                    'time_end'   => $timeEnd,
                    'duration'   => $bucket['duration'],
                    'type'       => $bucket['warmup'] ? 'warmup' : 'duel',
                    'title'      => $title,
                    'subtitle'   => $subNote,
                    'categories' => implode(', ', array_keys($cats)),
                    'note'       => '',
                    'highlight'  => (stripos($title, 'Finale') !== false && stripos($title, '1/') === false),
                );
            }
        }

        // Trier les étapes chronologiquement à l'intérieur de chaque départ
        $dIdx = $dayIndexByDate[$date];
        foreach ($daysOut[$dIdx]['departs'] as &$dep) {
            pp_sort_items($dep['items']);
        }
        unset($dep);

        // Supprimer les départs vides (sauf s'il n'y en a aucun autre)
        $nonEmpty = array_values(array_filter($daysOut[$dIdx]['departs'], function($d) {
            return !empty($d['items']);
        }));
        if (!empty($nonEmpty)) {
            $daysOut[$dIdx]['departs'] = $nonEmpty;
        }
    }

    // 4. Import direct des échauffements de duels depuis FinWarmup (Final/ManTraining.php)
    if ($includeWarmups) {
        $qFw = safe_r_sql("SELECT FwDay, FwTime, FwDuration, FwTeamEvent, FwEvent, FwTargets, FwOptions
            FROM FinWarmup
            WHERE FwTournament = {$tourId}
              AND FwDay > '0000-00-00'
              AND FwTime > '00:00:00'
            ORDER BY FwDay, FwTime, FwTeamEvent, FwEvent");

        $fwBuckets = array(); // "day|depKey|time|dur|team" => [...]
        while ($fw = safe_fetch($qFw)) {
            $fwDate = (string)$fw->FwDay;
            $fwTime = substr((string)$fw->FwTime, 0, 5);
            $fwDur  = max(0, (int)$fw->FwDuration);
            $fwTeam = ((int)$fw->FwTeamEvent !== 0);
            $fwEv   = trim((string)$fw->FwEvent);
            $fwTgt  = trim((string)$fw->FwTargets);
            $fwOpt  = trim((string)$fw->FwOptions);

            // Rattacher l'échauffement au bon Départ via l'épreuve (QuSession) ou via l'horaire des départs du jour
            $targetSes = 0;
            $baseCode = preg_replace('/\d+-\d+$/', '', $fwEv);
            if ($fwEv !== '' && isset($eventToSession[$fwEv])) {
                $targetSes = $eventToSession[$fwEv];
            } elseif ($baseCode !== '' && isset($eventToSession[$baseCode])) {
                $targetSes = $eventToSession[$baseCode];
            } else {
                $sessionsOfDay = array();
                foreach ($sessionsByOrder as $ord => $sInfo) {
                    if ($sInfo['day'] === $fwDate) $sessionsOfDay[] = $sInfo;
                }
                usort($sessionsOfDay, function($a, $b) { return strcmp($a['start'], $b['start']); });
                $tMin = pp_time_to_min($fwTime);
                $best = !empty($sessionsOfDay) ? $sessionsOfDay[0]['order'] : 0;
                foreach ($sessionsOfDay as $sInfo) {
                    $sMin = pp_time_to_min($sInfo['start']);
                    if ($sMin >= 0 && $tMin >= $sMin) {
                        $best = $sInfo['order'];
                    }
                }
                $targetSes = $best;
            }

            if ($targetSes > 0 && isset($sessionsByOrder[$targetSes])) {
                $depKey  = 'S' . $targetSes;
                $depName = $sessionsByOrder[$targetSes]['name'];
            } else {
                $depKey  = 'GEN';
                $depName = 'Programme de la journée';
            }

            $bKey = $fwDate . '|' . $depKey . '|' . $fwTime . '|' . $fwDur . '|' . ($fwTeam ? 'T' : 'I');
            if (!isset($fwBuckets[$bKey])) {
                $fwBuckets[$bKey] = array(
                    'date'    => $fwDate,
                    'depKey'  => $depKey,
                    'depName' => $depName,
                    'depSes'  => $targetSes,
                    'time'    => $fwTime,
                    'dur'     => $fwDur,
                    'isTeam'  => $fwTeam,
                    'rows'    => array(),
                    'opts'    => array(),
                );
            }

            $firstTargetNum = 99999;
            if (preg_match('/(\d+)/', $fwTgt, $tm)) {
                $firstTargetNum = (int)$tm[1];
            }
            $fwBuckets[$bKey]['rows'][] = array(
                'event'     => $fwEv,
                'targets'   => $fwTgt,
                'sort_num'  => $firstTargetNum,
            );
            // Ignorer le flag technique interne "PF" (Practice Field) dans FwOptions
            if ($fwOpt !== '' && strtoupper($fwOpt) !== 'PF') {
                $fwBuckets[$bKey]['opts'][$fwOpt] = true;
            }
        }

        $touchedDays = array();
        foreach ($fwBuckets as $b) {
            list($dIdx, $pIdx) = $ensureDepart($b['date'], $b['depKey'], $b['depName'], $b['depSes']);
            $touchedDays[$dIdx] = true;

            // Trier les catégories par numéro de cible croissant (ex. 1-4, 5-8, 9-12, 13-16)
            usort($b['rows'], function($a, $b) {
                if ($a['sort_num'] !== $b['sort_num']) return $a['sort_num'] <=> $b['sort_num'];
                return strcmp($a['event'], $b['event']);
            });

            $events = array();
            $targetParts = array();
            $distinctTargets = array();
            foreach ($b['rows'] as $r) {
                if ($r['event'] !== '') $events[$r['event']] = true;
                if ($r['targets'] !== '') {
                    $distinctTargets[$r['targets']] = true;
                    $targetParts[] = ($r['event'] !== '' ? $r['event'] . ' (' . $r['targets'] . ')' : $r['targets']);
                }
            }

            $evList = array_keys($events);
            $note = '';
            if (count($targetParts) === 1 && count($evList) <= 1) {
                $note = 'Cibles : ' . array_key_first($distinctTargets);
            } elseif (!empty($targetParts)) {
                $note = 'Cibles : ' . implode(', ', $targetParts);
            }

            $optTexts = array_keys($b['opts']);
            $title = $b['isTeam'] ? 'Échauffement duels (Équipes)' : 'Échauffement duels';
            $subtitle = !empty($optTexts) ? implode(' / ', $optTexts) : '';

            $daysOut[$dIdx]['departs'][$pIdx]['items'][] = array(
                'id'         => pp_uid('it'),
                'time_start' => $b['time'],
                'time_end'   => $b['dur'] > 0 ? pp_add_minutes($b['time'], $b['dur']) : '',
                'duration'   => $b['dur'],
                'type'       => 'warmup',
                'title'      => $title,
                'subtitle'   => $subtitle,
                'categories' => implode(', ', $evList),
                'note'       => $note,
                'highlight'  => false,
            );
        }

        // Re-trier les départs des journées modifiées
        foreach (array_keys($touchedDays) as $dIdx) {
            foreach ($daysOut[$dIdx]['departs'] as &$dep) {
                pp_sort_items($dep['items']);
            }
            unset($dep);
        }
    }

    // Fallback si aucun horaire natif n'était encore rempli
    if (empty($daysOut)) {
        return pp_create_empty_schedule($tourId, 'blank');
    }

    return pp_normalize_data(array(
        'source'   => 'native_' . $duelMode,
        'settings' => pp_default_settings(),
        'days'     => $daysOut,
    ), $tourId);
}

/**
 * Trie les étapes par heure de début, puis par ordre logique de type à heure égale.
 */
function pp_sort_items(array &$items) {
    $typeOrder = array(
        'greffe' => 1,
        'qualif' => 2,
        'duel'   => 3,
        'warmup' => 4,
        'pause'  => 5,
        'info'   => 6,
        'podium' => 7,
    );
    usort($items, function($a, $b) use ($typeOrder) {
        $ta = pp_time_to_min($a['time_start'] ?? '');
        $tb = pp_time_to_min($b['time_start'] ?? '');
        if ($ta !== $tb) {
            if ($ta < 0) return 1;
            if ($tb < 0) return -1;
            return $ta <=> $tb;
        }
        $oa = $typeOrder[$a['type'] ?? 'info'] ?? 9;
        $ob = $typeOrder[$b['type'] ?? 'info'] ?? 9;
        return $oa <=> $ob;
    });
}

/**
 * Regroupe les étapes consécutives qui partagent exactement le même créneau horaire
 * (time_start non vide + même time_end) afin de mettre clairement en évidence les activités en parallèle.
 */
function pp_group_simultaneous_items(array $items) {
    $slots = array();
    foreach ($items as $it) {
        $s = trim((string)($it['time_start'] ?? ''));
        $e = trim((string)($it['time_end'] ?? ''));
        $dur = (int)($it['duration'] ?? 0);
        $lastIdx = count($slots) - 1;
        if (
            $lastIdx >= 0
            && $s !== ''
            && $slots[$lastIdx]['time_start'] === $s
            && $slots[$lastIdx]['time_end'] === $e
        ) {
            $slots[$lastIdx]['items'][] = $it;
            if ($dur > $slots[$lastIdx]['duration']) {
                $slots[$lastIdx]['duration'] = $dur;
            }
        } else {
            $slots[] = array(
                'time_start' => $s,
                'time_end'   => $e,
                'duration'   => $dur,
                'items'      => array($it),
            );
        }
    }
    return $slots;
}

/**
 * Fusionne élégamment plusieurs phases sur un même créneau (ex. Finale Bronze + Finale Or -> Finales Or & Bronze).
 */
function pp_combine_phase_titles($phases, $isTeam = false) {
    $suffix = $isTeam ? ' (Équipes)' : '';
    $clean = array_map(function($p) use ($suffix) {
        return $suffix ? str_replace($suffix, '', $p) : $p;
    }, $phases);

    $hasGold   = in_array('Finale Or', $clean, true);
    $hasBronze = in_array('Finale Bronze', $clean, true);
    if ($hasGold && $hasBronze) {
        $others = array_values(array_diff($clean, array('Finale Or', 'Finale Bronze')));
        array_unshift($others, 'Finales Or & Bronze');
        return implode(' / ', $others) . $suffix;
    }
    return implode(' / ', $clean) . $suffix;
}

/**
 * Filtre et prépare les données selon le périmètre (scope) et le regroupement (group_by)
 * pour le rendu PDF ou l'aperçu HTML.
 *
 * Renvoie un tableau de "sections" prêtes à afficher :
 * [
 *   [
 *     'day_date' => ...,
 *     'day_label' => ...,
 *     'day_note' => ...,
 *     'page_break' => bool,
 *     'blocks' => [
 *       [
 *         'id' => ...,
 *         'name' => ...,
 *         'subtitle' => ...,
 *         'categories' => ...,
 *         'page_break' => bool,
 *         'items' => [...]
 *       ]
 *     ]
 *   ]
 * ]
 */
function pp_build_render_plan($data, $overrideSettings = array()) {
    $settings = array_merge($data['settings'], $overrideSettings);
    $scope    = $settings['scope'];
    $groupBy  = $settings['group_by'];

    $sections = array();

    foreach ($data['days'] as $dayIdx => $day) {
        // Filtre par jour si scope=day
        if ($scope === 'day' && $settings['scope_day'] !== '' && $day['date'] !== $settings['scope_day'] && $day['id'] !== $settings['scope_day']) {
            continue;
        }

        $matchingDeparts = array();
        foreach ($day['departs'] as $dep) {
            if ($scope === 'depart' && $settings['scope_depart'] !== '' && $dep['id'] !== $settings['scope_depart']) {
                continue;
            }
            $matchingDeparts[] = $dep;
        }

        if (empty($matchingDeparts)) {
            continue;
        }

        $blocks = array();
        if ($groupBy === 'day' && $scope !== 'depart' && $scope !== 'depart_split') {
            // Fusion chronologique de tous les départs de la journée
            $mergedItems = array();
            $catSummary = array();
            foreach ($matchingDeparts as $dep) {
                if ($dep['categories'] !== '') {
                    $catSummary[] = $dep['name'] . ' : ' . $dep['categories'];
                }
                foreach ($dep['items'] as $it) {
                    $itCopy = $it;
                    if (count($matchingDeparts) > 1 && $dep['name'] !== '' && stripos($itCopy['title'], $dep['name']) === false) {
                        $itCopy['depart_tag'] = $dep['name'];
                    }
                    $mergedItems[] = $itCopy;
                }
            }
            usort($mergedItems, function($a, $b) {
                $ta = pp_time_to_min($a['time_start']);
                $tb = pp_time_to_min($b['time_start']);
                if ($ta === $tb) return 0;
                if ($ta < 0) return 1;
                if ($tb < 0) return -1;
                return $ta <=> $tb;
            });

            $blocks[] = array(
                'id'         => $day['id'] . '_all',
                'name'       => '',
                'subtitle'   => '',
                'categories' => '',
                'page_break' => false,
                'items'      => $mergedItems,
            );
        } else {
            foreach ($matchingDeparts as $bIdx => $dep) {
                $pb = !empty($dep['page_break_before']);
                if ($scope === 'depart_split' || !empty($settings['page_break_depart'])) {
                    if ($bIdx > 0 || !empty($sections)) {
                        $pb = true;
                    }
                }
                $blocks[] = array(
                    'id'         => $dep['id'],
                    'name'       => $dep['name'],
                    'subtitle'   => $dep['subtitle'],
                    'categories' => $dep['categories'],
                    'page_break' => $pb,
                    'items'      => $dep['items'],
                );
            }
        }

        $dayBreak = !empty($day['page_break_before']);
        if (!empty($sections) && ($scope === 'day_split' || !empty($settings['page_break_day']))) {
            $dayBreak = true;
        }

        $sections[] = array(
            'day_id'     => $day['id'],
            'day_date'   => $day['date'],
            'day_label'  => $day['label'],
            'day_note'   => $day['note'],
            'page_break' => $dayBreak,
            'blocks'     => $blocks,
        );
    }

    return array(
        'settings' => $settings,
        'sections' => $sections,
    );
}
