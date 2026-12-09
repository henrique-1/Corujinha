import DOMPurify from 'dompurify';

/**
 * mission-group-workspace.js
 * Sincronização colaborativa em tempo real dentro do grupo criador via Laravel Reverb e autosave granular.
 */

export function initMissionGroupWorkspace() {
    const config = window.__MISSION_GROUP_WORKSPACE__;
    if (!config || !config.groupUuid || !window.Echo) {
        return;
    }

    const clientId = (window.crypto?.randomUUID ? window.crypto.randomUUID() : `${Date.now()}-${Math.random()}`).slice(0, 64);
    const statusEl = document.getElementById('collab-sync-status');
    const membersEl = document.getElementById('group-members-list');
    const titleInput = document.getElementById('challenge_title');
    const form = document.getElementById('mission-cards-form');
    const collabArea = document.getElementById('workspace-collab-area');
    const cursorsLayer = document.getElementById('collab-cursors-layer');
    const focusTimers = new Map();
    const debounceTimers = new Map();
    const cursorElements = new Map();
    const cursorTimers = new Map();

    const CURSOR_COLORS = ['#6d28d9', '#db2777', '#0284c7', '#059669', '#d97706'];
    const colorForClient = (id) => {
        let hash = 0;
        for (let i = 0; i < String(id).length; i++) {
            hash = (hash * 31 + String(id).charCodeAt(i)) >>> 0;
        }
        return CURSOR_COLORS[hash % CURSOR_COLORS.length];
    };

    const renderRemoteCursor = (remoteClientId, actorName, cursorData) => {
        if (!cursorsLayer || !remoteClientId || !cursorData) return;
        const x = Math.min(98, Math.max(0, Number(cursorData.x_pct ?? 0)));
        const y = Math.min(98, Math.max(0, Number(cursorData.y_pct ?? 0)));
        const color = colorForClient(remoteClientId);
        const labelText = cursorData.field_hint
            ? `${actorName || 'Colega'} · ${cursorData.field_hint}`
            : (actorName || 'Colega');

        let el = cursorElements.get(remoteClientId);
        if (!el) {
            el = document.createElement('div');
            el.className = 'absolute pointer-events-none transition-all duration-150 ease-linear flex items-start gap-1';
            el.innerHTML = `
                <svg width="18" height="18" viewBox="0 0 24 24" fill="${color}" stroke="white" stroke-width="2" class="drop-shadow-sm shrink-0">
                    <path d="M4 4l7.07 17 2.51-7.39L21 11.07z"/>
                </svg>
                <span data-cursor-label class="px-2 py-0.5 rounded-full text-[10px] font-bold text-white shadow-sm whitespace-nowrap" style="background:${color}"></span>
            `;
            cursorsLayer.appendChild(el);
            cursorElements.set(remoteClientId, el);
        }

        el.style.left = `${x}%`;
        el.style.top = `${y}%`;
        const labelEl = el.querySelector('[data-cursor-label]');
        if (labelEl) labelEl.textContent = labelText;

        if (cursorTimers.has(remoteClientId)) {
            clearTimeout(cursorTimers.get(remoteClientId));
        }
        cursorTimers.set(remoteClientId, setTimeout(() => {
            el.remove();
            cursorElements.delete(remoteClientId);
            cursorTimers.delete(remoteClientId);
        }, 4000));
    };

    if (collabArea && config.endpoints?.cursor) {
        let lastSentAt = 0;
        let lastX = -1;
        let lastY = -1;

        collabArea.addEventListener('mousemove', (e) => {
            const now = Date.now();
            if (now - lastSentAt < 130) return;

            const rect = collabArea.getBoundingClientRect();
            if (!rect.width || !rect.height) return;

            const xPct = Math.min(100, Math.max(0, ((e.clientX - rect.left) / rect.width) * 100));
            const yPct = Math.min(100, Math.max(0, ((e.clientY - rect.top) / rect.height) * 100));

            if (Math.abs(xPct - lastX) < 0.8 && Math.abs(yPct - lastY) < 0.8) {
                return;
            }

            lastSentAt = now;
            lastX = xPct;
            lastY = yPct;

            const target = e.target.closest('[data-focus-target]');
            let fieldHint = null;
            if (target) {
                if (target.dataset.focusTarget === 'title') {
                    fieldHint = 'Título do Desafio';
                } else if (target.hasAttribute('data-card-item')) {
                    fieldHint = target.querySelector('[data-card-label]')?.textContent?.trim() || null;
                } else {
                    fieldHint = 'Cartão de Desafio';
                }
            }

            fetch(config.endpoints.cursor, {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify({ x_pct: xPct, y_pct: yPct, field_hint: fieldHint }),
            }).catch(() => {});
        });
    }

    const setStatus = (text) => {
        if (statusEl) {
            statusEl.textContent = text;
        }
    };

    const jsonHeaders = () => ({
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': config.csrfToken || '',
        'X-Mission-Client-Id': clientId,
    });

    const debounce = (key, fn, delay = 500) => {
        if (debounceTimers.has(key)) {
            clearTimeout(debounceTimers.get(key));
        }
        debounceTimers.set(key, setTimeout(fn, delay));
    };

    // Soft-lock visual por cartão
    const applyFocusState = (targetKey, actorName, active) => {
        if (!targetKey) return;
        const container = document.querySelector(`[data-focus-target="${targetKey}"]`);
        if (!container) return;

        const badge = container.querySelector('[data-focus-badge]');
        if (focusTimers.has(targetKey)) {
            clearTimeout(focusTimers.get(targetKey));
            focusTimers.delete(targetKey);
        }

        if (active && actorName) {
            if (badge) {
                badge.textContent = `${actorName} está editando...`;
                badge.classList.remove('hidden');
            }
            container.classList.add('ring-2', 'ring-amber-300');
            container.querySelectorAll('input, textarea, select, button').forEach((el) => {
                if (!el.hasAttribute('data-remove-card')) {
                    el.dataset.softLocked = '1';
                    el.disabled = true;
                }
            });

            focusTimers.set(targetKey, setTimeout(() => {
                applyFocusState(targetKey, null, false);
            }, 15000));
        } else {
            if (badge) {
                badge.textContent = '';
                badge.classList.add('hidden');
            }
            container.classList.remove('ring-2', 'ring-amber-300');
            container.querySelectorAll('[data-soft-locked="1"]').forEach((el) => {
                delete el.dataset.softLocked;
                el.disabled = false;
            });
        }
    };

    const sendFocus = (targetKey, active) => {
        if (!config.endpoints?.focus || !targetKey) return;
        fetch(config.endpoints.focus, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ target_key: targetKey, active }),
        }).catch(() => {});
    };

    // Coleta payload de um cartão específico no DOM
    const collectCardPayload = (cardEl) => {
        const uuid = cardEl.dataset.cardUuid;
        if (!uuid) return null;

        const isChallenge = !cardEl.hasAttribute('data-card-item');
        if (isChallenge) {
            const title = cardEl.querySelector('input[name="challenge[title]"]')?.value || '';
            const content = document.getElementById('challenge-content-input')?.value || '';
            const columns = Array.from(cardEl.querySelectorAll('[data-challenge-column]')).map((col) => ({
                title: col.querySelector('input')?.value || '',
                body: col.querySelector('textarea')?.value || '',
            }));
            const tables = Array.from(cardEl.querySelectorAll('[data-challenge-table]')).map((tbl) => ({
                caption: tbl.querySelector('input[name*="[caption]"]')?.value || '',
                rows: Array.from(tbl.querySelectorAll('tr')).map((tr) =>
                    Array.from(tr.querySelectorAll('input')).map((inp) => inp.value || '')
                ),
            }));

            return { title, content, columns, tables };
        }

        const type = cardEl.dataset.cardItem;
        const title = cardEl.querySelector('input[name*="[title]"]')?.value || '';
        const content = cardEl.querySelector('textarea[name*="[content]"]')?.value || '';

        if (type === 'clues') {
            const cardMode = cardEl.querySelector('[data-clue-mode-select]')?.value || 'text';
            const allowMultiple = Boolean(cardEl.querySelector('input[name*="[allow_multiple]"]')?.checked);
            const options = Array.from(cardEl.querySelectorAll('[data-clue-option-row] input')).map((i) => i.value || '');
            const items = Array.from(cardEl.querySelectorAll('[data-clue-item-row] input')).map((i) => i.value || '');

            return { title, content, card_mode: cardMode, allow_multiple: allowMultiple, options, items };
        }

        return { title, content };
    };

    const saveCardNow = async (cardEl) => {
        const uuid = cardEl?.dataset?.cardUuid;
        if (!uuid || !config.endpoints?.updateCardBase) return;
        const payload = collectCardPayload(cardEl);
        if (!payload) return;

        setStatus('Salvando alterações...');
        try {
            const res = await fetch(`${config.endpoints.updateCardBase}/${uuid}`, {
                method: 'PATCH',
                headers: jsonHeaders(),
                body: JSON.stringify(payload),
            });
            if (res.ok) {
                setStatus('Todas as alterações salvas');
            }
        } catch {
            setStatus('Erro ao salvar automaticamente');
        }
    };

    // Alternador Editar Cartões <-> Pré-visualização Instantânea
    const editTabBtn = document.getElementById('tab-edit-mission');
    const previewTabBtn = document.getElementById('tab-preview-mission');
    const previewPanel = document.getElementById('mission-live-preview-panel');

    const renderLivePreview = () => {
        if (!previewPanel || !form) return;
        const gameTitle = titleInput?.value?.trim() || 'Desafio sem título';
        const challengeCardEl = form.querySelector('[data-card-uuid]:not([data-card-item])');
        const challengePayload = challengeCardEl ? collectCardPayload(challengeCardEl) : null;
        const clueEls = Array.from(form.querySelectorAll('[data-card-item="clues"]'));
        const solutionEls = Array.from(form.querySelectorAll('[data-card-item="solutions"]'));

        const columnsHtml = (challengePayload?.columns || [])
            .filter((c) => c.title || c.body)
            .map((c) => `
                <div class="rounded-2xl bg-royal-purple-50/80 border border-royal-purple-200/70 p-4 space-y-1">
                    ${c.title ? `<strong class="block text-sm font-bold text-royal-purple-900">${escapeHtml(c.title)}</strong>` : ''}
                    ${c.body ? `<p class="text-sm text-cloud-burst-900 whitespace-pre-line">${escapeHtml(c.body)}</p>` : ''}
                </div>
            `).join('');

        const tablesHtml = (challengePayload?.tables || [])
            .filter((t) => Array.isArray(t.rows) && t.rows.length > 0)
            .map((t) => `
                <div class="overflow-x-auto rounded-xl border border-royal-purple-200">
                    <table class="w-full text-sm text-center border-collapse bg-white">
                        ${t.caption ? `<caption class="text-xs font-bold text-cloud-burst-700 py-2 bg-magnolia-50 border-b border-royal-purple-200">${escapeHtml(t.caption)}</caption>` : ''}
                        ${t.rows.map((row, rIdx) => `
                            <tr class="${rIdx === 0 ? 'bg-royal-purple-50 font-bold text-royal-purple-950' : 'border-t border-royal-purple-100'}">
                                ${row.map((cell) => rIdx === 0
                                    ? `<th class="px-3 py-2 border-r last:border-r-0 border-royal-purple-200">${escapeHtml(cell)}</th>`
                                    : `<td class="px-3 py-2 border-r last:border-r-0 border-royal-purple-100">${escapeHtml(cell)}</td>`
                                ).join('')}
                            </tr>
                        `).join('')}
                    </table>
                </div>
            `).join('');

        const cluesHtml = clueEls.map((el, idx) => {
            const p = collectCardPayload(el);
            let interactiveHtml = '';
            if (p?.card_mode === 'choice' && p.options?.length) {
                const inputType = p.allow_multiple ? 'checkbox' : 'radio';
                interactiveHtml = `<div class="space-y-2 pt-1">${p.options.filter(Boolean).map((opt) => `
                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-royal-purple-200">
                        <input type="${inputType}" name="preview_clue_${idx}" class="mt-0.5 text-royal-purple-800">
                        <span class="text-sm text-cloud-burst-950">${escapeHtml(opt)}</span>
                    </label>
                `).join('')}</div>`;
            } else if (p?.card_mode === 'ordering' && p.items?.length) {
                const shuffled = [...p.items.filter(Boolean)].sort(() => Math.random() - 0.5);
                interactiveHtml = `<div class="space-y-2 pt-1"><p class="text-[11px] font-bold text-royal-purple-800 uppercase">Prévia embaralhada para ordenação:</p><ol class="space-y-1.5">${shuffled.map((item) => `
                    <li class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-white border border-royal-purple-200 text-sm">${escapeHtml(item)}<span class="text-xs text-royal-purple-700 font-bold">↑ ↓</span></li>
                `).join('')}</ol></div>`;
            }
            return `
                <div class="p-4 rounded-2xl bg-magnolia-50 border border-royal-purple-200/70 space-y-2">
                    <h3 class="text-sm font-bold font-heading text-royal-purple-900">${escapeHtml(p?.title || `Pista #${idx + 1}`)}</h3>
                    <p class="text-sm text-cloud-burst-900 whitespace-pre-line">${escapeHtml(p?.content || '')}</p>
                    ${interactiveHtml}
                </div>
            `;
        }).join('');

        const solutionsHtml = solutionEls.map((el, idx) => {
            const p = collectCardPayload(el);
            return `
                <div class="p-4 rounded-2xl bg-white border border-emerald-200 space-y-1">
                    <h3 class="text-sm font-bold font-heading text-emerald-950">${escapeHtml(p?.title || `Solução #${idx + 1}`)}</h3>
                    <p class="text-sm text-cloud-burst-900 whitespace-pre-line">${escapeHtml(p?.content || '')}</p>
                </div>
            `;
        }).join('');

        previewPanel.innerHTML = `
            <div class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-royal-purple-100 text-royal-purple-900">Cartão de Desafio</span>
                    <span class="text-xs font-bold text-cloud-burst-700">${escapeHtml(gameTitle)}</span>
                </div>
                ${challengePayload?.title ? `<h3 class="text-base font-bold font-heading text-cloud-burst-950">${escapeHtml(challengePayload.title)}</h3>` : ''}
                <div class="rich-text-content prose prose-sm max-w-none text-cloud-burst-900">${challengePayload?.content ? DOMPurify.sanitize(challengePayload.content) : '<p class="text-cloud-burst-500 italic">Nenhum texto informado ainda.</p>'}</div>
                ${columnsHtml ? `<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">${columnsHtml}</div>` : ''}
                ${tablesHtml ? `<div class="space-y-3 pt-1">${tablesHtml}</div>` : ''}
            </div>
            <div class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-sky-blue-100 text-sky-blue-950">Cartões de Pista (${clueEls.length})</span>
                <div class="space-y-3">${cluesHtml}</div>
            </div>
            <details class="bg-emerald-50 rounded-3xl p-6 border-2 border-emerald-300 shadow-xs">
                <summary class="cursor-pointer font-bold text-sm text-emerald-950">Ver Cartas de Solução (${solutionEls.length}) — ocultas até o envio para quem jogar</summary>
                <div class="space-y-3 mt-4">${solutionsHtml}</div>
            </details>
        `;
    };

    if (editTabBtn && previewTabBtn && previewPanel && form) {
        const setTab = (mode) => {
            const isPreview = mode === 'preview';
            editTabBtn.setAttribute('aria-selected', String(!isPreview));
            previewTabBtn.setAttribute('aria-selected', String(isPreview));
            editTabBtn.classList.toggle('bg-royal-purple-800', !isPreview);
            editTabBtn.classList.toggle('text-white', !isPreview);
            editTabBtn.classList.toggle('text-cloud-burst-800', isPreview);
            previewTabBtn.classList.toggle('bg-royal-purple-800', isPreview);
            previewTabBtn.classList.toggle('text-white', isPreview);
            previewTabBtn.classList.toggle('text-cloud-burst-800', !isPreview);

            form.classList.toggle('hidden', isPreview);
            previewPanel.classList.toggle('hidden', !isPreview);
            if (isPreview) renderLivePreview();
        };

        editTabBtn.addEventListener('click', () => setTab('edit'));
        previewTabBtn.addEventListener('click', () => setTab('preview'));

        // Atualiza a pré-visualização ao vivo se estiver aberta quando um colega editar
        window.__REFRESH_MISSION_LIVE_PREVIEW__ = () => {
            if (!previewPanel.classList.contains('hidden')) {
                renderLivePreview();
            }
        };
    }

    // Seleção de Tema em tempo real (antes de confirmar)
    const themeRadios = document.querySelectorAll('input[name="mission_theme_uuid"]');
    if (themeRadios.length > 0 && config.endpoints?.selection) {
        themeRadios.forEach((radio) => {
            radio.addEventListener('change', () => {
                if (!radio.checked) return;
                document.querySelectorAll('[data-theme-selected-by]').forEach((badge) => {
                    badge.classList.add('hidden');
                    badge.textContent = '';
                });
                fetch(config.endpoints.selection, {
                    method: 'POST',
                    headers: jsonHeaders(),
                    body: JSON.stringify({ selection_type: 'theme', value: radio.value }),
                }).catch(() => {});
            });
        });
    }

    // Listeners de autosave e foco no formulário
    if (form && config.endpoints) {
        titleInput?.addEventListener('input', () => {
            setStatus('Salvando título...');
            debounce('title', async () => {
                try {
                    const res = await fetch(config.endpoints.updateTitle, {
                        method: 'PATCH',
                        headers: jsonHeaders(),
                        body: JSON.stringify({ challenge_title: titleInput.value }),
                    });
                    if (res.ok) setStatus('Todas as alterações salvas');
                } catch {
                    setStatus('Erro ao salvar título');
                }
            });
        });

        form.addEventListener('focusin', (e) => {
            const target = e.target.closest('[data-focus-target]');
            if (target) sendFocus(target.dataset.focusTarget, true);
        });

        form.addEventListener('focusout', (e) => {
            const target = e.target.closest('[data-focus-target]');
            if (target && !target.contains(e.relatedTarget)) {
                sendFocus(target.dataset.focusTarget, false);
            }
        });

        form.addEventListener('input', (e) => {
            const cardEl = e.target.closest('[data-card-uuid]');
            if (!cardEl) return;
            const uuid = cardEl.dataset.cardUuid;
            debounce(`card-${uuid}`, () => saveCardNow(cardEl));
        });

        form.addEventListener('change', (e) => {
            const cardEl = e.target.closest('[data-card-uuid]');
            if (!cardEl || e.target.type === 'file') return;
            const uuid = cardEl.dataset.cardUuid;
            debounce(`card-${uuid}`, () => saveCardNow(cardEl), 150);
        });

        // Intercepta botões de adicionar/remover cartão em modo captura para sincronizar via API
        document.querySelectorAll('[data-add-card]').forEach((btn) => {
            btn.addEventListener('click', async (e) => {
                e.stopImmediatePropagation();
                const type = btn.dataset.addCard === 'clues' ? 'clue' : 'solution';
                setStatus('Adicionando cartão...');
                try {
                    const res = await fetch(config.endpoints.storeCard, {
                        method: 'POST',
                        headers: jsonHeaders(),
                        body: JSON.stringify({ type }),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        if (data.card) {
                            insertCardFromPayload(data.card);
                            setStatus('Cartão adicionado');
                        }
                    }
                } catch {
                    setStatus('Erro ao adicionar cartão');
                }
            }, true);
        });

        form.addEventListener('click', async (e) => {
            const removeBtn = e.target.closest('[data-remove-card]');
            if (!removeBtn) return;
            e.stopImmediatePropagation();
            const cardEl = removeBtn.closest('[data-card-uuid]');
            const uuid = cardEl?.dataset?.cardUuid;
            if (!uuid) return;

            setStatus('Removendo cartão...');
            try {
                const res = await fetch(`${config.endpoints.destroyCardBase}/${uuid}`, {
                    method: 'DELETE',
                    headers: jsonHeaders(),
                });
                if (res.ok) {
                    cardEl.remove();
                    reindexAllCards();
                    setStatus('Cartão removido');
                }
            } catch {
                setStatus('Erro ao remover cartão');
            }
        }, true);
    }

    const reindexAllCards = () => {
        ['clues', 'solutions'].forEach((type) => {
            const container = document.getElementById(`${type}-container`);
            if (!container) return;
            const prefix = type === 'clues' ? 'Pista' : 'Carta de Solução';
            const items = container.querySelectorAll(`[data-card-item="${type}"]`);
            items.forEach((item, idx) => {
                const label = item.querySelector('[data-card-label]');
                if (label) label.textContent = `${prefix} #${idx + 1}`;
                item.querySelectorAll('input, textarea, select').forEach((el) => {
                    const name = el.getAttribute('name');
                    if (name) el.setAttribute('name', name.replace(new RegExp(`${type}\\[\\d+\\]`), `${type}[${idx}]`));
                });
                const removeBtn = item.querySelector('[data-remove-card]');
                if (removeBtn) removeBtn.classList.toggle('hidden', items.length <= 1);
            });
        });
    };

    const insertCardFromPayload = (card) => {
        if (!card?.uuid || document.querySelector(`[data-card-uuid="${card.uuid}"]`)) {
            return;
        }
        const typeKey = card.type === 'clue' ? 'clues' : 'solutions';
        const container = document.getElementById(`${typeKey}-container`);
        if (!container) return;

        const idx = container.querySelectorAll(`[data-card-item="${typeKey}"]`).length;
        const div = document.createElement('div');
        div.setAttribute('data-card-item', typeKey);
        div.setAttribute('data-card-uuid', card.uuid);
        div.setAttribute('data-focus-target', `card-${card.uuid}`);

        if (typeKey === 'clues') {
            div.className = 'p-4 rounded-2xl border border-royal-purple-200 bg-magnolia-50/50 space-y-3';
            div.innerHTML = `
                <input type="hidden" name="clues[${idx}][uuid]" value="${card.uuid}">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-royal-purple-900" data-card-label>Pista #${idx + 1}</span>
                        <span data-focus-badge class="hidden text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <select name="clues[${idx}][card_mode]" data-clue-mode-select class="px-2.5 py-1 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white text-royal-purple-900 focus:outline-none">
                            <option value="text" selected>Texto / Pista simples</option>
                            <option value="choice">Alternativas</option>
                            <option value="ordering">Ordenação</option>
                        </select>
                        <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                    </div>
                </div>
                <input type="text" name="clues[${idx}][title]" value="${escapeHtml(card.title || '')}" placeholder="Título da pista" class="w-full px-3.5 py-2 text-sm border border-royal-purple-200 rounded-xl bg-white focus:outline-none">
                <textarea name="clues[${idx}][content]" rows="3" required placeholder="Conteúdo ou comando da pista..." class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:outline-none">${escapeHtml(stripTags(card.content || ''))}</textarea>
                <div data-clue-panel="choice" class="hidden p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-royal-purple-900">Alternativas</span>
                        <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-cloud-burst-800">
                            <input type="checkbox" name="clues[${idx}][allow_multiple]" value="1">
                            <span>Permitir marcar mais de uma</span>
                        </label>
                    </div>
                    <div data-clue-options-list class="space-y-2">
                        <div class="flex items-center gap-2" data-clue-option-row>
                            <input type="text" name="clues[${idx}][options][]" placeholder="Texto da alternativa" class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                            <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                        </div>
                    </div>
                    <button type="button" data-add-clue-option class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Alternativa</button>
                </div>
                <div data-clue-panel="ordering" class="hidden p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                    <div>
                        <span class="text-xs font-bold text-royal-purple-900">Itens para Ordenação</span>
                        <p class="text-[11px] text-cloud-burst-600">Cadastrem os itens na ordem correta; para quem for jogar eles aparecerão embaralhados.</p>
                    </div>
                    <div data-clue-items-list class="space-y-2">
                        <div class="flex items-center gap-2" data-clue-item-row>
                            <input type="text" name="clues[${idx}][items][]" placeholder="Item da sequência..." class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                            <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                        </div>
                    </div>
                    <button type="button" data-add-clue-order-item class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Item</button>
                </div>
            `;
        } else {
            div.className = 'p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 space-y-3';
            div.innerHTML = `
                <input type="hidden" name="solutions[${idx}][uuid]" value="${card.uuid}">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-emerald-900" data-card-label>Carta de Solução #${idx + 1}</span>
                        <span data-focus-badge class="hidden text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                    </div>
                    <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                </div>
                <input type="text" name="solutions[${idx}][title]" value="${escapeHtml(card.title || '')}" placeholder="Título (opcional)" class="w-full px-3.5 py-2 text-sm border border-emerald-200 rounded-xl bg-white focus:outline-none">
                <textarea name="solutions[${idx}][content]" rows="3" required placeholder="Conteúdo..." class="w-full px-3.5 py-2.5 text-sm border border-emerald-200 rounded-xl bg-white focus:outline-none">${escapeHtml(stripTags(card.content || ''))}</textarea>
            `;
        }

        container.appendChild(div);
        reindexAllCards();
    };

    const updateCardFromPayload = (card) => {
        const cardEl = document.querySelector(`[data-card-uuid="${card.uuid}"]`);
        if (!cardEl) return;

        if (card.type === 'challenge') {
            const titleField = cardEl.querySelector('input[name="challenge[title]"]');
            if (titleField && document.activeElement !== titleField) {
                titleField.value = card.title || '';
            }
            const hiddenTextarea = document.getElementById('challenge-content-input');
            const tiptap = window.__CHALLENGE_TIPTAP_EDITOR__;
            if (tiptap && !tiptap.isFocused) {
                tiptap.commands.setContent(card.content || '', false);
            }
            if (hiddenTextarea) {
                hiddenTextarea.value = card.content || '';
            }
            return;
        }

        const titleField = cardEl.querySelector('input[name*="[title]"]');
        if (titleField && document.activeElement !== titleField) {
            titleField.value = card.title || '';
        }
        const contentField = cardEl.querySelector('textarea[name*="[content]"]');
        if (contentField && document.activeElement !== contentField) {
            contentField.value = stripTags(card.content || '');
        }
        const modeSelect = cardEl.querySelector('[data-clue-mode-select]');
        if (modeSelect && card.card_mode && document.activeElement !== modeSelect) {
            modeSelect.value = card.card_mode;
            cardEl.querySelectorAll('[data-clue-panel]').forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.cluePanel !== card.card_mode);
            });
        }
        const allowMultipleBox = cardEl.querySelector('input[name*="[allow_multiple]"]');
        if (allowMultipleBox && card.extra_data && typeof card.extra_data.allow_multiple === 'boolean') {
            allowMultipleBox.checked = card.extra_data.allow_multiple;
        }
    };

    // Canal Reverb do Grupo
    window.Echo.channel(`mission.group.${config.groupUuid}`)
        .listen('.mission.group.updated', (e) => {
            if (e?.action === 'group_reset') {
                const banner = document.getElementById('group-reset-banner');
                if (banner) banner.classList.remove('hidden');
                setTimeout(() => window.location.reload(), 1200);
            }
        })
        .listen('.mission.card.synced', (e) => {
            if (e?.client_id && e.client_id === clientId) {
                return;
            }

            if (e?.action === 'theme_selected' || e?.action === 'published') {
                window.location.reload();
                return;
            }

            if (e?.action === 'member_joined' && membersEl && Array.isArray(e?.group?.members)) {
                membersEl.textContent = e.group.members.join(', ');
                return;
            }

            if (e?.action === 'title_updated' && titleInput && document.activeElement !== titleInput) {
                titleInput.value = e.group?.challenge_title || '';
                setStatus(`Título atualizado por ${e.actor_name || 'colega'}`);
                window.__REFRESH_MISSION_LIVE_PREVIEW__?.();
                return;
            }

            if (e?.action === 'card_created' && e.card) {
                insertCardFromPayload(e.card);
                setStatus(`Novo cartão adicionado por ${e.actor_name || 'colega'}`);
                window.__REFRESH_MISSION_LIVE_PREVIEW__?.();
                return;
            }

            if (e?.action === 'card_updated' && e.card) {
                updateCardFromPayload(e.card);
                setStatus(`Atualizado por ${e.actor_name || 'colega'}`);
                window.__REFRESH_MISSION_LIVE_PREVIEW__?.();
                return;
            }

            if (e?.action === 'card_deleted' && e.card?.uuid) {
                const el = document.querySelector(`[data-card-uuid="${e.card.uuid}"]`);
                if (el) {
                    el.remove();
                    reindexAllCards();
                }
                setStatus(`Cartão removido por ${e.actor_name || 'colega'}`);
                window.__REFRESH_MISSION_LIVE_PREVIEW__?.();
                return;
            }

            if (e?.action === 'editing_focus' && e.focus) {
                applyFocusState(e.focus.target_key, e.actor_name, e.focus.active);
                return;
            }

            if (e?.action === 'editing_cursor' && e.focus) {
                renderRemoteCursor(e.client_id, e.actor_name, e.focus);
                return;
            }

            if (e?.action === 'editing_selection' && e.focus?.selection_type === 'theme') {
                const targetRadio = document.querySelector(`input[name="mission_theme_uuid"][value="${CSS.escape(e.focus.value)}"]`);
                if (targetRadio) {
                    targetRadio.checked = true;
                    document.querySelectorAll('[data-theme-selected-by]').forEach((badge) => {
                        badge.classList.add('hidden');
                        badge.textContent = '';
                    });
                    const badge = targetRadio.closest('label')?.querySelector('[data-theme-selected-by]');
                    if (badge) {
                        badge.textContent = `Selecionado por ${e.actor_name || 'colega'}`;
                        badge.classList.remove('hidden');
                    }
                }
            }
        });
}

function stripTags(html) {
    const tmp = document.createElement('div');
    tmp.innerHTML = html;
    return tmp.textContent || tmp.innerText || '';
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
