export function tokenizeSentence(sentence) {
    const trimmed = String(sentence || '').normalize('NFC').trim();
    if (!trimmed) return [];
    const matches = trimmed.match(/[\p{L}\p{M}\p{N}_-]+(?:['’][\p{L}\p{M}\p{N}_-]+)*|[^\s]/gu);
    return matches ? Array.from(matches) : [];
}

const SPAN_COLORS = [
    { bg: 'bg-royal-purple-100', border: 'border-royal-purple-400', text: 'text-royal-purple-900', pill: 'bg-royal-purple-700 text-white' },
    { bg: 'bg-emerald-100', border: 'border-emerald-400', text: 'text-emerald-900', pill: 'bg-emerald-700 text-white' },
    { bg: 'bg-amber-100', border: 'border-amber-400', text: 'text-amber-900', pill: 'bg-amber-700 text-white' },
    { bg: 'bg-sky-100', border: 'border-sky-400', text: 'text-sky-900', pill: 'bg-sky-700 text-white' },
    { bg: 'bg-rose-100', border: 'border-rose-400', text: 'text-rose-900', pill: 'bg-rose-700 text-white' },
    { bg: 'bg-indigo-100', border: 'border-indigo-400', text: 'text-indigo-900', pill: 'bg-indigo-700 text-white' },
];

export function initSyntacticAnalysisBuilder() {
    const root = document.getElementById('syntactic-analysis-builder');
    if (!root) return;

    const taxonomy = window.__SYNTACTIC_TAXONOMY__ || { categories: [], labels: {} };
    const hiddenInput = document.getElementById('syntactic_config_input');
    const sentencesListEl = document.getElementById('syntactic-sentences-list');
    const addSentenceBtn = document.getElementById('syntactic-add-sentence-btn');
    const modeRadios = root.querySelectorAll('input[name="syntactic_mode_radio"]');
    const categoryCheckboxes = root.querySelectorAll('input[name="syntactic_allowed_categories[]"]');

    let state = {
        mode: 'guided',
        allowed_categories: [],
        sentences: [],
    };

    try {
        const initialRaw = hiddenInput ? hiddenInput.value : '';
        if (initialRaw && initialRaw.trim() !== '') {
            const parsed = JSON.parse(initialRaw);
            if (parsed && typeof parsed === 'object') {
                state.mode = parsed.mode === 'free' ? 'free' : 'guided';
                state.allowed_categories = Array.isArray(parsed.allowed_categories) ? parsed.allowed_categories : [];
                state.sentences = Array.isArray(parsed.sentences)
                    ? parsed.sentences.map((s, idx) => ({
                        id: s.id || `s${idx + 1}`,
                        text: s.text || '',
                        tokens: Array.isArray(s.tokens) && s.tokens.length ? s.tokens : tokenizeSentence(s.text || ''),
                        annotations: Array.isArray(s.annotations) ? s.annotations : [],
                        _pendingStart: null,
                        _pendingEnd: null,
                    }))
                    : [];
            }
        }
    } catch (_) {
        // fallback to default empty state
    }

    if (state.sentences.length === 0) {
        state.sentences.push({
            id: 's1',
            text: '',
            tokens: [],
            annotations: [],
            _pendingStart: null,
            _pendingEnd: null,
        });
    }

    // Sync initial mode & allowed categories UI
    modeRadios.forEach((radio) => {
        radio.checked = radio.value === state.mode;
        radio.addEventListener('change', () => {
            if (radio.checked) {
                state.mode = radio.value === 'free' ? 'free' : 'guided';
                syncHiddenInput();
            }
        });
    });

    categoryCheckboxes.forEach((cb) => {
        cb.checked = state.allowed_categories.includes(cb.value);
        cb.addEventListener('change', () => {
            state.allowed_categories = Array.from(categoryCheckboxes)
                .filter((c) => c.checked)
                .map((c) => c.value);
            syncHiddenInput();
        });
    });

    function syncHiddenInput() {
        if (!hiddenInput) return;
        const cleanPayload = {
            mode: state.mode,
            allowed_categories: state.allowed_categories,
            sentences: state.sentences
                .filter((s) => String(s.text || '').trim() !== '')
                .map((s, idx) => ({
                    id: s.id || `s${idx + 1}`,
                    text: String(s.text || '').trim(),
                    tokens: s.tokens,
                    annotations: s.annotations.map((a, aIdx) => ({
                        id: a.id || `${s.id || `s${idx + 1}`}_a${aIdx + 1}`,
                        start_token: a.start_token,
                        end_token: a.end_token,
                        text: a.text,
                        category: a.category || '',
                        label: a.label,
                        feedback: a.feedback || null,
                    })),
                })),
        };
        hiddenInput.value = JSON.stringify(cleanPayload);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getCategoryItems(catKey) {
        const found = taxonomy.categories.find((c) => c.key === catKey);
        return found ? found.items : [];
    }

    function buildLabelOptionsHtml(catKey, selectedLabel = '') {
        const items = getCategoryItems(catKey);
        const groups = {};
        const ungrouped = [];

        items.forEach((item) => {
            if (item.group) {
                if (!groups[item.group]) groups[item.group] = [];
                groups[item.group].push(item);
            } else {
                ungrouped.push(item);
            }
        });

        let html = '<option value="">Selecione a classificação...</option>';
        ungrouped.forEach((item) => {
            const sel = item.key === selectedLabel ? 'selected' : '';
            html += `<option value="${escapeHtml(item.key)}" ${sel}>${escapeHtml(item.label)}</option>`;
        });

        Object.entries(groups).forEach(([groupName, groupItems]) => {
            html += `<optgroup label="${escapeHtml(groupName)}">`;
            groupItems.forEach((item) => {
                const sel = item.key === selectedLabel ? 'selected' : '';
                html += `<option value="${escapeHtml(item.key)}" ${sel}>${escapeHtml(item.label)}</option>`;
            });
            html += '</optgroup>';
        });

        return html;
    }

    function renderSentenceDynamic(containerEl, sentence, sIdx) {
        if (!containerEl) return;
        containerEl.innerHTML = '';

        // Token selector
        if (sentence.tokens.length > 0) {
            const tokenSection = document.createElement('div');
            tokenSection.className = 'bg-magnolia-50/70 rounded-xl p-3.5 border border-magnolia-200 space-y-3';

            const tokenHelp = document.createElement('div');
            tokenHelp.className = 'flex flex-wrap items-center justify-between gap-2';
            const pendingText = sentence._pendingStart !== null && sentence._pendingEnd !== null
                ? `Trecho selecionado: "${escapeHtml(sentence.tokens.slice(sentence._pendingStart, sentence._pendingEnd + 1).join(' '))}"`
                : (sentence._pendingStart !== null
                    ? `Início em "${escapeHtml(sentence.tokens[sentence._pendingStart])}". Clique na palavra final (ou nela mesma).`
                    : 'Clique na primeira e na última palavra do termo/oração para marcar.');

            tokenHelp.innerHTML = `
                <span class="text-[11px] font-semibold text-cloud-burst-700">${pendingText}</span>
                <div class="flex items-center gap-2">
                    <button type="button" data-action="select-all-tokens" data-sidx="${sIdx}"
                            class="text-[11px] font-bold font-heading px-2.5 py-1 rounded-lg bg-white border border-magnolia-300 text-royal-purple-800 hover:bg-royal-purple-50 transition">
                        Selecionar frase inteira
                    </button>
                    ${sentence._pendingStart !== null
                        ? `<button type="button" data-action="clear-selection" data-sidx="${sIdx}" class="text-[11px] font-bold text-cloud-burst-600 hover:text-cloud-burst-900">Limpar seleção</button>`
                        : ''}
                </div>
            `;
            tokenSection.appendChild(tokenHelp);

            const tokensRow = document.createElement('div');
            tokensRow.className = 'flex flex-wrap gap-1.5';
            sentence.tokens.forEach((tok, tIdx) => {
                const isPending = sentence._pendingStart !== null && (
                    (sentence._pendingEnd !== null && tIdx >= sentence._pendingStart && tIdx <= sentence._pendingEnd) ||
                    (sentence._pendingEnd === null && tIdx === sentence._pendingStart)
                );
                const isAnnotated = sentence.annotations.some((a) => tIdx >= a.start_token && tIdx <= a.end_token);

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.action = 'click-token';
                btn.dataset.sidx = String(sIdx);
                btn.dataset.tidx = String(tIdx);
                btn.textContent = tok;
                btn.className = `px-2.5 py-1.5 rounded-lg text-sm font-medium border transition cursor-pointer ${
                    isPending
                        ? 'bg-royal-purple-800 text-white border-royal-purple-900 shadow-xs'
                        : isAnnotated
                            ? 'bg-royal-purple-100 text-royal-purple-950 border-royal-purple-300 hover:border-royal-purple-600'
                            : 'bg-white text-cloud-burst-950 border-magnolia-300 hover:border-royal-purple-600'
                }`;
                tokensRow.appendChild(btn);
            });
            tokenSection.appendChild(tokensRow);

            // Form to add annotation when a span is selected
            if (sentence._pendingStart !== null && sentence._pendingEnd !== null) {
                const firstCat = taxonomy.categories[0]?.key || '';
                const addForm = document.createElement('div');
                addForm.className = 'bg-white p-3.5 rounded-xl border border-royal-purple-300 space-y-3';
                addForm.innerHTML = `
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold font-heading text-cloud-burst-800 uppercase mb-1">Categoria / Eixo</label>
                            <select data-role="new-category" data-sidx="${sIdx}" class="w-full px-3 py-2 text-xs border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none">
                                ${taxonomy.categories.map((c) => `<option value="${escapeHtml(c.key)}" ${c.key === firstCat ? 'selected' : ''}>${escapeHtml(c.label)}</option>`).join('')}
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold font-heading text-cloud-burst-800 uppercase mb-1">Classificação Esperada</label>
                            <select data-role="new-label" data-sidx="${sIdx}" class="w-full px-3 py-2 text-xs border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none">
                                ${buildLabelOptionsHtml(firstCat)}
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2 sm:items-end">
                        <div class="flex-1">
                            <label class="block text-[11px] font-bold font-heading text-cloud-burst-800 uppercase mb-1">Feedback / Explicação (Opcional)</label>
                            <input type="text" data-role="new-feedback" data-sidx="${sIdx}" placeholder="Ex.: Completa o verbo transitivo direto sem preposição."
                                   class="w-full px-3 py-2 text-xs border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none">
                        </div>
                        <button type="button" data-action="save-annotation" data-sidx="${sIdx}"
                                class="px-4 py-2 rounded-lg bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-xs font-bold font-heading transition shrink-0">
                            + Adicionar Marcação
                        </button>
                    </div>
                `;
                tokenSection.appendChild(addForm);
            }

            containerEl.appendChild(tokenSection);
        }

        // Existing annotations list
        if (sentence.annotations.length > 0) {
            const listWrap = document.createElement('div');
            listWrap.className = 'space-y-2';
            listWrap.innerHTML = `<span class="text-[11px] font-bold font-heading text-cloud-burst-700 uppercase tracking-wider block">Marcações Cadastradas (${sentence.annotations.length})</span>`;

            const chips = document.createElement('div');
            chips.className = 'space-y-2';
            sentence.annotations.forEach((ann, aIdx) => {
                const color = SPAN_COLORS[aIdx % SPAN_COLORS.length];
                const labelInfo = taxonomy.labels[ann.label];
                const labelText = labelInfo ? labelInfo.label : ann.label;

                const row = document.createElement('div');
                row.className = `flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl border ${color.bg} ${color.border}`;
                row.innerHTML = `
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="px-2 py-0.5 rounded-md font-bold ${color.pill}">[${escapeHtml(ann.text)}]</span>
                        <span class="font-bold ${color.text}">→ ${escapeHtml(labelText)}</span>
                        ${ann.feedback ? `<span class="text-[11px] text-cloud-burst-700 italic">(${escapeHtml(ann.feedback)})</span>` : ''}
                    </div>
                    <button type="button" data-action="remove-annotation" data-sidx="${sIdx}" data-aidx="${aIdx}"
                            class="text-[11px] font-bold text-rose-700 hover:text-rose-900 px-2 py-0.5 rounded hover:bg-white/70 transition">
                        Remover
                    </button>
                `;
                chips.appendChild(row);
            });
            listWrap.appendChild(chips);
            containerEl.appendChild(listWrap);
        } else if (sentence.tokens.length > 0) {
            const emptyNote = document.createElement('p');
            emptyNote.className = 'text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2';
            emptyNote.textContent = 'Nenhuma marcação sintática adicionada nesta frase ainda.';
            containerEl.appendChild(emptyNote);
        }
    }

    function renderSentences() {
        if (!sentencesListEl) return;
        sentencesListEl.innerHTML = '';

        state.sentences.forEach((sentence, sIdx) => {
            const card = document.createElement('div');
            card.className = 'bg-white rounded-2xl border border-magnolia-300 p-4 sm:p-5 space-y-4 shadow-2xs';

            const header = document.createElement('div');
            header.className = 'flex items-center justify-between gap-2';
            header.innerHTML = `
                <span class="text-xs font-extrabold font-heading text-royal-purple-900 uppercase tracking-wider">
                    Frase ${sIdx + 1}
                </span>
                ${state.sentences.length > 1
                    ? `<button type="button" data-action="remove-sentence" data-sidx="${sIdx}" class="text-xs font-bold text-rose-700 hover:text-rose-900 px-2.5 py-1 rounded-lg hover:bg-rose-50 transition">Remover frase</button>`
                    : ''}
            `;
            card.appendChild(header);

            // Sentence text input (kept persistent during typing so dead-key/IME composition is never interrupted)
            const inputWrap = document.createElement('div');
            inputWrap.className = 'space-y-1.5';
            inputWrap.innerHTML = `
                <label class="block text-[11px] font-bold font-heading text-cloud-burst-800 uppercase tracking-wider">
                    Texto da Frase
                </label>
                <input type="text" data-action="sentence-text" data-sidx="${sIdx}" value="${escapeHtml(sentence.text)}"
                       placeholder="Ex.: A professora explicou o conteúdo aos estudantes."
                       class="w-full px-3.5 py-2.5 text-sm border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none">
            `;
            card.appendChild(inputWrap);

            const dynamicContainer = document.createElement('div');
            dynamicContainer.className = 'space-y-4';
            dynamicContainer.dataset.role = 'sentence-dynamic';
            dynamicContainer.dataset.sidx = String(sIdx);
            renderSentenceDynamic(dynamicContainer, sentence, sIdx);
            card.appendChild(dynamicContainer);

            sentencesListEl.appendChild(card);
        });

        syncHiddenInput();
    }

    // Event delegation
    root.addEventListener('input', (e) => {
        const target = e.target;
        if (target.dataset.action === 'sentence-text') {
            const sIdx = Number(target.dataset.sidx);
            const sentence = state.sentences[sIdx];
            if (!sentence) return;
            sentence.text = target.value;
            const newTokens = tokenizeSentence(target.value);
            if (JSON.stringify(newTokens) !== JSON.stringify(sentence.tokens)) {
                sentence.tokens = newTokens;
                sentence._pendingStart = null;
                sentence._pendingEnd = null;
                sentence.annotations = sentence.annotations.filter((a) => {
                    if (a.end_token >= newTokens.length) return false;
                    const slice = newTokens.slice(a.start_token, a.end_token + 1).join(' ');
                    return slice === a.text;
                });
                const dynamicContainer = root.querySelector(`[data-role="sentence-dynamic"][data-sidx="${sIdx}"]`);
                renderSentenceDynamic(dynamicContainer, sentence, sIdx);
            }
            syncHiddenInput();
        }
    });

    root.addEventListener('change', (e) => {
        const target = e.target;
        if (target.dataset.role === 'new-category') {
            const sIdx = Number(target.dataset.sidx);
            const labelSelect = root.querySelector(`select[data-role="new-label"][data-sidx="${sIdx}"]`);
            if (labelSelect) {
                labelSelect.innerHTML = buildLabelOptionsHtml(target.value);
            }
        }
    });

    root.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;

        const action = btn.dataset.action;
        const sIdx = Number(btn.dataset.sidx);

        if (action === 'remove-sentence') {
            state.sentences.splice(sIdx, 1);
            renderSentences();
        } else if (action === 'click-token') {
            const tIdx = Number(btn.dataset.tidx);
            const sentence = state.sentences[sIdx];
            if (!sentence) return;

            if (sentence._pendingStart === null || sentence._pendingEnd !== null) {
                sentence._pendingStart = tIdx;
                sentence._pendingEnd = null;
            } else {
                const start = Math.min(sentence._pendingStart, tIdx);
                const end = Math.max(sentence._pendingStart, tIdx);
                sentence._pendingStart = start;
                sentence._pendingEnd = end;
            }
            renderSentences();
        } else if (action === 'select-all-tokens') {
            const sentence = state.sentences[sIdx];
            if (!sentence || sentence.tokens.length === 0) return;
            sentence._pendingStart = 0;
            sentence._pendingEnd = sentence.tokens.length - 1;
            renderSentences();
        } else if (action === 'clear-selection') {
            const sentence = state.sentences[sIdx];
            if (!sentence) return;
            sentence._pendingStart = null;
            sentence._pendingEnd = null;
            renderSentences();
        } else if (action === 'save-annotation') {
            const sentence = state.sentences[sIdx];
            if (!sentence || sentence._pendingStart === null || sentence._pendingEnd === null) return;

            const catSelect = root.querySelector(`select[data-role="new-category"][data-sidx="${sIdx}"]`);
            const labelSelect = root.querySelector(`select[data-role="new-label"][data-sidx="${sIdx}"]`);
            const feedbackInput = root.querySelector(`input[data-role="new-feedback"][data-sidx="${sIdx}"]`);

            const label = labelSelect ? labelSelect.value : '';
            if (!label) {
                alert('Selecione a classificação sintática esperada antes de adicionar.');
                return;
            }

            const sliceText = sentence.tokens.slice(sentence._pendingStart, sentence._pendingEnd + 1).join(' ');
            sentence.annotations.push({
                id: `${sentence.id}_a${Date.now()}_${sentence.annotations.length + 1}`,
                start_token: sentence._pendingStart,
                end_token: sentence._pendingEnd,
                text: sliceText,
                category: catSelect ? catSelect.value : '',
                label,
                feedback: feedbackInput ? feedbackInput.value.trim() : '',
            });

            sentence._pendingStart = null;
            sentence._pendingEnd = null;
            renderSentences();
        } else if (action === 'remove-annotation') {
            const aIdx = Number(btn.dataset.aidx);
            const sentence = state.sentences[sIdx];
            if (!sentence) return;
            sentence.annotations.splice(aIdx, 1);
            renderSentences();
        }
    });

    if (addSentenceBtn) {
        addSentenceBtn.addEventListener('click', () => {
            const nextNum = state.sentences.length + 1;
            state.sentences.push({
                id: `s${nextNum}_${Date.now()}`,
                text: '',
                tokens: [],
                annotations: [],
                _pendingStart: null,
                _pendingEnd: null,
            });
            renderSentences();
        });
    }

    renderSentences();
}
