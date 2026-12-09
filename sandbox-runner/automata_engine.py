"""
Motor de Linguagens Formais e Automatos (LFA) para o Corujinha.
Suporta:
- Expressoes Regulares (ER)
- Automatos Finitos Deterministicos (AFD / DFA)
- Automatos Finitos Nao-Deterministicos (AFN / NFA com transicoes epsilon)
- Automatos com Pilha (AP / PDA)
- Maquinas de Turing (MT / TM)
Inclui verificacao de equivalencia formal entre AFD/AFN/ER e simulacao com limite de passos.
"""

from collections import deque
from typing import Any, Dict, FrozenSet, List, Optional, Set, Tuple

EPSILON_SYMBOLS = {"", "ε", "epsilon", "&", "λ"}
MAX_SIMULATION_STEPS = 5000


def is_epsilon(sym: str) -> bool:
    return sym in EPSILON_SYMBOLS


# ---------------------------------------------------------------------------
# Parser & Conversor de Expressao Regular -> AFN (Thompson) -> AFD
# ---------------------------------------------------------------------------

def _regex_add_concat(expr: str) -> str:
    """Insere operador explicito '.' de concatenacao."""
    out: List[str] = []
    expr = expr.replace(" ", "")
    for i, ch in enumerate(expr):
        if i > 0:
            prev = expr[i - 1]
            prev_is_val = prev not in "(|+"
            curr_is_val = ch not in ")|+*"
            if prev_is_val and curr_is_val:
                out.append(".")
        out.append(ch)
    return "".join(out)


def _regex_to_postfix(expr: str) -> str:
    """Converte ER (aceita '|' ou '+' como uniao, '*' Fecho de Kleene, '+' pos-fixo? Nao: uniao = '|' ou '+')."""
    # Normaliza '+' como uniao '|' apenas quando usado entre operandos;
    # para evitar ambiguidade, aceitamos '|' e '+' como uniao (padrao academico BR)
    # e '*' como Kleene.
    normalized = expr.replace("+", "|")
    with_concat = _regex_add_concat(normalized)
    prec = {"*": 3, ".": 2, "|": 1}
    output: List[str] = []
    stack: List[str] = []

    for ch in with_concat:
        if ch == "(":
            stack.append(ch)
        elif ch == ")":
            while stack and stack[-1] != "(":
                output.append(stack.pop())
            if not stack:
                raise ValueError("Parenteses desbalanceados na expressao regular.")
            stack.pop()
        elif ch in prec:
            while stack and stack[-1] != "(" and prec.get(stack[-1], 0) >= prec[ch]:
                output.append(stack.pop())
            stack.append(ch)
        else:
            output.append(ch)

    while stack:
        top = stack.pop()
        if top == "(":
            raise ValueError("Parenteses desbalanceados na expressao regular.")
        output.append(top)

    return "".join(output)


