import { openConfirmDialog, openNoticeDialog, openPromptDialog } from './dialog-modal';

/**
 * Motor visual Scratch-like (Programação por Blocos) do Corujinha baseado exclusivamente no Google Blockly (renderer "zelos").
 */

function registerCustomBlocks(Blockly, pythonGenerator) {
    if (!Blockly.Blocks['corujinha_program_start']) {
        Blockly.Blocks['corujinha_program_start'] = {
            init() {
                this.appendDummyInput()
                    .appendField('▶ Início do Programa');
                this.setNextStatement(true, null);
                this.setColour('#f59e0b');
                this.setTooltip('Ponto de partida do algoritmo. Blocos soltos fora desta sequência são ignorados.');
            },
        };
        pythonGenerator.forBlock['corujinha_program_start'] = () => '';
    }

    if (!Blockly.Blocks['corujinha_read_int']) {
        Blockly.Blocks['corujinha_read_int'] = {
            init() {
                this.appendDummyInput()
                    .appendField('ler inteiro em')
                    .appendField(new Blockly.FieldVariable('x'), 'VAR');
                this.setPreviousStatement(true, null);
                this.setNextStatement(true, null);
                this.setColour('#0284c7');
            },
        };
        pythonGenerator.forBlock['corujinha_read_int'] = (block, generator) => {
            const varName = generator.nameDB_.getName(block.getFieldValue('VAR'), Blockly.Names.NameType.VARIABLE);
            return `${varName} = int(input().strip())\n`;
        };
    }

    if (!Blockly.Blocks['corujinha_read_float']) {
        Blockly.Blocks['corujinha_read_float'] = {
            init() {
                this.appendDummyInput()
                    .appendField('ler decimal em')
                    .appendField(new Blockly.FieldVariable('x'), 'VAR');
                this.setPreviousStatement(true, null);
                this.setNextStatement(true, null);
                this.setColour('#0284c7');
            },
        };
        pythonGenerator.forBlock['corujinha_read_float'] = (block, generator) => {
            const varName = generator.nameDB_.getName(block.getFieldValue('VAR'), Blockly.Names.NameType.VARIABLE);
            return `${varName} = float(input().strip())\n`;
        };
    }

    if (!Blockly.Blocks['corujinha_read_text']) {
        Blockly.Blocks['corujinha_read_text'] = {
            init() {
                this.appendDummyInput()
                    .appendField('ler texto em')
                    .appendField(new Blockly.FieldVariable('texto'), 'VAR');
                this.setPreviousStatement(true, null);
                this.setNextStatement(true, null);
                this.setColour('#0284c7');
            },
        };
        pythonGenerator.forBlock['corujinha_read_text'] = (block, generator) => {
            const varName = generator.nameDB_.getName(block.getFieldValue('VAR'), Blockly.Names.NameType.VARIABLE);
            return `${varName} = input()\n`;
        };
    }
}

function buildToolbox() {
    return {
        kind: 'categoryToolbox',
        contents: [
            {
                kind: 'category',
                name: 'Entrada / Saída',
                colour: '#0284c7',
                contents: [
                    { kind: 'block', type: 'corujinha_program_start' },
                    { kind: 'block', type: 'corujinha_read_int' },
                    { kind: 'block', type: 'corujinha_read_float' },
                    { kind: 'block', type: 'corujinha_read_text' },
                    { kind: 'block', type: 'text_print' },
                ],
            },
            {
                kind: 'category',
                name: 'Controle',
                colour: '#d97706',
                contents: [
                    { kind: 'block', type: 'controls_if' },
                    { kind: 'block', type: 'controls_ifelse' },
                    { kind: 'block', type: 'controls_repeat_ext' },
                    { kind: 'block', type: 'controls_whileUntil' },
                    { kind: 'block', type: 'controls_for' },
                    { kind: 'block', type: 'controls_flow_statements' },
                ],
            },
            {
                kind: 'category',
                name: 'Lógica e Matemática',
                colour: '#059669',
                contents: [
                    { kind: 'block', type: 'logic_compare' },
                    { kind: 'block', type: 'logic_operation' },
                    { kind: 'block', type: 'logic_negate' },
                    { kind: 'block', type: 'logic_boolean' },
                    { kind: 'block', type: 'math_number' },
                    { kind: 'block', type: 'math_arithmetic' },
                    { kind: 'block', type: 'math_modulo' },
                    { kind: 'block', type: 'math_round' },
                ],
            },
            {
                kind: 'category',
                name: 'Texto e Listas',
                colour: '#0d9488',
                contents: [
                    { kind: 'block', type: 'text' },
                    { kind: 'block', type: 'text_join' },
                    { kind: 'block', type: 'text_length' },
                    { kind: 'block', type: 'lists_create_with' },
                    { kind: 'block', type: 'lists_length' },
                    { kind: 'block', type: 'lists_getIndex' },
                ],
            },
            {
                kind: 'category',
                name: 'Variáveis',
                colour: '#7c3aed',
                custom: 'VARIABLE',
            },
            {
                kind: 'category',
                name: 'Funções',
                colour: '#db2777',
                custom: 'PROCEDURE',
            },
        ],
    };
}

