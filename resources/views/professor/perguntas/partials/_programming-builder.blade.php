@php
    $pgConfig = old('programming_config');
    if (is_string($pgConfig)) {
        $pgConfigJson = $pgConfig;
    } elseif (isset($question) && is_array($question->programming_config)) {
        $pgConfigJson = json_encode($question->programming_config, JSON_UNESCAPED_UNICODE);
    } else {
        $pgConfigJson = '{}';
    }

    $initialPgMode = old('answer_type', isset($question) ? $question->answer_type : 'block_programming');
    if (! in_array($initialPgMode, ['block_programming', 'code_programming', 'formal_automata'], true)) {
        $initialPgMode = 'block_programming';
    }
@endphp

<div id="programming-question-builder"
     class="hidden space-y-6"
     data-initial-mode="{{ $initialPgMode }}"
     data-test-url="{{ route('professor.perguntas.test_programming') }}">

    <input type="hidden" id="programming_answer_type_input" name="answer_type" value="{{ $initialPgMode }}" disabled>
    <input type="hidden" id="programming_config_input" name="programming_config" value="{{ $pgConfigJson }}" disabled>

    {{-- Seletor de Modalidade de Programação --}}
    <div class="bg-royal-purple-50/80 rounded-2xl p-5 border border-royal-purple-200 shadow-xs space-y-3">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider block">
                Modalidade de Programação e Computação
            </span>
            <span class="text-xs px-2.5 py-0.5 rounded-full bg-royal-purple-100 text-royal-purple-800 font-bold font-heading">
                Escolha o formato da atividade
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <label class="cursor-pointer flex items-start gap-3 p-3.5 bg-white rounded-xl border border-magnolia-300 hover:border-royal-purple-600 transition shadow-2xs">
                <input type="radio" name="programming_subtype" value="block_programming"
                       class="mt-0.5 text-royal-purple-800 focus:ring-royal-purple-600">
                <div>
                    <span class="text-xs font-bold font-heading text-cloud-burst-950 block">Blocos (Scratch-like)</span>
                    <span class="text-[11px] text-cloud-burst-600">Programação visual com encaixe de blocos sem digitar código.</span>
                </div>
            </label>
            <label class="cursor-pointer flex items-start gap-3 p-3.5 bg-white rounded-xl border border-magnolia-300 hover:border-royal-purple-600 transition shadow-2xs">
                <input type="radio" name="programming_subtype" value="code_programming"
                       class="mt-0.5 text-royal-purple-800 focus:ring-royal-purple-600">
                <div>
                    <span class="text-xs font-bold font-heading text-cloud-burst-950 block">Programação por Código</span>
                    <span class="text-[11px] text-cloud-burst-600">Portugol, C/C++, Java, Python, Node.js e Rust.</span>
                </div>
            </label>
            <label class="cursor-pointer flex items-start gap-3 p-3.5 bg-white rounded-xl border border-magnolia-300 hover:border-royal-purple-600 transition shadow-2xs">
                <input type="radio" name="programming_subtype" value="formal_automata"
                       class="mt-0.5 text-royal-purple-800 focus:ring-royal-purple-600">
                <div>
                    <span class="text-xs font-bold font-heading text-cloud-burst-950 block">Linguagens Formais e Autômatos</span>
                    <span class="text-[11px] text-cloud-burst-600">AFD, AFN, Expressão Regular, AP e Máquina de Turing.</span>
                </div>
            </label>
        </div>
    </div>

    {{-- Bloco 3: Configuração do Gabarito --}}
    <div class="bg-white rounded-2xl p-6 border border-magnolia-200 shadow-xs space-y-5">
        <h2 class="text-base font-bold font-heading text-cloud-burst-950 flex items-center gap-2">
            <span class="w-6 h-6 rounded-full bg-royal-purple-100 text-royal-purple-800 inline-flex items-center justify-center text-xs">3</span>
            <span>Gabarito e Ambiente de Programação</span>
        </h2>

        {{-- Seção 1: Scratch-like (Blocos) --}}
        <div id="pg-section-blocks" class="space-y-5">
            <div class="space-y-2">
                <div>
                    <span class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1">
                        Gabarito do Professor (Blocos de Comando) <span class="text-shocking-pink-600">*</span>
                    </span>
                    <p class="text-xs text-cloud-burst-600">
                        Monte a solução esperada em blocos a partir do bloco <strong>Início do Programa</strong>. Na correção, o sistema executará a sua versão e a do aluno nas mesmas entradas (fixas e aleatórias).
                    </p>
                </div>
                <div id="pg-teacher-blocks-mount"></div>
            </div>

            <div class="space-y-2 pt-4 border-t border-magnolia-100">
                <div>
                    <span class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1">
                        Blocos Pré-montados para o Estudante (Opcional)
                    </span>
                    <p class="text-xs text-cloud-burst-600">
                        Monte os blocos iniciais que já aparecerão encaixados quando o aluno abrir a questão (deixe vazio para começar apenas com o bloco de início).
                    </p>
                </div>
                <div id="pg-starter-blocks-mount"></div>
            </div>
        </div>

        {{-- Seção 2: Programação por Código --}}
        <div id="pg-section-code" class="hidden space-y-4">
            <div>
                <label for="pg-language-select" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                    Linguagem de Programação
                </label>
                <select id="pg-language-select"
                        class="w-full sm:w-80 px-4 py-2.5 text-sm bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950">
                    <option value="portugol">Portugol (Portugol Studio)</option>
                    <option value="c">C (GCC)</option>
                    <option value="cpp">C++ (G++ 17)</option>
                    <option value="java">Java (JDK)</option>
                    <option value="python">Python 3</option>
                    <option value="nodejs">Node.js (JavaScript)</option>
                    <option value="rust">Rust</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                    Código Gabarito do Professor <span class="text-shocking-pink-600">*</span>
                </label>
                <div id="pg-teacher-code-mount"></div>
            </div>

            <div>
                <label class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                    Código Inicial para o Estudante (Opcional)
                </label>
                <div id="pg-starter-code-mount"></div>
            </div>
        </div>

        {{-- Seção 3: Linguagens Formais e Autômatos --}}
        <div id="pg-section-automata" class="hidden space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="pg-lfa-direction" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Direção do Exercício
                    </label>
                    <select id="pg-lfa-direction"
                            class="w-full px-4 py-2.5 text-sm bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950">
                        <option value="expression_to_automaton">Expressão / Texto → Autômato</option>
                        <option value="automaton_to_expression">Autômato → Expressão Regular</option>
                    </select>
                </div>
                <div>
                    <label for="pg-lfa-type" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Modelo Formal
                    </label>
                    <select id="pg-lfa-type"
                            class="w-full px-4 py-2.5 text-sm bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950">
                        <option value="dfa">Autômato Finito Determinístico (AFD)</option>
                        <option value="nfa">Autômato Finito Não-Determinístico (AFN)</option>
                        <option value="pda">Autômato com Pilha (AP)</option>
                        <option value="tm">Máquina de Turing (MT)</option>
                    </select>
                </div>
                <div>
                    <label for="pg-lfa-alphabet" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Alfabeto (separado por vírgula)
                    </label>
                    <input type="text" id="pg-lfa-alphabet"
                           class="w-full px-4 py-2.5 text-sm font-mono bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950"
                           placeholder="a, b">
                </div>
            </div>

            <div id="pg-lfa-dir-expr-to-aut" class="space-y-4">
                <div>
                    <label for="pg-lfa-given-expression" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Expressão Regular de Referência (gera o autômato gabarito em AFD/AFN)
                    </label>
                    <input type="text" id="pg-lfa-given-expression"
                           class="w-full px-4 py-2.5 text-sm font-mono bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950"
                           placeholder="Ex: (a|b)*abb">
                    <div id="pg-lfa-given-expr-preview"
                         class="mt-2 p-3 bg-magnolia-50/70 border border-magnolia-200 rounded-xl text-sm min-h-[2.5rem] flex items-center text-cloud-burst-950"></div>
                </div>
                <div>
                    <label class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Autômato Gabarito do Professor
                    </label>
                    <div id="pg-teacher-automata-mount"></div>
                </div>
            </div>

            <div id="pg-lfa-dir-aut-to-expr" class="hidden space-y-4">
                <div>
                    <label class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Autômato Exibido ao Estudante
                    </label>
                    <div id="pg-given-automata-mount"></div>
                </div>
                <div>
                    <label for="pg-lfa-teacher-expression" class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider mb-1.5">
                        Expressão Regular Gabarito (sintetizada do autômato ou editável)
                    </label>
                    <input type="text" id="pg-lfa-teacher-expression"
                           class="w-full px-4 py-2.5 text-sm font-mono bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950"
                           placeholder="Ex: (a|b)*abb">
                    <div id="pg-lfa-teacher-expr-preview"
                         class="mt-2 p-3 bg-magnolia-50/70 border border-magnolia-200 rounded-xl text-sm min-h-[2.5rem] flex items-center text-cloud-burst-950"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Bloco 4: Casos de Teste & Entradas Aleatórias --}}
    <div class="bg-white rounded-2xl p-6 border border-magnolia-200 shadow-xs space-y-5">
        <h2 class="text-base font-bold font-heading text-cloud-burst-950 flex items-center gap-2">
            <span class="w-6 h-6 rounded-full bg-royal-purple-100 text-royal-purple-800 inline-flex items-center justify-center text-xs">4</span>
            <span>Casos de Teste & Entradas Aleatórias</span>
        </h2>

        <div class="space-y-3">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <label class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider">Casos de Teste Fixos</label>
                <button type="button" id="pg-add-test-case"
                        class="cursor-pointer px-4 py-2 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-xs font-bold font-heading transition shadow-xs">
                    + Adicionar Caso
                </button>
            </div>
            <div id="pg-test-cases-list" class="space-y-2.5"></div>
        </div>

        <div id="pg-random-schema-box" class="space-y-3 border-t border-magnolia-100 pt-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <label class="block text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider">Entradas Aleatórias (Anti-burla)</label>
                    <p class="text-xs text-cloud-burst-600 mt-0.5">O sistema gera números/textos aleatórios e compara a saída do professor com a do aluno.</p>
                </div>
                <div class="flex items-center gap-2">
                    <label for="pg-random-count" class="text-xs font-bold font-heading text-cloud-burst-800">Qtd. testes aleatórios:</label>
                    <input type="number" id="pg-random-count" min="0" max="30"
                           class="w-24 px-3 py-2 text-sm bg-white border border-magnolia-300 rounded-xl focus:border-royal-purple-800 focus:outline-none text-cloud-burst-950">
                </div>
            </div>
            <div id="pg-random-schema-list" class="space-y-2"></div>
            <button type="button" id="pg-add-random-param"
                    class="cursor-pointer px-4 py-2 rounded-xl bg-white border border-magnolia-300 hover:border-royal-purple-600 text-cloud-burst-900 text-xs font-bold font-heading transition shadow-2xs">
                + Adicionar Parâmetro de Entrada Aleatória
            </button>
        </div>

        <div class="border-t border-magnolia-100 pt-5 flex flex-col gap-3">
            <div class="flex items-center gap-3 flex-wrap">
                <button type="button" id="pg-test-teacher-btn"
                        class="cursor-pointer px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold font-heading transition shadow-xs">
                    ▶ Testar Gabarito na Sandbox Isolada
                </button>
                <span class="text-xs text-cloud-burst-600">Executa o gabarito acima contra os casos de teste fixos.</span>
            </div>
            <div id="pg-test-teacher-output" class="hidden space-y-2.5"></div>
        </div>
    </div>
</div>
