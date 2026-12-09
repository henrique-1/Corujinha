/**
 * Conversor bidirecional em tempo real entre Expressões Regulares e Autômatos Finitos (AFD/AFN),
 * além de formatação LaTeX para renderização com o sistema de fórmulas (KaTeX) do Corujinha.
 */

const EPSILON_SET = new Set(['', 'ε', 'epsilon', '&', 'λ']);

function isEps(sym) {
    return EPSILON_SET.has(String(sym ?? ''));
}

function addExplicitConcat(expr) {
    const clean = expr.replace(/\s+/g, '');
    let out = '';
    for (let i = 0; i < clean.length; i++) {
        const ch = clean[i];
        if (i > 0) {
            const prev = clean[i - 1];
            const prevVal = prev !== '(' && prev !== '|' && prev !== '+';
            const currVal = ch !== ')' && ch !== '|' && ch !== '+' && ch !== '*' && ch !== '?';
            if (prevVal && currVal) {
                out += '.';
            }
        }
        out += ch;
    }
    return out;
}

function toPostfix(expr) {
    const normalized = expr.replace(/\+/g, '|');
    const withConcat = addExplicitConcat(normalized);
    const prec = { '*': 3, '?': 3, '.': 2, '|': 1 };
    const output = [];
    const stack = [];

    for (const ch of withConcat) {
        if (ch === '(') {
            stack.push(ch);
        } else if (ch === ')') {
            while (stack.length && stack[stack.length - 1] !== '(') {
                output.push(stack.pop());
            }
            if (!stack.length) throw new Error('Parênteses desbalanceados');
            stack.pop();
        } else if (prec[ch]) {
            while (stack.length && stack[stack.length - 1] !== '(' && (prec[stack[stack.length - 1]] || 0) >= prec[ch]) {
                output.push(stack.pop());
            }
            stack.push(ch);
        } else {
            output.push(ch);
        }
    }

    while (stack.length) {
        const top = stack.pop();
        if (top === '(') throw new Error('Parênteses desbalanceados');
        output.push(top);
    }

    return output.join('');
}

/**
 * Converte uma Expressão Regular para um AFD minimizado/limpo com coordenadas (x, y) prontas para o SVG.
 */
export function regexToAutomaton(expr, forcedAlphabet = []) {
    const trimmed = String(expr ?? '').trim();
    if (!trimmed) return null;

    const postfix = toPostfix(trimmed);
    let counter = 0;
    const newState = () => `s${counter++}`;
    const stack = [];
    const inferredAlpha = new Set();

    for (const ch of postfix) {
        if (ch === '*') {
            if (!stack.length) throw new Error('Operador * inválido');
            const a = stack.pop();
            const ns = newState();
            const ne = newState();
            stack.push({
                start: ns,
                accept: ne,
                transitions: [
                    ...a.transitions,
                    { from: ns, symbol: 'ε', to: a.start },
                    { from: ns, symbol: 'ε', to: ne },
                    { from: a.accept, symbol: 'ε', to: a.start },
                    { from: a.accept, symbol: 'ε', to: ne },
                ],
            });
        } else if (ch === '?') {
            if (!stack.length) throw new Error('Operador ? inválido');
            const a = stack.pop();
            const ns = newState();
            const ne = newState();
            stack.push({
                start: ns,
                accept: ne,
                transitions: [
                    ...a.transitions,
                    { from: ns, symbol: 'ε', to: a.start },
                    { from: ns, symbol: 'ε', to: ne },
                    { from: a.accept, symbol: 'ε', to: ne },
                ],
            });
        } else if (ch === '.') {
            if (stack.length < 2) throw new Error('Concatenação inválida');
            const b = stack.pop();
            const a = stack.pop();
            stack.push({
                start: a.start,
                accept: b.accept,
                transitions: [
                    ...a.transitions,
                    ...b.transitions,
                    { from: a.accept, symbol: 'ε', to: b.start },
                ],
            });
        } else if (ch === '|') {
            if (stack.length < 2) throw new Error('União inválida');
            const b = stack.pop();
            const a = stack.pop();
            const ns = newState();
            const ne = newState();
            stack.push({
                start: ns,
                accept: ne,
                transitions: [
                    ...a.transitions,
                    ...b.transitions,
                    { from: ns, symbol: 'ε', to: a.start },
                    { from: ns, symbol: 'ε', to: b.start },
                    { from: a.accept, symbol: 'ε', to: ne },
                    { from: b.accept, symbol: 'ε', to: ne },
                ],
            });
        } else {
            const ns = newState();
            const ne = newState();
            const sym = isEps(ch) ? 'ε' : ch;
            if (sym !== 'ε') inferredAlpha.add(sym);
            stack.push({
                start: ns,
                accept: ne,
                transitions: [{ from: ns, symbol: sym, to: ne }],
            });
        }
    }

    if (stack.length !== 1) throw new Error('Expressão regular inválida');
    const nfa = stack[0];
    const alphabet = [...new Set([...(forcedAlphabet || []).filter(Boolean), ...inferredAlpha])].sort();

    // Construção de subconjuntos (AFN -> AFD)
    const adj = new Map();
    for (const t of nfa.transitions) {
        const key = `${t.from}::${isEps(t.symbol) ? '' : t.symbol}`;
        if (!adj.has(key)) adj.set(key, new Set());
        adj.get(key).add(t.to);
    }

    const epsClosure = (states) => {
        const cl = new Set(states);
        const q = [...states];
        while (q.length) {
            const cur = q.shift();
            for (const nxt of adj.get(`${cur}::`) || []) {
                if (!cl.has(nxt)) {
                    cl.add(nxt);
                    q.push(nxt);
                }
            }
        }
        return [...cl].sort();
    };

    const setKey = (arr) => arr.join(',');
    const startSet = epsClosure([nfa.start]);
    const visited = new Map([[setKey(startSet), 'q0']]);
    const queue = [startSet];
    const dfaTransitions = [];
    const accepting = [];

    while (queue.length) {
        const curSet = queue.shift();
        const curName = visited.get(setKey(curSet));
        if (curSet.includes(nfa.accept)) {
            accepting.push(curName);
        }

        for (const sym of alphabet) {
            const nxtRaw = new Set();
            for (const s of curSet) {
                for (const t of adj.get(`${s}::${sym}`) || []) {
                    nxtRaw.add(t);
                }
            }
            if (nxtRaw.size === 0) continue; // Omite estado morto visual para diagrama mais limpo
            const nxtSet = epsClosure([...nxtRaw]);
            const k = setKey(nxtSet);
            if (!visited.has(k)) {
                visited.set(k, `q${visited.size}`);
                queue.push(nxtSet);
            }
            dfaTransitions.push({
                from: curName,
                symbol: sym,
                to: visited.get(k),
            });
        }
    }

    const stateNames = [...visited.values()];
    const count = stateNames.length;
    const states = stateNames.map((id, idx) => {
        if (count <= 4) {
            return { id, x: 95 + idx * 150, y: 140 };
        }
        const angle = (2 * Math.PI * idx) / count - Math.PI;
        return {
            id,
            x: Math.round(320 + 190 * Math.cos(angle)),
            y: Math.round(140 + 95 * Math.sin(angle)),
        };
    });

    return {
        initial: 'q0',
        initial_stack: 'Z',
        blank: '_',
        accepting,
        states,
        transitions: dfaTransitions,
    };
}

