"""
Transpilador leve de Portugol Studio (UNIVALI) para Python 3.
Suporta programa/funcao inicio(), variaveis, escreva(), leia(), se/senao,
enquanto, para, faca..enquanto, vetores e funcoes auxiliares.
"""

import re
from typing import List


class PortugolSyntaxError(Exception):
    pass


def transpile_portugol_to_python(source: str) -> str:
    # Remove comentarios de bloco e de linha
    code = re.sub(r"/\*[\s\S]*?\*/", "", source)
    code = re.sub(r"//.*", "", code)
    # Garante que '{', '}' e ';' fora de 'para (...)' quebrem linha em codigo compactado
    code = re.sub(r"\{", "{\n", code)
    code = re.sub(r"\}", "\n}\n", code)

    # Normaliza tokens basicos
    lines = code.splitlines()
    py_lines: List[str] = [
        "import sys, math",
        "_stdin_tokens = sys.stdin.read().split()",
        "_stdin_idx = 0",
        "def _leia(cast_fn=str):",
        "    global _stdin_idx",
        "    if _stdin_idx >= len(_stdin_tokens):",
        "        return cast_fn(0) if cast_fn in (int, float) else ''",
        "    val = _stdin_tokens[_stdin_idx]",
        "    _stdin_idx += 1",
        "    return cast_fn(val)",
        "def _escreva(*args):",
        "    print(''.join(str(a) for a in args), end='')",
    ]

    var_types = {}
    indent = 0
    in_programa = False
    brace_depth = 0
    do_while_stack: List[int] = []

    def emit(text: str) -> None:
        py_lines.append(("    " * indent) + text)

    def translate_expr(expr: str) -> str:
        expr = expr.strip()
        expr = re.sub(r"\bverdadeiro\b", "True", expr)
        expr = re.sub(r"\bfalso\b", "False", expr)
        expr = re.sub(r"\be\b", "and", expr)
        expr = re.sub(r"\bou\b", "or", expr)
        expr = re.sub(r"\bnao\b", "not", expr)
        expr = re.sub(r"!=", "!=", expr)
        expr = expr.replace("&&", " and ").replace("||", " or ")
        expr = re.sub(r"(?<![=!<>])!(?!=)", " not ", expr)
        expr = re.sub(r"\bMatematica\.potencia\s*\(", "math.pow(", expr)
        expr = re.sub(r"\bMatematica\.raiz\s*\(", "math.sqrt(", expr)
        expr = re.sub(r"\bMatematica\.arredondar\s*\(", "round(", expr)
        return expr

    for raw_line in lines:
        line = raw_line.strip()
        if not line:
            continue

        if re.match(r"^inclua\s+biblioteca\b", line):
            continue

        if line.startswith("programa"):
            in_programa = True
            if "{" in line:
                brace_depth += line.count("{")
            continue

        if line == "{":
            brace_depth += 1
            continue

        if line.startswith("}"):
            closing = line.count("}")
            for _ in range(closing):
                brace_depth -= 1
                if indent > 0:
                    indent -= 1
            rest = line.lstrip("}").strip()
            if rest.startswith("senao se"):
                m = re.match(r"senao\s+se\s*\((.*)\)\s*\{?$", rest)
                if m:
                    emit(f"elif {translate_expr(m.group(1))}:")
                    indent += 1
                    if "{" in rest:
                        brace_depth += 1
                    continue
            elif rest.startswith("senao"):
                emit("else:")
                indent += 1
                if "{" in rest:
                    brace_depth += 1
                continue
            elif rest.startswith("enquanto") and do_while_stack:
                m = re.match(r"enquanto\s*\((.*)\)", rest)
                if m:
                    emit(f"    if not ({translate_expr(m.group(1))}): break")
                    do_while_stack.pop()
            continue

        # Definicao de funcao
        m_fn = re.match(r"^funcao\s+(?:[a-zA-Z_]\w*\s+)?([a-zA-Z_]\w*)\s*\(([^)]*)\)\s*\{?$", line)
        if m_fn:
            fn_name = m_fn.group(1)
            raw_params = m_fn.group(2).strip()
            params = []
            if raw_params:
                for p in raw_params.split(","):
                    parts = p.strip().split()
                    if parts:
                        params.append(parts[-1].replace("[]", ""))
            emit(f"def {fn_name}({', '.join(params)}):")
            indent += 1
            if "{" in line:
                brace_depth += 1
            continue

        # Declaracao de variaveis: inteiro x = 0, y
        m_var = re.match(r"^(inteiro|real|cadeia|caracter|logico)\s+(.+)$", line)
        if m_var:
            vtype = m_var.group(1)
            decls = m_var.group(2).rstrip(";")
            default_val = {
                "inteiro": "0",
                "real": "0.0",
                "cadeia": "''",
                "caracter": "''",
                "logico": "False",
            }[vtype]
            cast_name = {
                "inteiro": "int",
                "real": "float",
                "cadeia": "str",
                "caracter": "str",
                "logico": "bool",
            }[vtype]

            for part in re.split(r",(?![^()]*\))", decls):
                part = part.strip()
                if "=" in part:
                    name, val = part.split("=", 1)
                    name = name.strip()
                    var_types[name] = cast_name
                    emit(f"{name} = {translate_expr(val)}")
                else:
                    m_arr = re.match(r"^([a-zA-Z_]\w*)\s*\[(\d+)\]$", part)
                    if m_arr:
                        arr_name, size = m_arr.group(1), int(m_arr.group(2))
                        var_types[arr_name] = cast_name
                        emit(f"{arr_name} = [{default_val}] * {size}")
                    else:
                        var_types[part] = cast_name
                        emit(f"{part} = {default_val}")
            continue

        # escreva(...)
        m_print = re.match(r"^escreva\s*\((.*)\)\s*;?$", line)
        if m_print:
            args = translate_expr(m_print.group(1))
            emit(f"_escreva({args})")
            continue

        # leia(...)
        m_read = re.match(r"^leia\s*\((.*)\)\s*;?$", line)
        if m_read:
            targets = [t.strip() for t in m_read.group(1).split(",") if t.strip()]
            for t in targets:
                base = t.split("[")[0].strip()
                cast_fn = var_types.get(base, "str")
                emit(f"{t} = _leia({cast_fn})")
            continue

        # se (...)
        m_if = re.match(r"^se\s*\((.*)\)\s*\{?$", line)
        if m_if:
            emit(f"if {translate_expr(m_if.group(1))}:")
            indent += 1
            if "{" in line:
                brace_depth += 1
            continue

        # senao se (...)
        m_elif = re.match(r"^senao\s+se\s*\((.*)\)\s*\{?$", line)
        if m_elif:
            if indent > 0:
                indent -= 1
            emit(f"elif {translate_expr(m_elif.group(1))}:")
            indent += 1
            if "{" in line:
                brace_depth += 1
            continue

        # senao
        if re.match(r"^senao\s*\{?$", line):
            if indent > 0:
                indent -= 1
            emit("else:")
            indent += 1
            if "{" in line:
                brace_depth += 1
            continue

        # enquanto (...)
        m_while = re.match(r"^enquanto\s*\((.*)\)\s*\{?$", line)
        if m_while:
            emit(f"while {translate_expr(m_while.group(1))}:")
            indent += 1
            if "{" in line:
                brace_depth += 1
            continue

        # faca {
        if re.match(r"^faca\s*\{?$", line):
            emit("while True:")
            indent += 1
            do_while_stack.append(indent)
            if "{" in line:
                brace_depth += 1
            continue

        # para (inteiro i = 0; i < n; i++)
        m_for = re.match(r"^para\s*\(([^;]+);([^;]+);([^)]+)\)\s*\{?$", line)
        if m_for:
            init_part = m_for.group(1).strip()
            cond_part = translate_expr(m_for.group(2))
            step_part = m_for.group(3).strip()

            init_part = re.sub(r"^(inteiro|real)\s+", "", init_part)
            emit(init_part)
            emit(f"while {cond_part}:")
            indent += 1
            # Suporta i++ ou i-- ou i += k
            if step_part.endswith("++"):
                v = step_part[:-2].strip()
                step_py = f"{v} += 1"
            elif step_part.endswith("--"):
                v = step_part[:-2].strip()
                step_py = f"{v} -= 1"
            else:
                step_py = translate_expr(step_part)
            # Injeta step ao final nao trivial via comentario marcador ou simples execucao
            # Para loops simples, emitimos no topo com flag ou usamos helper:
            py_lines.pop()  # remove while
            emit(f"_first_iter_{indent} = True")
            emit(f"while True:")
            indent += 1
            emit(f"if not _first_iter_{indent - 1}: {step_py}")
            emit(f"_first_iter_{indent - 1} = False")
            emit(f"if not ({cond_part}): break")
            if "{" in line:
                brace_depth += 1
            continue

        # retorne ...
        m_ret = re.match(r"^retorne\s*(.*);?$", line)
        if m_ret:
            emit(f"return {translate_expr(m_ret.group(1))}")
            continue

        # i++ / i--
        if line.rstrip(";").endswith("++"):
            v = line.rstrip(";")[:-2].strip()
            emit(f"{v} += 1")
            continue
        if line.rstrip(";").endswith("--"):
            v = line.rstrip(";")[:-2].strip()
            emit(f"{v} -= 1")
            continue

        # Expressao/atribuicao generica
        emit(translate_expr(line.rstrip(";")))

    if in_programa:
        py_lines.append("if __name__ == '__main__':")
        py_lines.append("    if 'inicio' in globals():")
        py_lines.append("        inicio()")

    return "\n".join(py_lines) + "\n"
