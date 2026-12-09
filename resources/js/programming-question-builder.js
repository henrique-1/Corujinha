/**
 * Orquestrador do formulário de criação/edição de questões de Programação & LFA (Professor).
 */

import { createBlockProgrammingEditor } from './block-programming-engine';
import { createCodeEditor, LANGUAGE_TEMPLATES } from './code-editor-widget';
import { createAutomataEditor } from './automata-editor';
import { automatonToRegex, regexToAutomaton, regexToLatex } from './automata-converter';
import { renderFriendlyExecutionResult } from './execution-result-renderer';
import { renderFormula } from './math-helper';
import {
    animatePulseFeedback,
    animateStaggerIn,
    renderSandboxSkeleton,
    withViewTransition,
} from './motion-helpers';

export function initProgrammingQuestionBuilder() {
    const root = document.getElementById('programming-question-builder');
    if (!root) return;

    const configInput = document.getElementById('programming_config_input');
    const answerTypeInput = document.getElementById('programming_answer_type_input');
    if (!configInput || !answerTypeInput) return;

    let initialConfig = {};
    try {
        initialConfig = JSON.parse(configInput.value || '{}') || {};
    } catch {
        initialConfig = {};
    }

    let currentMode = root.dataset.initialMode || 'block_programming';

    const state = {
        language: initialConfig.language || 'portugol',
        teacher_blocks: initialConfig.teacher_blocks || null,
        starter_blocks: initialConfig.starter_blocks || null,
        teacher_generated_code: initialConfig.teacher_generated_code || '',
        teacher_code: initialConfig.teacher_code || LANGUAGE_TEMPLATES[initialConfig.language || 'portugol'] || '',
        starter_code: initialConfig.starter_code || '',
        automata_direction: initialConfig.automata_direction || 'expression_to_automaton',
        automata_type: initialConfig.automata_type || 'dfa',
        alphabet: Array.isArray(initialConfig.alphabet) ? initialConfig.alphabet : ['a', 'b'],
        given_expression: initialConfig.given_expression || '',
        given_automaton: initialConfig.given_automaton || null,
        teacher_expression: initialConfig.teacher_expression || '',
        teacher_automaton: initialConfig.teacher_automaton || null,
        check_formal_equivalence: initialConfig.check_formal_equivalence ?? true,
        allow_test_run: initialConfig.allow_test_run ?? true,
        allow_resolution_image: initialConfig.allow_resolution_image ?? true,
        random_cases_count: Number(initialConfig.random_cases_count ?? 3),
        timeout_ms: Number(initialConfig.timeout_ms ?? 8000),
        random_input_schema: Array.isArray(initialConfig.random_input_schema) ? initialConfig.random_input_schema : [],
        test_cases: Array.isArray(initialConfig.test_cases) ? initialConfig.test_cases : [
            { label: 'Exemplo 1', input: '', expected_output: '', expected_accept: true, is_public: true },
        ],
    };

    const syncInput = () => {
        answerTypeInput.value = currentMode;
        configInput.value = JSON.stringify(state);
    };

    // Mounts
    const blockMount = document.getElementById('pg-teacher-blocks-mount');
    const starterBlocksMount = document.getElementById('pg-starter-blocks-mount');
    const codeMount = document.getElementById('pg-teacher-code-mount');
    const starterCodeMount = document.getElementById('pg-starter-code-mount');
    const teacherAutomataMount = document.getElementById('pg-teacher-automata-mount');
    const givenAutomataMount = document.getElementById('pg-given-automata-mount');

    let blockEditor = null;
    if (blockMount) {
        blockEditor = createBlockProgrammingEditor({
            container: blockMount,
            initialBlocks: state.teacher_blocks,
            autoInsertStartBlock: true,
            onChange: ({ blocks, generated_code }) => {
                state.teacher_blocks = blocks;
                state.teacher_generated_code = generated_code;
                syncInput();
            },
        });
    }

    if (starterBlocksMount) {
        createBlockProgrammingEditor({
            container: starterBlocksMount,
            initialBlocks: state.starter_blocks,
            autoInsertStartBlock: false,
            onChange: ({ blocks }) => {
                state.starter_blocks = blocks;
                syncInput();
            },
        });
    }

    let teacherCodeEditor = null;
    if (codeMount) {
        teacherCodeEditor = createCodeEditor({
            container: codeMount,
            initialCode: state.teacher_code,
            language: state.language,
            onChange: (code) => {
                state.teacher_code = code;
                syncInput();
            },
        });
    }

    let starterCodeEditor = null;
    if (starterCodeMount) {
        starterCodeEditor = createCodeEditor({
            container: starterCodeMount,
            initialCode: state.starter_code,
            language: state.language,
            placeholder: '// Código inicial opcional exibido ao estudante...',
            onChange: (code) => {
                state.starter_code = code;
                syncInput();
            },
        });
    }

    let isSyncingLfa = false;
    const renderExprPreview = (elId, expr) => {
        const el = document.getElementById(elId);
        if (!el) return;
        const latex = regexToLatex(expr);
        if (!latex) {
            el.innerHTML = '<span class="text-xs text-slate-400 italic">Pré-visualização da fórmula (KaTeX)</span>';
            return;
        }
        el.innerHTML = renderFormula(latex, false);
    };

    let teacherAutomataEditor = null;
    if (teacherAutomataMount) {
        teacherAutomataEditor = createAutomataEditor({
            container: teacherAutomataMount,
            automataType: state.automata_type,
            initialAutomaton: state.teacher_automaton,
            onChange: (aut) => {
                state.teacher_automaton = aut;
                if (!isSyncingLfa && (state.automata_type === 'dfa' || state.automata_type === 'nfa')) {
                    const synthesized = automatonToRegex(aut);
                    if (synthesized) {
                        isSyncingLfa = true;
                        state.given_expression = synthesized;
                        const exprEl = document.getElementById('pg-lfa-given-expression');
                        if (exprEl) exprEl.value = synthesized;
                        renderExprPreview('pg-lfa-given-expr-preview', synthesized);
                        isSyncingLfa = false;
                    }
                }
                syncInput();
            },
        });
    }

    let givenAutomataEditor = null;
    if (givenAutomataMount) {
        givenAutomataEditor = createAutomataEditor({
            container: givenAutomataMount,
            automataType: state.automata_type,
            initialAutomaton: state.given_automaton,
            onChange: (aut) => {
                state.given_automaton = aut;
                if (!isSyncingLfa && (state.automata_type === 'dfa' || state.automata_type === 'nfa')) {
                    const synthesized = automatonToRegex(aut);
                    if (synthesized) {
                        isSyncingLfa = true;
                        state.teacher_expression = synthesized;
                        const exprEl = document.getElementById('pg-lfa-teacher-expression');
                        if (exprEl) exprEl.value = synthesized;
                        renderExprPreview('pg-lfa-teacher-expr-preview', synthesized);
                        isSyncingLfa = false;
                    }
                }
                syncInput();
            },
        });
    }

    // Seletor de linguagem
    const langSelect = document.getElementById('pg-language-select');
    if (langSelect) {
        langSelect.value = state.language;
        langSelect.addEventListener('change', () => {
            const prevTemplate = LANGUAGE_TEMPLATES[state.language] || '';
            state.language = langSelect.value;
            teacherCodeEditor?.setLanguage(state.language);
            starterCodeEditor?.setLanguage(state.language);
            if (!state.teacher_code.trim() || state.teacher_code === prevTemplate) {
                const nextTpl = LANGUAGE_TEMPLATES[state.language] || '';
                state.teacher_code = nextTpl;
                teacherCodeEditor?.setValue(nextTpl);
            }
            syncInput();
        });
    }

    // Controles LFA
    const lfaDirectionSel = document.getElementById('pg-lfa-direction');
    const lfaTypeSel = document.getElementById('pg-lfa-type');
    const lfaAlphabetInput = document.getElementById('pg-lfa-alphabet');
    const lfaGivenExprInput = document.getElementById('pg-lfa-given-expression');
    const lfaTeacherExprInput = document.getElementById('pg-lfa-teacher-expression');

    const updateLfaVisibility = () => {
        const dirExprToAut = document.getElementById('pg-lfa-dir-expr-to-aut');
        const dirAutToExpr = document.getElementById('pg-lfa-dir-aut-to-expr');
        if (dirExprToAut) dirExprToAut.classList.toggle('hidden', state.automata_direction !== 'expression_to_automaton');
        if (dirAutToExpr) dirAutToExpr.classList.toggle('hidden', state.automata_direction !== 'automaton_to_expression');
    };

    if (lfaDirectionSel) {
        lfaDirectionSel.value = state.automata_direction;
        lfaDirectionSel.addEventListener('change', () => {
            state.automata_direction = lfaDirectionSel.value;
            updateLfaVisibility();
            syncInput();
        });
        updateLfaVisibility();
    }

    if (lfaTypeSel) {
        lfaTypeSel.value = state.automata_type;
        lfaTypeSel.addEventListener('change', () => {
            state.automata_type = lfaTypeSel.value;
            teacherAutomataEditor?.setType(state.automata_type);
            givenAutomataEditor?.setType(state.automata_type);
            syncInput();
        });
    }

    if (lfaAlphabetInput) {
        lfaAlphabetInput.value = state.alphabet.join(', ');
        lfaAlphabetInput.addEventListener('input', () => {
            state.alphabet = lfaAlphabetInput.value.split(',').map((s) => s.trim()).filter(Boolean);
            syncInput();
        });
    }

    if (lfaGivenExprInput) {
        lfaGivenExprInput.value = state.given_expression;
        renderExprPreview('pg-lfa-given-expr-preview', state.given_expression);
        lfaGivenExprInput.addEventListener('input', () => {
            state.given_expression = lfaGivenExprInput.value;
            renderExprPreview('pg-lfa-given-expr-preview', state.given_expression);
            if (!isSyncingLfa && (state.automata_type === 'dfa' || state.automata_type === 'nfa')) {
                try {
                    const generated = regexToAutomaton(state.given_expression, state.alphabet);
                    if (generated) {
                        isSyncingLfa = true;
                        state.teacher_automaton = generated;
                        teacherAutomataEditor?.setAutomaton(generated);
                        isSyncingLfa = false;
                    }
                } catch {
                    // Expressão incompleta enquanto usuário digita
                }
            }
            syncInput();
        });
    }

    if (lfaTeacherExprInput) {
        lfaTeacherExprInput.value = state.teacher_expression;
        renderExprPreview('pg-lfa-teacher-expr-preview', state.teacher_expression);
        lfaTeacherExprInput.addEventListener('input', () => {
            state.teacher_expression = lfaTeacherExprInput.value;
            renderExprPreview('pg-lfa-teacher-expr-preview', state.teacher_expression);
            if (!isSyncingLfa && (state.automata_type === 'dfa' || state.automata_type === 'nfa')) {
                try {
                    const generated = regexToAutomaton(state.teacher_expression, state.alphabet);
                    if (generated) {
                        isSyncingLfa = true;
                        state.given_automaton = generated;
                        givenAutomataEditor?.setAutomaton(generated);
                        isSyncingLfa = false;
                    }
                } catch {
                    // Expressão incompleta enquanto usuário digita
                }
            }
            syncInput();
        });
    }

    // Casos de teste fixos
    const casesListEl = document.getElementById('pg-test-cases-list');
    const addCaseBtn = document.getElementById('pg-add-test-case');

    const normalizeCase = (tc, idx = 0) => {
        const inputs = Array.isArray(tc?.inputs) && tc.inputs.length > 0
            ? tc.inputs.map((v) => String(v ?? ''))
            : [String(tc?.input ?? '')];

        return {
            label: tc?.label || `Caso ${idx + 1}`,
            input: inputs[0] || '',
            inputs,
            expected_output: tc?.expected_output ?? '',
            expected_accept: tc?.expected_accept !== false,
            is_public: Boolean(tc?.is_public),
        };
    };

    const renderCases = (animateLatest = false) => {
        if (!casesListEl) return;
        casesListEl.innerHTML = '';
        state.test_cases = state.test_cases.map((tc, idx) => normalizeCase(tc, idx));
        state.test_cases.forEach((tc, idx) => {
            const row = document.createElement('div');
            row.className = 'p-3.5 bg-magnolia-50/70 border border-magnolia-200 rounded-2xl space-y-2.5 text-xs';

            const top = document.createElement('div');
            top.className = 'flex items-center justify-between gap-2 flex-wrap';
            const lblInput = document.createElement('input');
            lblInput.type = 'text';
            lblInput.value = tc.label || `Caso ${idx + 1}`;
            lblInput.placeholder = 'Nome do caso';
            lblInput.className = 'px-3 py-1.5 rounded-xl border border-magnolia-300 bg-white font-bold font-heading text-cloud-burst-950 w-48 focus:border-royal-purple-800 focus:outline-none';
            lblInput.addEventListener('input', () => {
                tc.label = lblInput.value;
                syncInput();
            });

            const pubLabel = document.createElement('label');
            pubLabel.className = 'inline-flex items-center gap-1.5 text-cloud-burst-800 font-medium cursor-pointer';
            const pubChk = document.createElement('input');
            pubChk.type = 'checkbox';
            pubChk.className = 'rounded border-magnolia-300 text-royal-purple-800 focus:ring-royal-purple-600';
            pubChk.checked = Boolean(tc.is_public);
            pubChk.addEventListener('change', () => {
                tc.is_public = pubChk.checked;
                syncInput();
            });
            pubLabel.append(pubChk, 'Visível como exemplo para o aluno');

            const rmBtn = document.createElement('button');
            rmBtn.type = 'button';
            rmBtn.textContent = 'Remover';
            rmBtn.className = 'cursor-pointer text-rose-600 hover:underline font-bold font-heading';
            rmBtn.addEventListener('click', () => {
                state.test_cases.splice(idx, 1);
                renderCases();
                syncInput();
            });

            top.append(lblInput, pubLabel, rmBtn);
            row.appendChild(top);

            if (currentMode === 'formal_automata') {
                const grid = document.createElement('div');
                grid.className = 'grid grid-cols-1 md:grid-cols-2 gap-2';

                const inArea = document.createElement('textarea');
                inArea.rows = 3;
                inArea.value = tc.input || '';
                inArea.placeholder = 'Cadeias de entrada (1 por linha ou separadas por vírgula, ex:\nabb\naabb\nbabb)';
                inArea.className = 'w-full px-3 py-2 rounded-xl border border-magnolia-300 bg-white font-mono text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';
                inArea.addEventListener('input', () => {
                    tc.input = inArea.value;
                    tc.inputs = [inArea.value];
                    syncInput();
                });
                grid.appendChild(inArea);

                const accSel = document.createElement('select');
                accSel.className = 'px-3 py-2 rounded-xl border border-magnolia-300 bg-white text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';
                [
                    { v: 'true', l: 'Deve ACEITAR a cadeia' },
                    { v: 'false', l: 'Deve REJEITAR a cadeia' },
                ].forEach((o) => {
                    const opt = document.createElement('option');
                    opt.value = o.v;
                    opt.textContent = o.l;
                    accSel.appendChild(opt);
                });
                accSel.value = tc.expected_accept === false ? 'false' : 'true';
                accSel.addEventListener('change', () => {
                    tc.expected_accept = accSel.value === 'true';
                    syncInput();
                });
                grid.appendChild(accSel);
                row.appendChild(grid);
            } else {
                const entriesWrap = document.createElement('div');
                entriesWrap.className = 'space-y-2';

                const entriesHeader = document.createElement('div');
                entriesHeader.className = 'flex items-center justify-between gap-2 flex-wrap';
                const entriesHint = document.createElement('span');
                entriesHint.className = 'text-[11px] font-semibold text-cloud-burst-600';
                entriesHint.textContent = `Entradas sequenciais deste caso (${tc.inputs.length}) · Cada entrada alimenta um leia()/input() em sequência nesta execução.`;

                const addEntryBtn = document.createElement('button');
                addEntryBtn.type = 'button';
                addEntryBtn.textContent = '+ Adicionar Entrada neste Caso';
                addEntryBtn.className = 'cursor-pointer px-3 py-1 rounded-lg bg-white border border-royal-purple-300 hover:border-royal-purple-600 text-royal-purple-900 text-[11px] font-bold font-heading transition';
                addEntryBtn.addEventListener('click', () => {
                    tc.inputs.push('');
                    tc.input = tc.inputs[0] || '';
                    renderCases();
                    syncInput();
                    const updatedRow = casesListEl.children[idx];
                    const lastEntry = updatedRow?.querySelector('[data-case-entries]')?.lastElementChild;
                    if (lastEntry) {
                        animateStaggerIn([lastEntry], { duration: 200, y: 6 });
                        lastEntry.querySelector('textarea')?.focus();
                    }
                });

                entriesHeader.append(entriesHint, addEntryBtn);
                entriesWrap.appendChild(entriesHeader);

                const entriesGrid = document.createElement('div');
                entriesGrid.className = 'space-y-2';
                entriesGrid.dataset.caseEntries = 'true';

                tc.inputs.forEach((entryVal, entryIdx) => {
                    const entryRow = document.createElement('div');
                    entryRow.className = 'flex items-start gap-2';

                    const badge = document.createElement('span');
                    badge.className = 'shrink-0 mt-2 px-2 py-0.5 rounded-md bg-royal-purple-100 text-royal-purple-900 font-mono text-[11px] font-bold';
                    badge.textContent = `#${entryIdx + 1}`;

                    const inArea = document.createElement('textarea');
                    inArea.rows = 2;
                    inArea.value = entryVal || '';
                    inArea.placeholder = `Entrada ${entryIdx + 1} (stdin)`;
                    inArea.className = 'flex-1 w-full px-3 py-2 rounded-xl border border-magnolia-300 bg-white font-mono text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';
                    inArea.addEventListener('input', () => {
                        tc.inputs[entryIdx] = inArea.value;
                        if (entryIdx === 0) {
                            tc.input = inArea.value;
                        }
                        syncInput();
                    });

                    entryRow.append(badge, inArea);

                    if (tc.inputs.length > 1) {
                        const rmEntryBtn = document.createElement('button');
                        rmEntryBtn.type = 'button';
                        rmEntryBtn.title = 'Remover entrada';
                        rmEntryBtn.textContent = '×';
                        rmEntryBtn.className = 'cursor-pointer shrink-0 mt-1.5 w-7 h-7 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 text-rose-600 font-bold text-sm flex items-center justify-center transition';
                        rmEntryBtn.addEventListener('click', () => {
                            tc.inputs.splice(entryIdx, 1);
                            tc.input = tc.inputs[0] || '';
                            renderCases();
                            syncInput();
                        });
                        entryRow.appendChild(rmEntryBtn);
                    }

                    entriesGrid.appendChild(entryRow);
                });

                entriesWrap.appendChild(entriesGrid);
                row.appendChild(entriesWrap);
            }

            casesListEl.appendChild(row);
        });

        if (animateLatest && casesListEl.lastElementChild) {
            animateStaggerIn([casesListEl.lastElementChild], { duration: 240, y: 8 });
            animatePulseFeedback(casesListEl.lastElementChild);
        }
    };

    if (addCaseBtn) {
        addCaseBtn.addEventListener('click', () => {
            state.test_cases.push({
                label: `Caso ${state.test_cases.length + 1}`,
                input: '',
                inputs: [''],
                expected_output: '',
                expected_accept: true,
                is_public: false,
            });
            renderCases(true);
            syncInput();
        });
    }

    // Entradas aleatórias
    const randomCountInput = document.getElementById('pg-random-count');
    const randomSchemaList = document.getElementById('pg-random-schema-list');
    const addRandomParamBtn = document.getElementById('pg-add-random-param');

    if (randomCountInput) {
        randomCountInput.value = String(state.random_cases_count);
        randomCountInput.addEventListener('input', () => {
            state.random_cases_count = Math.max(0, Math.min(30, Number(randomCountInput.value || 0)));
            syncInput();
        });
    }

    const renderRandomSchemas = () => {
        if (!randomSchemaList) return;
        randomSchemaList.innerHTML = '';
        state.random_input_schema.forEach((param, idx) => {
            const row = document.createElement('div');
            row.className = 'flex flex-wrap items-center gap-2.5 p-3 bg-magnolia-50/70 border border-magnolia-200 rounded-xl text-xs text-cloud-burst-900';

            const typeSel = document.createElement('select');
            typeSel.className = 'px-3 py-1.5 rounded-xl border border-magnolia-300 bg-white text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';
            [
                { v: 'int', l: 'Número Inteiro' },
                { v: 'float', l: 'Número Decimal' },
                { v: 'string', l: 'Texto (String)' },
                { v: 'int_list', l: 'Lista de Inteiros' },
            ].forEach((o) => {
                const opt = document.createElement('option');
                opt.value = o.v;
                opt.textContent = o.l;
                typeSel.appendChild(opt);
            });
            typeSel.value = param.type || 'int';
            typeSel.addEventListener('change', () => {
                param.type = typeSel.value;
                syncInput();
            });

            const minIn = document.createElement('input');
            minIn.type = 'number';
            minIn.value = String(param.min ?? 1);
            minIn.placeholder = 'Mín';
            minIn.className = 'px-3 py-1.5 rounded-xl border border-magnolia-300 bg-white w-24 focus:border-royal-purple-800 focus:outline-none';
            minIn.addEventListener('input', () => {
                param.min = Number(minIn.value);
                syncInput();
            });

            const maxIn = document.createElement('input');
            maxIn.type = 'number';
            maxIn.value = String(param.max ?? 100);
            maxIn.placeholder = 'Máx';
            maxIn.className = 'px-3 py-1.5 rounded-xl border border-magnolia-300 bg-white w-24 focus:border-royal-purple-800 focus:outline-none';
            maxIn.addEventListener('input', () => {
                param.max = Number(maxIn.value);
                syncInput();
            });

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.textContent = '✕';
            rm.className = 'cursor-pointer ml-auto text-rose-600 font-bold hover:text-rose-800';
            rm.addEventListener('click', () => {
                state.random_input_schema.splice(idx, 1);
                renderRandomSchemas();
                syncInput();
            });

            row.append('Tipo:', typeSel, 'Mín/Tam:', minIn, 'Máx/Tam:', maxIn, rm);
            randomSchemaList.appendChild(row);
        });
    };

    if (addRandomParamBtn) {
        addRandomParamBtn.addEventListener('click', () => {
            state.random_input_schema.push({ type: 'int', min: 1, max: 100 });
            renderRandomSchemas();
            if (randomSchemaList?.lastElementChild) {
                animateStaggerIn([randomSchemaList.lastElementChild], { duration: 200, y: 6 });
            }
            syncInput();
        });
    }

    // Troca de subtipo (blocos / código / autômatos) com View Transitions API
    const subtypeRadios = document.querySelectorAll('input[name="programming_subtype"]');
    const updateModeVisibility = (useTransition = false) => {
        const apply = () => {
            document.getElementById('pg-section-blocks')?.classList.toggle('hidden', currentMode !== 'block_programming');
            document.getElementById('pg-section-code')?.classList.toggle('hidden', currentMode !== 'code_programming');
            document.getElementById('pg-section-automata')?.classList.toggle('hidden', currentMode !== 'formal_automata');
            document.getElementById('pg-random-schema-box')?.classList.toggle('hidden', currentMode === 'formal_automata');
            renderCases();
            syncInput();
        };

        if (useTransition) {
            withViewTransition(apply);
        } else {
            apply();
        }
    };

    subtypeRadios.forEach((radio) => {
        if (radio.value === currentMode) {
            radio.checked = true;
        }
        radio.addEventListener('change', () => {
            if (radio.checked) {
                currentMode = radio.value;
                updateModeVisibility(true);
            }
        });
    });

    // Botão Testar Gabarito
    const testBtn = document.getElementById('pg-test-teacher-btn');
    const testOutput = document.getElementById('pg-test-teacher-output');
    if (testBtn && testOutput) {
        testBtn.addEventListener('click', async () => {
            testBtn.disabled = true;
            const totalEntries = state.test_cases.reduce((sum, tc) => {
                const count = Array.isArray(tc?.inputs) && tc.inputs.length > 0 ? tc.inputs.length : 1;
                return sum + count;
            }, 0);
            renderSandboxSkeleton(testOutput, {
                dark: false,
                rows: Math.max(1, Math.min(3, totalEntries || 1)),
            });
            try {
                const res = await fetch(root.dataset.testUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({
                        answer_type: currentMode,
                        programming_config: state,
                    }),
                });
                const data = await res.json();
                renderFriendlyExecutionResult(testOutput, data, currentMode);
            } catch (err) {
                renderFriendlyExecutionResult(testOutput, { error: `Erro ao testar: ${err.message}` }, currentMode);
            } finally {
                testBtn.disabled = false;
            }
        });
    }

    renderRandomSchemas();
    updateModeVisibility();
}