def regex_to_nfa(expr: str) -> Dict[str, Any]:
    if expr.strip() == "":
        return {
            "initial": "q0",
            "accepting": ["q0"],
            "alphabet": [],
            "transitions": [],
        }

    postfix = _regex_to_postfix(expr)
    state_counter = 0

    def new_state() -> str:
        nonlocal state_counter
        s = f"q{state_counter}"
        state_counter += 1
        return s

    stack: List[Tuple[str, str, List[Dict[str, str]]]] = []
    alphabet: Set[str] = set()

    for ch in postfix:
        if ch == "*":
            if not stack:
                raise ValueError("Operador '*' sem operando na expressao regular.")
            s1, e1, t1 = stack.pop()
            ns, ne = new_state(), new_state()
            trans = list(t1) + [
                {"from": ns, "symbol": "ε", "to": s1},
                {"from": ns, "symbol": "ε", "to": ne},
                {"from": e1, "symbol": "ε", "to": s1},
                {"from": e1, "symbol": "ε", "to": ne},
            ]
            stack.append((ns, ne, trans))
        elif ch == ".":
            if len(stack) < 2:
                raise ValueError("Concatenacao invalida na expressao regular.")
            s2, e2, t2 = stack.pop()
            s1, e1, t1 = stack.pop()
            trans = list(t1) + list(t2) + [{"from": e1, "symbol": "ε", "to": s2}]
            stack.append((s1, e2, trans))
        elif ch == "|":
            if len(stack) < 2:
                raise ValueError("Uniao '|' invalida na expressao regular.")
            s2, e2, t2 = stack.pop()
            s1, e1, t1 = stack.pop()
            ns, ne = new_state(), new_state()
            trans = list(t1) + list(t2) + [
                {"from": ns, "symbol": "ε", "to": s1},
                {"from": ns, "symbol": "ε", "to": s2},
                {"from": e1, "symbol": "ε", "to": ne},
                {"from": e2, "symbol": "ε", "to": ne},
            ]
            stack.append((ns, ne, trans))
        else:
            ns, ne = new_state(), new_state()
            sym = "ε" if ch in ("ε", "&", "λ") else ch
            if sym != "ε":
                alphabet.add(sym)
            stack.append((ns, ne, [{"from": ns, "symbol": sym, "to": ne}]))

    if len(stack) != 1:
        raise ValueError("Expressao regular mal formada.")

    start, accept, transitions = stack[0]
    return {
        "initial": start,
        "accepting": [accept],
        "alphabet": sorted(alphabet),
        "transitions": transitions,
    }


def nfa_to_dfa(automaton: Dict[str, Any], forced_alphabet: Optional[List[str]] = None) -> Dict[str, Any]:
    initial = str(automaton.get("initial", "q0"))
    accepting = set(str(s) for s in automaton.get("accepting", []))
    transitions = automaton.get("transitions", [])

    adj: Dict[Tuple[str, str], Set[str]] = {}
    inferred_alphabet: Set[str] = set()
    for t in transitions:
        frm = str(t.get("from", ""))
        sym = str(t.get("symbol", ""))
        to = str(t.get("to", ""))
        key = (frm, "" if is_epsilon(sym) else sym)
        adj.setdefault(key, set()).add(to)
        if not is_epsilon(sym):
            inferred_alphabet.add(sym)

    alphabet = sorted(set(forced_alphabet or []) | inferred_alphabet)

    def eps_closure(states: Set[str]) -> FrozenSet[str]:
        closure = set(states)
        queue = deque(states)
        while queue:
            curr = queue.popleft()
            for nxt in adj.get((curr, ""), set()):
                if nxt not in closure:
                    closure.add(nxt)
                    queue.append(nxt)
        return frozenset(closure)

    start_set = eps_closure({initial})
    visited: Dict[FrozenSet[str], str] = {start_set: "S0"}
    queue = deque([start_set])
    dfa_transitions: List[Dict[str, str]] = []
    dfa_accepting: List[str] = []

    while queue:
        curr_set = queue.popleft()
        curr_name = visited[curr_set]
        if any(s in accepting for s in curr_set):
            dfa_accepting.append(curr_name)

        for sym in alphabet:
            next_raw: Set[str] = set()
            for s in curr_set:
                next_raw |= adj.get((s, sym), set())
            next_set = eps_closure(next_raw)
            if next_set not in visited:
                visited[next_set] = f"S{len(visited)}"
                queue.append(next_set)
            dfa_transitions.append({
                "from": curr_name,
                "symbol": sym,
                "to": visited[next_set],
            })

    return {
        "initial": "S0",
        "accepting": dfa_accepting,
        "alphabet": alphabet,
        "transitions": dfa_transitions,
    }


def simulate_dfa(dfa: Dict[str, Any], word: str) -> bool:
    trans_map: Dict[Tuple[str, str], str] = {}
    for t in dfa.get("transitions", []):
        trans_map[(str(t["from"]), str(t["symbol"]))] = str(t["to"])

    curr = str(dfa.get("initial", "S0"))
    accepting = set(str(s) for s in dfa.get("accepting", []))
    for ch in word:
        nxt = trans_map.get((curr, ch))
        if nxt is None:
            return False
        curr = nxt
    return curr in accepting


