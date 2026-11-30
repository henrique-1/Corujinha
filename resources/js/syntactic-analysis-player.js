const SPAN_COLORS = [
    { bg: 'bg-royal-purple-100', border: 'border-royal-purple-400', text: 'text-royal-purple-900', pill: 'bg-royal-purple-700 text-white' },
    { bg: 'bg-emerald-100', border: 'border-emerald-400', text: 'text-emerald-900', pill: 'bg-emerald-700 text-white' },
    { bg: 'bg-amber-100', border: 'border-amber-400', text: 'text-amber-900', pill: 'bg-amber-700 text-white' },
    { bg: 'bg-sky-100', border: 'border-sky-400', text: 'text-sky-900', pill: 'bg-sky-700 text-white' },
    { bg: 'bg-rose-100', border: 'border-rose-400', text: 'text-rose-900', pill: 'bg-rose-700 text-white' },
    { bg: 'bg-indigo-100', border: 'border-indigo-400', text: 'text-indigo-900', pill: 'bg-indigo-700 text-white' },
];

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getAllowedCategories(config, taxonomy) {
    const allowed = Array.isArray(config?.allowed_categories) ? config.allowed_categories : [];
    const allCats = Array.isArray(taxonomy?.categories) ? taxonomy.categories : [];
    if (allowed.length === 0) return allCats;
    const filtered = allCats.filter((c) => allowed.includes(c.key));
    return filtered.length > 0 ? filtered : allCats;
}

function buildGroupedSelectOptions(categories, selectedLabel = '') {
    let html = '<option value="">Selecione a função sintática...</option>';
    categories.forEach((cat) => {
        html += `<optgroup label="── ${escapeHtml(cat.label)} ──">`;
        (cat.items || []).forEach((item) => {
            const sel = item.key === selectedLabel ? 'selected' : '';
            html += `<option value="${escapeHtml(item.key)}" ${sel}>${escapeHtml(item.label)}</option>`;
        });
        html += '</optgroup>';
    });
    return html;
}

