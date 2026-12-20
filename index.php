<?php
/**
 * ProgrammePlus — Page principale du module (éditeur + réglages de mise en page + aperçu & PDF).
 */
require_once(dirname(__FILE__, 4) . '/config.php');
require_once(dirname(__FILE__) . '/inc/lib.php');

CheckTourSession(true);
checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

$tourId = (int)$_SESSION['TourId'];
$saved = pp_load_schedule($tourId);
$hasSaved = ($saved !== null);
if (!$hasSaved) {
    $schedule = pp_import_native_schedule($tourId, 'simplified');
} else {
    $schedule = $saved;
}
$context = pp_get_tournament_context($tourId);
$itemTypes = pp_item_types();
$themes = pp_themes();
$officialGroups = pp_official_groups();
$officialTypes = pp_get_official_types();

$cssPath = __DIR__ . '/assets/style.css';
$jsPath  = __DIR__ . '/assets/app.js';

$PAGE_TITLE = 'Programme amélioré (PDF)';
if (empty($JS_SCRIPT)) $JS_SCRIPT = array();
$JS_SCRIPT[] = '<link href="' . pp_url('assets/style.css') . '?v=' . (is_file($cssPath) ? filemtime($cssPath) : time()) . '" rel="stylesheet" type="text/css">';