def check_dfa_equivalence(dfa_a: Dict[str, Any], dfa_b: Dict[str, Any]) -> Tuple[bool, Optional[str]]:
    """
    Verifica se L(dfa_a) == L(dfa_b) via produto cartesiano BFS.
    Retorna (True, None) ou (False, contraexemplo).
    """
    alphabet = sorted(set(dfa_a.get("alphabet", [])) | set(dfa_b.get("alphabet", [])))
    # Completa ambos como AFDs totais sobre o alfabeto unificado
    map_a = {(str(t["from"]), str(t["symbol"])): str(t["to"]) for t in dfa_a.get("transitions", [])}
    map_b = {(str(t["from"]), str(t["symbol"])): str(t["to"]) for t in dfa_b.get("transitions", [])}

    acc_a = set(str(s) for s in dfa_a.get("accepting", []))
    acc_b = set(str(s) for s in dfa_b.get("accepting", []))

    start_a = str(dfa_a.get("initial", ""))
    start_b = str(dfa_b.get("initial", ""))

    visited: Set[Tuple[str, str]] = {(start_a, start_b)}
    queue: deque = deque([(start_a, start_b, "")])

    while queue:
        sa, sb, path = queue.popleft()
        in_a = sa in acc_a
        in_b = sb in acc_b
        if in_a != in_b:
            return False, path

        for sym in alphabet:
            na = map_a.get((sa, sym), "__DEAD_A__")
            nb = map_b.get((sb, sym), "__DEAD_B__")
            pair = (na, nb)
            if pair not in visited:
                visited.add(pair)
                queue.append((na, nb, path + sym))

    return True, None


# ---------------------------------------------------------------------------
# Simulador de Automato com Pilha (AP / PDA)
# ---------------------------------------------------------------------------

def simulate_pda(pda: Dict[str, Any], word: str) -> Dict[str, Any]:
    """
    Simula AP nao-deterministico por busca em largura com limite de passos.
    Cada transicao: {from, read, pop, push, to}
    """
    initial = str(pda.get("initial", "q0"))
    initial_stack = str(pda.get("initial_stack", "Z"))
    accepting = set(str(s) for s in pda.get("accepting", []))
    accept_by_empty_stack = bool(pda.get("accept_by_empty_stack", False))
    transitions = pda.get("transitions", [])

    start_cfg = (initial, 0, initial_stack)
    visited = {start_cfg}
    queue = deque([start_cfg])
    steps = 0

    while queue and steps < MAX_SIMULATION_STEPS:
        steps += 1
        state, idx, stack = queue.popleft()

        if idx == len(word):
            if state in accepting or (accept_by_empty_stack and stack == ""):
                return {"accepted": True, "steps": steps, "halted": True}

        top = stack[0] if stack else ""
        rest_stack = stack[1:] if stack else ""

        for t in transitions:
            if str(t.get("from", "")) != state:
                continue
            read_sym = str(t.get("read", ""))
            pop_sym = str(t.get("pop", ""))
            push_sym = str(t.get("push", ""))
            to_state = str(t.get("to", ""))

            # Verifica leitura da fita
            if is_epsilon(read_sym):
                next_idx = idx
            elif idx < len(word) and word[idx] == read_sym:
                next_idx = idx + 1
            else:
                continue

            # Verifica desempilhamento
            if is_epsilon(pop_sym):
                base_stack = stack
            elif top == pop_sym:
                base_stack = rest_stack
            else:
                continue

            # Empilha (push_sym com topo a esquerda)
            new_stack = base_stack if is_epsilon(push_sym) else (push_sym + base_stack)
            if len(new_stack) > 128:
                continue

            cfg = (to_state, next_idx, new_stack)
            if cfg not in visited:
                visited.add(cfg)
                queue.append(cfg)

    return {"accepted": False, "steps": steps, "halted": steps < MAX_SIMULATION_STEPS}