export function renderSyntacticAnalysisPlayer({ container, question, stateObj }) {
    if (!container) return;

    const config = question.syntactic_config || { mode: 'guided', allowed_categories: [], sentences: [] };
    const taxonomy = window.__SYNTACTIC_TAXONOMY__ || { categories: [], labels: {} };
    const mode = config.mode === 'free' ? 'free' : 'guided';
    const categories = getAllowedCategories(config, taxonomy);
    const sentences = Array.isArray(config.sentences) ? config.sentences : [];

    // Parse or initialize student answer object
    let answerData = { sentences: [] };
    try {
        if (stateObj.answer && typeof stateObj.answer === 'string' && stateObj.answer.trim().startsWith('{')) {
            const parsed = JSON.parse(stateObj.answer);
            if (parsed && Array.isArray(parsed.sentences)) {
                answerData = parsed;
            }
        }
    } catch (_) {
        answerData = { sentences: [] };
    }

    // Ensure every sentence has an entry in answerData
    sentences.forEach((sent) => {
        let entry = answerData.sentences.find((e) => e.sentence_id === sent.id);
        if (!entry) {
            entry = { sentence_id: sent.id, annotations: [] };
            answerData.sentences.push(entry);
        }
        if (mode === 'guided') {
            (sent.annotations || []).forEach((ann) => {
                const exists = entry.annotations.find((a) => a.annotation_id === ann.id);
                if (!exists) {
                    entry.annotations.push({
                        annotation_id: ann.id,
                        start_token: ann.start_token,
                        end_token: ann.end_token,
                        label: '',
                    });
                }
            });
        }
    });

    const pendingSelection = {}; // { [sentenceId]: { start: number|null, end: number|null } }

    function syncAnswer() {
        stateObj.answer = JSON.stringify(answerData);
    }

    function render() {
        container.innerHTML = '';

        const banner = document.createElement('div');
        banner.className = 'p-3.5 rounded-xl bg-royal-purple-50 border border-royal-purple-200 text-xs text-royal-purple-950 flex items-center justify-between flex-wrap gap-2';
        banner.innerHTML = mode === 'guided'
            ? '<span><b>Modo Guiado:</b> Classifique cada termo ou oração destacada entre colchetes nas frases abaixo.</span>'
            : '<span><b>Modo Livre:</b> Clique na palavra inicial e final de cada termo/oração na frase e escolha sua função sintática.</span>';
        container.appendChild(banner);

        sentences.forEach((sent, sIdx) => {
            const entry = answerData.sentences.find((e) => e.sentence_id === sent.id) || { sentence_id: sent.id, annotations: [] };
            const tokens = Array.isArray(sent.tokens) ? sent.tokens : [];
            const card = document.createElement('div');
            card.className = 'bg-magnolia-50/70 rounded-2xl border border-magnolia-300 p-4 sm:p-5 space-y-4';

            const header = document.createElement('div');
            header.className = 'flex items-center justify-between gap-2';
            header.innerHTML = `
                <span class="text-xs font-extrabold font-heading text-royal-purple-900 uppercase tracking-wider">
                    Frase ${sIdx + 1} de ${sentences.length}
                </span>
            `;
            card.appendChild(header);

            if (mode === 'guided') {
                // Render sentence with bracketed highlights
                const sentenceBox = document.createElement('div');
                sentenceBox.className = 'bg-white p-4 rounded-xl border border-magnolia-200 text-base leading-relaxed text-cloud-burst-950 font-medium';
                sentenceBox.textContent = sent.text;
                card.appendChild(sentenceBox);

                const itemsWrap = document.createElement('div');
                itemsWrap.className = 'space-y-3';

                (sent.annotations || []).forEach((ann, aIdx) => {
                    const color = SPAN_COLORS[aIdx % SPAN_COLORS.length];
                    const studentAnn = entry.annotations.find((a) => a.annotation_id === ann.id);
                    const currentLabel = studentAnn ? studentAnn.label : '';

                    const row = document.createElement('div');
                    row.className = 'bg-white p-3.5 rounded-xl border border-magnolia-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3';
                    row.innerHTML = `
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-[11px] font-bold text-cloud-burst-600">${aIdx + 1}.</span>
                            <span class="px-2.5 py-1 rounded-lg text-xs font-bold ${color.bg} ${color.text} border ${color.border}">
                                [${escapeHtml(ann.text)}]
                            </span>
                        </div>
                        <div class="sm:w-72">
                            <select data-role="guided-select" data-sid="${escapeHtml(sent.id)}" data-aid="${escapeHtml(ann.id)}"
                                    class="w-full px-3 py-2 text-xs font-medium border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none bg-white">
                                ${buildGroupedSelectOptions(categories, currentLabel)}
                            </select>
                        </div>
                    `;
                    itemsWrap.appendChild(row);
                });

                card.appendChild(itemsWrap);
            } else {
                // Free mode: interactive token selection
                if (!pendingSelection[sent.id]) {
                    pendingSelection[sent.id] = { start: null, end: null };
                }
                const sel = pendingSelection[sent.id];

                const helpRow = document.createElement('div');
                helpRow.className = 'flex flex-wrap items-center justify-between gap-2 text-[11px] text-cloud-burst-700 font-medium';
                const helpText = sel.start !== null && sel.end !== null
                    ? `Trecho selecionado: "${escapeHtml(tokens.slice(sel.start, sel.end + 1).join(' '))}"`
                    : (sel.start !== null
                        ? `Início em "${escapeHtml(tokens[sel.start])}". Clique na última palavra do termo.`
                        : 'Clique na primeira e na última palavra para marcar um termo.');
                helpRow.innerHTML = `
                    <span>${helpText}</span>
                    <div class="flex items-center gap-2">
                        <button type="button" data-action="student-select-all" data-sid="${escapeHtml(sent.id)}"
                                class="px-2.5 py-1 rounded-lg bg-white border border-magnolia-300 text-royal-purple-800 font-bold hover:bg-royal-purple-50 transition">
                            Frase inteira
                        </button>
                        ${sel.start !== null ? `<button type="button" data-action="student-clear-sel" data-sid="${escapeHtml(sent.id)}" class="text-cloud-burst-600 font-bold hover:underline">Limpar</button>` : ''}
                    </div>
                `;
                card.appendChild(helpRow);

                const tokensRow = document.createElement('div');
                tokensRow.className = 'flex flex-wrap gap-1.5 bg-white p-3.5 rounded-xl border border-magnolia-200';
                tokens.forEach((tok, tIdx) => {
                    const isPending = sel.start !== null && (
                        (sel.end !== null && tIdx >= sel.start && tIdx <= sel.end) ||
                        (sel.end === null && tIdx === sel.start)
                    );
                    const isMarked = entry.annotations.some((a) => tIdx >= a.start_token && tIdx <= a.end_token);

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.dataset.action = 'student-click-token';
                    btn.dataset.sid = sent.id;
                    btn.dataset.tidx = String(tIdx);
                    btn.textContent = tok;
                    btn.className = `px-2.5 py-1.5 rounded-lg text-sm font-medium border transition cursor-pointer ${
                        isPending
                            ? 'bg-royal-purple-800 text-white border-royal-purple-900'
                            : isMarked
                                ? 'bg-royal-purple-100 text-royal-purple-950 border-royal-purple-300'
                                : 'bg-magnolia-50 text-cloud-burst-950 border-magnolia-300 hover:border-royal-purple-600'
                    }`;
                    tokensRow.appendChild(btn);
                });
                card.appendChild(tokensRow);

                if (sel.start !== null && sel.end !== null) {
                    const addBox = document.createElement('div');
                    addBox.className = 'bg-white p-3.5 rounded-xl border border-royal-purple-300 flex flex-col sm:flex-row gap-2 sm:items-center';
                    addBox.innerHTML = `
                        <select data-role="free-label-select" data-sid="${escapeHtml(sent.id)}"
                                class="flex-1 px-3 py-2 text-xs border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none">
                            ${buildGroupedSelectOptions(categories)}
                        </select>
                        <button type="button" data-action="student-add-annotation" data-sid="${escapeHtml(sent.id)}"
                                class="px-4 py-2 rounded-lg bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-xs font-bold font-heading transition shrink-0">
                            + Adicionar Marcação
                        </button>
                    `;
                    card.appendChild(addBox);
                }

                if (entry.annotations.length > 0) {
                    const list = document.createElement('div');
                    list.className = 'space-y-2';
                    entry.annotations.forEach((ann, aIdx) => {
                        const color = SPAN_COLORS[aIdx % SPAN_COLORS.length];
                        const sliceText = tokens.slice(ann.start_token, ann.end_token + 1).join(' ');
                        const labelText = taxonomy.labels?.[ann.label]?.label || ann.label;
                        const row = document.createElement('div');
                        row.className = `flex items-center justify-between gap-2 p-2.5 rounded-xl border ${color.bg} ${color.border}`;
                        row.innerHTML = `
                            <div class="flex items-center gap-2 flex-wrap text-xs">
                                <span class="px-2 py-0.5 rounded-md font-bold ${color.pill}">[${escapeHtml(sliceText)}]</span>
                                <span class="font-bold ${color.text}">→ ${escapeHtml(labelText)}</span>
                            </div>
                            <button type="button" data-action="student-remove-annotation" data-sid="${escapeHtml(sent.id)}" data-aidx="${aIdx}"
                                    class="text-[11px] font-bold text-rose-700 hover:text-rose-900 px-2 py-0.5 rounded hover:bg-white/70">
                                Remover
                            </button>
                        `;
                        list.appendChild(row);
                    });
                    card.appendChild(list);
                }
            }

            container.appendChild(card);
        });

        syncAnswer();
    }

    container.onchange = (e) => {
        const target = e.target;
        if (target.dataset.role === 'guided-select') {
            const sid = target.dataset.sid;
            const aid = target.dataset.aid;
            const entry = answerData.sentences.find((s) => s.sentence_id === sid);
            if (!entry) return;
            const ann = entry.annotations.find((a) => a.annotation_id === aid);
            if (ann) {
                ann.label = target.value;
                syncAnswer();
            }
        }
    };

    container.onclick = (e) => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        const sid = btn.dataset.sid;
        const sent = sentences.find((s) => s.id === sid);
        const entry = answerData.sentences.find((s) => s.sentence_id === sid);
        if (!sent || !entry) return;

        if (action === 'student-click-token') {
            const tIdx = Number(btn.dataset.tidx);
            const sel = pendingSelection[sid] || { start: null, end: null };
            if (sel.start === null || sel.end !== null) {
                pendingSelection[sid] = { start: tIdx, end: null };
            } else {
                pendingSelection[sid] = { start: Math.min(sel.start, tIdx), end: Math.max(sel.start, tIdx) };
            }
            render();
        } else if (action === 'student-select-all') {
            const tokens = Array.isArray(sent.tokens) ? sent.tokens : [];
            if (tokens.length > 0) {
                pendingSelection[sid] = { start: 0, end: tokens.length - 1 };
                render();
            }
        } else if (action === 'student-clear-sel') {
            pendingSelection[sid] = { start: null, end: null };
            render();
        } else if (action === 'student-add-annotation') {
            const sel = pendingSelection[sid];
            if (!sel || sel.start === null || sel.end === null) return;
            const selectEl = container.querySelector(`select[data-role="free-label-select"][data-sid="${CSS.escape(sid)}"]`);
            const label = selectEl ? selectEl.value : '';
            if (!label) return;

            entry.annotations.push({
                start_token: sel.start,
                end_token: sel.end,
                label,
            });
            pendingSelection[sid] = { start: null, end: null };
            render();
        } else if (action === 'student-remove-annotation') {
            const aIdx = Number(btn.dataset.aidx);
            entry.annotations.splice(aIdx, 1);
            render();
        }
    };

    render();
}

