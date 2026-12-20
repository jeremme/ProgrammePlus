(function () {
    'use strict';

    const BOOT = window.PP_BOOTSTRAP || {};
    const ITEM_TYPES = BOOT.itemTypes || {};
    const THEMES = BOOT.themes || {};
    const CONTEXT = BOOT.context || {};

    let state = JSON.parse(JSON.stringify(BOOT.data || { settings: {}, days: [] }));
    let isDirty = !BOOT.hasSaved;
    let activePreviewTab = 'html';
    let dragInfo = null;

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
        renderPreview();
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
                            const prev = iIdx > 0 ? dep.items[iIdx - 1] : null;
                            const next = iIdx < dep.items.length - 1 ? dep.items[iIdx + 1] : null;
                            const samePrev = !!(prev && it.time_start && prev.time_start === it.time_start && (prev.time_end || '') === (it.time_end || ''));
                            const sameNext = !!(next && it.time_start && next.time_start === it.time_start && (next.time_end || '') === (it.time_end || ''));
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
        let typeOpts = '';
        Object.keys(ITEM_TYPES).forEach(function (k) {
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

    function renderPreview() {
        if (activePreviewTab === 'pdf') {
            refreshPdfPreview();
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

        sections.forEach(function (sec) {
            html += '<div class="pp-pv-day" style="background:' + theme.primary + '">' + esc(sec.day.label || sec.day.date) + '</div>';
            const useTwoCols = (s.columns === 2 && sec.blocks.length > 1);
            html += '<div class="' + (useTwoCols ? 'pp-pv-cols-2' : '') + '">';

            sec.blocks.forEach(function (blk) {
                html += '<div>';
                if (blk.name) {
                    html += '<div class="pp-pv-dep-head" style="background:' + theme.soft + ';border-left-color:' + theme.primary + '">';
                    html += '  <div class="pp-pv-dep-name" style="color:' + theme.primary + '">' + esc(blk.name) + (blk.subtitle ? ' <span style="font-weight:400;color:#475569">— ' + esc(blk.subtitle) + '</span>' : '') + '</div>';
                    if (s.show_categories && blk.categories) {
                        html += '  <div class="pp-pv-dep-cats"><strong>Catégories :</strong> ' + esc(blk.categories) + '</div>';
                    }
                    html += '</div>';
                }

                const slots = groupSimultaneousItems(blk.items || []);

                if (s.style === 'timeline' && s.orientation === 'L' && s.columns === 1) {
                    // Timeline horizontale (créneaux parallèles regroupés dans une même carte)
                    html += '<div class="pp-pv-tl-h">';
                    slots.forEach(function (slot) {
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
                    html += '</div>';
                } else if (s.style === 'timeline') {
                    // Timeline verticale
                    html += '<div class="pp-pv-tl-v" style="border-left-color:' + theme.border + '">';
                    slots.forEach(function (slot) {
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
                    html += '</div>';
                } else {
                    // Tableau structuré (créneau horaire unifié pour les activités en parallèle)
                    html += '<table class="pp-pv-table">';
                    html += '<thead><tr><th style="width:86px">Horaire</th>';
                    if (s.show_duration) html += '<th style="width:52px">Durée</th>';
                    html += '<th>Activité &amp; Détails</th></tr></thead><tbody>';
                    slots.forEach(function (slot) {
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

        if (s.footer_note) {
            html += '<div class="pp-pv-foot">' + esc(s.footer_note) + '</div>';
        }
        wrap.innerHTML = html;
    }

    function groupSimultaneousItems(items) {
        const slots = [];
        (items || []).forEach(function (it) {
            const s = String(it.time_start || '').trim();
            const e = String(it.time_end || '').trim();
            const dur = parseInt(it.duration, 10) || 0;
            const last = slots.length ? slots[slots.length - 1] : null;
            if (last && s !== '' && last.time_start === s && last.time_end === e) {
                last.items.push(it);
                if (dur > last.duration) last.duration = dur;
            } else {
                slots.push({ time_start: s, time_end: e, duration: dur, items: [it] });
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

    function submitPdf(targetName, download) {
        const form = document.getElementById('ppPdfPostForm');
        document.getElementById('ppPdfPayload').value = JSON.stringify(state);
        document.getElementById('ppPdfDownload').value = download ? '1' : '0';
        form.target = targetName;
        form.submit();
    }

    function refreshPdfPreview() {
        const iframe = document.getElementById('ppPdfFrame');
        if (!iframe) return;
        iframe.name = 'ppPdfFrameName';
        submitPdf('ppPdfFrameName', false);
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
        } catch (err) {
            setStatus('Erreur : ' + err.message, 'dirty');
            alert('Impossible d’enregistrer : ' + err.message);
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
            const resp = await apiCall('import_native', {
                duel_mode: duelMode,
                include_warmups: includeWarmups,
                settings: state.settings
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
                state.days[dIdx].departs[pIdx].items[iIdx][el.dataset.field] = el.value;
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
                const items = state.days[dIdx].departs[pIdx].items;
                let nextStart = '';
                if (items.length > 0) {
                    const last = items[items.length - 1];
                    nextStart = last.time_end || last.time_start || '';
                }
                items.push({
                    id: uid('it'),
                    time_start: nextStart,
                    time_end: nextStart && def.duration > 0 ? addMinutes(nextStart, def.duration) : '',
                    duration: def.duration,
                    type: type,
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
            'optShowBadges', 'optShowCategories', 'optPageBreakDay', 'optPageBreakDepart'
        ];
        settingIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', readSettingsFromUI);
            if (el.tagName === 'INPUT' && el.type === 'text') {
                el.addEventListener('input', readSettingsFromUI);
            }
        });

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

        // Preview tabs
        document.querySelectorAll('.pp-tab[data-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.pp-tab').forEach(function (t) { t.classList.remove('active'); });
                tab.classList.add('active');
                activePreviewTab = tab.dataset.tab;
                document.getElementById('ppPreviewHtml').style.display = activePreviewTab === 'html' ? '' : 'none';
                document.getElementById('ppPreviewPdfWrap').style.display = activePreviewTab === 'pdf' ? '' : 'none';
                renderPreview();
            });
        });

        document.getElementById('btnRefreshPdf').addEventListener('click', refreshPdfPreview);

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
        items.sort(function (a, b) {
            const ta = timeToMin(a.time_start), tb = timeToMin(b.time_start);
            if (ta !== tb) {
                if (ta < 0) return 1;
                if (tb < 0) return -1;
                return ta - tb;
            }
            return (typeOrd[a.type] || 9) - (typeOrd[b.type] || 9);
        });
    }

    // Init
    bindSettingsToUI();
    renderEditor();
    attachEvents();
})();
