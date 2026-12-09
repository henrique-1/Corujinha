/**
 * Editor de código com Syntax Highlighting (VSCode Dark+) e Bracket Pair Colorization
 * para Portugol, C, C++, Java, Python, Node.js e Rust.
 */

export const LANGUAGE_LABELS = {
    portugol: 'Portugol (Portugol Studio)',
    c: 'C (GCC)',
    cpp: 'C++ (G++ 17)',
    java: 'Java (JDK 17+)',
    python: 'Python 3',
    nodejs: 'Node.js (JavaScript)',
    rust: 'Rust',
};

export const LANGUAGE_TEMPLATES = {
    portugol: `programa\n{\n\tfuncao inicio()\n\t{\n\t\tinteiro a, b\n\t\tleia(a, b)\n\t\tescreva(a + b)\n\t}\n}\n`,
    c: `#include <stdio.h>\n\nint main() {\n    int a, b;\n    if (scanf("%d %d", &a, &b) == 2) {\n        printf("%d\\n", a + b);\n    }\n    return 0;\n}\n`,
    cpp: `#include <iostream>\nusing namespace std;\n\nint main() {\n    int a, b;\n    if (cin >> a >> b) {\n        cout << (a + b) << "\\n";\n    }\n    return 0;\n}\n`,
    java: `import java.util.Scanner;\n\npublic class Main {\n    public static void main(String[] args) {\n        Scanner sc = new Scanner(System.in);\n        if (sc.hasNextInt()) {\n            int a = sc.nextInt();\n            int b = sc.nextInt();\n            System.out.println(a + b);\n        }\n    }\n}\n`,
    python: `a = int(input())\nb = int(input())\nprint(a + b)\n`,
    nodejs: `const fs = require('fs');\nconst tokens = fs.readFileSync(0, 'utf8').trim().split(/\\s+/);\nconst a = Number(tokens[0] || 0);\nconst b = Number(tokens[1] || 0);\nconsole.log(a + b);\n`,
    rust: `use std::io::{self, Read};\n\nfn main() {\n    let mut input = String::new();\n    io::stdin().read_to_string(&mut input).unwrap();\n    let nums: Vec<i64> = input.split_whitespace().filter_map(|s| s.parse().ok()).collect();\n    if nums.len() >= 2 {\n        println!("{}", nums[0] + nums[1]);\n    }\n}\n`,
};

const KEYWORDS = {
    portugol: new Set(['programa', 'funcao', 'inicio', 'se', 'senao', 'enquanto', 'para', 'faca', 'escolha', 'caso', 'pare', 'retorne', 'inclua', 'biblioteca', 'verdadeiro', 'falso', 'e', 'ou', 'nao', 'const']),
    c: new Set(['if', 'else', 'for', 'while', 'do', 'switch', 'case', 'break', 'continue', 'return', 'struct', 'typedef', 'sizeof', 'const', 'static', 'extern', 'include', 'define']),
    cpp: new Set(['if', 'else', 'for', 'while', 'do', 'switch', 'case', 'break', 'continue', 'return', 'class', 'struct', 'public', 'private', 'protected', 'namespace', 'using', 'template', 'const', 'auto', 'nullptr', 'true', 'false', 'include']),
    java: new Set(['public', 'private', 'protected', 'class', 'interface', 'extends', 'implements', 'static', 'final', 'void', 'if', 'else', 'for', 'while', 'do', 'switch', 'case', 'break', 'continue', 'return', 'new', 'import', 'package', 'true', 'false', 'null', 'try', 'catch']),
    python: new Set(['def', 'class', 'if', 'elif', 'else', 'for', 'while', 'break', 'continue', 'return', 'import', 'from', 'as', 'in', 'is', 'not', 'and', 'or', 'True', 'False', 'None', 'try', 'except', 'with', 'pass', 'lambda']),
    nodejs: new Set(['const', 'let', 'var', 'function', 'return', 'if', 'else', 'for', 'while', 'do', 'switch', 'case', 'break', 'continue', 'class', 'new', 'import', 'export', 'from', 'require', 'async', 'await', 'try', 'catch', 'true', 'false', 'null', 'undefined']),
    rust: new Set(['fn', 'let', 'mut', 'const', 'if', 'else', 'for', 'while', 'loop', 'match', 'break', 'continue', 'return', 'struct', 'enum', 'impl', 'trait', 'pub', 'use', 'mod', 'true', 'false', 'Some', 'None', 'Ok', 'Err']),
};