/**
 * Converte um Autômato Finito (AFD/AFN) para Expressão Regular equivalente
 * utilizando o algoritmo de Eliminação de Estados (GNFA).
 */
export function automatonToRegex(automaton) {
    if (!automaton || !Array.isArray(automaton.states) || automaton.states.length === 0) {
        return '';
    }

    const accepting = new Set((automaton.accepting || []).map(String));
    if (accepting.size === 0) {
        return '';
    }

    const START = '__GNFA_S__';
    const END = '__GNFA_E__';
    const stateIds = automaton.states.map((s) => String(s.id));
    const allNodes = [START, ...stateIds, END];

    // Tabela de arestas R[u][v]
    const R = new Map();
    const getR = (u, v) => R.get(`${u}->${v}`) ?? null;
    const setR = (u, v, val) => {
        if (val === null || val === undefined) {
            R.delete(`${u}->${v}`);
        } else {
            R.set(`${u}->${v}`, val);
        }
    };

    const union = (a, b) => {
        if (a === null) return b;
        if (b === null) return a;
        if (a === b) return a;
        return `${a}|${b}`;
    };

    const wrap = (r) => {
        if (!r || r.length <= 1) return r;
        // Se já estiver inteiramente entre parênteses balanceados, não duplica
        if (r.startsWith('(') && r.endsWith(')')) {
            let depth = 0;
            let balanced = true;
            for (let i = 0; i < r.length - 1; i++) {
                if (r[i] === '(') depth++;
                else if (r[i] === ')') depth--;
                if (depth === 0) {
                    balanced = false;
                    break;
                }
            }
            if (balanced) return r;
        }
        return `(${r})`;
    };

    const concat = (a, b) => {
        if (a === null || b === null) return null;
        if (a === 'ε') return b;
        if (b === 'ε') return a;
        const left = a.includes('|') ? wrap(a) : a;
        const right = b.includes('|') ? wrap(b) : b;
        return `${left}${right}`;
    };

    const star = (a) => {
        if (a === null || a === 'ε') return 'ε';
        if (a.length === 1) return `${a}*`;
        return `${wrap(a)}*`;
    };

    setR(START, String(automaton.initial || stateIds[0]), 'ε');
    for (const acc of accepting) {
        setR(acc, END, 'ε');
    }

    for (const t of automaton.transitions || []) {
        const frm = String(t.from || '');
        const to = String(t.to || '');
        const sym = isEps(t.symbol ?? t.read) ? 'ε' : String(t.symbol ?? t.read);
        if (frm && to) {
            setR(frm, to, union(getR(frm, to), sym));
        }
    }

    // Elimina cada estado intermediário
    for (const k of stateIds) {
        const rkk = getR(k, k);
        const loop = rkk !== null ? star(rkk) : 'ε';

        for (const i of allNodes) {
            if (i === k) continue;
            const rik = getR(i, k);
            if (rik === null) continue;

            for (const j of allNodes) {
                if (j === k) continue;
                const rkj = getR(k, j);
                if (rkj === null) continue;

                const viaK = concat(concat(rik, loop), rkj);
                setR(i, j, union(getR(i, j), viaK));
            }
        }

        // Remove arestas ligadas a k
        for (const n of allNodes) {
            setR(n, k, null);
            setR(k, n, null);
        }
    }

    return getR(START, END) || '';
}

/**
 * Converte uma Expressão Regular textual para notação LaTeX compatível com KaTeX (math-helper.js).
 */
export function regexToLatex(expr) {
    const raw = String(expr ?? '').trim();
    if (!raw) return '';

    return raw
        .replace(/ε|&|λ/g, '\\varepsilon ')
        .replace(/\||\+/g, ' \\cup ')
        .replace(/\*/g, '^{*}')
        .replace(/\?/g, '^{?}');
}