# ---------------------------------------------------------------------------
# Simulador de Maquina de Turing (MT / TM)
# ---------------------------------------------------------------------------

def simulate_tm(tm: Dict[str, Any], word: str) -> Dict[str, Any]:
    """
    Simula Maquina de Turing com fita infinita a direita/esquerda.
    Cada transicao: {from, read, write, move ('L'|'R'|'S'), to}
    """
    initial = str(tm.get("initial", "q0"))
    blank = str(tm.get("blank", "_"))
    accepting = set(str(s) for s in tm.get("accepting", []))
    transitions = tm.get("transitions", [])

    trans_map: Dict[Tuple[str, str], Dict[str, str]] = {}
    for t in transitions:
        trans_map[(str(t.get("from", "")), str(t.get("read", "")))] = {
            "write": str(t.get("write", blank)),
            "move": str(t.get("move", "R")).upper(),
            "to": str(t.get("to", "")),
        }

    tape: Dict[int, str] = {i: ch for i, ch in enumerate(word)}
    head = 0
    state = initial
    steps = 0

    while steps < MAX_SIMULATION_STEPS:
        if state in accepting:
            break
        curr_sym = tape.get(head, blank)
        rule = trans_map.get((state, curr_sym))
        if rule is None:
            break

        tape[head] = rule["write"]
        if rule["move"] == "R":
            head += 1
        elif rule["move"] == "L":
            head -= 1
        state = rule["to"]
        steps += 1

    # Reconstroi conteudo da fita sem brancos nas extremidades
    if tape:
        min_i = min(tape.keys())
        max_i = max(tape.keys())
        raw_tape = "".join(tape.get(i, blank) for i in range(min_i, max_i + 1)).strip(blank)
    else:
        raw_tape = ""

    return {
        "accepted": state in accepting,
        "output_tape": raw_tape,
        "steps": steps,
        "halted": steps < MAX_SIMULATION_STEPS,
    }


# ---------------------------------------------------------------------------
# Ponto de entrada de avaliacao
# ---------------------------------------------------------------------------

