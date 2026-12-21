<?php
/**
 * ProgrammePlus — Endpoint AJAX JSON (sauvegarde, import natif, réinitialisation).
 */
require_once(dirname(__FILE__, 4) . '/config.php');
require_once(dirname(__FILE__) . '/inc/lib.php');

header('Content-Type: application/json; charset=UTF-8');

CheckTourSession(true);
checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$tourId = (int)$_SESSION['TourId'];
$action = isset($_REQUEST['action']) ? (string)$_REQUEST['action'] : '';

// Lecture payload JSON si envoyé en body
$rawBody = file_get_contents('php://input');
$payload = null;
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}
if ($action === '' && is_array($payload) && !empty($payload['action'])) {
    $action = (string)$payload['action'];
}

try {
    switch ($action) {
        case 'load':
            $data = pp_load_schedule($tourId);
            $hasSaved = ($data !== null);
            if (!$hasSaved) {
                $data = pp_import_native_schedule($tourId, 'simplified');
            }
            echo json_encode(array(
                'ok'        => true,
                'has_saved' => $hasSaved,
                'data'      => $data,
                'context'   => pp_get_tournament_context($tourId),
            ), JSON_UNESCAPED_UNICODE);
            break;

        case 'save':
            checkFullACL(AclCompetition, 'cSchedule', AclReadWrite);
            $inData = is_array($payload) && isset($payload['data']) ? $payload['data'] : null;
            if (!is_array($inData)) {
                http_response_code(400);
                echo json_encode(array('ok' => false, 'error' => 'Données invalides.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $saved = pp_save_schedule($tourId, $inData);
            echo json_encode(array(
                'ok'   => true,
                'data' => $saved,
            ), JSON_UNESCAPED_UNICODE);
            break;

        case 'import_native':
            $duelMode = is_array($payload) && !empty($payload['duel_mode'])
                ? (string)$payload['duel_mode']
                : (string)($_REQUEST['duel_mode'] ?? 'simplified');
            $includeWarmups = true;
            if (is_array($payload) && array_key_exists('include_warmups', $payload)) {
                $includeWarmups = !empty($payload['include_warmups']);
            } elseif (isset($_REQUEST['include_warmups'])) {
                $includeWarmups = !empty($_REQUEST['include_warmups']);
            }
            $preserveSettings = is_array($payload) && isset($payload['settings']) && is_array($payload['settings'])
                ? $payload['settings']
                : null;
            $preserveOfficials = is_array($payload) && isset($payload['officials']) && is_array($payload['officials'])
                ? $payload['officials']
                : null;
            $preserveOffSettings = is_array($payload) && isset($payload['officials_settings']) && is_array($payload['officials_settings'])
                ? $payload['officials_settings']
                : null;
            $oldDeparts = is_array($payload) && isset($payload['old_departs']) && is_array($payload['old_departs'])
                ? $payload['old_departs']
                : array();

            $imported = pp_import_native_schedule($tourId, $duelMode, $includeWarmups);
            $depRemap = !empty($oldDeparts) ? pp_build_depart_remap($oldDeparts, $imported['days']) : array();

            if ($preserveSettings !== null) {
                if (!empty($preserveSettings['scope_depart']) && isset($depRemap[$preserveSettings['scope_depart']])) {
                    $preserveSettings['scope_depart'] = $depRemap[$preserveSettings['scope_depart']];
                }
                $imported['settings'] = array_merge($imported['settings'], $preserveSettings);
            }
            if ($preserveOffSettings !== null) {
                if (!empty($preserveOffSettings['scope_depart']) && isset($depRemap[$preserveOffSettings['scope_depart']])) {
                    $preserveOffSettings['scope_depart'] = $depRemap[$preserveOffSettings['scope_depart']];
                }
                $imported['officials_settings'] = array_merge($imported['officials_settings'], $preserveOffSettings);
            }
            if ($preserveOfficials !== null && !empty($preserveOfficials)) {
                foreach ($preserveOfficials as &$of) {
                    if (is_array($of) && empty($of['all_departs']) && !empty($of['depart_ids']) && is_array($of['depart_ids'])) {
                        $mapped = array();
                        foreach ($of['depart_ids'] as $did) {
                            $mapped[] = isset($depRemap[$did]) ? $depRemap[$did] : $did;
                        }
                        $of['depart_ids'] = array_values(array_unique($mapped));
                    }
                }
                unset($of);
                $imported['officials'] = $preserveOfficials;
            }
            $imported = pp_normalize_data($imported, $tourId);
            echo json_encode(array(
                'ok'   => true,
                'data' => $imported,
            ), JSON_UNESCAPED_UNICODE);
            break;

        case 'import_officials':
            $officials = pp_import_native_officials($tourId);
            echo json_encode(array(
                'ok'        => true,
                'officials' => $officials,
            ), JSON_UNESCAPED_UNICODE);
            break;

        case 'create_empty':
            $template = is_array($payload) && !empty($payload['template'])
                ? (string)$payload['template']
                : (string)($_REQUEST['template'] ?? 'blank');
            $preserveSettings = is_array($payload) && isset($payload['settings']) && is_array($payload['settings'])
                ? $payload['settings']
                : null;

            $created = pp_create_empty_schedule($tourId, $template);
            if ($preserveSettings !== null) {
                $created['settings'] = array_merge($created['settings'], $preserveSettings);
                $created = pp_normalize_data($created, $tourId);
            }
            echo json_encode(array(
                'ok'   => true,
                'data' => $created,
            ), JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Action inconnue : ' . $action), JSON_UNESCAPED_UNICODE);
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array(
        'ok'    => false,
        'error' => $e->getMessage(),
    ), JSON_UNESCAPED_UNICODE);
}