include('Common/Templates/head.php');
?>
<div class="pp-wrap" id="ppApp">
    <!-- Bandeau supérieur -->
    <header class="pp-header">
        <div class="pp-header-left">
            <div class="pp-kicker">Module Ianseo · ProgrammePlus</div>
            <h1 class="pp-title">Mise en page du programme &amp; Export PDF</h1>
            <div class="pp-subtitle">
                Compétition : <strong><?= pp_h($context['name'] ?: $context['code']) ?></strong>
                <?php if ($context['where']): ?> · <?= pp_h($context['where']) ?><?php endif; ?>
            </div>
        </div>
        <div class="pp-header-actions">
            <span class="pp-status" id="ppStatus">
                <?= $hasSaved ? 'Programme enregistré chargé' : 'Pré-chargé depuis le programme natif Ianseo (non enregistré)' ?>
            </span>
            <button type="button" class="pp-btn pp-btn-primary" id="btnSave">Enregistrer</button>
            <button type="button" class="pp-btn pp-btn-accent" id="btnOpenPdf">Ouvrir PDF Programme</button>
            <button type="button" class="pp-btn pp-btn-ghost" id="btnDownloadPdf">Télécharger Programme</button>
        </div>
    </header>

    <!-- Navigation principale : Programme / Officiels -->
    <nav class="pp-main-tabs" id="ppMainTabs">
        <button type="button" class="pp-main-tab active" data-pane="programme">
            Programme de la compétition
        </button>
        <button type="button" class="pp-main-tab" data-pane="officials">
            Officiels de la compétition <span class="pp-tab-count" id="ppOffCount">0</span>
        </button>
    </nav>

    <!-- ==================== ONGLET 1 : PROGRAMME ==================== -->
    <div id="ppPaneProgramme">

    <!-- Barre d'outils source (Importer natif / Créer de zéro / Modèle) -->
    <section class="pp-toolbar">
        <div class="pp-toolbar-group">
            <span class="pp-toolbar-label">Source :</span>
            <select id="importDuelMode" class="pp-select" title="Gestion des matchs de classement lors de l'import natif">
                <option value="simplified">Duels simplifiés (+ mention matchs 5–16)</option>
                <option value="main_only">Duels : phases principales uniquement (1/8, 1/4, 1/2, Finales)</option>
                <option value="detailed">Duels détaillés (toutes les lignes natives Ianseo)</option>
            </select>
            <label class="pp-check" style="font-size:12.5px;white-space:nowrap" title="Importer les échauffements de duels et leurs cibles depuis Final/ManTraining.php">
                <input type="checkbox" id="importIncludeWarmups" checked> Échauffements duels
            </label>
            <button type="button" class="pp-btn pp-btn-soft" id="btnImportNative">Importer depuis Ianseo</button>
            <button type="button" class="pp-btn pp-btn-soft" id="btnMergeNative" title="Ajoute les lignes natives à la suite sans effacer vos ajouts">Fusionner depuis Ianseo</button>
        </div>
        <div class="pp-toolbar-group">
            <button type="button" class="pp-btn pp-btn-outline" id="btnNewBlank">Créer de zéro (vide)</button>
            <button type="button" class="pp-btn pp-btn-outline" id="btnNewClassic">Modèle concours type</button>
            <button type="button" class="pp-btn pp-btn-outline" id="btnAddDay">+ Ajouter une journée</button>
        </div>
    </section>

    <!-- Corps principal : Éditeur à gauche, Options PDF & Aperçu à droite -->
    <div class="pp-layout">
        <!-- Colonne gauche : Éditeur structuré -->
        <div class="pp-editor-col">
            <div class="pp-editor-bar">
                <h2>Contenu du programme</h2>
                <div class="pp-editor-bar-actions">
                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnSortAll">Trier tout par heure</button>
                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnExpandAll">Tout déplier</button>
                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnCollapseAll">Tout replier</button>
                </div>
            </div>
            <div id="ppDaysContainer" class="pp-days-container"></div>
        </div>

        <!-- Colonne droite : Réglages PDF & Aperçu -->
        <aside class="pp-side-col">
            <div class="pp-card pp-settings-card" id="ppProgSettingsCard">
                <div class="pp-card-head">
                    <h2>Options de mise en page PDF</h2>
                    <div style="display:flex;align-items:center;gap:6px">
                        <span class="pp-badge-info">En-tête officiel Ianseo</span>
                        <button type="button" class="pp-btn pp-btn-xs pp-btn-outline js-toggle-card" data-target="ppProgSettingsCard" title="Replier / Déplier les options pour agrandir l'aperçu">▾ Replier</button>
                    </div>
                </div>
                <div class="pp-card-body">

                <div class="pp-form-grid">
                    <!-- Périmètre -->
                    <div class="pp-field pp-field-full">
                        <label for="optScope">Périmètre à imprimer</label>
                        <select id="optScope" class="pp-select">
                            <option value="all">Programme complet (toute la compétition)</option>
                            <option value="day_split">Programme complet — 1 page par journée</option>
                            <option value="depart_split">Programme complet — 1 page par départ</option>
                            <option value="day">Une seule journée au choix…</option>
                            <option value="depart">Un seul départ au choix…</option>
                        </select>
                    </div>

                    <div class="pp-field pp-field-full" id="wrapScopeDay" style="display:none">
                        <label for="optScopeDay">Journée à imprimer</label>
                        <select id="optScopeDay" class="pp-select"></select>
                    </div>

                    <div class="pp-field pp-field-full" id="wrapScopeDepart" style="display:none">
                        <label for="optScopeDepart">Départ à imprimer</label>
                        <select id="optScopeDepart" class="pp-select"></select>
                    </div>

                    <!-- Style & Orientation -->
                    <div class="pp-field">
                        <label for="optStyle">Style</label>
                        <select id="optStyle" class="pp-select">
                            <option value="table">Tableau structuré</option>
                            <option value="timeline">Timeline (Frise)</option>
                        </select>
                    </div>

                    <div class="pp-field">
                        <label for="optOrientation">Orientation</label>
                        <select id="optOrientation" class="pp-select">
                            <option value="P">Vertical (Portrait A4)</option>
                            <option value="L">Horizontal (Paysage A4)</option>
                        </select>
                    </div>

                    <!-- Densité & Colonnes -->
                    <div class="pp-field">
                        <label for="optDensity">Densité</label>
                        <select id="optDensity" class="pp-select">
                            <option value="normal">Standard (aéré)</option>
                            <option value="compact">Compact (optimisé)</option>
                        </select>
                    </div>

                    <div class="pp-field">
                        <label for="optColumns">Disposition colonnes</label>
                        <select id="optColumns" class="pp-select">
                            <option value="1">1 colonne (pleine largeur)</option>
                            <option value="2">2 colonnes côte à côte</option>
                        </select>
                    </div>

                    <!-- Regroupement & Couleur -->
                    <div class="pp-field">
                        <label for="optGroupBy">Regroupement</label>
                        <select id="optGroupBy" class="pp-select">
                            <option value="depart">Par Départ / Bloc</option>
                            <option value="day">Chronologique par journée</option>
                        </select>
                    </div>

                    <div class="pp-field">
                        <label for="optTheme">Palette visuelle</label>
                        <select id="optTheme" class="pp-select">
                            <?php foreach ($themes as $tk => $tv): ?>
                                <option value="<?= pp_h($tk) ?>"><?= pp_h($tv['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Libellés en-tête officiel Ianseo -->
                    <div class="pp-field">
                        <label for="optDocTitle">Titre (en-tête Ianseo)</label>
                        <input type="text" id="optDocTitle" class="pp-input" placeholder="PROGRAMME">
                    </div>

                    <div class="pp-field">
                        <label for="optDocPhase">Sous-titre (en-tête Ianseo)</label>
                        <input type="text" id="optDocPhase" class="pp-input" placeholder="Programme">
                    </div>

                    <!-- Note de bas de page -->
                    <div class="pp-field pp-field-full">
                        <label for="optFooterNote">Note en bas de chaque page (optionnel)</label>
                        <input type="text" id="optFooterNote" class="pp-input" placeholder="Horaires indicatifs...">
                    </div>
                </div>

                <!-- Cases à cocher -->
                <div class="pp-checks">
                    <label class="pp-check"><input type="checkbox" id="optShowEndTime"> Afficher l’heure de fin (ex. 12:45–13:15)</label>
                    <label class="pp-check"><input type="checkbox" id="optShowDuration"> Afficher la durée (ex. 30 min)</label>
                    <label class="pp-check"><input type="checkbox" id="optShowBadges"> Afficher les badges de type (Greffe, Qualifs…)</label>
                    <label class="pp-check"><input type="checkbox" id="optShowCategories"> Afficher les catégories</label>
                    <label class="pp-check"><input type="checkbox" id="optPageBreakDay"> Saut de page entre chaque journée</label>
                    <label class="pp-check"><input type="checkbox" id="optPageBreakDepart"> Saut de page entre chaque départ</label>
                </div>

                <!-- Intégration des officiels sur le programme -->
                <div class="pp-subbox">
                    <label class="pp-check" style="font-weight:700;color:var(--pp-primary)">
                        <input type="checkbox" id="optShowOffInProg"> Afficher les officiels sur le PDF du programme
                    </label>
                    <div id="wrapOffInProgOpts" class="pp-form-grid" style="margin-top:8px;display:none">
                        <div class="pp-field">
                            <label for="optOffInProgPos">Emplacement</label>
                            <select id="optOffInProgPos" class="pp-select">
                                <option value="depart">Dans chaque bloc Départ (filtré)</option>
                                <option value="top">Bloc récapitulatif en début</option>
                                <option value="bottom">Bloc récapitulatif en fin</option>
                            </select>
                        </div>
                        <div class="pp-field">
                            <label for="optOffInProgGroup">Regroupement</label>
                            <select id="optOffInProgGroup" class="pp-select">
                                <option value="role">Par fonction exacte</option>
                                <option value="group">Par catégorie de fonction</option>
                            </select>
                        </div>
                        <div class="pp-field pp-field-full" style="display:flex;gap:14px;flex-wrap:wrap">
                            <label class="pp-check"><input type="checkbox" id="optOffInProgCode"> Afficher n° licence</label>
                            <label class="pp-check"><input type="checkbox" id="optOffInProgClub"> Afficher club / comité</label>
                        </div>
                        <div class="pp-field pp-field-full">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:4px">
                                <label style="margin:0">Fonctions à afficher sur le programme</label>
                                <span style="display:flex;gap:4px">
                                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnOffProgDef" title="Arbitres + Délégué technique">Défaut</button>
                                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnOffProgAll">Tous</button>
                                    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnOffProgNone">Aucun</button>
                                </span>
                            </div>
                            <div id="ppOffInProgTypePills" class="pp-off-departs" style="padding-top:0"></div>
                        </div>
                    </div>
                </div>

                <!-- Raccourcis de préréglages -->
                <div class="pp-presets">
                    <span class="pp-presets-label">Préréglages rapides :</span>
                    <button type="button" class="pp-chip" data-preset="table_p">Tableau vertical</button>
                    <button type="button" class="pp-chip" data-preset="table_l_2col">Compact 2 col. paysage</button>
                    <button type="button" class="pp-chip" data-preset="timeline_v">Timeline verticale</button>
                    <button type="button" class="pp-chip" data-preset="timeline_h">Timeline horizontale</button>
                    <button type="button" class="pp-chip" data-preset="by_depart">1 page / départ</button>
                </div>
                </div> <!-- /.pp-card-body -->
            </div>

            <!-- Aperçu -->
            <div class="pp-card pp-preview-card">
                <div class="pp-card-head">
                    <h2>Aperçu</h2>
                    <div class="pp-tabs">
                        <button type="button" class="pp-tab active" data-tab="html">Aperçu rapide</button>
                        <button type="button" class="pp-tab" data-tab="pdf">Aperçu PDF réel</button>
                    </div>
                </div>
                <div id="ppPreviewHtml" class="pp-preview-html"></div>
                <div id="ppPreviewPdfWrap" class="pp-preview-pdf-wrap" style="display:none">
                    <div class="pp-preview-pdf-bar">
                        <span id="ppPdfStatusText">Rendu exact généré par TCPDF / En-tête officiel Ianseo</span>
                        <button type="button" class="pp-btn pp-btn-xs pp-btn-soft" id="btnRefreshPdf">Actualiser le PDF</button>
                    </div>
                    <iframe id="ppPdfFrame" name="ppPdfFrameName" class="pp-pdf-frame" title="Aperçu PDF"></iframe>
                </div>
            </div>
        </aside>
    </div>
    </div> <!-- /#ppPaneProgramme -->

    <!-- ==================== ONGLET 2 : OFFICIELS ==================== -->
    <div id="ppPaneOfficials" style="display:none">
        <section class="pp-toolbar">
            <div class="pp-toolbar-group">
                <span class="pp-toolbar-label">Officiels (ManStaffField) :</span>
                <button type="button" class="pp-btn pp-btn-soft" id="btnImportOfficials">Importer depuis Ianseo</button>
                <button type="button" class="pp-btn pp-btn-outline" id="btnMergeOfficials">Fusionner depuis Ianseo</button>
                <button type="button" class="pp-btn pp-btn-outline" id="btnAddOfficial">+ Ajouter un officiel</button>
                <button type="button" class="pp-btn pp-btn-outline" id="btnOfficialsAllDep">Tous sur tous les départs</button>
            </div>
            <div class="pp-toolbar-group">
                <button type="button" class="pp-btn pp-btn-accent" id="btnOpenOffPdf">Ouvrir PDF Officiels</button>
                <button type="button" class="pp-btn pp-btn-soft" id="btnOpenJuryPdf" title="Génère un PDF dédié contenant uniquement les membres du Jury d'Appel">PDF Jury d’Appel</button>
                <button type="button" class="pp-btn pp-btn-outline" id="btnDownloadOffPdf">Télécharger PDF Officiels</button>
            </div>
        </section>

        <div class="pp-layout">
            <!-- Liste éditable des officiels -->
            <div class="pp-editor-col">
                <div class="pp-editor-bar">
                    <h2>Liste des officiels &amp; affectation par départ</h2>
                    <div class="pp-editor-bar-actions">
                        <button type="button" class="pp-btn pp-btn-xs pp-btn-outline" id="btnSortOfficials">Trier par fonction</button>
                    </div>
                </div>
                <div id="ppOfficialsContainer" class="pp-officials-container"></div>
            </div>

            <!-- Options & Aperçu PDF Officiels -->
            <aside class="pp-side-col">
                <div class="pp-card pp-settings-card" id="ppOffSettingsCard">
                    <div class="pp-card-head">
                        <h2>Options PDF — Officiels</h2>
                        <div style="display:flex;align-items:center;gap:6px">
                            <span class="pp-badge-info">En-tête officiel Ianseo</span>
                            <button type="button" class="pp-btn pp-btn-xs pp-btn-outline js-toggle-card" data-target="ppOffSettingsCard" title="Replier / Déplier les options pour agrandir l'aperçu">▾ Replier</button>
                        </div>
                    </div>
                    <div class="pp-card-body">
                    <div class="pp-form-grid">
                        <div class="pp-field pp-field-full">
                            <label for="optOffGroupBy">Regroupement</label>
                            <select id="optOffGroupBy" class="pp-select">
                                <option value="group">Par catégorie de fonction (Corps arbitral, Direction des tirs, Jury, Org.)</option>
                                <option value="role">Par fonction exacte (Arbitre Responsable, Arbitre, Délégué…)</option>
                                <option value="depart">Par Départ (liste des officiels présents sur chaque départ)</option>
                            </select>
                        </div>

                        <div class="pp-field pp-field-full">
                            <label for="optOffScope">Périmètre</label>
                            <select id="optOffScope" class="pp-select">
                                <option value="all">Toute la compétition</option>
                                <option value="depart_split">1 page par départ</option>
                                <option value="depart">Un seul départ au choix…</option>
                            </select>
                        </div>

                        <div class="pp-field pp-field-full" id="wrapOffScopeDepart" style="display:none">
                            <label for="optOffScopeDepart">Départ à imprimer</label>
                            <select id="optOffScopeDepart" class="pp-select"></select>
                        </div>

                        <div class="pp-field">
                            <label for="optOffOrientation">Orientation</label>
                            <select id="optOffOrientation" class="pp-select">
                                <option value="P">Vertical (Portrait A4)</option>
                                <option value="L">Horizontal (Paysage A4)</option>
                            </select>
                        </div>

                        <div class="pp-field">
                            <label for="optOffDensity">Densité</label>
                            <select id="optOffDensity" class="pp-select">
                                <option value="normal">Standard (aéré)</option>
                                <option value="compact">Compact</option>
                            </select>
                        </div>

                        <div class="pp-field">
                            <label for="optOffColumns">Colonnes</label>
                            <select id="optOffColumns" class="pp-select">
                                <option value="1">1 colonne</option>
                                <option value="2">2 colonnes côte à côte</option>
                            </select>
                        </div>

                        <div class="pp-field">
                            <label for="optOffDocPhase">Sous-titre (en-tête Ianseo)</label>
                            <input type="text" id="optOffDocPhase" class="pp-input" placeholder="Officiels">
                        </div>

                        <div class="pp-field pp-field-full">
                            <label for="optOffDocTitle">Titre (en-tête Ianseo)</label>
                            <input type="text" id="optOffDocTitle" class="pp-input" placeholder="OFFICIELS DE LA COMPÉTITION">
                        </div>

                        <div class="pp-field pp-field-full">
                            <label for="optOffFooterNote">Note en bas de chaque page (optionnel)</label>
                            <input type="text" id="optOffFooterNote" class="pp-input" placeholder="Note facultative...">
                        </div>
                    </div>

                    <div class="pp-checks">
                        <label class="pp-check"><input type="checkbox" id="optOffShowCode"> Afficher le n° de licence (ex. 0878124)</label>
                        <label class="pp-check"><input type="checkbox" id="optOffShowClub"> Afficher le club / comité</label>
                        <label class="pp-check"><input type="checkbox" id="optOffShowDeparts"> Afficher la colonne Départ(s) affecté(s)</label>
                    </div>
                    </div> <!-- /.pp-card-body -->
                </div>

                <!-- Aperçu Officiels -->
                <div class="pp-card pp-preview-card">
                    <div class="pp-card-head">
                        <h2>Aperçu — Officiels</h2>
                        <div class="pp-tabs">
                            <button type="button" class="pp-tab active" data-off-tab="html">Aperçu rapide</button>
                            <button type="button" class="pp-tab" data-off-tab="pdf">Aperçu PDF réel</button>
                        </div>
                    </div>
                    <div id="ppOffPreviewHtml" class="pp-preview-html"></div>
                    <div id="ppOffPreviewPdfWrap" class="pp-preview-pdf-wrap" style="display:none">
                        <div class="pp-preview-pdf-bar">
                            <span id="ppOffPdfStatusText">Rendu exact généré par TCPDF / En-tête officiel Ianseo</span>
                            <button type="button" class="pp-btn pp-btn-xs pp-btn-soft" id="btnRefreshOffPdf">Actualiser le PDF</button>
                        </div>
                        <iframe id="ppOffPdfFrame" name="ppOffPdfFrameName" class="pp-pdf-frame" title="Aperçu PDF Officiels"></iframe>
                    </div>
                </div>
            </aside>
        </div>
    </div> <!-- /#ppPaneOfficials -->
</div>

<!-- Formulaire caché pour poster les données courantes vers pdf.php ou pdf_officials.php -->
<form id="ppPdfPostForm" action="<?= pp_h(pp_url('pdf.php')) ?>" method="post" target="_blank" style="display:none">
    <input type="hidden" name="payload" id="ppPdfPayload">
    <input type="hidden" name="download" id="ppPdfDownload" value="0">
    <input type="hidden" name="only_group" id="ppPdfOnlyGroup" value="">
</form>

<script>
window.PP_BOOTSTRAP = <?= json_encode(array(
    'ajaxUrl'        => pp_url('ajax.php'),
    'pdfUrl'         => pp_url('pdf.php'),
    'pdfOfficialsUrl'=> pp_url('pdf_officials.php'),
    'hasSaved'       => $hasSaved,
    'data'           => $schedule,
    'context'        => $context,
    'itemTypes'      => $itemTypes,
    'themes'         => $themes,
    'officialGroups'      => $officialGroups,
    'officialTypes'       => array_values($officialTypes),
    'defaultProgOffTypes' => pp_default_programme_official_type_ids(),
), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="<?= pp_h(pp_url('assets/app.js')) ?>?v=<?= is_file($jsPath) ? filemtime($jsPath) : time() ?>"></script>
<?php
include('Common/Templates/tail.php');
