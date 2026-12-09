/**
 * Editor / Visualizador interativo de Autômatos (AFD, AFN, AP/PDA e Máquina de Turing) em SVG.
 */

export function createAutomataEditor({
    container,
    automataType = 'dfa',
    initialAutomaton = null,
    readOnly = false,
    onChange,
}) {
    let type = automataType;
    let state = normalizeAutomaton(initialAutomaton, type);
    let selectedState = null;
    let draggingState = null;
    let zoom = 1;
    let panX = 0;
    let panY = 0;
    const BASE_W = 640;
    const BASE_H = 280;

    function normalizeAutomaton(raw, currentType) {
        if (raw && typeof raw === 'object' && Array.isArray(raw.states)) {
            return {
                initial: raw.initial || (raw.states[0]?.id ?? 'q0'),
                initial_stack: raw.initial_stack || 'Z',
                blank: raw.blank || '_',
                accepting: Array.isArray(raw.accepting) ? [...raw.accepting] : [],
                states: raw.states.map((s, idx) => ({
                    id: String(s.id || `q${idx}`),
                    x: Number(s.x ?? 90 + (idx % 4) * 140),
                    y: Number(s.y ?? 90 + Math.floor(idx / 4) * 120),
                })),
                transitions: Array.isArray(raw.transitions) ? raw.transitions.map((t) => ({ ...t })) : [],
            };
        }

        return {
            initial: 'q0',
            initial_stack: 'Z',
            blank: '_',
            accepting: [],
            states: [
                { id: 'q0', x: 100, y: 140 },
                { id: 'q1', x: 280, y: 140 },
            ],
            transitions: [],
        };
    }

    function notify() {
        onChange?.(structuredClone(state));
    }

    function formatTransitionLabel(t) {
        if (type === 'pda') {
            return `${t.read || 'ε'}, ${t.pop || 'ε'} / ${t.push || 'ε'}`;
        }
        if (type === 'tm') {
            return `${t.read || '_'} / ${t.write || '_'}, ${t.move || 'R'}`;
        }
        return t.symbol || 'ε';
    }

    function render() {
        container.innerHTML = '';

        // Barra flutuante de ações de estado (canto superior esquerdo dentro do canvas, com ícones Lucide)
        const svgWrapper = document.createElement('div');
        svgWrapper.className = 'relative w-full';

        if (!readOnly) {
            const actionBar = document.createElement('div');
            actionBar.className = 'absolute top-2.5 left-2.5 z-10 inline-flex items-center gap-1 bg-white/95 border border-magnolia-200 rounded-xl p-1 shadow-xs text-xs font-heading';

            const makeIconBtn = ({ title, svgPath, onClick, activeClass = '', disabled = false }) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.title = title;
                btn.disabled = disabled;
                btn.className = `cursor-pointer inline-flex items-center gap-1.5 px-2.5 h-7 rounded-lg font-semibold transition disabled:opacity-40 disabled:cursor-not-allowed ${activeClass || 'hover:bg-royal-purple-50 text-cloud-burst-900'}`;
                btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">${svgPath}</svg>`;
                btn.addEventListener('click', onClick);
                return btn;
            };

            const addBtn = makeIconBtn({
                title: 'Novo Estado',
                svgPath: '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/>',
                activeClass: 'bg-royal-purple-800 text-white hover:bg-royal-purple-900',
                onClick: () => {
                    let idx = state.states.length;
                    while (state.states.some((s) => s.id === `q${idx}`)) {
                        idx++;
                    }
                    const newId = `q${idx}`;
                    state.states.push({
                        id: newId,
                        x: Math.round(panX + 120 + ((idx * 80) % 360)),
                        y: Math.round(panY + 120),
                    });
                    selectedState = newId;
                    render();
                    notify();
                },
            });
            const addLbl = document.createElement('span');
            addLbl.textContent = 'Estado';
            addBtn.appendChild(addLbl);
            actionBar.appendChild(addBtn);

            const sep = document.createElement('span');
            sep.className = 'w-px h-5 bg-magnolia-200 mx-0.5';
            actionBar.appendChild(sep);

            const isInit = Boolean(selectedState && state.initial === selectedState);
            const initBtn = makeIconBtn({
                title: selectedState ? `Definir ${selectedState} como Inicial` : 'Selecione um estado para definir como Inicial',
                svgPath: '<circle cx="12" cy="12" r="10"/><polyline points="12 16 16 12 12 8"/><line x1="8" y1="12" x2="16" y2="12"/>',
                activeClass: isInit ? 'bg-royal-purple-100 text-royal-purple-900 ring-1 ring-royal-purple-300' : 'hover:bg-royal-purple-50 text-cloud-burst-800',
                disabled: !selectedState,
                onClick: () => {
                    if (!selectedState) return;
                    state.initial = selectedState;
                    render();
                    notify();
                },
            });
            actionBar.appendChild(initBtn);

            const isAcc = Boolean(selectedState && state.accepting.includes(selectedState));
            const accBtn = makeIconBtn({
                title: selectedState ? (isAcc ? `Remover Aceitação (${selectedState})` : `Marcar ${selectedState} como Final`) : 'Selecione um estado para marcar como Final',
                svgPath: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
                activeClass: isAcc ? 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300' : 'hover:bg-emerald-50 text-emerald-700',
                disabled: !selectedState,
                onClick: () => {
                    if (!selectedState) return;
                    if (isAcc) {
                        state.accepting = state.accepting.filter((s) => s !== selectedState);
                    } else {
                        state.accepting.push(selectedState);
                    }
                    render();
                    notify();
                },
            });
            actionBar.appendChild(accBtn);

            const delBtn = makeIconBtn({
                title: selectedState ? `Excluir estado ${selectedState}` : 'Selecione um estado para excluir',
                svgPath: '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
                activeClass: 'hover:bg-rose-50 text-rose-600',
                disabled: !selectedState || state.states.length <= 1,
                onClick: () => {
                    if (!selectedState || state.states.length <= 1) return;
                    state.states = state.states.filter((s) => s.id !== selectedState);
                    state.accepting = state.accepting.filter((s) => s !== selectedState);
                    state.transitions = state.transitions.filter((t) => t.from !== selectedState && t.to !== selectedState);
                    if (state.initial === selectedState) {
                        state.initial = state.states[0]?.id || 'q0';
                    }
                    selectedState = null;
                    render();
                    notify();
                },
            });
            actionBar.appendChild(delBtn);

            const selBadge = document.createElement('span');
            selBadge.className = 'px-2 text-[11px] font-mono text-cloud-burst-600';
            selBadge.textContent = selectedState ? `[${selectedState}]` : 'Clique em um estado';
            actionBar.appendChild(selBadge);

            svgWrapper.appendChild(actionBar);
        }

        // Controles de Zoom (canto superior direito)
        const zoomBar = document.createElement('div');
        zoomBar.className = 'absolute top-2.5 right-2.5 z-10 inline-flex items-center gap-1 bg-white/95 border border-magnolia-200 rounded-xl p-1 shadow-xs text-xs font-heading';

        const zoomOutBtn = document.createElement('button');
        zoomOutBtn.type = 'button';
        zoomOutBtn.textContent = '−';
        zoomOutBtn.title = 'Diminuir zoom';
        zoomOutBtn.className = 'cursor-pointer w-7 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-900 font-bold flex items-center justify-center';

        const zoomResetBtn = document.createElement('button');
        zoomResetBtn.type = 'button';
        zoomResetBtn.textContent = `${Math.round(zoom * 100)}%`;
        zoomResetBtn.title = 'Resetar zoom';
        zoomResetBtn.className = 'cursor-pointer px-2 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-800 font-semibold';

        const zoomInBtn = document.createElement('button');
        zoomInBtn.type = 'button';
        zoomInBtn.textContent = '+';
        zoomInBtn.title = 'Aumentar zoom';
        zoomInBtn.className = 'cursor-pointer w-7 h-7 rounded-lg hover:bg-royal-purple-50 text-cloud-burst-900 font-bold flex items-center justify-center';

        zoomBar.append(zoomOutBtn, zoomResetBtn, zoomInBtn);

        const svgNS = 'http://www.w3.org/2000/svg';
        const markerId = `arrow-head-${Math.random().toString(36).slice(2, 9)}`;
        const svg = document.createElementNS(svgNS, 'svg');
        const applyViewBox = () => {
            const vw = BASE_W / zoom;
            const vh = BASE_H / zoom;
            svg.setAttribute('viewBox', `${panX} ${panY} ${vw} ${vh}`);
            zoomResetBtn.textContent = `${Math.round(zoom * 100)}%`;
        };
        applyViewBox();
        svg.setAttribute('class', 'w-full h-72 bg-white border border-magnolia-200 rounded-2xl select-none shadow-2xs cursor-grab');

        const setZoom = (nextZoom) => {
            const clamped = Math.max(0.4, Math.min(2.5, Number(nextZoom.toFixed(2))));
            const oldW = BASE_W / zoom;
            const oldH = BASE_H / zoom;
            const newW = BASE_W / clamped;
            const newH = BASE_H / clamped;
            panX += (oldW - newW) / 2;
            panY += (oldH - newH) / 2;
            zoom = clamped;
            applyViewBox();
        };

        zoomInBtn.addEventListener('click', () => setZoom(zoom + 0.15));
        zoomOutBtn.addEventListener('click', () => setZoom(zoom - 0.15));
        zoomResetBtn.addEventListener('click', () => {
            zoom = 1;
            panX = 0;
            panY = 0;
            applyViewBox();
        });

        svg.addEventListener('wheel', (e) => {
            e.preventDefault();
            const delta = e.deltaY < 0 ? 0.1 : -0.1;
            setZoom(zoom + delta);
        }, { passive: false });

        const defs = document.createElementNS(svgNS, 'defs');
        const marker = document.createElementNS(svgNS, 'marker');
        marker.setAttribute('id', markerId);
        marker.setAttribute('viewBox', '0 0 10 10');
        marker.setAttribute('markerWidth', '9');
        marker.setAttribute('markerHeight', '9');
        marker.setAttribute('refX', '9');
        marker.setAttribute('refY', '5');
        marker.setAttribute('orient', 'auto-start-reverse');
        marker.setAttribute('markerUnits', 'userSpaceOnUse');
        const poly = document.createElementNS(svgNS, 'path');
        poly.setAttribute('d', 'M 0 1.5 L 10 5 L 0 8.5 z');
        poly.setAttribute('fill', '#2e1c59');
        marker.appendChild(poly);
        defs.appendChild(marker);
        svg.appendChild(defs);

        const stateMap = new Map(state.states.map((s) => [s.id, s]));

        // Agrupar transições entre mesmo par (from, to)
        const grouped = new Map();
        state.transitions.forEach((t) => {
            const key = `${t.from}->${t.to}`;
            if (!grouped.has(key)) {
                grouped.set(key, []);
            }
            grouped.get(key).push(formatTransitionLabel(t));
        });

        grouped.forEach((labels, key) => {
            const [fromId, toId] = key.split('->');
            const fromS = stateMap.get(fromId);
            const toS = stateMap.get(toId);
            if (!fromS || !toS) return;

            const labelText = labels.join(', ');

            if (fromId === toId) {
                const path = document.createElementNS(svgNS, 'path');
                const d = `M ${fromS.x - 12} ${fromS.y - 22} C ${fromS.x - 28} ${fromS.y - 68}, ${fromS.x + 28} ${fromS.y - 68}, ${fromS.x + 12} ${fromS.y - 22}`;
                path.setAttribute('d', d);
                path.setAttribute('fill', 'none');
                path.setAttribute('stroke', '#334155');
                path.setAttribute('stroke-width', '1.8');
                path.setAttribute('marker-end', `url(#${markerId})`);
                svg.appendChild(path);

                const txt = document.createElementNS(svgNS, 'text');
                txt.setAttribute('x', String(fromS.x));
                txt.setAttribute('y', String(fromS.y - 60));
                txt.setAttribute('text-anchor', 'middle');
                txt.setAttribute('class', 'text-[11px] font-mono fill-slate-800 font-semibold');
                txt.textContent = labelText;
                svg.appendChild(txt);
            } else {
                const dx = toS.x - fromS.x;
                const dy = toS.y - fromS.y;
                const dist = Math.hypot(dx, dy) || 1;
                const ux = dx / dist;
                const uy = dy / dist;
                const r = 24;
                const hasReverse = grouped.has(`${toId}->${fromId}`);
                const offset = hasReverse ? 18 : 0;
                const nx = -uy * offset;
                const ny = ux * offset;

                const sx = fromS.x + ux * r;
                const sy = fromS.y + uy * r;
                const ex = toS.x - ux * r;
                const ey = toS.y - uy * r;
                const cx = (sx + ex) / 2 + nx;
                const cy = (sy + ey) / 2 + ny;

                const path = document.createElementNS(svgNS, 'path');
                path.setAttribute('d', `M ${sx} ${sy} Q ${cx} ${cy} ${ex} ${ey}`);
                path.setAttribute('fill', 'none');
                path.setAttribute('stroke', '#334155');
                path.setAttribute('stroke-width', '1.8');
                path.setAttribute('marker-end', `url(#${markerId})`);
                svg.appendChild(path);

                const txt = document.createElementNS(svgNS, 'text');
                txt.setAttribute('x', String(cx));
                txt.setAttribute('y', String(cy - 6));
                txt.setAttribute('text-anchor', 'middle');
                txt.setAttribute('class', 'text-[11px] font-mono fill-slate-800 font-semibold');
                txt.textContent = labelText;
                svg.appendChild(txt);
            }
        });

        // Estados
        state.states.forEach((s) => {
            const g = document.createElementNS(svgNS, 'g');
            g.setAttribute('class', readOnly ? 'cursor-default' : 'cursor-pointer');

            if (s.id === state.initial) {
                const initArrow = document.createElementNS(svgNS, 'line');
                initArrow.setAttribute('x1', String(s.x - 46));
                initArrow.setAttribute('y1', String(s.y));
                initArrow.setAttribute('x2', String(s.x - 25));
                initArrow.setAttribute('y2', String(s.y));
                initArrow.setAttribute('stroke', '#0f172a');
                initArrow.setAttribute('stroke-width', '2');
                initArrow.setAttribute('marker-end', `url(#${markerId})`);
                g.appendChild(initArrow);
            }

            const circle = document.createElementNS(svgNS, 'circle');
            circle.setAttribute('cx', String(s.x));
            circle.setAttribute('cy', String(s.y));
            circle.setAttribute('r', '24');
            circle.setAttribute('fill', selectedState === s.id ? '#eeecfb' : '#ffffff');
            circle.setAttribute('stroke', selectedState === s.id ? '#623bae' : '#2e1c59');
            circle.setAttribute('stroke-width', selectedState === s.id ? '2.5' : '2');
            g.appendChild(circle);

            if (state.accepting.includes(s.id)) {
                const inner = document.createElementNS(svgNS, 'circle');
                inner.setAttribute('cx', String(s.x));
                inner.setAttribute('cy', String(s.y));
                inner.setAttribute('r', '19');
                inner.setAttribute('fill', 'none');
                inner.setAttribute('stroke', '#059669');
                inner.setAttribute('stroke-width', '2');
                g.appendChild(inner);
            }

            const txt = document.createElementNS(svgNS, 'text');
            txt.setAttribute('x', String(s.x));
            txt.setAttribute('y', String(s.y + 4));
            txt.setAttribute('text-anchor', 'middle');
            txt.setAttribute('class', 'text-xs font-bold fill-slate-900 pointer-events-none');
            txt.textContent = s.id;
            g.appendChild(txt);

            if (!readOnly) {
                g.addEventListener('mousedown', (e) => {
                    e.stopPropagation();
                    selectedState = s.id;
                    draggingState = s;
                });
                g.addEventListener('click', (e) => {
                    e.stopPropagation();
                    selectedState = s.id;
                    render();
                });
            }

            svg.appendChild(g);
        });

        let isPanning = false;
        let panStartX = 0;
        let panStartY = 0;
        let originPanX = 0;
        let originPanY = 0;

        svg.addEventListener('mousedown', (e) => {
            if (draggingState) return;
            isPanning = true;
            panStartX = e.clientX;
            panStartY = e.clientY;
            originPanX = panX;
            originPanY = panY;
            svg.classList.remove('cursor-grab');
            svg.classList.add('cursor-grabbing');
        });

        const clientToSvg = (clientX, clientY) => {
            const ctm = svg.getScreenCTM();
            if (ctm) {
                const pt = svg.createSVGPoint();
                pt.x = clientX;
                pt.y = clientY;
                return pt.matrixTransform(ctm.inverse());
            }
            const rect = svg.getBoundingClientRect();
            const vw = BASE_W / zoom;
            const vh = BASE_H / zoom;
            return {
                x: panX + ((clientX - rect.left) / rect.width) * vw,
                y: panY + ((clientY - rect.top) / rect.height) * vh,
            };
        };

        svg.addEventListener('mousemove', (e) => {
            if (!readOnly && draggingState) {
                const svgPt = clientToSvg(e.clientX, e.clientY);
                draggingState.x = Math.round(svgPt.x);
                draggingState.y = Math.round(svgPt.y);
                render();
                return;
            }

            if (isPanning) {
                const rect = svg.getBoundingClientRect();
                const vw = BASE_W / zoom;
                const vh = BASE_H / zoom;
                const scale = Math.min(rect.width / vw, rect.height / vh) || 1;
                const dx = (e.clientX - panStartX) / scale;
                const dy = (e.clientY - panStartY) / scale;
                panX = originPanX - dx;
                panY = originPanY - dy;
                applyViewBox();
            }
        });

        const stopPanOrDrag = () => {
            if (isPanning) {
                isPanning = false;
                svg.classList.remove('cursor-grabbing');
                svg.classList.add('cursor-grab');
            }
            if (!readOnly && draggingState) {
                draggingState = null;
                notify();
            }
        };

        svg.addEventListener('mouseup', stopPanOrDrag);
        svg.addEventListener('mouseleave', stopPanOrDrag);

        svgWrapper.append(zoomBar, svg);
        container.appendChild(svgWrapper);

        // Formulário e tabela de transições
        if (!readOnly) {
            const transBox = document.createElement('div');
            transBox.className = 'mt-3 p-3 bg-magnolia-50 border border-magnolia-200 rounded-2xl space-y-2 text-xs';

            const addRow = document.createElement('div');
            addRow.className = 'flex flex-wrap items-center gap-2';

            const makeStateSelect = () => {
                const sel = document.createElement('select');
                sel.className = 'px-2.5 py-1.5 rounded-xl border border-magnolia-300 bg-white text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';
                state.states.forEach((s) => {
                    const opt = document.createElement('option');
                    opt.value = s.id;
                    opt.textContent = s.id;
                    sel.appendChild(opt);
                });
                return sel;
            };

            const fromSel = makeStateSelect();
            const toSel = makeStateSelect();

            const symInput = document.createElement('input');
            symInput.type = 'text';
            symInput.placeholder = type === 'tm' ? 'lê (ex: a ou _)' : 'lê (ex: a ou ε)';
            symInput.className = 'px-2.5 py-1.5 rounded-xl border border-magnolia-300 bg-white w-28 font-mono text-cloud-burst-950 focus:border-royal-purple-800 focus:outline-none';

            addRow.append('De:', fromSel, 'Para:', toSel, 'Lê:', symInput);

            let popInput = null;
            let pushInput = null;
            let writeInput = null;
            let moveSel = null;

            if (type === 'pda') {
                popInput = document.createElement('input');
                popInput.type = 'text';
                popInput.placeholder = 'desempilha (Z/ε)';
                popInput.className = 'px-2 py-1 rounded border border-slate-300 bg-white w-24 font-mono';

                pushInput = document.createElement('input');
                pushInput.type = 'text';
                pushInput.placeholder = 'empilha (AZ/ε)';
                pushInput.className = 'px-2 py-1 rounded border border-slate-300 bg-white w-24 font-mono';

                addRow.append('Desempilha:', popInput, 'Empilha:', pushInput);
            } else if (type === 'tm') {
                writeInput = document.createElement('input');
                writeInput.type = 'text';
                writeInput.placeholder = 'escreve (ex: X)';
                writeInput.className = 'px-2 py-1 rounded border border-slate-300 bg-white w-24 font-mono';

                moveSel = document.createElement('select');
                moveSel.className = 'px-2 py-1 rounded border border-slate-300 bg-white';
                [
                    { v: 'R', l: 'Direita (R)' },
                    { v: 'L', l: 'Esquerda (L)' },
                    { v: 'S', l: 'Parado (S)' },
                ].forEach((m) => {
                    const opt = document.createElement('option');
                    opt.value = m.v;
                    opt.textContent = m.l;
                    moveSel.appendChild(opt);
                });
                addRow.append('Escreve:', writeInput, 'Move:', moveSel);
            }

            const addTransBtn = document.createElement('button');
            addTransBtn.type = 'button';
            addTransBtn.textContent = '+ Transição';
            addTransBtn.className = 'cursor-pointer px-3 py-1.5 rounded-xl bg-cloud-burst-900 text-white font-semibold font-heading hover:bg-cloud-burst-950 transition';
            addTransBtn.addEventListener('click', () => {
                const entry = {
                    from: fromSel.value,
                    to: toSel.value,
                };
                if (type === 'pda') {
                    entry.read = symInput.value.trim() || 'ε';
                    entry.pop = popInput.value.trim() || 'ε';
                    entry.push = pushInput.value.trim() || 'ε';
                } else if (type === 'tm') {
                    entry.read = symInput.value.trim() || '_';
                    entry.write = writeInput.value.trim() || '_';
                    entry.move = moveSel.value || 'R';
                } else {
                    entry.symbol = symInput.value.trim() || 'ε';
                }
                state.transitions.push(entry);
                render();
                notify();
            });
            addRow.appendChild(addTransBtn);
            transBox.appendChild(addRow);

            if (state.transitions.length > 0) {
                const list = document.createElement('div');
                list.className = 'flex flex-wrap gap-1.5 pt-1';
                state.transitions.forEach((t, idx) => {
                    const pill = document.createElement('span');
                    pill.className = 'inline-flex items-center gap-1.5 px-2 py-1 rounded bg-white border border-slate-300 font-mono';
                    pill.textContent = `${t.from} --(${formatTransitionLabel(t)})--> ${t.to}`;
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.textContent = '✕';
                    rm.className = 'text-red-600 font-bold hover:text-red-800';
                    rm.addEventListener('click', () => {
                        state.transitions.splice(idx, 1);
                        render();
                        notify();
                    });
                    pill.appendChild(rm);
                    list.appendChild(pill);
                });
                transBox.appendChild(list);
            }

            container.appendChild(transBox);
        }
    }

    render();
    notify();

    return {
        getValue: () => structuredClone(state),
        setType: (newType) => {
            type = newType;
            render();
            notify();
        },
        setAutomaton: (raw) => {
            state = normalizeAutomaton(raw, type);
            render();
            notify();
        },
    };
}