def evaluate_automata_request(payload: Dict[str, Any]) -> Dict[str, Any]:
    mode = payload.get("mode", "grade")
    direction = payload.get("direction", "expression_to_automaton")
    automata_type = payload.get("automata_type", "dfa")
    alphabet = [str(s) for s in payload.get("alphabet", []) if str(s) != ""]

    try:
        if mode == "test_only":
            student_sub = payload.get("student_submission")
            strings = [str(s) for s in payload.get("test_strings", [""])]
            results = []

            if direction == "automaton_to_expression":
                dfa = nfa_to_dfa(regex_to_nfa(str(student_sub or "")), alphabet)
                for w in strings:
                    results.append({"input": w, "accepted": simulate_dfa(dfa, w)})
            elif automata_type in ("dfa", "nfa"):
                dfa = nfa_to_dfa(student_sub, alphabet)
                for w in strings:
                    results.append({"input": w, "accepted": simulate_dfa(dfa, w)})
            elif automata_type == "pda":
                for w in strings:
                    sim = simulate_pda(student_sub, w)
                    results.append({"input": w, "accepted": sim["accepted"], "steps": sim["steps"]})
            elif automata_type == "tm":
                for w in strings:
                    sim = simulate_tm(student_sub, w)
                    results.append({
                        "input": w,
                        "accepted": sim["accepted"],
                        "output_tape": sim["output_tape"],
                        "steps": sim["steps"],
                    })

            return {"ok": True, "results": results}

        # Modo grade
        teacher_sub = payload.get("teacher_submission")
        student_sub = payload.get("student_submission")
        fixed_cases = payload.get("fixed_cases", [])
        random_strings = [str(s) for s in payload.get("random_strings", [])]
        check_equiv = bool(payload.get("check_formal_equivalence", True))

        all_cases: List[Dict[str, Any]] = []
        for fc in fixed_cases:
            all_cases.append({
                "input": str(fc.get("input", "")),
                "expected_accept": fc.get("expected_accept"),
                "expected_tape": fc.get("expected_tape"),
                "is_public": bool(fc.get("is_public", False)),
                "type": "fixed",
            })
        for rs in random_strings:
            all_cases.append({
                "input": rs,
                "expected_accept": None,
                "expected_tape": None,
                "is_public": False,
                "type": "random",
            })

        is_equivalent = True
        counterexample: Optional[str] = None
        evaluated_cases: List[Dict[str, Any]] = []
        passed_count = 0

        if direction == "automaton_to_expression" or automata_type in ("dfa", "nfa"):
            if direction == "automaton_to_expression":
                teacher_dfa = nfa_to_dfa(regex_to_nfa(str(teacher_sub or "")), alphabet)
                student_dfa = nfa_to_dfa(regex_to_nfa(str(student_sub or "")), alphabet)
            else:
                teacher_dfa = nfa_to_dfa(teacher_sub, alphabet)
                student_dfa = nfa_to_dfa(student_sub, alphabet)

            if check_equiv:
                is_equivalent, counterexample = check_dfa_equivalence(teacher_dfa, student_dfa)

            for c in all_cases:
                w = c["input"]
                expected_acc = c["expected_accept"] if c["expected_accept"] is not None else simulate_dfa(teacher_dfa, w)
                student_acc = simulate_dfa(student_dfa, w)
                passed = (expected_acc == student_acc)
                if passed:
                    passed_count += 1
                evaluated_cases.append({
                    "input": w if c["is_public"] else None,
                    "type": c["type"],
                    "is_public": c["is_public"],
                    "passed": passed,
                    "expected_accept": expected_acc if c["is_public"] else None,
                    "student_accept": student_acc,
                })

        elif automata_type == "pda":
            for c in all_cases:
                w = c["input"]
                t_sim = simulate_pda(teacher_sub, w) if c["expected_accept"] is None else {"accepted": bool(c["expected_accept"])}
                s_sim = simulate_pda(student_sub, w)
                passed = (t_sim["accepted"] == s_sim["accepted"])
                if passed:
                    passed_count += 1
                else:
                    is_equivalent = False
                    if counterexample is None:
                        counterexample = w
                evaluated_cases.append({
                    "input": w if c["is_public"] else None,
                    "type": c["type"],
                    "is_public": c["is_public"],
                    "passed": passed,
                    "expected_accept": t_sim["accepted"] if c["is_public"] else None,
                    "student_accept": s_sim["accepted"],
                })

        elif automata_type == "tm":
            for c in all_cases:
                w = c["input"]
                t_sim = simulate_tm(teacher_sub, w)
                s_sim = simulate_tm(student_sub, w)
                expected_acc = c["expected_accept"] if c["expected_accept"] is not None else t_sim["accepted"]
                expected_tape = c["expected_tape"] if c["expected_tape"] is not None else t_sim["output_tape"]
                passed = (expected_acc == s_sim["accepted"]) and (
                    not expected_acc or expected_tape == s_sim["output_tape"]
                )
                if passed:
                    passed_count += 1
                else:
                    is_equivalent = False
                    if counterexample is None:
                        counterexample = w
                evaluated_cases.append({
                    "input": w if c["is_public"] else None,
                    "type": c["type"],
                    "is_public": c["is_public"],
                    "passed": passed,
                    "expected_accept": expected_acc if c["is_public"] else None,
                    "student_accept": s_sim["accepted"],
                    "student_tape": s_sim["output_tape"],
                })

        return {
            "ok": True,
            "is_equivalent": is_equivalent,
            "counterexample": counterexample,
            "passed_count": passed_count,
            "total_count": len(all_cases),
            "cases": evaluated_cases,
        }

    except Exception as exc:
        return {"ok": False, "error": str(exc)}