export function validateSyntacticAnalysisAnswer(question, stateObj) {
    const config = question.syntactic_config || { mode: 'guided', sentences: [] };
    const mode = config.mode === 'free' ? 'free' : 'guided';
    const sentences = Array.isArray(config.sentences) ? config.sentences : [];

    let parsed = null;
    try {
        parsed = stateObj.answer ? JSON.parse(stateObj.answer) : null;
    } catch (_) {
        parsed = null;
    }

    if (!parsed || !Array.isArray(parsed.sentences)) {
        return 'Complete a análise sintática das frases antes de avançar.';
    }

    for (let i = 0; i < sentences.length; i++) {
        const sent = sentences[i];
        const entry = parsed.sentences.find((e) => e.sentence_id === sent.id);
        if (!entry || !Array.isArray(entry.annotations)) {
            return `Complete a análise sintática da Frase ${i + 1} antes de avançar.`;
        }
        if (mode === 'guided') {
            const expectedCount = (sent.annotations || []).length;
            const filledCount = entry.annotations.filter((a) => String(a.label || '').trim() !== '').length;
            if (filledCount < expectedCount) {
                return `Classifique todos os termos destacados da Frase ${i + 1} antes de avançar.`;
            }
        } else if (entry.annotations.length === 0) {
            return `Adicione pelo menos 1 marcação sintática na Frase ${i + 1} antes de avançar.`;
        }
    }

    return null;
}