const TYPES = new Set([
    'inteiro', 'real', 'cadeia', 'caracter', 'logico', 'vazio',
    'int', 'float', 'double', 'char', 'bool', 'void', 'long', 'short', 'unsigned',
    'String', 'Scanner', 'System', 'Integer', 'Double', 'Boolean',
    'str', 'list', 'dict', 'set', 'tuple', 'print', 'input', 'len', 'range',
    'console', 'Math', 'Number', 'Array', 'Object', 'Promise',
    'i32', 'i64', 'u32', 'u64', 'usize', 'f64', 'Vec', 'Option', 'Result', 'println', 'escreva', 'leia', 'printf', 'scanf', 'cin', 'cout',
]);

const BRACKET_COLORS = ['#ffd700', '#da70d6', '#87cefa'];
const UNEXPECTED_BRACKET_COLOR = '#db6165';
const OPEN_TO_CLOSE = { '(': ')', '{': '}', '[': ']' };
const CLOSE_TO_OPEN = { ')': '(', '}': '{', ']': '[' };

function escapeHtml(str) {
    return str
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function highlightCode(code, language = 'portugol') {
    const kwSet = KEYWORDS[language] || KEYWORDS.portugol;
    const isPython = language === 'python';
    const bracketStack = [];
    const out = [];
    let i = 0;
    const len = code.length;

    while (i < len) {
        const ch = code[i];

        // Comentário de linha (// ou # em Python, #include em C/C++)
        if ((ch === '/' && code[i + 1] === '/') || (isPython && ch === '#')) {
            let end = code.indexOf('\n', i);
            if (end === -1) end = len;
            out.push(`<span style="color:#6a9955;font-style:italic">${escapeHtml(code.slice(i, end))}</span>`);
            i = end;
            continue;
        }

        // Diretivas #include / #define em C/C++
        if (!isPython && ch === '#') {
            let end = code.indexOf('\n', i);
            if (end === -1) end = len;
            out.push(`<span style="color:#c586c0">${escapeHtml(code.slice(i, end))}</span>`);
            i = end;
            continue;
        }

        // Comentário de bloco /* ... */
        if (ch === '/' && code[i + 1] === '*') {
            let end = code.indexOf('*/', i + 2);
            end = end === -1 ? len : end + 2;
            out.push(`<span style="color:#6a9955;font-style:italic">${escapeHtml(code.slice(i, end))}</span>`);
            i = end;
            continue;
        }

        // Strings ("...", '...', `...`)
        if (ch === '"' || ch === "'" || ch === '`') {
            const quote = ch;
            let j = i + 1;
            while (j < len) {
                if (code[j] === '\\') {
                    j += 2;
                    continue;
                }
                if (code[j] === quote) {
                    j++;
                    break;
                }
                if (code[j] === '\n' && quote !== '`') {
                    break;
                }
                j++;
            }
            out.push(`<span style="color:#ce9178">${escapeHtml(code.slice(i, j))}</span>`);
            i = j;
            continue;
        }

        // Bracket Pair Colorization
        if (OPEN_TO_CLOSE[ch]) {
            const depth = bracketStack.length;
            const color = BRACKET_COLORS[depth % BRACKET_COLORS.length];
            const idx = out.length;
            bracketStack.push({ ch, idx, color });
            out.push(`<span style="color:${color};font-weight:700">${escapeHtml(ch)}</span>`);
            i++;
            continue;
        }

        if (CLOSE_TO_OPEN[ch]) {
            const top = bracketStack[bracketStack.length - 1];
            if (top && top.ch === CLOSE_TO_OPEN[ch]) {
                bracketStack.pop();
                out.push(`<span style="color:${top.color};font-weight:700">${escapeHtml(ch)}</span>`);
            } else {
                out.push(`<span style="color:${UNEXPECTED_BRACKET_COLOR};font-weight:700;text-decoration:underline wavy ${UNEXPECTED_BRACKET_COLOR}">${escapeHtml(ch)}</span>`);
            }
            i++;
            continue;
        }

        // Números
        if (/[0-9]/.test(ch) && (i === 0 || !/[a-zA-Z0-9_]/.test(code[i - 1]))) {
            let j = i;
            while (j < len && /[0-9._xXa-fA-F]/.test(code[j])) j++;
            out.push(`<span style="color:#b5cea8">${escapeHtml(code.slice(i, j))}</span>`);
            i = j;
            continue;
        }

        // Identificadores / Palavras-chave
        if (/[a-zA-Z_]/.test(ch)) {
            let j = i;
            while (j < len && /[a-zA-Z0-9_]/.test(code[j])) j++;
            const word = code.slice(i, j);
            if (kwSet.has(word)) {
                out.push(`<span style="color:#c586c0;font-weight:600">${escapeHtml(word)}</span>`);
            } else if (TYPES.has(word)) {
                out.push(`<span style="color:#4ec9b0">${escapeHtml(word)}</span>`);
            } else if (code[j] === '(') {
                out.push(`<span style="color:#dcdcaa">${escapeHtml(word)}</span>`);
            } else {
                out.push(`<span style="color:#9cdcfe">${escapeHtml(word)}</span>`);
            }
            i = j;
            continue;
        }

        out.push(escapeHtml(ch));
        i++;
    }

    // Marca parênteses/chaves/colchetes abertos sem fechamento
    for (const unclosed of bracketStack) {
        out[unclosed.idx] = `<span style="color:${UNEXPECTED_BRACKET_COLOR};font-weight:700;text-decoration:underline wavy ${UNEXPECTED_BRACKET_COLOR}">${escapeHtml(unclosed.ch)}</span>`;
    }

    return out.join('') + (code.endsWith('\n') ? ' ' : '');
}

const AUTOCOMPLETE_SNIPPETS = {
    portugol: ['programa', 'funcao inicio()', 'inteiro ', 'real ', 'cadeia ', 'caracter ', 'logico ', 'escreva(', 'leia(', 'se (', 'senao ', 'enquanto (', 'para (inteiro i = 0; i < n; i++)', 'faca', 'retorne ', 'verdadeiro', 'falso', 'Matematica.raiz(', 'Matematica.potencia('],
    c: ['#include <stdio.h>', '#include <stdlib.h>', 'int main()', 'printf("', 'scanf("', 'return 0;', 'if (', 'else {', 'for (int i = 0; i < n; i++)', 'while (', 'struct ', 'sizeof('],
    cpp: ['#include <iostream>', 'using namespace std;', 'int main()', 'cin >> ', 'cout << ', 'return 0;', 'vector<int>', 'string ', 'if (', 'else {', 'for (int i = 0; i < n; i++)', 'while (', 'auto '],
    java: ['import java.util.Scanner;', 'public class Main {', 'public static void main(String[] args) {', 'Scanner sc = new Scanner(System.in);', 'System.out.println(', 'System.out.print(', 'sc.nextInt()', 'sc.nextLine()', 'String ', 'if (', 'else {', 'for (int i = 0; i < n; i++)', 'while ('],
    python: ['def ', 'print(', 'input()', 'int(input())', 'float(input())', 'range(', 'len(', 'for i in range(', 'while ', 'if ', 'elif ', 'else:', 'return ', 'True', 'False', 'None'],
    nodejs: ['const ', 'let ', 'function ', 'console.log(', 'require("fs")', 'fs.readFileSync(0, "utf8")', 'Array.from(', 'for (let i = 0; i < n; i++)', 'while (', 'if (', 'else {', 'return '],
    rust: ['use std::io::{self, Read};', 'fn main() {', 'let mut ', 'println!("{}', 'io::stdin().read_to_string(&mut ', 'Vec::new()', 'for i in 0..n {', 'while ', 'if ', 'else {', 'match ', 'Some(', 'None', 'Ok(', 'Err('],
};

export function createCodeEditor({
    container,
    initialCode = '',
    language = 'portugol',
    placeholder = '// Escreva seu código aqui...',
    onChange,
}) {
    container.innerHTML = '';
    let currentLang = language;

    const wrapper = document.createElement('div');
    wrapper.className = 'flex rounded-2xl border border-slate-700 bg-[#1e1e1e] text-slate-100 overflow-hidden font-mono text-sm shadow-sm';

    const gutter = document.createElement('div');
    gutter.className = 'select-none py-3 px-2.5 text-right text-xs text-slate-500 bg-[#181818] border-r border-slate-800 leading-6 min-w-[2.75rem]';

    const editorArea = document.createElement('div');
    editorArea.className = 'relative flex-1 min-h-[18rem] overflow-hidden';

    const pre = document.createElement('pre');
    pre.setAttribute('aria-hidden', 'true');
    pre.className = 'pointer-events-none m-0 p-3 leading-6 whitespace-pre-wrap break-words font-mono text-sm min-h-[18rem]';

    const textarea = document.createElement('textarea');
    textarea.value = initialCode;
    textarea.placeholder = placeholder;
    textarea.spellcheck = false;
    textarea.rows = 12;
    textarea.className = 'absolute inset-0 w-full h-full bg-transparent text-transparent caret-white p-3 leading-6 resize-none focus:outline-none font-mono text-sm selection:bg-indigo-500/40';

    const acPopup = document.createElement('div');
    acPopup.className = 'hidden absolute left-3 bottom-3 z-20 w-72 max-h-44 overflow-y-auto rounded-xl border border-slate-600 bg-[#252526] shadow-xl text-xs font-mono text-slate-100';
    let acMatches = [];
    let acIndex = 0;
    let acTokenStart = 0;

    const closeAutocomplete = () => {
        acPopup.classList.add('hidden');
        acMatches = [];
        acIndex = 0;
    };

    const applyAutocomplete = (item) => {
        const pos = textarea.selectionStart;
        const before = textarea.value.slice(0, acTokenStart);
        const after = textarea.value.slice(pos);
        textarea.value = before + item + after;
        const newPos = before.length + item.length;
        textarea.selectionStart = textarea.selectionEnd = newPos;
        closeAutocomplete();
        syncRender();
        onChange?.(textarea.value);
    };

    const renderAutocomplete = () => {
        if (acMatches.length === 0) {
            closeAutocomplete();
            return;
        }
        acPopup.innerHTML = '';
        acMatches.forEach((item, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = item;
            btn.className = `w-full text-left px-3 py-1.5 truncate ${idx === acIndex ? 'bg-[#094771] text-white font-semibold' : 'hover:bg-slate-700'}`;
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                applyAutocomplete(item);
            });
            acPopup.appendChild(btn);
        });
        acPopup.classList.remove('hidden');
    };

    const triggerAutocomplete = (forceAll = false) => {
        const pos = textarea.selectionStart;
        const textBefore = textarea.value.slice(0, pos);
        const match = textBefore.match(/([a-zA-Z_#][a-zA-Z0-9_]*)$/);
        const prefix = match ? match[1] : '';
        acTokenStart = match ? pos - prefix.length : pos;

        if (!forceAll && prefix.length < 2) {
            closeAutocomplete();
            return;
        }

        const pool = AUTOCOMPLETE_SNIPPETS[currentLang] || AUTOCOMPLETE_SNIPPETS.portugol;
        acMatches = pool
            .filter((s) => !prefix || s.toLowerCase().startsWith(prefix.toLowerCase()) || s.toLowerCase().includes(prefix.toLowerCase()))
            .slice(0, 8);
        acIndex = 0;
        renderAutocomplete();
    };

    const syncRender = () => {
        const lineCount = Math.max(1, textarea.value.split('\n').length);
        const nums = [];
        for (let i = 1; i <= lineCount; i++) {
            nums.push(i);
        }
        gutter.innerHTML = nums.join('<br>');
        pre.innerHTML = highlightCode(textarea.value, currentLang);
        // Ajusta altura mínima conforme número de linhas
        const minH = Math.max(18, lineCount * 1.5 + 2);
        editorArea.style.minHeight = `${minH}rem`;
    };

    textarea.addEventListener('input', () => {
        syncRender();
        triggerAutocomplete(false);
        onChange?.(textarea.value);
    });

    textarea.addEventListener('blur', () => {
        setTimeout(closeAutocomplete, 120);
    });

    textarea.addEventListener('scroll', () => {
        gutter.scrollTop = textarea.scrollTop;
        pre.scrollTop = textarea.scrollTop;
        pre.scrollLeft = textarea.scrollLeft;
    });

    textarea.addEventListener('keydown', (e) => {
        if (!acPopup.classList.contains('hidden')) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                acIndex = (acIndex + 1) % acMatches.length;
                renderAutocomplete();
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                acIndex = (acIndex - 1 + acMatches.length) % acMatches.length;
                renderAutocomplete();
                return;
            }
            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                applyAutocomplete(acMatches[acIndex]);
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                closeAutocomplete();
                return;
            }
        }

        if (e.ctrlKey && e.code === 'Space') {
            e.preventDefault();
            triggerAutocomplete(true);
            return;
        }

        if (e.key === 'Tab') {
            e.preventDefault();
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            textarea.value = textarea.value.substring(0, start) + '    ' + textarea.value.substring(end);
            textarea.selectionStart = textarea.selectionEnd = start + 4;
            syncRender();
            onChange?.(textarea.value);
        }
    });

    editorArea.append(pre, textarea, acPopup);
    wrapper.append(gutter, editorArea);
    container.appendChild(wrapper);
    syncRender();

    return {
        getValue: () => textarea.value,
        setValue: (code) => {
            textarea.value = code ?? '';
            syncRender();
            onChange?.(textarea.value);
        },
        setLanguage: (lang) => {
            currentLang = lang || 'portugol';
            syncRender();
        },
    };
}
