(function () {
    'use strict';

    const BOOT = window.PP_BOOTSTRAP || {};
    const ITEM_TYPES = BOOT.itemTypes || {};
    const THEMES = BOOT.themes || {};
    const CONTEXT = BOOT.context || {};
    const OFFICIAL_GROUPS = BOOT.officialGroups || {};
    const OFFICIAL_TYPES = BOOT.officialTypes || [];
    const DEFAULT_PROG_OFF_TYPES = (BOOT.defaultProgOffTypes || []).map(function (n) { return parseInt(n, 10); });

    let state = JSON.parse(JSON.stringify(BOOT.data || { settings: {}, days: [], officials: [], officials_settings: {} }));
    if (!Array.isArray(state.officials)) state.officials = [];
    if (!state.officials_settings) state.officials_settings = {};
    let isDirty = !BOOT.hasSaved;
    let activePane = 'programme'; // programme | officials
    let activePreviewTab = 'html';
    let activeOffPreviewTab = 'html';
    let dragInfo = null;
    let dragOffIdx = null;
    let pdfDebounceTimer = null;
    let pdfAbortCtrl = null;
    let pdfBlobUrl = null;
    let offPdfDebounceTimer = null;
    let offPdfAbortCtrl = null;
    let offPdfBlobUrl = null;

    // Helpers
    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 10);
    }

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function timeToMin(hhmm) {
        const m = String(hhmm || '').trim().match(/^(\d{1,2}):(\d{2})/);
        if (!m) return -1;
        return parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
    }

    function addMinutes(hhmm, dur) {
        const base = timeToMin(hhmm);
        const d = parseInt(dur, 10) || 0;
        if (base < 0 || d <= 0) return '';
        const tot = (base + d) % (24 * 60);
        const h = String(Math.floor(tot / 60)).padStart(2, '0');
        const m = String(tot % 60).padStart(2, '0');
        return h + ':' + m;
    }

    function formatDuration(min) {
        const m = parseInt(min, 10) || 0;
        if (m <= 0) return '';
        if (m < 60) return m + ' min';
        const h = Math.floor(m / 60);
        const r = m % 60;
        return r > 0 ? (h + 'h' + String(r).padStart(2, '0')) : (h + 'h');
    }

    function formatDateFr(dateStr) {
        const m = String(dateStr || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return dateStr || 'Journée';
        const dt = new Date(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10), 12, 0, 0);
        const days = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        const months = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
        return days[dt.getDay()] + ' ' + dt.getDate() + ' ' + months[dt.getMonth()] + ' ' + dt.getFullYear();
    }

    function setStatus(text, mode) {
        const el = document.getElementById('ppStatus');
        if (!el) return;
        el.textContent = text;
        el.className = 'pp-status' + (mode ? ' ' + mode : '');
    }

    function markDirty() {
        isDirty = true;
        setStatus('Modifications non enregistrées', 'dirty');
        syncScopeDropdowns();
        updateOfficialsBadge();
        if (activePane === 'officials') {
            renderOfficialsPreview();
        } else {
            renderPreview();
        }
    }

    function getAllDepartsFlat() {
        const list = [];
        (state.days || []).forEach(function (d) {
            (d.departs || []).forEach(function (dep) {
                list.push({ id: dep.id, name: dep.name || 'Départ', day_label: d.label || d.date });
            });
        });
        return list;
    }

    function updateOfficialsBadge() {
        const badge = document.getElementById('ppOffCount');
        if (badge) {
            const cnt = (state.officials || []).filter(function (o) {
                return (o.family_name || '').trim() || (o.given_name || '').trim();
            }).length;
            badge.textContent = String(cnt);
        }
        renderOffInProgTypePills();
    }

    // =========================================================================
    // RENDER EDITOR
    // =========================================================================
    function renderEditor() {
        const container = document.getElementById('ppDaysContainer');
        if (!container) return;

        if (!state.days || state.days.length === 0) {
            container.innerHTML = '<div class="pp-empty-hint">Aucune journée dans le programme. Cliquez sur <strong>+ Ajouter une journée</strong> ou sur <strong>Importer depuis Ianseo</strong>.</div>';
            syncScopeDropdowns();
            renderPreview();
            return;
        }

        let html = '';
        state.days.forEach(function (day, dIdx) {
            html += '<div class="pp-day-card" data-day-idx="' + dIdx + '">';
            html += '  <div class="pp-day-head">';
            html += '    <button type="button" class="pp-icon-btn js-toggle-day" title="Déplier / Replier">▾</button>';
            html += '    <input type="date" class="pp-input pp-day-date js-day-field" data-field="date" value="' + esc(day.date) + '">';
            html += '    <input type="text" class="pp-input pp-day-label js-day-field" data-field="label" value="' + esc(day.label) + '" placeholder="Libellé de la journée (ex. Samedi 6 Février 2027)">';
            html += '    <button type="button" class="pp-btn pp-btn-xs pp-btn-outline js-add-depart">+ Départ / Bloc</button>';
            html += '    <button type="button" class="pp-icon-btn js-move-day" data-dir="-1" title="Monter la journée">↑</button>';
            html += '    <button type="button" class="pp-icon-btn js-move-day" data-dir="1" title="Descendre la journée">↓</button>';
            html += '    <button type="button" class="pp-icon-btn del js-del-day" title="Supprimer cette journée">✕</button>';
            html += '  </div>';
            html += '  <div class="pp-day-body">';

            if (!day.departs || day.departs.length === 0) {
                html += '<div class="pp-empty-hint">Aucun départ dans cette journée. Cliquez sur <strong>+ Départ / Bloc</strong>.</div>';
            } else {
                day.departs.forEach(function (dep, pIdx) {
                    html += '<div class="pp-depart-card" data-day-idx="' + dIdx + '" data-dep-idx="' + pIdx + '">';
                    html += '  <div class="pp-depart-head">';
                    html += '    <div class="pp-depart-row1">';
                    html += '      <input type="text" class="pp-input pp-depart-name js-dep-field" data-field="name" value="' + esc(dep.name) + '" placeholder="Nom du départ / bloc (ex. Départ 1 - Samedi 8h30)">';
                    html += '      <label class="pp-check" style="font-size:11.5px;white-space:nowrap" title="Forcer un saut de page PDF avant ce départ"><input type="checkbox" class="js-dep-check" data-field="page_break_before"' + (dep.page_break_before ? ' checked' : '') + '> Saut de page</label>';
                    html += '      <button type="button" class="pp-btn pp-btn-xs pp-btn-outline js-sort-dep" title="Trier les lignes par horaire">Trier</button>';
                    html += '      <button type="button" class="pp-icon-btn js-move-dep" data-dir="-1" title="Monter">↑</button>';
                    html += '      <button type="button" class="pp-icon-btn js-move-dep" data-dir="1" title="Descendre">↓</button>';
                    html += '      <button type="button" class="pp-icon-btn js-dup-dep" title="Dupliquer ce départ">⧉</button>';
                    html += '      <button type="button" class="pp-icon-btn del js-del-dep" title="Supprimer ce départ">✕</button>';
                    html += '    </div>';
                    html += '    <div class="pp-depart-row2">';
                    html += '      <input type="text" class="pp-input js-dep-field" data-field="categories" value="' + esc(dep.categories) + '" placeholder="Catégories du départ (ex. S3FCL, S3HCL, BBH, BBF...)">';
                    html += '      <input type="text" class="pp-input js-dep-field" data-field="subtitle" value="' + esc(dep.subtitle) + '" placeholder="Sous-titre / info complémentaire (optionnel)">';
                    html += '    </div>';
                    html += '  </div>';

                    html += '  <div class="pp-depart-items" data-day-idx="' + dIdx + '" data-dep-idx="' + pIdx + '">';
                    if (!dep.items || dep.items.length === 0) {
                        html += '<div class="pp-empty-hint">Aucune étape. Utilisez les boutons ci-dessous pour ajouter une étape.</div>';
                    } else {
                        dep.items.forEach(function (it, iIdx) {
                            if (it.type === 'section') {
                                html += renderItemHtml(dIdx, pIdx, iIdx, it, false, false);
                                return;
                            }
                            const prev = iIdx > 0 ? dep.items[iIdx - 1] : null;
                            const next = iIdx < dep.items.length - 1 ? dep.items[iIdx + 1] : null;
                            const samePrev = !!(prev && prev.type !== 'section' && it.time_start && prev.time_start === it.time_start && (prev.time_end || '') === (it.time_end || ''));
                            const sameNext = !!(next && next.type !== 'section' && it.time_start && next.time_start === it.time_start && (next.time_end || '') === (it.time_end || ''));
                            html += renderItemHtml(dIdx, pIdx, iIdx, it, samePrev || sameNext, samePrev);
                        });
                    }
                    html += '  </div>';

                    html += '  <div class="pp-quick-add">';
                    html += '    <span>Ajouter :</span>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="greffe">+ Greffe</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="warmup">+ Essais</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="qualif">+ Qualifications</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="duel">+ Duels</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="podium">+ Podium</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="pause">+ Pause / Buvette</button>';
                    html += '    <button type="button" class="pp-qbtn js-add-item" data-type="info">+ Note libre</button>';
                    html += '    <button type="button" class="pp-qbtn pp-qbtn-sec js-add-item" data-type="section">+ Titre / Bloc texte</button>';
                    html += '  </div>';
                    html += '</div>';
                });
            }

            html += '  </div>';
            html += '</div>';
        });

        container.innerHTML = html;
        syncScopeDropdowns();
        renderPreview();
    }

    function renderItemHtml(dIdx, pIdx, iIdx, it, isParallel, isParallelCont) {
        if (it.type === 'section') {
            const lv = parseInt(it.heading_level, 10) || 2;
            let html = '';
            html += '<div class="pp-item-row pp-item-section pp-sec-lv' + lv + (it.highlight ? ' is-highlight' : '') + '" draggable="true" data-day-idx="' + dIdx + '" data-dep-idx="' + pIdx + '" data-item-idx="' + iIdx + '">';
            html += '  <div class="pp-drag-handle" title="Glisser-déposer pour déplacer ce bloc entre les lignes">⋮⋮</div>';
            html += '  <div class="pp-item-fields">';
            html += '    <div class="pp-sec-top">';
            html += '      <span class="pp-sec-pill">Bloc Titre / Texte</span>';
            html += '      <select class="pp-select js-it-field" data-field="heading_level" title="Importance visuelle du titre">';
            html += '        <option value="1"' + (lv === 1 ? ' selected' : '') + '>Importance 1 — Titre principal (grand)</option>';
            html += '        <option value="2"' + (lv === 2 ? ' selected' : '') + '>Importance 2 — Sous-titre (moyen)</option>';
            html += '        <option value="3"' + (lv === 3 ? ' selected' : '') + '>Importance 3 — Discret / Encadré note</option>';
            html += '      </select>';
            html += '      <input type="text" class="pp-input pp-item-title-input js-it-field" data-field="title" value="' + esc(it.title) + '" placeholder="Titre (optionnel — laisser vide si description seule)">';
            html += '    </div>';
            html += '    <div>';
            html += '      <textarea rows="2" class="pp-textarea js-it-field" data-field="subtitle" placeholder="Description / texte libre (optionnel — laisser vide si titre seul)">' + esc(it.subtitle) + '</textarea>';
            html += '    </div>';
            html += '  </div>';
            html += '  <div class="pp-item-actions">';
            html += '    <button type="button" class="pp-icon-btn js-hl-item' + (it.highlight ? ' active' : '') + '" title="Mettre ce bloc en valeur (bandeau doré)">★</button>';
            html += '    <button type="button" class="pp-icon-btn js-dup-item" title="Dupliquer ce bloc">⧉</button>';
            html += '    <button type="button" class="pp-icon-btn del js-del-item" title="Supprimer ce bloc">✕</button>';
            html += '  </div>';
            html += '</div>';
            return html;
        }

        let typeOpts = '';
        Object.keys(ITEM_TYPES).forEach(function (k) {
            if (k === 'section') return;
            typeOpts += '<option value="' + esc(k) + '"' + (it.type === k ? ' selected' : '') + '>' + esc(ITEM_TYPES[k].short) + '</option>';
        });

        let html = '';
        if (isParallelCont) {
            html += '<div class="pp-parallel-link"><span>⇄ En parallèle sur le même créneau (' + esc(it.time_start + (it.time_end ? '–' + it.time_end : '')) + ')</span></div>';
        }
        html += '<div class="pp-item-row' + (it.highlight ? ' is-highlight' : '') + (isParallel ? ' is-parallel' : '') + '" draggable="true" data-day-idx="' + dIdx + '" data-dep-idx="' + pIdx + '" data-item-idx="' + iIdx + '">';
        html += '  <div class="pp-drag-handle" title="Glisser-déposer pour réordonner">⋮⋮</div>';
        html += '  <div class="pp-item-fields">';
        html += '    <div class="pp-item-top">';
        html += '      <input type="time" class="pp-input js-it-field" data-field="time_start" value="' + esc(it.time_start) + '" title="Heure de début">';
        html += '      <input type="time" class="pp-input js-it-field" data-field="time_end" value="' + esc(it.time_end) + '" title="Heure de fin (optionnel)">';
        html += '      <input type="number" min="0" step="5" class="pp-input js-it-field" data-field="duration" value="' + (it.duration > 0 ? esc(it.duration) : '') + '" placeholder="min" title="Durée en minutes">';
        html += '      <select class="pp-select js-it-field" data-field="type" title="Type d’étape">' + typeOpts + '</select>';
        html += '      <input type="text" class="pp-input pp-item-title-input js-it-field" data-field="title" value="' + esc(it.title) + '" placeholder="Intitulé de l’étape (ex. Ouverture du greffe, 1/4 de finale...)">';
        html += '    </div>';
        html += '    <div class="pp-item-bottom">';
        html += '      <input type="text" class="pp-input js-it-field" data-field="subtitle" value="' + esc(it.subtitle) + '" placeholder="Détail / sous-titre (ex. 3 volées d’essais - Rythme AB/CD)">';
        html += '      <input type="text" class="pp-input js-it-field" data-field="categories" value="' + esc(it.categories) + '" placeholder="Catégories concernées (optionnel)">';
        html += '      <input type="text" class="pp-input js-it-field" data-field="note" value="' + esc(it.note) + '" placeholder="Remarque / cibles (optionnel)">';
        html += '    </div>';
        html += '  </div>';
        html += '  <div class="pp-item-actions">';
        html += '    <button type="button" class="pp-icon-btn js-hl-item' + (it.highlight ? ' active' : '') + '" title="Mettre cette étape en valeur">★</button>';
        html += '    <button type="button" class="pp-icon-btn js-dup-item" title="Dupliquer cette ligne">⧉</button>';
        html += '    <button type="button" class="pp-icon-btn del js-del-item" title="Supprimer cette ligne">✕</button>';
        html += '  </div>';
        html += '</div>';
        return html;
    }

    // =========================================================================
    // SETTINGS SYNC
    // =========================================================================
    function bindSettingsToUI() {
        const s = state.settings || {};
        document.getElementById('optScope').value = s.scope || 'all';
        document.getElementById('optStyle').value = s.style || 'table';
        document.getElementById('optOrientation').value = s.orientation || 'P';
        document.getElementById('optDensity').value = s.density || 'normal';
        document.getElementById('optColumns').value = String(s.columns || 1);
        document.getElementById('optGroupBy').value = s.group_by || 'depart';
        document.getElementById('optTheme').value = s.theme || 'navy';
        document.getElementById('optDocTitle').value = s.doc_title || 'PROGRAMME';
        document.getElementById('optDocPhase').value = s.doc_phase || '';
        document.getElementById('optFooterNote').value = s.footer_note || '';

        document.getElementById('optShowEndTime').checked = !!s.show_end_time;
        document.getElementById('optShowDuration').checked = !!s.show_duration;
        document.getElementById('optShowBadges').checked = !!s.show_badges;
        document.getElementById('optShowCategories').checked = !!s.show_categories;
        document.getElementById('optPageBreakDay').checked = !!s.page_break_day;
        document.getElementById('optPageBreakDepart').checked = !!s.page_break_depart;

        // Options d'intégration des officiels dans le programme
        document.getElementById('optShowOffInProg').checked = !!s.show_officials_in_programme;
        document.getElementById('optOffInProgPos').value = s.officials_in_prog_pos || 'depart';
        document.getElementById('optOffInProgGroup').value = s.officials_in_prog_group || 'role';
        document.getElementById('optOffInProgCode').checked = !!s.officials_in_prog_code;
        document.getElementById('optOffInProgClub').checked = !!s.officials_in_prog_club;
        document.getElementById('wrapOffInProgOpts').style.display = s.show_officials_in_programme ? '' : 'none';
        if (!Array.isArray(s.officials_in_prog_types)) {
            s.officials_in_prog_types = DEFAULT_PROG_OFF_TYPES.slice();
        }
        renderOffInProgTypePills();

        // Options PDF Officiels
        const os = state.officials_settings || {};
        document.getElementById('optOffGroupBy').value = os.group_by || 'group';
        document.getElementById('optOffScope').value = os.scope || 'all';
        document.getElementById('optOffOrientation').value = os.orientation || 'P';
        document.getElementById('optOffDensity').value = os.density || 'normal';
        document.getElementById('optOffColumns').value = String(os.columns || 1);
        document.getElementById('optOffDocTitle').value = os.doc_title || 'OFFICIELS DE LA COMPÉTITION';
        document.getElementById('optOffDocPhase').value = os.doc_phase || '';
        document.getElementById('optOffFooterNote').value = os.footer_note || '';
        document.getElementById('optOffShowCode').checked = os.show_code !== false;
        document.getElementById('optOffShowClub').checked = !!os.show_club;
        document.getElementById('optOffShowDeparts').checked = os.show_departs !== false;

        syncScopeDropdowns();
    }

    function syncScopeDropdowns() {
        const s = state.settings || {};
        const scope = s.scope || 'all';
        const wrapDay = document.getElementById('wrapScopeDay');
        const wrapDep = document.getElementById('wrapScopeDepart');
        const selDay = document.getElementById('optScopeDay');
        const selDep = document.getElementById('optScopeDepart');

        wrapDay.style.display = scope === 'day' ? '' : 'none';
        wrapDep.style.display = scope === 'depart' ? '' : 'none';

        let dayHtml = '';
        (state.days || []).forEach(function (d) {
            const val = d.date || d.id;
            dayHtml += '<option value="' + esc(val) + '">' + esc(d.label || d.date) + '</option>';
        });
        selDay.innerHTML = dayHtml || '<option value="">(Aucune journée)</option>';
        if (s.scope_day && selDay.querySelector('option[value="' + CSS.escape(s.scope_day) + '"]')) {
            selDay.value = s.scope_day;
        } else if (selDay.options.length > 0) {
            s.scope_day = selDay.value;
        }

        let depHtml = '';
        (state.days || []).forEach(function (d) {
            (d.departs || []).forEach(function (dep) {
                depHtml += '<option value="' + esc(dep.id) + '">' + esc((d.label || d.date) + ' — ' + dep.name) + '</option>';
            });
        });
        selDep.innerHTML = depHtml || '<option value="">(Aucun départ)</option>';
        if (s.scope_depart && selDep.querySelector('option[value="' + CSS.escape(s.scope_depart) + '"]')) {
            selDep.value = s.scope_depart;
        } else if (selDep.options.length > 0) {
            s.scope_depart = selDep.value;
        }

        // Sync dropdown Départ pour l'onglet Officiels
        const os = state.officials_settings || {};
        const wrapOffDep = document.getElementById('wrapOffScopeDepart');
        const selOffDep = document.getElementById('optOffScopeDepart');
        if (wrapOffDep && selOffDep) {
            wrapOffDep.style.display = os.scope === 'depart' ? '' : 'none';
            selOffDep.innerHTML = depHtml || '<option value="">(Aucun départ)</option>';
            if (os.scope_depart && selOffDep.querySelector('option[value="' + CSS.escape(os.scope_depart) + '"]')) {
                selOffDep.value = os.scope_depart;
            } else if (selOffDep.options.length > 0) {
                os.scope_depart = selOffDep.value;
            }
        }
    }

    function readSettingsFromUI() {
        const s = state.settings;
        s.scope = document.getElementById('optScope').value;
        s.scope_day = document.getElementById('optScopeDay').value;
        s.scope_depart = document.getElementById('optScopeDepart').value;
        s.style = document.getElementById('optStyle').value;
        s.orientation = document.getElementById('optOrientation').value;
        s.density = document.getElementById('optDensity').value;
        s.columns = parseInt(document.getElementById('optColumns').value, 10) === 2 ? 2 : 1;
        s.group_by = document.getElementById('optGroupBy').value;
        s.theme = document.getElementById('optTheme').value;
        s.doc_title = document.getElementById('optDocTitle').value.trim() || 'PROGRAMME';
        s.doc_phase = document.getElementById('optDocPhase').value.trim();
        s.footer_note = document.getElementById('optFooterNote').value.trim();

        s.show_end_time = document.getElementById('optShowEndTime').checked;
        s.show_duration = document.getElementById('optShowDuration').checked;
        s.show_badges = document.getElementById('optShowBadges').checked;
        s.show_categories = document.getElementById('optShowCategories').checked;
        s.page_break_day = document.getElementById('optPageBreakDay').checked;
        s.page_break_depart = document.getElementById('optPageBreakDepart').checked;

        s.show_officials_in_programme = document.getElementById('optShowOffInProg').checked;
        s.officials_in_prog_pos = document.getElementById('optOffInProgPos').value;
        s.officials_in_prog_group = document.getElementById('optOffInProgGroup').value;
        s.officials_in_prog_code = document.getElementById('optOffInProgCode').checked;
        s.officials_in_prog_club = document.getElementById('optOffInProgClub').checked;
        document.getElementById('wrapOffInProgOpts').style.display = s.show_officials_in_programme ? '' : 'none';

        markDirty();
    }

    function readOfficialsSettingsFromUI() {
        const os = state.officials_settings;
        os.group_by = document.getElementById('optOffGroupBy').value;
        os.scope = document.getElementById('optOffScope').value;
        os.scope_depart = document.getElementById('optOffScopeDepart').value;
        os.orientation = document.getElementById('optOffOrientation').value;
        os.density = document.getElementById('optOffDensity').value;
        os.columns = parseInt(document.getElementById('optOffColumns').value, 10) === 2 ? 2 : 1;
        os.doc_title = document.getElementById('optOffDocTitle').value.trim() || 'OFFICIELS DE LA COMPÉTITION';
        os.doc_phase = document.getElementById('optOffDocPhase').value.trim();
        os.footer_note = document.getElementById('optOffFooterNote').value.trim();
        os.show_code = document.getElementById('optOffShowCode').checked;
        os.show_club = document.getElementById('optOffShowClub').checked;
        os.show_departs = document.getElementById('optOffShowDeparts').checked;

        markDirty();
    }

    // =========================================================================
    // LIVE PREVIEW (HTML + REAL PDF IFRAME)
    // =========================================================================
    function buildPreviewSections() {
        const s = state.settings;
        const sections = [];
        (state.days || []).forEach(function (day) {
            if (s.scope === 'day' && s.scope_day && day.date !== s.scope_day && day.id !== s.scope_day) return;
            const deps = (day.departs || []).filter(function (dep) {
                if (s.scope === 'depart' && s.scope_depart && dep.id !== s.scope_depart) return false;
                return true;
            });
            if (!deps.length) return;

            let blocks = [];
            if (s.group_by === 'day' && s.scope !== 'depart' && s.scope !== 'depart_split') {
                const merged = [];
                deps.forEach(function (dep) {
                    (dep.items || []).forEach(function (it) {
                        merged.push(Object.assign({}, it, {
                            depart_tag: deps.length > 1 ? dep.name : ''
                        }));
                    });
                });
                merged.sort(function (a, b) {
                    const ta = timeToMin(a.time_start), tb = timeToMin(b.time_start);
                    if (ta === tb) return 0;
                    if (ta < 0) return 1;
                    if (tb < 0) return -1;
                    return ta - tb;
                });
                blocks.push({ name: '', subtitle: '', categories: '', items: merged });
            } else {
                blocks = deps;
            }
            sections.push({ day: day, blocks: blocks });
        });
        return sections;
    }

    function renderPreview(immediatePdf) {
        if (activePreviewTab === 'pdf') {
            if (immediatePdf) {
                refreshPdfPreview();
            } else {
                schedulePdfPreview();
            }
            return;
        }
        const wrap = document.getElementById('ppPreviewHtml');
        if (!wrap) return;

        const s = state.settings;
        const theme = THEMES[s.theme] || THEMES.navy || { primary: '#1b4965', soft: '#edf4f8', border: '#bdd3e0', text: '#1e293b' };
        const sections = buildPreviewSections();

        wrap.className = 'pp-preview-html' + (s.density === 'compact' ? ' pp-compact-pv' : '');

        let html = '';
        html += '<div class="pp-pv-sheet-meta">';
        html += '  <span>' + esc(CONTEXT.where || '') + ' · ' + esc(CONTEXT.name || '') + '</span>';
        html += '  <span>' + (s.orientation === 'L' ? 'Paysage A4' : 'Portrait A4') + ' · ' + (s.style === 'timeline' ? 'Timeline' : 'Tableau') + (s.columns === 2 ? ' · 2 col.' : '') + '</span>';
        html += '</div>';
        html += '<div class="pp-pv-doc-title">' + esc((s.doc_title || 'PROGRAMME').toUpperCase()) + '</div>';

        if (!sections.length) {
            html += '<div class="pp-empty-hint">Aucun élément à afficher pour ce périmètre.</div>';
            wrap.innerHTML = html;
            return;
        }

        const renderedDepIds = [];
        sections.forEach(function (sec) {
            sec.blocks.forEach(function (b) { if (b.id) renderedDepIds.push(b.id); });
        });
        const showOffInProg = !!s.show_officials_in_programme && (state.officials || []).length > 0;
        if (showOffInProg && s.officials_in_prog_pos === 'top') {
            html += renderGlobalOfficialsPreviewHtml(renderedDepIds, theme, s);
        }

        sections.forEach(function (sec) {
            html += '<div class="pp-pv-day" style="background:' + theme.primary + '">' + esc(sec.day.label || sec.day.date) + '</div>';
            const useTwoCols = (s.columns === 2 && sec.blocks.length > 1);
            html += '<div class="' + (useTwoCols ? 'pp-pv-cols-2' : '') + '">';

            sec.blocks.forEach(function (blk) {
                html += '<div>';
                const offDepLine = (showOffInProg && s.officials_in_prog_pos === 'depart')
                    ? buildOfficialsInlineText(blk.id ? [blk.id] : renderedDepIds, s)
                    : '';
                if (blk.name || offDepLine) {
                    html += '<div class="pp-pv-dep-head" style="background:' + theme.soft + ';border-left-color:' + theme.primary + '">';
                    if (blk.name) {
                        html += '  <div class="pp-pv-dep-name" style="color:' + theme.primary + '">' + esc(blk.name) + (blk.subtitle ? ' <span style="font-weight:400;color:#475569">— ' + esc(blk.subtitle) + '</span>' : '') + '</div>';
                    }
                    if (s.show_categories && blk.categories) {
                        html += '  <div class="pp-pv-dep-cats"><strong>Catégories :</strong> ' + esc(blk.categories) + '</div>';
                    }
                    if (offDepLine) {
                        html += '  <div class="pp-pv-off-strip">' + esc(offDepLine) + '</div>';
                    }
                    html += '</div>';
                }

                const slots = groupSimultaneousItems(blk.items || []);

                if (s.style === 'timeline' && s.orientation === 'L' && s.columns === 1) {
                    // Timeline horizontale (sections pleine largeur + rangées de cartes)
                    let inCards = false;
                    slots.forEach(function (slot) {
                        if (slot.is_section) {
                            if (inCards) { html += '</div>'; inCards = false; }
                            html += renderPreviewSectionHtml(slot.items[0], theme);
                            return;
                        }
                        if (!inCards) { html += '<div class="pp-pv-tl-h">'; inCards = true; }
                        const isPar = slot.items.length > 1;
                        const firstT = ITEM_TYPES[slot.items[0].type] || ITEM_TYPES.info;
                        const anyHl = slot.items.some(function (x) { return !!x.highlight; });
                        html += '<div class="pp-pv-tl-h-card" style="border-top-color:' + (isPar ? theme.primary : firstT.color) + (anyHl ? ';background:#fffbeb' : '') + '">';
                        html += '  <div style="display:flex;justify-content:space-between;align-items:center;gap:4px">';
                        html += '    <span class="pp-pv-time" style="color:' + theme.primary + '">' + esc(formatTimeRange(slot, s)) + '</span>';
                        if (isPar) html += '<span class="pp-pv-par-tag">En parallèle</span>';
                        html += '  </div>';
                        slot.items.forEach(function (it, k) {
                            const tInfo = ITEM_TYPES[it.type] || ITEM_TYPES.info;
                            if (k > 0) html += '<div class="pp-pv-par-sep"></div>';
                            if (s.show_badges) {
                                html += '  <div><span class="pp-pv-badge" style="background:' + tInfo.bg + ';color:' + tInfo.color + '">' + esc(tInfo.short) + '</span></div>';
                            }
                            html += '  <div style="font-weight:700;margin-top:2px">' + esc(it.title) + '</div>';
                            if (it.subtitle) html += '  <div class="pp-pv-sub">' + esc(it.subtitle) + '</div>';
                            if (s.show_categories && it.categories) html += '  <div class="pp-pv-cats">' + esc(it.categories) + '</div>';
                            if (it.note) html += '  <div class="pp-pv-sub">' + esc(it.note) + '</div>';
                        });
                        html += '</div>';
                    });
                    if (inCards) html += '</div>';
                } else if (s.style === 'timeline') {
                    // Timeline verticale
                    let inTl = false;
                    slots.forEach(function (slot) {
                        if (slot.is_section) {
                            if (inTl) { html += '</div>'; inTl = false; }
                            html += renderPreviewSectionHtml(slot.items[0], theme);
                            return;
                        }
                        if (!inTl) { html += '<div class="pp-pv-tl-v" style="border-left-color:' + theme.border + '">'; inTl = true; }
                        const isPar = slot.items.length > 1;
                        const firstT = ITEM_TYPES[slot.items[0].type] || ITEM_TYPES.info;
                        const anyHl = slot.items.some(function (x) { return !!x.highlight; });
                        html += '<div class="pp-pv-tl-item' + (anyHl ? ' is-hl' : '') + (isPar ? ' is-par' : '') + '" style="' + (anyHl ? 'background:#fffbeb;border-color:#fcd34d' : '') + '">';
                        html += '  <span class="pp-pv-tl-dot" style="background:' + (isPar ? theme.primary : firstT.color) + '"></span>';
                        html += '  <div style="margin-bottom:3px">';
                        html += '    <span class="pp-pv-time" style="color:' + theme.primary + ';margin-right:6px">' + esc(formatTimeRange(slot, s)) + '</span>';
                        if (s.show_duration && slot.duration > 0) {
                            html += '<span style="font-size:10px;color:#64748b;margin-right:6px">(' + esc(formatDuration(slot.duration)) + ')</span>';
                        }
                        if (isPar) html += '<span class="pp-pv-par-tag">En parallèle</span>';
                        html += '  </div>';
                        slot.items.forEach(function (it, k) {
                            const tInfo = ITEM_TYPES[it.type] || ITEM_TYPES.info;
                            if (k > 0) html += '<div class="pp-pv-par-sep"></div>';
                            html += '<div class="' + (isPar ? 'pp-pv-par-sub' : '') + '" style="' + (isPar ? 'border-left-color:' + tInfo.color : '') + '">';
                            if (s.show_badges) {
                                html += '<span class="pp-pv-badge" style="background:' + tInfo.bg + ';color:' + tInfo.color + '">' + esc(tInfo.short) + '</span>';
                            }
                            html += '<strong>' + esc(it.title) + '</strong>';
                            if (it.depart_tag) html += ' <span style="font-size:10px;color:#64748b">[' + esc(it.depart_tag) + ']</span>';
                            if (it.subtitle) html += '<div class="pp-pv-sub">' + esc(it.subtitle) + '</div>';
                            if (s.show_categories && it.categories) html += '<div class="pp-pv-cats">Catégories : ' + esc(it.categories) + '</div>';
                            if (it.note) html += '<div class="pp-pv-sub">' + esc(it.note) + '</div>';
                            html += '</div>';
                        });
                        html += '</div>';
                    });
                    if (inTl) html += '</div>';
                } else {
                    // Tableau structuré (créneau horaire unifié + sections pleine largeur)
                    const colSpan = s.show_duration ? 3 : 2;
                    html += '<table class="pp-pv-table">';
                    html += '<thead><tr><th style="width:86px">Horaire</th>';
                    if (s.show_duration) html += '<th style="width:52px">Durée</th>';
                    html += '<th>Activité &amp; Détails</th></tr></thead><tbody>';
                    slots.forEach(function (slot) {
                        if (slot.is_section) {
                            html += '<tr class="is-sec"><td colspan="' + colSpan + '" style="padding:3px 0;border:none">' + renderPreviewSectionHtml(slot.items[0], theme) + '</td></tr>';
                            return;
                        }
                        const isPar = slot.items.length > 1;
                        const anyHl = slot.items.some(function (x) { return !!x.highlight; });
                        html += '<tr class="' + (anyHl ? 'is-hl' : '') + (isPar ? ' is-par' : '') + '">';
                        html += '  <td class="pp-pv-time" style="color:' + theme.primary + '">';
                        html += '    <div>' + esc(formatTimeRange(slot, s)) + '</div>';
                        if (isPar) html += '<div class="pp-pv-par-tag" style="margin-top:3px">En parallèle</div>';
                        html += '  </td>';
                        if (s.show_duration) {
                            html += '  <td style="color:#64748b;white-space:nowrap">' + esc(formatDuration(slot.duration)) + '</td>';
                        }
                        html += '  <td>';
                        slot.items.forEach(function (it, k) {
                            const tInfo = ITEM_TYPES[it.type] || ITEM_TYPES.info;
                            if (k > 0) html += '<div class="pp-pv-par-sep"></div>';
                            html += '<div class="' + (isPar ? 'pp-pv-par-sub' : '') + '" style="' + (isPar ? 'border-left-color:' + tInfo.color : '') + '">';
                            if (s.show_badges) {
                                html += '<span class="pp-pv-badge" style="background:' + tInfo.bg + ';color:' + tInfo.color + '">' + esc(tInfo.short) + '</span>';
                            }
                            html += '<strong>' + esc(it.title) + '</strong>';
                            if (it.depart_tag) html += ' <span style="font-size:10px;color:#64748b">[' + esc(it.depart_tag) + ']</span>';
                            if (it.subtitle) html += '<div class="pp-pv-sub">' + esc(it.subtitle) + '</div>';
                            if (s.show_categories && it.categories) html += '<div class="pp-pv-cats">Catégories : ' + esc(it.categories) + '</div>';
                            if (it.note) html += '<div class="pp-pv-sub">' + esc(it.note) + '</div>';
                            html += '</div>';
                        });
                        html += '  </td>';
                        html += '</tr>';
                    });
                    html += '</tbody></table>';
                }
                html += '</div>';
            });

            html += '</div>';
        });

        if (showOffInProg && s.officials_in_prog_pos === 'bottom') {
            html += renderGlobalOfficialsPreviewHtml(renderedDepIds, theme, s);
        }

        if (s.footer_note) {
            html += '<div class="pp-pv-foot">' + esc(s.footer_note) + '</div>';
        }
        wrap.innerHTML = html;
    }

    function renderPreviewSectionHtml(it, theme) {
        const title = String(it.title || '').trim();
        const desc = String(it.subtitle || '').trim();
        if (!title && !desc) return '';
        const lv = parseInt(it.heading_level, 10) || 2;
        const hl = !!it.highlight;
        const bg = hl ? (lv === 1 ? '#fef3c7' : '#fffbeb') : (lv === 1 ? theme.soft : (lv === 2 ? '#f8fafc' : '#ffffff'));
        const border = hl ? '#f59e0b' : (lv === 1 ? theme.border : (lv === 2 ? '#cbd5e1' : '#e2e8f0'));
        const bar = hl ? '#d97706' : (lv === 3 ? '#94a3b8' : theme.primary);
        const tCol = hl ? '#92400e' : (lv === 3 ? '#334155' : theme.primary);
        const fs = lv === 1 ? '13px' : (lv === 2 ? '12px' : '11px');
        let h = '<div class="pp-pv-sec pp-pv-sec-lv' + lv + '" style="background:' + bg + ';border-color:' + border + ';border-left-color:' + bar + '">';
        if (title) h += '<div class="pp-pv-sec-title" style="color:' + tCol + ';font-size:' + fs + '">' + esc(title) + '</div>';
        if (desc) h += '<div class="pp-pv-sec-desc' + (lv === 3 ? ' is-italic' : '') + '">' + esc(desc).replace(/\n/g, '<br>') + '</div>';
        h += '</div>';
        return h;
    }

    function groupSimultaneousItems(items) {
        const slots = [];
        (items || []).forEach(function (it) {
            if (it.type === 'section') {
                if (!String(it.title || '').trim() && !String(it.subtitle || '').trim()) return;
                slots.push({ is_section: true, time_start: '', time_end: '', duration: 0, items: [it] });
                return;
            }
            const s = String(it.time_start || '').trim();
            const e = String(it.time_end || '').trim();
            const dur = parseInt(it.duration, 10) || 0;
            const last = slots.length ? slots[slots.length - 1] : null;
            if (last && !last.is_section && s !== '' && last.time_start === s && last.time_end === e) {
                last.items.push(it);
                if (dur > last.duration) last.duration = dur;
            } else {
                slots.push({ is_section: false, time_start: s, time_end: e, duration: dur, items: [it] });
            }
        });
        return slots;
    }

    function formatTimeRange(it, s) {
        if (!it.time_start) return '—';
        if (s.show_end_time && it.time_end) {
            return it.time_start + '–' + it.time_end;
        }
        return it.time_start;
    }

    function submitPdf(targetName, download, url, onlyGroup) {
        const form = document.getElementById('ppPdfPostForm');
        form.action = url || BOOT.pdfUrl;
        document.getElementById('ppPdfPayload').value = JSON.stringify(state);
        document.getElementById('ppPdfDownload').value = download ? '1' : '0';
        const ogEl = document.getElementById('ppPdfOnlyGroup');
        if (ogEl) ogEl.value = onlyGroup || '';
        form.target = targetName;
        form.submit();
    }

    function schedulePdfPreview() {
        if (pdfDebounceTimer) clearTimeout(pdfDebounceTimer);
        const barMsg = document.getElementById('ppPdfStatusText');
        if (barMsg) barMsg.textContent = 'Modifications en cours… actualisation automatique';
        pdfDebounceTimer = setTimeout(function () {
            pdfDebounceTimer = null;
            refreshPdfPreview();
        }, 850);
    }

    async function refreshPdfPreview() {
        if (pdfDebounceTimer) {
            clearTimeout(pdfDebounceTimer);
            pdfDebounceTimer = null;
        }
        const iframe = document.getElementById('ppPdfFrame');
        if (!iframe) return;
        const barMsg = document.getElementById('ppPdfStatusText');

        if (pdfAbortCtrl) {
            try { pdfAbortCtrl.abort(); } catch (e) {}
        }
        pdfAbortCtrl = new AbortController();

        if (barMsg) barMsg.textContent = 'Génération de l’aperçu PDF…';
        try {
            const fd = new FormData();
            fd.append('payload', JSON.stringify(state));
            fd.append('download', '0');
            const res = await fetch(BOOT.pdfUrl, {
                method: 'POST',
                body: fd,
                signal: pdfAbortCtrl.signal
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const blob = await res.blob();
            if (pdfBlobUrl) URL.revokeObjectURL(pdfBlobUrl);
            pdfBlobUrl = URL.createObjectURL(blob);
            iframe.src = pdfBlobUrl;
            if (barMsg) barMsg.textContent = 'Rendu exact généré par TCPDF / En-tête officiel Ianseo';
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (barMsg) barMsg.textContent = 'Erreur aperçu PDF : ' + (err ? err.message : 'inconnue');
        }
    }

    // =========================================================================
    // AJAX ACTIONS
    // =========================================================================
    async function apiCall(action, body) {
        const res = await fetch(BOOT.ajaxUrl + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action: action }, body || {}))
        });
        const json = await res.json();
        if (!res.ok || !json.ok) {
            throw new Error(json.error || ('Erreur HTTP ' + res.status));
        }
        return json;
    }

    async function saveSchedule() {
        try {
            setStatus('Enregistrement…', '');
            const resp = await apiCall('save', { data: state });
            state = resp.data;
            isDirty = false;
            setStatus('Enregistré (' + (state.updated_at || '').slice(11, 16) + ')', 'saved');
            bindSettingsToUI();
            renderEditor();
            renderOfficialsEditor();
        } catch (err) {
            setStatus('Erreur : ' + err.message, 'dirty');
            alert('Impossible d’enregistrer : ' + err.message);
        }
    }

    // =========================================================================
    // OFFICIELS : ÉDITEUR, AFFECTATION PAR DÉPART & APERÇU
    // =========================================================================
    function formatOfficialNameJs(of, showCode, showClub) {
        let n = ((of.family_name || '').trim().toUpperCase() + ' ' + (of.given_name || '').trim()).trim();
        const ex = [];
        if (showCode && (of.code || '').trim()) ex.push(of.code.trim());
        if (showClub && (of.club || '').trim()) ex.push(of.club.trim());
        if (ex.length) n += ' (' + ex.join(' — ') + ')';
        return n;
    }

    function filterOfficialsForDepartsJs(departIds) {
        return (state.officials || []).filter(function (of) {
            if (!(of.family_name || '').trim() && !(of.given_name || '').trim()) return false;
            if (of.all_departs || !Array.isArray(of.depart_ids) || of.depart_ids.length === 0) return true;
            return departIds.some(function (did) { return of.depart_ids.indexOf(did) !== -1; });
        });
    }

    function sortOfficialsArray(list) {
        const typeOrder = {};
        OFFICIAL_TYPES.forEach(function (t) { typeOrder[t.id] = t.order || 999; });
        return list.slice().sort(function (a, b) {
            const ga = (OFFICIAL_GROUPS[a.group_key] && OFFICIAL_GROUPS[a.group_key].order) || 99;
            const gb = (OFFICIAL_GROUPS[b.group_key] && OFFICIAL_GROUPS[b.group_key].order) || 99;
            if (ga !== gb) return ga - gb;
            const ta = typeOrder[a.type_id] || 999;
            const tb = typeOrder[b.type_id] || 999;
            if (ta !== tb) return ta - tb;
            return ((a.family_name || '') + ' ' + (a.given_name || '')).localeCompare((b.family_name || '') + ' ' + (b.given_name || ''), 'fr');
        });
    }

    function buildOfficialsSummaryLinesJs(list, s) {
        const sorted = sortOfficialsArray(list);
        const byKey = {};
        const order = [];
        const byGroup = s.officials_in_prog_group === 'group';
        sorted.forEach(function (of) {
            const lbl = byGroup ? ((OFFICIAL_GROUPS[of.group_key] && OFFICIAL_GROUPS[of.group_key].label) || 'Officiels') : (of.type_label || 'Officiel');
            let nm = formatOfficialNameJs(of, !!s.officials_in_prog_code, !!s.officials_in_prog_club);
            if (byGroup && of.type_label) nm += ' [' + of.type_label + ']';
            if (!byKey[lbl]) { byKey[lbl] = []; order.push(lbl); }
            byKey[lbl].push(nm);
        });
        return order.map(function (lbl) { return { label: lbl, names: byKey[lbl].join(', ') }; });
    }

    function filterOfficialsForProgrammeJs(list) {
        const allowed = Array.isArray(state.settings.officials_in_prog_types)
            ? state.settings.officials_in_prog_types.map(function (n) { return parseInt(n, 10); })
            : DEFAULT_PROG_OFF_TYPES;
        if (!allowed.length) return [];
        return list.filter(function (of) {
            return allowed.indexOf(parseInt(of.type_id, 10)) !== -1;
        });
    }

    function renderOffInProgTypePills() {
        const wrap = document.getElementById('ppOffInProgTypePills');
        if (!wrap) return;
        const selected = Array.isArray(state.settings.officials_in_prog_types)
            ? state.settings.officials_in_prog_types.map(function (n) { return parseInt(n, 10); })
            : DEFAULT_PROG_OFF_TYPES;

        // Afficher prioritairement les fonctions présentes parmi les officiels de la compétition
        const presentIds = {};
        (state.officials || []).forEach(function (of) {
            if ((of.family_name || '').trim() || (of.given_name || '').trim()) {
                presentIds[parseInt(of.type_id, 10)] = true;
            }
        });
        let typesToShow = OFFICIAL_TYPES.filter(function (t) { return !!presentIds[parseInt(t.id, 10)]; });
        if (!typesToShow.length) {
            // Aucun officiel encore saisi : afficher les principales fonctions par défaut
            typesToShow = OFFICIAL_TYPES.filter(function (t) {
                return DEFAULT_PROG_OFF_TYPES.indexOf(parseInt(t.id, 10)) !== -1 || t.group === 'dos' || t.group === 'jury';
            });
        }

        let html = '';
        typesToShow.forEach(function (t) {
            const tid = parseInt(t.id, 10);
            const active = selected.indexOf(tid) !== -1;
            html += '<button type="button" class="pp-dep-pill js-off-prog-type' + (active ? ' active' : '') + '" data-type-id="' + tid + '">' + esc(t.label) + '</button>';
        });
        wrap.innerHTML = html || '<span style="font-size:11px;color:#64748b">Aucune fonction disponible</span>';
    }

    function buildOfficialsInlineText(depIds, s) {
        const list = filterOfficialsForProgrammeJs(filterOfficialsForDepartsJs(depIds));
        const lines = buildOfficialsSummaryLinesJs(list, s);
        if (!lines.length) return '';
        return lines.map(function (l) { return l.label + ' : ' + l.names; }).join(' · ');
    }

    function renderGlobalOfficialsPreviewHtml(depIds, theme, s) {
        const list = filterOfficialsForProgrammeJs(filterOfficialsForDepartsJs(depIds));
        const lines = buildOfficialsSummaryLinesJs(list, s);
        if (!lines.length) return '';
        let h = '<div class="pp-pv-dep-head" style="background:' + theme.soft + ';border-left-color:' + theme.primary + ';margin:8px 0">';
        h += '<div class="pp-pv-dep-name" style="color:' + theme.primary + ';margin-bottom:4px">Officiels de la compétition</div>';
        lines.forEach(function (ln) {
            h += '<div style="font-size:10.5px;margin-top:2px"><strong>' + esc(ln.label) + ' :</strong> ' + esc(ln.names) + '</div>';
        });
        h += '</div>';
        return h;
    }

    function buildOfficialTypeOptionsHtml(selectedId) {
        const byGrp = {};
        OFFICIAL_TYPES.forEach(function (t) {
            if (!byGrp[t.group]) byGrp[t.group] = [];
            byGrp[t.group].push(t);
        });
        let html = '';
        Object.keys(OFFICIAL_GROUPS).forEach(function (gk) {
            const grp = OFFICIAL_GROUPS[gk];
            const list = byGrp[gk] || [];
            if (!list.length) return;
            html += '<optgroup label="' + esc(grp.label) + '">';
            list.forEach(function (t) {
                html += '<option value="' + esc(t.id) + '"' + (parseInt(selectedId, 10) === parseInt(t.id, 10) ? ' selected' : '') + '>' + esc(t.label) + '</option>';
            });
            html += '</optgroup>';
        });
        return html;
    }

    function renderOfficialsEditor() {
        const container = document.getElementById('ppOfficialsContainer');
        if (!container) return;
        updateOfficialsBadge();

        const officials = state.officials || [];
        const allDeparts = getAllDepartsFlat();

        if (officials.length === 0) {
            container.innerHTML = '<div class="pp-empty-hint">Aucun officiel renseigné. Cliquez sur <strong>Importer depuis Ianseo</strong> (table <em>ManStaffField</em>) ou sur <strong>+ Ajouter un officiel</strong>.</div>';
            if (activePane === 'officials') renderOfficialsPreview();
            return;
        }

        let html = '';
        officials.forEach(function (of, idx) {
            const grp = OFFICIAL_GROUPS[of.group_key] || { color: '#1b4965' };
            const isAll = !!of.all_departs || !Array.isArray(of.depart_ids) || of.depart_ids.length === 0;
            html += '<div class="pp-off-card" draggable="true" data-off-idx="' + idx + '" style="border-left-color:' + grp.color + '">';
            html += '  <div class="pp-drag-handle" title="Glisser-déposer pour réordonner">⋮⋮</div>';
            html += '  <div class="pp-off-fields">';
            html += '    <div class="pp-off-row1">';
            html += '      <input type="text" class="pp-input js-off-field" data-field="family_name" value="' + esc(of.family_name) + '" placeholder="NOM">';
            html += '      <input type="text" class="pp-input js-off-field" data-field="given_name" value="' + esc(of.given_name) + '" placeholder="Prénom">';
            html += '      <input type="text" class="pp-input js-off-field" data-field="code" value="' + esc(of.code) + '" placeholder="N° licence (opt.)">';
            html += '      <input type="text" class="pp-input js-off-field" data-field="club" value="' + esc(of.club) + '" placeholder="Club / Comité (opt.)">';
            html += '    </div>';
            html += '    <div class="pp-off-row2">';
            html += '      <select class="pp-select js-off-field" data-field="type_id">' + buildOfficialTypeOptionsHtml(of.type_id) + '</select>';
            html += '      <input type="text" class="pp-input js-off-field" data-field="note" value="' + esc(of.note) + '" placeholder="Remarque / rôle complémentaire (optionnel)">';
            html += '    </div>';
            html += '    <div class="pp-off-departs">';
            html += '      <span class="pp-off-dep-label">Départs :</span>';
            html += '      <button type="button" class="pp-dep-pill all-pill js-off-dep' + (isAll ? ' active' : '') + '" data-dep-id="__ALL__">Tous les départs</button>';
            allDeparts.forEach(function (dep) {
                const active = !isAll && Array.isArray(of.depart_ids) && of.depart_ids.indexOf(dep.id) !== -1;
                html += '      <button type="button" class="pp-dep-pill js-off-dep' + (active ? ' active' : '') + '" data-dep-id="' + esc(dep.id) + '">' + esc(dep.name) + '</button>';
            });
            html += '    </div>';
            html += '  </div>';
            html += '  <div class="pp-item-actions">';
            html += '    <button type="button" class="pp-icon-btn js-dup-off" title="Dupliquer">⧉</button>';
            html += '    <button type="button" class="pp-icon-btn del js-del-off" title="Supprimer">✕</button>';
            html += '  </div>';
            html += '</div>';
        });

        container.innerHTML = html;
        if (activePane === 'officials') renderOfficialsPreview();
    }

    function renderOfficialsPreview(immediatePdf) {
        if (activeOffPreviewTab === 'pdf') {
            if (immediatePdf) refreshOfficialsPdfPreview();
            else scheduleOfficialsPdfPreview();
            return;
        }
        const wrap = document.getElementById('ppOffPreviewHtml');
        if (!wrap) return;

        const os = state.officials_settings || {};
        const theme = THEMES[state.settings.theme] || THEMES.navy || { primary: '#1b4965', soft: '#edf4f8', border: '#bdd3e0' };
        const departsList = getAllDepartsFlat();
        const departsById = {};
        departsList.forEach(function (d) { departsById[d.id] = d; });

        let list = (state.officials || []).filter(function (o) {
            return (o.family_name || '').trim() || (o.given_name || '').trim();
        });
        if (os.scope === 'depart' && os.scope_depart) {
            list = filterOfficialsForDepartsJs([os.scope_depart]);
        }
        list = sortOfficialsArray(list);

        wrap.className = 'pp-preview-html' + (os.density === 'compact' ? ' pp-compact-pv' : '');
        let html = '';
        html += '<div class="pp-pv-sheet-meta">';
        html += '  <span>' + esc(CONTEXT.where || '') + ' · ' + esc(CONTEXT.name || '') + '</span>';
        html += '  <span>' + (os.orientation === 'L' ? 'Paysage A4' : 'Portrait A4') + (os.columns === 2 ? ' · 2 col.' : '') + '</span>';
        html += '</div>';
        html += '<div class="pp-pv-doc-title">' + esc((os.doc_title || 'OFFICIELS DE LA COMPÉTITION').toUpperCase()) + '</div>';

        if (!list.length) {
            html += '<div class="pp-empty-hint">Aucun officiel à afficher pour ce périmètre.</div>';
            wrap.innerHTML = html;
            return;
        }

        function formatDepNames(of) {
            if (of.all_departs || !Array.isArray(of.depart_ids) || !of.depart_ids.length) return 'Tous les départs';
            const ns = of.depart_ids.map(function (id) { return departsById[id] ? departsById[id].name : ''; }).filter(Boolean);
            return ns.length ? ns.join(', ') : 'Tous les départs';
        }

        function renderRoleTable(subList, showDepCol) {
            const byRole = {};
            const order = [];
            subList.forEach(function (of) {
                const k = of.group_key + '|' + of.type_label;
                if (!byRole[k]) { byRole[k] = { role: of.type_label, group_key: of.group_key, items: [] }; order.push(k); }
                byRole[k].items.push(of);
            });
            let t = '<table class="pp-pv-table"><thead><tr><th style="width:36%">Fonction</th><th>Officiel</th>';
            if (showDepCol) t += '<th style="width:28%">Départ(s)</th>';
            t += '</tr></thead><tbody>';
            order.forEach(function (k) {
                const r = byRole[k];
                const g = OFFICIAL_GROUPS[r.group_key] || { color: theme.primary };
                t += '<tr>';
                t += '  <td style="font-weight:700;color:' + theme.primary + ';border-left:3px solid ' + g.color + '">' + esc(r.role) + '</td>';
                t += '  <td>';
                r.items.forEach(function (of) {
                    t += '<div>' + esc(formatOfficialNameJs(of, os.show_code !== false, !!os.show_club)) + '</div>';
                    if (of.note) t += '<div class="pp-pv-sub" style="font-style:italic">' + esc(of.note) + '</div>';
                });
                t += '  </td>';
                if (showDepCol) {
                    t += '  <td style="font-size:10.5px;color:#475569">';
                    r.items.forEach(function (of) { t += '<div>' + esc(formatDepNames(of)) + '</div>'; });
                    t += '  </td>';
                }
                t += '</tr>';
            });
            t += '</tbody></table>';
            return t;
        }

        const showDepCol = (os.show_departs !== false) && os.group_by !== 'depart' && os.scope !== 'depart';
        const useTwo = (os.columns === 2 && os.scope !== 'depart_split');

        if (os.group_by === 'depart' || os.scope === 'depart_split') {
            const targets = (os.scope === 'depart' && os.scope_depart && departsById[os.scope_depart])
                ? [departsById[os.scope_depart]]
                : (departsList.length ? departsList : [{ id: 'ALL', name: 'Compétition complète', day_label: '' }]);
            html += '<div class="' + (useTwo && targets.length > 1 ? 'pp-pv-cols-2' : '') + '">';
            targets.forEach(function (dep) {
                const sub = dep.id === 'ALL' ? list : filterOfficialsForDepartsJs([dep.id]);
                if (!sub.length) return;
                html += '<div>';
                html += '<div class="pp-pv-day" style="background:' + theme.primary + '">' + esc(dep.name) + (dep.day_label ? ' <span style="font-weight:400;opacity:0.85;float:right">' + esc(dep.day_label) + '</span>' : '') + '</div>';
                html += renderRoleTable(sortOfficialsArray(sub), false);
                html += '</div>';
            });
            html += '</div>';
        } else if (os.group_by === 'role') {
            html += renderRoleTable(list, showDepCol);
        } else {
            const activeGroups = Object.keys(OFFICIAL_GROUPS).filter(function (gk) {
                return list.some(function (o) { return o.group_key === gk; });
            });
            html += '<div class="' + (useTwo && activeGroups.length > 1 ? 'pp-pv-cols-2' : '') + '">';
            activeGroups.forEach(function (gk) {
                const g = OFFICIAL_GROUPS[gk];
                const sub = list.filter(function (o) { return o.group_key === gk; });
                html += '<div>';
                html += '<div class="pp-pv-day" style="background:' + g.color + '">' + esc(g.label) + '</div>';
                html += renderRoleTable(sub, showDepCol);
                html += '</div>';
            });
            html += '</div>';
        }

        if (os.footer_note) {
            html += '<div class="pp-pv-foot">' + esc(os.footer_note) + '</div>';
        }
        wrap.innerHTML = html;
    }

    function scheduleOfficialsPdfPreview() {
        if (offPdfDebounceTimer) clearTimeout(offPdfDebounceTimer);
        const barMsg = document.getElementById('ppOffPdfStatusText');
        if (barMsg) barMsg.textContent = 'Modifications en cours… actualisation automatique';
        offPdfDebounceTimer = setTimeout(function () {
            offPdfDebounceTimer = null;
            refreshOfficialsPdfPreview();
        }, 850);
    }

    async function refreshOfficialsPdfPreview() {
        if (offPdfDebounceTimer) {
            clearTimeout(offPdfDebounceTimer);
            offPdfDebounceTimer = null;
        }
        const iframe = document.getElementById('ppOffPdfFrame');
        if (!iframe) return;
        const barMsg = document.getElementById('ppOffPdfStatusText');
        if (offPdfAbortCtrl) {
            try { offPdfAbortCtrl.abort(); } catch (e) {}
        }
        offPdfAbortCtrl = new AbortController();
        if (barMsg) barMsg.textContent = 'Génération de l’aperçu PDF Officiels…';
        try {
            const fd = new FormData();
            fd.append('payload', JSON.stringify(state));
            fd.append('download', '0');
            const res = await fetch(BOOT.pdfOfficialsUrl, { method: 'POST', body: fd, signal: offPdfAbortCtrl.signal });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const blob = await res.blob();
            if (offPdfBlobUrl) URL.revokeObjectURL(offPdfBlobUrl);
            offPdfBlobUrl = URL.createObjectURL(blob);
            iframe.src = offPdfBlobUrl;
            if (barMsg) barMsg.textContent = 'Rendu exact généré par TCPDF / En-tête officiel Ianseo';
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (barMsg) barMsg.textContent = 'Erreur aperçu PDF : ' + (err ? err.message : 'inconnue');
        }
    }

    async function importOfficials(mergeMode) {
        if (!mergeMode && state.officials && state.officials.length > 0) {
            if (!confirm('Remplacer la liste actuelle d’officiels par ceux de Tournament/ManStaffField.php ?')) return;
        }
        try {
            setStatus('Import des officiels…', '');
            const resp = await apiCall('import_officials', {});
            const incoming = resp.officials || [];
            if (incoming.length === 0) {
                alert('Aucun officiel trouvé dans Ianseo (Tournament/ManStaffField.php) pour cette compétition.');
                setStatus('Aucun officiel trouvé dans Ianseo', '');
                return;
            }
            if (mergeMode) {
                incoming.forEach(function (of) { state.officials.push(of); });
            } else {
                state.officials = incoming;
            }
            renderOfficialsEditor();
            markDirty();
            setStatus(incoming.length + ' officiel(s) importé(s) (pensez à enregistrer)', 'dirty');
        } catch (err) {
            alert('Erreur lors de l’import des officiels : ' + err.message);
        }
    }

    async function importNative(mergeMode) {
        const duelMode = document.getElementById('importDuelMode').value;
        const incWarmEl = document.getElementById('importIncludeWarmups');
        const includeWarmups = incWarmEl ? incWarmEl.checked : true;
        if (!mergeMode && state.days && state.days.length > 0) {
            if (!confirm('Remplacer le contenu actuel par le programme natif d’Ianseo ? (Vos réglages de mise en page seront conservés.)')) {
                return;
            }
        }
        try {
            setStatus('Import en cours…', '');
            const oldDeparts = [];
            (state.days || []).forEach(function (d) {
                (d.departs || []).forEach(function (dep) {
                    oldDeparts.push({ id: dep.id, name: dep.name || '', session_order: dep.session_order || 0 });
                });
            });
            const resp = await apiCall('import_native', {
                duel_mode: duelMode,
                include_warmups: includeWarmups,
                settings: state.settings,
                officials: state.officials,
                officials_settings: state.officials_settings,
                old_departs: oldDeparts
            });
            if (mergeMode) {
                (resp.data.days || []).forEach(function (impDay) {
                    const existingDay = (state.days || []).find(function (d) { return d.date && d.date === impDay.date; });
                    if (existingDay) {
                        (impDay.departs || []).forEach(function (impDep) {
                            existingDay.departs.push(impDep);
                        });
                    } else {
                        state.days.push(impDay);
                    }
                });
            } else {
                state = resp.data;
            }
            bindSettingsToUI();
            renderEditor();
            renderOfficialsEditor();
            markDirty();
            setStatus(mergeMode ? 'Programme natif fusionné (pensez à enregistrer)' : 'Programme natif importé (pensez à enregistrer)', 'dirty');
        } catch (err) {
            alert('Erreur lors de l’import : ' + err.message);
        }
    }

    async function createFromTemplate(template) {
        if (state.days && state.days.length > 0) {
            if (!confirm('Remplacer le programme actuel par un nouveau programme ?')) return;
        }
        try {
            const resp = await apiCall('create_empty', {
                template: template,
                settings: state.settings
            });
            state = resp.data;
            bindSettingsToUI();
            renderEditor();
            markDirty();
        } catch (err) {
            alert('Erreur : ' + err.message);
        }
    }

    // =========================================================================
    // EVENT DELEGATION FOR EDITOR
    // =========================================================================
    function attachEvents() {
        const daysEl = document.getElementById('ppDaysContainer');

        // Inputs & selects inside editor
        daysEl.addEventListener('input', function (e) {
            const el = e.target;
            if (el.classList.contains('js-day-field')) {
                const dIdx = parseInt(el.closest('.pp-day-card').dataset.dayIdx, 10);
                const f = el.dataset.field;
                state.days[dIdx][f] = el.value;
                if (f === 'date' && el.value) {
                    const autoLbl = formatDateFr(el.value);
                    state.days[dIdx].label = autoLbl;
                    const lblInp = el.closest('.pp-day-head').querySelector('[data-field="label"]');
                    if (lblInp) lblInp.value = autoLbl;
                }
                markDirty();
            } else if (el.classList.contains('js-dep-field')) {
                const card = el.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                state.days[dIdx].departs[pIdx][el.dataset.field] = el.value;
                markDirty();
            } else if (el.classList.contains('js-it-field')) {
                const row = el.closest('.pp-item-row');
                const dIdx = parseInt(row.dataset.dayIdx, 10);
                const pIdx = parseInt(row.dataset.depIdx, 10);
                const iIdx = parseInt(row.dataset.itemIdx, 10);
                const item = state.days[dIdx].departs[pIdx].items[iIdx];
                const f = el.dataset.field;

                if (f === 'duration') {
                    item.duration = Math.max(0, parseInt(el.value, 10) || 0);
                    if (item.time_start && item.duration > 0) {
                        item.time_end = addMinutes(item.time_start, item.duration);
                        const endInp = row.querySelector('[data-field="time_end"]');
                        if (endInp) endInp.value = item.time_end;
                    }
                } else if (f === 'time_start') {
                    item.time_start = el.value;
                    if (item.time_start && item.duration > 0) {
                        item.time_end = addMinutes(item.time_start, item.duration);
                        const endInp = row.querySelector('[data-field="time_end"]');
                        if (endInp) endInp.value = item.time_end;
                    }
                } else if (f === 'time_end') {
                    item.time_end = el.value;
                    const sMin = timeToMin(item.time_start);
                    const eMin = timeToMin(item.time_end);
                    if (sMin >= 0 && eMin > sMin) {
                        item.duration = eMin - sMin;
                        const durInp = row.querySelector('[data-field="duration"]');
                        if (durInp) durInp.value = item.duration;
                    }
                } else if (f === 'heading_level') {
                    item.heading_level = parseInt(el.value, 10) || 2;
                    row.classList.remove('pp-sec-lv1', 'pp-sec-lv2', 'pp-sec-lv3');
                    row.classList.add('pp-sec-lv' + item.heading_level);
                } else {
                    item[f] = el.value;
                }
                markDirty();
            }
        });

        daysEl.addEventListener('change', function (e) {
            const el = e.target;
            if (el.classList.contains('js-dep-check')) {
                const card = el.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                state.days[dIdx].departs[pIdx][el.dataset.field] = el.checked;
                markDirty();
            } else if (el.classList.contains('js-it-field') && el.tagName === 'SELECT') {
                const row = el.closest('.pp-item-row');
                const dIdx = parseInt(row.dataset.dayIdx, 10);
                const pIdx = parseInt(row.dataset.depIdx, 10);
                const iIdx = parseInt(row.dataset.itemIdx, 10);
                const f = el.dataset.field;
                if (f === 'heading_level') {
                    const lv = parseInt(el.value, 10) || 2;
                    state.days[dIdx].departs[pIdx].items[iIdx].heading_level = lv;
                    row.classList.remove('pp-sec-lv1', 'pp-sec-lv2', 'pp-sec-lv3');
                    row.classList.add('pp-sec-lv' + lv);
                } else {
                    state.days[dIdx].departs[pIdx].items[iIdx][f] = el.value;
                }
                markDirty();
            }
        });

        // Buttons inside editor
        daysEl.addEventListener('click', function (e) {
            const btn = e.target.closest('button');
            if (!btn) return;

            if (btn.classList.contains('js-toggle-day')) {
                const card = btn.closest('.pp-day-card');
                card.classList.toggle('collapsed');
                btn.textContent = card.classList.contains('collapsed') ? '▸' : '▾';
                return;
            }
            if (btn.classList.contains('js-del-day')) {
                const dIdx = parseInt(btn.closest('.pp-day-card').dataset.dayIdx, 10);
                if (!confirm('Supprimer cette journée et tout son contenu ?')) return;
                state.days.splice(dIdx, 1);
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-move-day')) {
                const dIdx = parseInt(btn.closest('.pp-day-card').dataset.dayIdx, 10);
                const dir = parseInt(btn.dataset.dir, 10);
                const target = dIdx + dir;
                if (target < 0 || target >= state.days.length) return;
                const tmp = state.days[dIdx];
                state.days[dIdx] = state.days[target];
                state.days[target] = tmp;
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-add-depart')) {
                const dIdx = parseInt(btn.closest('.pp-day-card').dataset.dayIdx, 10);
                const num = (state.days[dIdx].departs || []).length + 1;
                state.days[dIdx].departs.push({
                    id: uid('dep'),
                    name: 'Départ ' + num,
                    subtitle: '',
                    categories: '',
                    session_order: 0,
                    page_break_before: false,
                    items: []
                });
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-del-dep')) {
                const card = btn.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                if (!confirm('Supprimer ce départ et ses étapes ?')) return;
                state.days[dIdx].departs.splice(pIdx, 1);
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-move-dep')) {
                const card = btn.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                const dir = parseInt(btn.dataset.dir, 10);
                const arr = state.days[dIdx].departs;
                const target = pIdx + dir;
                if (target < 0 || target >= arr.length) return;
                const tmp = arr[pIdx];
                arr[pIdx] = arr[target];
                arr[target] = tmp;
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-dup-dep')) {
                const card = btn.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                const clone = JSON.parse(JSON.stringify(state.days[dIdx].departs[pIdx]));
                clone.id = uid('dep');
                clone.name = (clone.name || 'Départ') + ' (copie)';
                clone.items.forEach(function (it) { it.id = uid('it'); });
                state.days[dIdx].departs.splice(pIdx + 1, 0, clone);
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-sort-dep')) {
                const card = btn.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                sortItems(state.days[dIdx].departs[pIdx].items);
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-add-item')) {
                const card = btn.closest('.pp-depart-card');
                const dIdx = parseInt(card.dataset.dayIdx, 10);
                const pIdx = parseInt(card.dataset.depIdx, 10);
                const type = btn.dataset.type || 'info';
                const items = state.days[dIdx].departs[pIdx].items;
                if (type === 'section') {
                    items.push({
                        id: uid('it'),
                        time_start: '',
                        time_end: '',
                        duration: 0,
                        type: 'section',
                        heading_level: 2,
                        title: '',
                        subtitle: '',
                        categories: '',
                        note: '',
                        highlight: false
                    });
                    renderEditor();
                    markDirty();
                    return;
                }
                const defaults = {
                    greffe: { title: 'Ouverture du greffe', duration: 0, hl: false },
                    warmup: { title: 'Échauffement / 3 volées d’essais', duration: 30, hl: false },
                    qualif: { title: 'Tirs de qualification', duration: 0, hl: true },
                    duel:   { title: 'Duels individuels', duration: 30, hl: false },
                    podium: { title: 'Podium & Remise des récompenses', duration: 0, hl: true },
                    pause:  { title: 'Pause / Restauration', duration: 30, hl: false },
                    info:   { title: '', duration: 0, hl: false }
                };
                const def = defaults[type] || defaults.info;
                let nextStart = '';
                for (let k = items.length - 1; k >= 0; k--) {
                    if (items[k].type !== 'section') {
                        nextStart = items[k].time_end || items[k].time_start || '';
                        break;
                    }
                }
                items.push({
                    id: uid('it'),
                    time_start: nextStart,
                    time_end: nextStart && def.duration > 0 ? addMinutes(nextStart, def.duration) : '',
                    duration: def.duration,
                    type: type,
                    heading_level: 2,
                    title: def.title,
                    subtitle: '',
                    categories: '',
                    note: '',
                    highlight: def.hl
                });
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-hl-item')) {
                const row = btn.closest('.pp-item-row');
                const dIdx = parseInt(row.dataset.dayIdx, 10);
                const pIdx = parseInt(row.dataset.depIdx, 10);
                const iIdx = parseInt(row.dataset.itemIdx, 10);
                state.days[dIdx].departs[pIdx].items[iIdx].highlight = !state.days[dIdx].departs[pIdx].items[iIdx].highlight;
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-dup-item')) {
                const row = btn.closest('.pp-item-row');
                const dIdx = parseInt(row.dataset.dayIdx, 10);
                const pIdx = parseInt(row.dataset.depIdx, 10);
                const iIdx = parseInt(row.dataset.itemIdx, 10);
                const clone = JSON.parse(JSON.stringify(state.days[dIdx].departs[pIdx].items[iIdx]));
                clone.id = uid('it');
                state.days[dIdx].departs[pIdx].items.splice(iIdx + 1, 0, clone);
                renderEditor();
                markDirty();
                return;
            }
            if (btn.classList.contains('js-del-item')) {
                const row = btn.closest('.pp-item-row');
                const dIdx = parseInt(row.dataset.dayIdx, 10);
                const pIdx = parseInt(row.dataset.depIdx, 10);
                const iIdx = parseInt(row.dataset.itemIdx, 10);
                state.days[dIdx].departs[pIdx].items.splice(iIdx, 1);
                renderEditor();
                markDirty();
                return;
            }
        });

        // Drag & drop for items (within and across departs)
        daysEl.addEventListener('dragstart', function (e) {
            const row = e.target.closest('.pp-item-row');
            if (!row) return;
            dragInfo = {
                dayIdx: parseInt(row.dataset.dayIdx, 10),
                depIdx: parseInt(row.dataset.depIdx, 10),
                itemIdx: parseInt(row.dataset.itemIdx, 10)
            };
            row.classList.add('pp-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });

        daysEl.addEventListener('dragend', function () {
            dragInfo = null;
            daysEl.querySelectorAll('.pp-dragging, .pp-drag-over').forEach(function (el) {
                el.classList.remove('pp-dragging', 'pp-drag-over');
            });
        });

        daysEl.addEventListener('dragover', function (e) {
            if (!dragInfo) return;
            const row = e.target.closest('.pp-item-row');
            const list = e.target.closest('.pp-depart-items');
            if (!row && !list) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            daysEl.querySelectorAll('.pp-drag-over').forEach(function (el) { el.classList.remove('pp-drag-over'); });
            if (row) row.classList.add('pp-drag-over');
        });

        daysEl.addEventListener('drop', function (e) {
            if (!dragInfo) return;
            const targetRow = e.target.closest('.pp-item-row');
            const targetList = e.target.closest('.pp-depart-items');
            if (!targetRow && !targetList) return;
            e.preventDefault();

            const srcList = state.days[dragInfo.dayIdx].departs[dragInfo.depIdx].items;
            const moved = srcList.splice(dragInfo.itemIdx, 1)[0];
            if (!moved) return;

            if (targetRow) {
                const td = parseInt(targetRow.dataset.dayIdx, 10);
                const tp = parseInt(targetRow.dataset.depIdx, 10);
                let ti = parseInt(targetRow.dataset.itemIdx, 10);
                if (td === dragInfo.dayIdx && tp === dragInfo.depIdx && dragInfo.itemIdx < ti) {
                    ti = Math.max(0, ti - 1);
                }
                state.days[td].departs[tp].items.splice(ti, 0, moved);
            } else if (targetList) {
                const td = parseInt(targetList.dataset.dayIdx, 10);
                const tp = parseInt(targetList.dataset.depIdx, 10);
                state.days[td].departs[tp].items.push(moved);
            }
            dragInfo = null;
            renderEditor();
            markDirty();
        });

        // Top toolbar buttons
        document.getElementById('btnSave').addEventListener('click', saveSchedule);
        document.getElementById('btnOpenPdf').addEventListener('click', function () { submitPdf('_blank', false); });
        document.getElementById('btnDownloadPdf').addEventListener('click', function () { submitPdf('_blank', true); });
        document.getElementById('btnImportNative').addEventListener('click', function () { importNative(false); });
        document.getElementById('btnMergeNative').addEventListener('click', function () { importNative(true); });
        document.getElementById('btnNewBlank').addEventListener('click', function () { createFromTemplate('blank'); });
        document.getElementById('btnNewClassic').addEventListener('click', function () { createFromTemplate('classic'); });

        document.getElementById('btnAddDay').addEventListener('click', function () {
            let nextDate = CONTEXT.date_from || new Date().toISOString().slice(0, 10);
            if (state.days.length > 0 && state.days[state.days.length - 1].date) {
                const parts = state.days[state.days.length - 1].date.split('-');
                if (parts.length === 3) {
                    const dt = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10) + 1, 12, 0, 0);
                    nextDate = dt.getFullYear() + '-' + String(dt.getMonth() + 1).padStart(2, '0') + '-' + String(dt.getDate()).padStart(2, '0');
                }
            }
            state.days.push({
                id: uid('day'),
                date: nextDate,
                label: formatDateFr(nextDate),
                note: '',
                page_break_before: false,
                departs: [{
                    id: uid('dep'),
                    name: 'Départ 1',
                    subtitle: '',
                    categories: '',
                    session_order: 0,
                    page_break_before: false,
                    items: []
                }]
            });
            renderEditor();
            markDirty();
        });

        document.getElementById('btnSortAll').addEventListener('click', function () {
            (state.days || []).forEach(function (d) {
                (d.departs || []).forEach(function (dep) { sortItems(dep.items); });
            });
            renderEditor();
            markDirty();
        });

        document.getElementById('btnExpandAll').addEventListener('click', function () {
            daysEl.querySelectorAll('.pp-day-card').forEach(function (c) {
                c.classList.remove('collapsed');
                const t = c.querySelector('.js-toggle-day');
                if (t) t.textContent = '▾';
            });
        });

        document.getElementById('btnCollapseAll').addEventListener('click', function () {
            daysEl.querySelectorAll('.pp-day-card').forEach(function (c) {
                c.classList.add('collapsed');
                const t = c.querySelector('.js-toggle-day');
                if (t) t.textContent = '▸';
            });
        });

        // Settings controls
        const settingIds = [
            'optScope', 'optScopeDay', 'optScopeDepart', 'optStyle', 'optOrientation',
            'optDensity', 'optColumns', 'optGroupBy', 'optTheme', 'optDocTitle',
            'optDocPhase', 'optFooterNote', 'optShowEndTime', 'optShowDuration',
            'optShowBadges', 'optShowCategories', 'optPageBreakDay', 'optPageBreakDepart',
            'optShowOffInProg', 'optOffInProgPos', 'optOffInProgGroup', 'optOffInProgCode', 'optOffInProgClub'
        ];
        settingIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', readSettingsFromUI);
            if (el.tagName === 'INPUT' && el.type === 'text') {
                el.addEventListener('input', readSettingsFromUI);
            }
        });

        // Main workspace tabs (Programme / Officiels)
        document.querySelectorAll('.pp-main-tab[data-pane]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.pp-main-tab').forEach(function (t) { t.classList.remove('active'); });
                tab.classList.add('active');
                activePane = tab.dataset.pane;
                document.getElementById('ppPaneProgramme').style.display = activePane === 'programme' ? '' : 'none';
                document.getElementById('ppPaneOfficials').style.display = activePane === 'officials' ? '' : 'none';
                if (activePane === 'officials') {
                    renderOfficialsEditor();
                    renderOfficialsPreview(true);
                } else {
                    renderPreview(true);
                }
            });
        });

        // Officials toolbar & buttons
        document.getElementById('btnImportOfficials').addEventListener('click', function () { importOfficials(false); });
        document.getElementById('btnMergeOfficials').addEventListener('click', function () { importOfficials(true); });
        document.getElementById('btnOpenOffPdf').addEventListener('click', function () { submitPdf('_blank', false, BOOT.pdfOfficialsUrl, ''); });
        document.getElementById('btnOpenJuryPdf').addEventListener('click', function () { submitPdf('_blank', false, BOOT.pdfOfficialsUrl, 'jury'); });
        document.getElementById('btnDownloadOffPdf').addEventListener('click', function () { submitPdf('_blank', true, BOOT.pdfOfficialsUrl, ''); });
        document.getElementById('btnAddOfficial').addEventListener('click', function () {
            const defType = OFFICIAL_TYPES[0] || { id: 1, label: 'Arbitre', group: 'judge' };
            state.officials.push({
                id: uid('off'),
                family_name: '',
                given_name: '',
                code: '',
                club: '',
                type_id: defType.id,
                type_label: defType.label,
                group_key: defType.group,
                all_departs: true,
                depart_ids: [],
                note: ''
            });
            renderOfficialsEditor();
            markDirty();
        });
        document.getElementById('btnOfficialsAllDep').addEventListener('click', function () {
            (state.officials || []).forEach(function (o) { o.all_departs = true; o.depart_ids = []; });
            renderOfficialsEditor();
            markDirty();
        });
        document.getElementById('btnSortOfficials').addEventListener('click', function () {
            state.officials = sortOfficialsArray(state.officials || []);
            renderOfficialsEditor();
            markDirty();
        });

        // Officials editor delegation
        const offEl = document.getElementById('ppOfficialsContainer');
        offEl.addEventListener('input', function (e) {
            const el = e.target;
            if (!el.classList.contains('js-off-field') || el.tagName === 'SELECT') return;
            const idx = parseInt(el.closest('.pp-off-card').dataset.offIdx, 10);
            state.officials[idx][el.dataset.field] = el.value;
            markDirty();
        });
        offEl.addEventListener('change', function (e) {
            const el = e.target;
            if (!el.classList.contains('js-off-field') || el.tagName !== 'SELECT') return;
            const card = el.closest('.pp-off-card');
            const idx = parseInt(card.dataset.offIdx, 10);
            const tid = parseInt(el.value, 10);
            const tInfo = OFFICIAL_TYPES.find(function (t) { return parseInt(t.id, 10) === tid; });
            state.officials[idx].type_id = tid;
            if (tInfo) {
                state.officials[idx].type_label = tInfo.label;
                state.officials[idx].group_key = tInfo.group;
                const grp = OFFICIAL_GROUPS[tInfo.group];
                if (grp) card.style.borderLeftColor = grp.color;
            }
            markDirty();
        });
        offEl.addEventListener('click', function (e) {
            const btn = e.target.closest('button');
            if (!btn) return;
            const card = btn.closest('.pp-off-card');
            if (!card) return;
            const idx = parseInt(card.dataset.offIdx, 10);
            const of = state.officials[idx];

            if (btn.classList.contains('js-off-dep')) {
                const did = btn.dataset.depId;
                if (did === '__ALL__') {
                    of.all_departs = true;
                    of.depart_ids = [];
                } else {
                    if (of.all_departs) {
                        of.all_departs = false;
                        of.depart_ids = [did];
                    } else {
                        const pos = (of.depart_ids || []).indexOf(did);
                        if (pos >= 0) of.depart_ids.splice(pos, 1);
                        else of.depart_ids.push(did);
                        if (!of.depart_ids.length) of.all_departs = true;
                    }
                }
                renderOfficialsEditor();
                markDirty();
            } else if (btn.classList.contains('js-dup-off')) {
                const clone = JSON.parse(JSON.stringify(of));
                clone.id = uid('off');
                state.officials.splice(idx + 1, 0, clone);
                renderOfficialsEditor();
                markDirty();
            } else if (btn.classList.contains('js-del-off')) {
                state.officials.splice(idx, 1);
                renderOfficialsEditor();
                markDirty();
            }
        });

        // Drag & drop for officials
        offEl.addEventListener('dragstart', function (e) {
            const card = e.target.closest('.pp-off-card');
            if (!card) return;
            dragOffIdx = parseInt(card.dataset.offIdx, 10);
            card.classList.add('pp-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        offEl.addEventListener('dragend', function () {
            dragOffIdx = null;
            offEl.querySelectorAll('.pp-dragging, .pp-drag-over').forEach(function (el) {
                el.classList.remove('pp-dragging', 'pp-drag-over');
            });
        });
        offEl.addEventListener('dragover', function (e) {
            if (dragOffIdx === null) return;
            const card = e.target.closest('.pp-off-card');
            if (!card) return;
            e.preventDefault();
            offEl.querySelectorAll('.pp-drag-over').forEach(function (el) { el.classList.remove('pp-drag-over'); });
            card.classList.add('pp-drag-over');
        });
        offEl.addEventListener('drop', function (e) {
            if (dragOffIdx === null) return;
            const card = e.target.closest('.pp-off-card');
            if (!card) return;
            e.preventDefault();
            let targetIdx = parseInt(card.dataset.offIdx, 10);
            const moved = state.officials.splice(dragOffIdx, 1)[0];
            if (dragOffIdx < targetIdx) targetIdx = Math.max(0, targetIdx - 1);
            state.officials.splice(targetIdx, 0, moved);
            dragOffIdx = null;
            renderOfficialsEditor();
            markDirty();
        });

        // Officials PDF settings controls
        const offSettingIds = [
            'optOffGroupBy', 'optOffScope', 'optOffScopeDepart', 'optOffOrientation',
            'optOffDensity', 'optOffColumns', 'optOffDocTitle', 'optOffDocPhase',
            'optOffFooterNote', 'optOffShowCode', 'optOffShowClub', 'optOffShowDeparts'
        ];
        offSettingIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', readOfficialsSettingsFromUI);
            if (el.tagName === 'INPUT' && el.type === 'text') {
                el.addEventListener('input', readOfficialsSettingsFromUI);
            }
        });

        // Officials preview tabs
        document.querySelectorAll('.pp-tab[data-off-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.pp-tab[data-off-tab]').forEach(function (t) { t.classList.remove('active'); });
                tab.classList.add('active');
                activeOffPreviewTab = tab.dataset.offTab;
                document.getElementById('ppOffPreviewHtml').style.display = activeOffPreviewTab === 'html' ? '' : 'none';
                document.getElementById('ppOffPreviewPdfWrap').style.display = activeOffPreviewTab === 'pdf' ? '' : 'none';
                renderOfficialsPreview(true);
            });
        });
        document.getElementById('btnRefreshOffPdf').addEventListener('click', refreshOfficialsPdfPreview);

        // Quick layout presets
        document.querySelectorAll('.pp-chip[data-preset]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const p = chip.dataset.preset;
                const s = state.settings;
                if (p === 'table_p') {
                    s.scope = 'all'; s.style = 'table'; s.orientation = 'P'; s.density = 'normal'; s.columns = 1; s.page_break_depart = false;
                } else if (p === 'table_l_2col') {
                    s.scope = 'all'; s.style = 'table'; s.orientation = 'L'; s.density = 'compact'; s.columns = 2; s.page_break_depart = false;
                } else if (p === 'timeline_v') {
                    s.scope = 'all'; s.style = 'timeline'; s.orientation = 'P'; s.density = 'normal'; s.columns = 1; s.page_break_depart = false;
                } else if (p === 'timeline_h') {
                    s.scope = 'all'; s.style = 'timeline'; s.orientation = 'L'; s.density = 'compact'; s.columns = 1; s.page_break_depart = false;
                } else if (p === 'by_depart') {
                    s.scope = 'depart_split'; s.style = 'table'; s.orientation = 'P'; s.density = 'normal'; s.columns = 1; s.group_by = 'depart';
                }
                bindSettingsToUI();
                markDirty();
            });
        });

        // Preview tabs (Programme)
        document.querySelectorAll('.pp-tab[data-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.pp-tab[data-tab]').forEach(function (t) { t.classList.remove('active'); });
                tab.classList.add('active');
                activePreviewTab = tab.dataset.tab;
                document.getElementById('ppPreviewHtml').style.display = activePreviewTab === 'html' ? '' : 'none';
                document.getElementById('ppPreviewPdfWrap').style.display = activePreviewTab === 'pdf' ? '' : 'none';
                renderPreview(true);
            });
        });

        document.getElementById('btnRefreshPdf').addEventListener('click', refreshPdfPreview);

        // Programme officials role filter pills & shortcuts
        const pillsWrap = document.getElementById('ppOffInProgTypePills');
        if (pillsWrap) {
            pillsWrap.addEventListener('click', function (e) {
                const btn = e.target.closest('.js-off-prog-type');
                if (!btn) return;
                const tid = parseInt(btn.dataset.typeId, 10);
                if (!Array.isArray(state.settings.officials_in_prog_types)) {
                    state.settings.officials_in_prog_types = DEFAULT_PROG_OFF_TYPES.slice();
                }
                const arr = state.settings.officials_in_prog_types;
                const pos = arr.indexOf(tid);
                if (pos >= 0) arr.splice(pos, 1);
                else arr.push(tid);
                renderOffInProgTypePills();
                markDirty();
            });
        }
        const btnDef = document.getElementById('btnOffProgDef');
        if (btnDef) {
            btnDef.addEventListener('click', function () {
                state.settings.officials_in_prog_types = DEFAULT_PROG_OFF_TYPES.slice();
                renderOffInProgTypePills();
                markDirty();
            });
        }
        const btnAll = document.getElementById('btnOffProgAll');
        if (btnAll) {
            btnAll.addEventListener('click', function () {
                state.settings.officials_in_prog_types = OFFICIAL_TYPES.map(function (t) { return parseInt(t.id, 10); });
                renderOffInProgTypePills();
                markDirty();
            });
        }
        const btnNone = document.getElementById('btnOffProgNone');
        if (btnNone) {
            btnNone.addEventListener('click', function () {
                state.settings.officials_in_prog_types = [];
                renderOffInProgTypePills();
                markDirty();
            });
        }

        // Collapsible settings cards (to keep Preview always visible)
        document.querySelectorAll('.js-toggle-card').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const card = document.getElementById(btn.dataset.target);
                if (!card) return;
                const collapsed = card.classList.toggle('is-collapsed');
                btn.textContent = collapsed ? '▸ Déplier' : '▾ Replier';
            });
        });

        // Warn before leaving if dirty
        window.addEventListener('beforeunload', function (e) {
            if (isDirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    function sortItems(items) {
        if (!Array.isArray(items)) return;
        const typeOrd = { greffe: 1, qualif: 2, duel: 3, warmup: 4, pause: 5, info: 6, podium: 7 };
        const pinned = {};
        const regular = [];
        items.forEach(function (it, idx) {
            if (it.type === 'section') pinned[idx] = it;
            else regular.push(it);
        });
        regular.sort(function (a, b) {
            const ta = timeToMin(a.time_start), tb = timeToMin(b.time_start);
            if (ta !== tb) {
                if (ta < 0) return 1;
                if (tb < 0) return -1;
                return ta - tb;
            }
            return (typeOrd[a.type] || 9) - (typeOrd[b.type] || 9);
        });
        let rIdx = 0;
        for (let i = 0; i < items.length; i++) {
            items[i] = pinned[i] ? pinned[i] : regular[rIdx++];
        }
    }

    // Init
    bindSettingsToUI();
    renderEditor();
    renderOfficialsEditor();
    attachEvents();
})();