function renderEnvironmentError(container) {
    container.innerHTML = '';
    const box = document.createElement('div');
    box.className = 'rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold font-heading text-rose-700';
    box.textContent = 'Ambiente não configurado corretamente';
    container.appendChild(box);
}

export function createBlockProgrammingEditor({
    container,
    initialBlocks = null,
    autoInsertStartBlock = true,
    onChange,
}) {
    let workspace = null;
    let pythonGen = null;
    let BlocklyRef = null;
    let stepTimer = null;

    const generateCodeFromWorkspace = () => {
        if (!workspace || !pythonGen) return 'pass\n';
        const startBlocks = workspace.getBlocksByType('corujinha_program_start', false);
        if (startBlocks.length > 0) {
            pythonGen.init(workspace);
            let code = pythonGen.blockToCode(startBlocks[0]);
            if (Array.isArray(code)) code = code[0];
            return pythonGen.finish(code || 'pass\n');
        }
        return pythonGen.workspaceToCode(workspace) || 'pass\n';
    };

    container.innerHTML = '<div class="rounded-2xl border border-magnolia-200 bg-magnolia-50/60 px-4 py-6 text-xs font-heading text-cloud-burst-600">Carregando editor de blocos...</div>';

    (async () => {
        try {
            const Blockly = await import('blockly');
            const { pythonGenerator } = await import('blockly/python');
            BlocklyRef = Blockly;
            pythonGen = pythonGenerator;

            try {
                const ptBr = await import('blockly/msg/pt-br');
                const messages = ptBr?.default && typeof ptBr.default === 'object' ? ptBr.default : ptBr;
                if (messages && typeof messages === 'object') {
                    Blockly.setLocale(messages);
                }
            } catch {
                // locale opcional
            }

            if (Blockly.dialog) {
                Blockly.dialog.setAlert((message, callback) => {
                    openNoticeDialog({
                        title: 'Programação por Blocos',
                        message: String(message ?? ''),
                        okText: 'Entendi',
                    }).then(() => callback?.());
                });

                Blockly.dialog.setConfirm((message, callback) => {
                    openConfirmDialog({
                        title: 'Confirmar ação',
                        message: String(message ?? ''),
                        confirmText: 'Confirmar',
                        cancelText: 'Cancelar',
                        tone: 'warning',
                    }).then((ok) => callback?.(Boolean(ok)));
                });

                Blockly.dialog.setPrompt((message, defaultValue, callback) => {
                    openPromptDialog({
                        title: 'Programação por Blocos',
                        message: String(message ?? ''),
                        defaultValue: String(defaultValue ?? ''),
                        confirmText: 'Confirmar',
                        cancelText: 'Cancelar',
                    }).then((val) => callback?.(val));
                });
            }

            registerCustomBlocks(Blockly, pythonGenerator);

            container.innerHTML = '';
            const frameDiv = document.createElement('div');
            frameDiv.className = 'w-full rounded-2xl border border-magnolia-300 bg-white p-1.5 shadow-2xs relative';

            const zoomBar = document.createElement('div');
            zoomBar.className = 'absolute top-3 right-3 z-20 inline-flex items-center gap-1 bg-white/95 border border-magnolia-200 rounded-xl p-1 shadow-xs text-xs font-heading';

            const zoomOutBtn = document.createElement('button');
            zoomOutBtn.type = 'button';
            zoomOutBtn.textContent = '−';
            zoomOutBtn.title = 'Diminuir zoom';
            zoomOutBtn.className = 'cursor-pointer w-7 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-900 font-bold flex items-center justify-center';

            const zoomResetBtn = document.createElement('button');
            zoomResetBtn.type = 'button';
            zoomResetBtn.textContent = '78%';
            zoomResetBtn.title = 'Resetar zoom';
            zoomResetBtn.className = 'cursor-pointer px-2 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-800 font-semibold';

            const zoomInBtn = document.createElement('button');
            zoomInBtn.type = 'button';
            zoomInBtn.textContent = '+';
            zoomInBtn.title = 'Aumentar zoom';
            zoomInBtn.className = 'cursor-pointer w-7 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-900 font-bold flex items-center justify-center';

            const stepBtn = document.createElement('button');
            stepBtn.type = 'button';
            stepBtn.textContent = '⏭ Passo a passo';
            stepBtn.title = 'Destacar a sequência de blocos passo a passo';
            stepBtn.className = 'cursor-pointer px-2.5 h-7 rounded-lg bg-royal-purple-100 hover:bg-royal-purple-200 text-royal-purple-900 font-bold ml-1';

            zoomBar.append(zoomOutBtn, zoomResetBtn, zoomInBtn, stepBtn);

            const wsDiv = document.createElement('div');
            wsDiv.className = 'w-full h-[460px] bg-white relative';

            const previewBar = document.createElement('details');
            previewBar.className = 'mt-2 rounded-xl border border-magnolia-200 bg-magnolia-50/60 px-3 py-2 text-xs';
            const previewSummary = document.createElement('summary');
            previewSummary.className = 'cursor-pointer font-bold font-heading text-cloud-burst-800 select-none';
            previewSummary.textContent = 'Pré-visualização do código gerado (Python)';
            const previewCode = document.createElement('pre');
            previewCode.className = 'mt-2 font-mono text-[11px] bg-[#1e1e1e] text-emerald-300 p-2.5 rounded-xl overflow-x-auto whitespace-pre-wrap';
            previewBar.append(previewSummary, previewCode);

            frameDiv.append(zoomBar, wsDiv, previewBar);
            container.appendChild(frameDiv);

            workspace = Blockly.inject(wsDiv, {
                toolbox: buildToolbox(),
                renderer: 'zelos',
                sounds: true,
                trashcan: true,
                grid: { spacing: 20, length: 3, colour: '#e2e8f0', snap: true },
                zoom: {
                    controls: true,
                    wheel: true,
                    startScale: 0.78,
                    maxScale: 1.5,
                    minScale: 0.4,
                    scaleSpeed: 1.15,
                },
            });

            const updateZoomLabel = () => {
                zoomResetBtn.textContent = `${Math.round(workspace.scale * 100)}%`;
            };
            zoomInBtn.addEventListener('click', () => {
                workspace.zoomCenter(1);
                updateZoomLabel();
            });
            zoomOutBtn.addEventListener('click', () => {
                workspace.zoomCenter(-1);
                updateZoomLabel();
            });
            zoomResetBtn.addEventListener('click', () => {
                workspace.setScale(0.78);
                workspace.scrollCenter();
                updateZoomLabel();
            });
            updateZoomLabel();

            const syncResize = () => {
                if (wsDiv.offsetWidth > 0 && wsDiv.offsetHeight > 0) {
                    Blockly.svgResize(workspace);
                }
            };
            if (typeof ResizeObserver !== 'undefined') {
                const ro = new ResizeObserver(() => syncResize());
                ro.observe(wsDiv);
            }
            requestAnimationFrame(syncResize);
            setTimeout(syncResize, 100);

            if (initialBlocks && typeof initialBlocks === 'object' && initialBlocks.blocks) {
                Blockly.serialization.workspaces.load(initialBlocks, workspace);
            } else if (autoInsertStartBlock) {
                const startBlk = workspace.newBlock('corujinha_program_start');
                startBlk.initSvg();
                startBlk.render();
                startBlk.moveBy(40, 30);
            }

            // Execução passo a passo visual (destaca cada bloco na ordem de execução)
            stepBtn.addEventListener('click', () => {
                if (stepTimer) {
                    clearInterval(stepTimer);
                    stepTimer = null;
                    workspace.highlightBlock(null);
                    stepBtn.textContent = '⏭ Passo a passo';
                    return;
                }

                const startBlocks = workspace.getBlocksByType('corujinha_program_start', false);
                const roots = startBlocks.length > 0 ? [startBlocks[0]] : workspace.getTopBlocks(true);
                const sequence = [];
                const stmtType = Blockly.inputs?.inputTypes?.STATEMENT ?? Blockly.inputTypes?.STATEMENT ?? 3;
                const collectChain = (blk) => {
                    let cur = blk;
                    while (cur) {
                        sequence.push(cur.id);
                        for (const input of cur.inputList || []) {
                            if (input.type === stmtType && input.connection?.targetBlock()) {
                                collectChain(input.connection.targetBlock());
                            }
                        }
                        cur = cur.getNextBlock();
                    }
                };
                roots.forEach(collectChain);

                if (sequence.length === 0) return;

                let idx = 0;
                stepBtn.textContent = '⏹ Parar';
                workspace.highlightBlock(sequence[0]);
                stepTimer = setInterval(() => {
                    idx++;
                    if (idx >= sequence.length) {
                        clearInterval(stepTimer);
                        stepTimer = null;
                        workspace.highlightBlock(null);
                        stepBtn.textContent = '⏭ Passo a passo';
                        return;
                    }
                    workspace.highlightBlock(sequence[idx]);
                }, 650);
            });

            const emit = () => {
                const serialized = Blockly.serialization.workspaces.save(workspace);
                const code = generateCodeFromWorkspace();
                previewCode.textContent = code;
                onChange?.({
                    engine: 'blockly',
                    blocks: serialized,
                    generated_code: code,
                });
            };

            workspace.addChangeListener((event) => {
                if (event.type === Blockly.Events.VIEWPORT_CHANGE) {
                    updateZoomLabel();
                }
                if (!event.isUiEvent) {
                    emit();
                }
            });

            emit();
        } catch {
            renderEnvironmentError(container);
        }
    })();

    return {
        getValue: () => {
            if (!workspace || !BlocklyRef || !pythonGen) {
                return { engine: 'blockly', blocks: null, generated_code: '' };
            }
            return {
                engine: 'blockly',
                blocks: BlocklyRef.serialization.workspaces.save(workspace),
                generated_code: generateCodeFromWorkspace(),
            };
        },
        setBlocks: (newState) => {
            if (workspace && BlocklyRef && newState && typeof newState === 'object') {
                BlocklyRef.serialization.workspaces.load(newState, workspace);
            }
        },
    };
}
