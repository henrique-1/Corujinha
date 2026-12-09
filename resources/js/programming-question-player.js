/**
 * Player interativo do estudante para questões de Programação por Blocos,
 * Programação por Código e Linguagens Formais e Autômatos (LFA).
 */

import { createBlockProgrammingEditor } from './block-programming-engine';
import { createCodeEditor, LANGUAGE_LABELS, LANGUAGE_TEMPLATES } from './code-editor-widget';
import { createAutomataEditor } from './automata-editor';
import { automatonToRegex, regexToAutomaton, regexToLatex } from './automata-converter';
import { renderFriendlyExecutionResult } from './execution-result-renderer';
import { renderFormula } from './math-helper';
import { createWorkspaceSkeletonOverlay, renderSandboxSkeleton } from './motion-helpers';

export function renderProgrammingQuestionPlayer({
    container,
    question,
    initialAnswer = null,
    testUrl,
    csrfToken,
    onAnswerChange,
    onResolutionFileChange,
}) {
    container.innerHTML = '';
    const cfg = question.programming_config || {};
    const mode = cfg.mode || question.answer_type;

    let currentSerializedAnswer = initialAnswer || '';
    let editorInstance = null;

    const notify = (val) => {
        currentSerializedAnswer = typeof val === 'string' ? val : JSON.stringify(val);
        onAnswerChange?.(currentSerializedAnswer);
    };

    // Cabeçalho informativo
    const header = document.createElement('div');
    header.className = 'mb-3 flex flex-wrap items-center justify-between gap-2';

    const badge = document.createElement('span');
    badge.className = 'inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800';
    if (mode === 'block_programming') {
        badge.textContent = 'Programação por Blocos (Scratch-like)';
    } else if (mode === 'code_programming') {
        badge.textContent = `Código: ${LANGUAGE_LABELS[cfg.language] || cfg.language}`;
    } else {
        const typeLabels = { dfa: 'AFD', nfa: 'AFN', pda: 'Autômato com Pilha (AP)', tm: 'Máquina de Turing (MT)' };
        const dirLabel = cfg.automata_direction === 'automaton_to_expression'
            ? 'Autômato → Expressão Regular'
            : 'Expressão/Texto → Autômato';
        badge.textContent = `LFA (${typeLabels[cfg.automata_type] || 'Autômato'}) • ${dirLabel}`;
    }
    header.appendChild(badge);
    container.appendChild(header);

    // Área principal do editor
    const editorMount = document.createElement('div');
    editorMount.className = 'mb-4';
    container.appendChild(editorMount);

    if (mode === 'block_programming') {
        let parsedBlocks = cfg.starter_blocks || null;
        if (initialAnswer) {
            try {
                const parsed = JSON.parse(initialAnswer);
                if (parsed?.blocks) {
                    parsedBlocks = parsed.blocks;
                }
            } catch {
                // ignore
            }
        }
        editorInstance = createBlockProgrammingEditor({
            container: editorMount,
            initialBlocks: parsedBlocks,
            autoInsertStartBlock: true,
            onChange: (payload) => notify(payload),
        });
    } else if (mode === 'code_programming') {
        const startCode = initialAnswer || cfg.starter_code || LANGUAGE_TEMPLATES[cfg.language] || '';
        editorInstance = createCodeEditor({
            container: editorMount,
            initialCode: startCode,
            language: cfg.language || 'portugol',
            onChange: (code) => notify(code),
        });
        notify(startCode);
    } else {
        // formal_automata
        const isFiniteModel = ['dfa', 'nfa'].includes(cfg.automata_type || 'dfa');

        if (cfg.automata_direction === 'automaton_to_expression') {
            if (cfg.given_automaton) {
                const givenBox = document.createElement('div');
                givenBox.className = 'mb-3';
                const givenLbl = document.createElement('div');
                givenLbl.className = 'text-xs font-semibold font-heading text-cloud-burst-800 mb-1';
                givenLbl.textContent = 'Autômato de Referência:';
                const givenSvgMount = document.createElement('div');
                givenBox.append(givenLbl, givenSvgMount);
                editorMount.appendChild(givenBox);

                createAutomataEditor({
                    container: givenSvgMount,
                    automataType: cfg.automata_type || 'dfa',
                    initialAutomaton: cfg.given_automaton,
                    readOnly: true,
                });
            }

            const exprLabel = document.createElement('label');
            exprLabel.className = 'block text-xs font-semibold font-heading text-cloud-burst-800 mb-1';
            exprLabel.textContent = 'Digite a Expressão Regular equivalente (use | ou + para união, * para fecho de Kleene, ε para vazio):';

            const exprInput = document.createElement('input');
            exprInput.type = 'text';
            exprInput.value = initialAnswer || '';
            exprInput.placeholder = 'Ex: (a|b)*abb';
            exprInput.className = 'w-full px-3 py-2 rounded-xl border border-magnolia-300 font-mono text-sm focus:ring-2 focus:ring-royal-purple-600';

            const katexPreview = document.createElement('div');
            katexPreview.className = 'mt-2 p-2.5 rounded-xl bg-royal-purple-50/50 border border-royal-purple-200 text-sm min-h-[2.25rem] flex items-center text-cloud-burst-900';

            const liveAutWrap = document.createElement('div');
            liveAutWrap.className = 'mt-3';
            const liveAutLbl = document.createElement('div');
            liveAutLbl.className = 'text-xs font-semibold font-heading text-cloud-burst-700 mb-1';
            liveAutLbl.textContent = 'Autômato gerado a partir da sua expressão:';
            const liveAutMount = document.createElement('div');
            if (isFiniteModel) {
                liveAutWrap.append(liveAutLbl, liveAutMount);
            }

            let liveAutViewer = null;
            const syncStudentExpr = () => {
                notify(exprInput.value);
                const latex = regexToLatex(exprInput.value);
                katexPreview.innerHTML = latex
                    ? renderFormula(latex, false)
                    : '<span class="text-xs text-slate-400 italic">Fórmula (KaTeX)</span>';

                if (isFiniteModel) {
                    try {
                        const gen = regexToAutomaton(exprInput.value, cfg.alphabet || []);
                        if (gen) {
                            if (!liveAutViewer) {
                                liveAutViewer = createAutomataEditor({
                                    container: liveAutMount,
                                    automataType: cfg.automata_type || 'dfa',
                                    initialAutomaton: gen,
                                    readOnly: true,
                                });
                            } else {
                                liveAutViewer.setAutomaton(gen);
                            }
                        }
                    } catch {
                        // Expressão em digitação
                    }
                }
            };

            exprInput.addEventListener('input', syncStudentExpr);
            editorMount.append(exprLabel, exprInput, katexPreview, liveAutWrap);
            syncStudentExpr();
        } else {
            if (cfg.given_expression) {
                const exprBanner = document.createElement('div');
                exprBanner.className = 'mb-3 p-3 rounded-2xl bg-royal-purple-50 border border-royal-purple-200 text-sm flex flex-wrap items-center gap-2';
                const lbl = document.createElement('span');
                lbl.className = 'font-semibold font-heading text-royal-purple-950';
                lbl.textContent = 'Expressão de Referência:';
                const formulaSpan = document.createElement('span');
                formulaSpan.innerHTML = renderFormula(regexToLatex(cfg.given_expression), false);
                exprBanner.append(lbl, formulaSpan);
                editorMount.appendChild(exprBanner);
            }

            if (Array.isArray(cfg.alphabet) && cfg.alphabet.length > 0) {
                const alphaInfo = document.createElement('div');
                alphaInfo.className = 'mb-2 text-xs font-medium text-cloud-burst-700';
                alphaInfo.textContent = `Alfabeto (Σ): { ${cfg.alphabet.join(', ')} }`;
                editorMount.appendChild(alphaInfo);
            }

            const autMount = document.createElement('div');
            const synthesizedExprBox = document.createElement('div');
            synthesizedExprBox.className = 'mt-3 p-2.5 rounded-xl bg-royal-purple-50/50 border border-royal-purple-200 text-xs flex flex-wrap items-center gap-2';
            editorMount.append(autMount, synthesizedExprBox);

            let parsedAut = null;
            if (initialAnswer) {
                try {
                    parsedAut = JSON.parse(initialAnswer);
                } catch {
                    parsedAut = null;
                }
            }

            editorInstance = createAutomataEditor({
                container: autMount,
                automataType: cfg.automata_type || 'dfa',
                initialAutomaton: parsedAut,
                readOnly: false,
                onChange: (aut) => {
                    notify(aut);
                    if (isFiniteModel) {
                        const expr = automatonToRegex(aut);
                        synthesizedExprBox.innerHTML = expr
                            ? `<span class="font-semibold font-heading text-royal-purple-950">Expressão equivalente montada:</span> ${renderFormula(regexToLatex(expr), false)}`
                            : '<span class="text-slate-500 italic">Adicione estados finais e transições para visualizar a expressão equivalente.</span>';
                    } else {
                        synthesizedExprBox.classList.add('hidden');
                    }
                },
            });
        }
    }

    // Exemplos públicos
    if (Array.isArray(cfg.public_test_cases) && cfg.public_test_cases.length > 0) {
        const samplesBox = document.createElement('div');
        samplesBox.className = 'mb-4 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1.5';
        const title = document.createElement('div');
        title.className = 'font-bold text-slate-700';
        title.textContent = 'Exemplos Públicos:';
        samplesBox.appendChild(title);

        cfg.public_test_cases.forEach((tc, tcIdx) => {
            const caseInputs = Array.isArray(tc.inputs) && tc.inputs.length > 0
                ? tc.inputs
                : [tc.input ?? ''];
            const line = document.createElement('div');
            line.className = 'font-mono bg-white px-2.5 py-1.5 rounded border border-slate-200';
            const inputsFormatted = caseInputs.length > 1
                ? caseInputs.map((val, i) => `Entrada ${i + 1}: "${val}"`).join(' | ')
                : `Entrada: "${caseInputs[0]}"`;
            const labelPrefix = tc.label ? `[${tc.label}] ` : (cfg.public_test_cases.length > 1 ? `[Exemplo ${tcIdx + 1}] ` : '');
            line.textContent = tc.expected_output
                ? `${labelPrefix}${inputsFormatted} → Saída esperada: "${tc.expected_output}"`
                : `${labelPrefix}${inputsFormatted}`;
            samplesBox.appendChild(line);
        });
        container.appendChild(samplesBox);
    }

    // Botão "Testar" (executa SOMENTE o código/autômato do aluno)
    if (cfg.allow_test_run !== false && testUrl) {
        const testBox = document.createElement('div');
        testBox.className = 'p-3 rounded-xl bg-slate-900 text-slate-100 space-y-2';

        const topRow = document.createElement('div');
        topRow.className = 'flex flex-wrap items-center gap-2';

        const customInput = document.createElement('input');
        customInput.type = 'text';
        customInput.placeholder = mode === 'formal_automata'
            ? 'Cadeias para testar separadas por vírgula (ex: ab, abb, a)'
            : 'Entrada personalizada opcional (stdin)...';
        customInput.className = 'flex-1 min-w-[200px] px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs font-mono text-white placeholder-slate-400';

        const testBtn = document.createElement('button');
        testBtn.type = 'button';
        testBtn.textContent = '▶ Testar meu código';
        testBtn.className = 'px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition';

        const outDiv = document.createElement('div');
        outDiv.className = 'hidden space-y-2.5 pt-2';

        testBtn.addEventListener('click', async () => {
            testBtn.disabled = true;
            testBtn.textContent = 'Executando...';
            renderSandboxSkeleton(outDiv, { dark: true, rows: 2 });

            try {
                const bodyPayload = {
                    question_id: question.id,
                    answer: currentSerializedAnswer,
                };
                if (mode === 'formal_automata') {
                    const raw = customInput.value.trim();
                    bodyPayload.test_strings = raw ? raw.split(',').map((s) => s.trim()) : [];
                } else if (customInput.value !== '') {
                    bodyPayload.custom_input = customInput.value;
                }

                const res = await fetch(testUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken || '',
                    },
                    body: JSON.stringify(bodyPayload),
                });
                const data = await res.json();
                renderFriendlyExecutionResult(outDiv, data, mode);
            } catch (err) {
                renderFriendlyExecutionResult(outDiv, { error: `Erro de comunicação: ${err.message}` }, mode);
            } finally {
                testBtn.disabled = false;
                testBtn.textContent = '▶ Testar meu código';
            }
        });

        topRow.append(customInput, testBtn);
        testBox.append(topRow, outDiv);
        container.appendChild(testBox);
    }

    // Foto complementar da resolução (opcional, especialmente útil para LFA/rascunhos)
    if (cfg.allow_resolution_image !== false) {
        const photoBox = document.createElement('div');
        photoBox.className = 'mt-3 p-3 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs';
        photoBox.innerHTML = `
            <div>
                <span class="font-bold text-slate-800 block">Foto complementar da resolução (Opcional)</span>
                <span class="text-slate-500">Anexe uma foto do rascunho ou diagrama no papel, se desejar.</span>
            </div>
        `;
        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/*';
        fileInput.className = 'text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-100 file:text-indigo-700 hover:file:bg-indigo-200';
        fileInput.addEventListener('change', () => {
            onResolutionFileChange?.(fileInput.files?.[0] || null);
        });
        photoBox.appendChild(fileInput);
        container.appendChild(photoBox);
    }

    return {
        getAnswer: () => currentSerializedAnswer,
    };
}
