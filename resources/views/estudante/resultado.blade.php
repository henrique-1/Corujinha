<x-layouts.app :title="'Resultado e Devolutivas · ' . $classroom->name . ' · Corujinha'">
    <header class="bg-royal-purple-950 text-white px-4 md:px-8 py-6 shadow-md">
        <div class="max-w-5xl mx-auto flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <x-brand-logo variant="icon" img-class="h-12 w-auto object-contain" />
                <div>
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold font-heading bg-shocking-pink-500/20 text-shocking-pink-200 border border-shocking-pink-400/30 mb-1">
                        Gabarito & Devolutivas Pedagógicas
                    </span>
                    <h1 class="text-2xl md:text-3xl font-extrabold font-heading tracking-tight">
                        Desempenho da Avaliação
                    </h1>
                    <p class="text-xs md:text-sm text-royal-purple-200 mt-0.5">
                        {{ $classroom->name }} · {{ $classroom->assessment->title }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-center bg-white/10 px-5 py-3 rounded-2xl border border-white/15">
                    <span class="text-xs text-royal-purple-200 uppercase tracking-wider block font-bold font-heading">Total de Acertos</span>
                    <span class="text-2xl font-extrabold font-heading text-broom-400">{{ $score }} / {{ $totalQuestions }}</span>
                </div>
                <div class="text-center bg-broom-400 text-broom-950 px-5 py-3 rounded-2xl border border-broom-300 shadow-sm">
                    <span class="text-[11px] uppercase tracking-wider block font-bold font-heading">Pontuação Final</span>
                    <span class="text-2xl font-extrabold font-heading">{{ number_format($earnedPoints, 1, ',', '.') }} / {{ number_format($totalPossiblePoints, 1, ',', '.') }}</span>
                </div>
            </div>
        </div>
    </header>

    <main class="max-w-5xl w-full mx-auto px-4 md:px-8 py-8 space-y-8 grow">
        @if(session('info'))
            <div class="p-4 rounded-2xl bg-royal-purple-50 border border-royal-purple-300 text-royal-purple-900 text-sm font-semibold">
                {{ session('info') }}
            </div>
        @endif

        <div class="space-y-6">
            @foreach($questions as $idx => $q)
                @php
                    $ans = $answers->get($q->id);
                    $isDirectInput = $q->isDirectInput();
                    $isEssay = $q->isEssay();
                    $isSyntactic = $q->isSyntacticAnalysis();
                    $initialLetter = $ans?->initial_answer ? trim($ans->initial_answer) : null;
                    $reviewedLetter = $ans?->reviewed_answer ? trim($ans->reviewed_answer) : null;
                    $chosenLetter = $reviewedLetter ?: $initialLetter;
                    $correctOption = $q->correct_option ? trim(strtoupper($q->correct_option)) : null;

                    $isCorrect = ($isDirectInput || $isEssay || $isSyntactic)
                        ? (bool) ($ans?->is_correct_final ?? $ans?->is_correct_initial)
                        : (strtoupper($chosenLetter ?? '') === $correctOption);
                    $isInitialCorrect = ($isDirectInput || $isEssay || $isSyntactic)
                        ? (bool) $ans?->is_correct_initial
                        : (strtoupper($initialLetter ?? '') === $correctOption);
                    $hasReviewDifference = ($reviewedLetter && $reviewedLetter !== $initialLetter);
                    $markers = $ans?->initial_markers ?? [];
                @endphp

                <article class="bg-white rounded-3xl p-6 md:p-8 border shadow-xs space-y-6 {{ $isCorrect ? 'border-emerald-300 bg-emerald-50/10' : 'border-rose-200 bg-rose-50/10' }}">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-4 flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full font-extrabold font-heading text-sm {{ $isCorrect ? 'bg-emerald-100 text-emerald-900' : 'bg-rose-100 text-rose-900' }}">
                                {{ $idx + 1 }}
                            </span>
                            <h2 class="text-lg font-bold font-heading text-cloud-burst-950 m-0">Questão {{ $idx + 1 }}</h2>
                            @if($q->focus)
                                <span class="text-xs font-bold font-heading px-2.5 py-0.5 rounded-full bg-royal-purple-100 text-royal-purple-800">
                                    {{ $q->focus }}
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            @if($classroom->collective_review_enabled && ! $isEssay && ! $isSyntactic)
                                @if($hasReviewDifference)
                                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold font-heading bg-sky-blue-100 text-sky-blue-950 border border-sky-blue-300">
                                        <x-lucide-refresh-cw class="w-3.5 h-3.5 text-sky-blue-800" />
                                        @if($isDirectInput)
                                            <span>Você revisou sua fórmula / resposta</span>
                                        @else
                                            <span>Você alterou de {{ $initialLetter }} para {{ $reviewedLetter }}</span>
                                        @endif
                                    </span>
                                @elseif($initialLetter)
                                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold font-heading bg-gray-100 text-gray-800 border border-gray-200">
                                        <x-lucide-check class="w-3.5 h-3.5 text-gray-600" />
                                        @if($isDirectInput)
                                            <span>Resposta inicial mantida</span>
                                        @else
                                            <span>Você manteve a resposta inicial ({{ $initialLetter }})</span>
                                        @endif
                                    </span>
                                @endif
                            @endif

                            @if($isEssay && ! $ans?->is_manually_graded)
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold font-heading bg-amber-100 text-amber-900 border border-amber-300">
                                    <x-lucide-clock class="w-3.5 h-3.5 text-amber-700" />
                                    <span>Aguardando Correção</span>
                                </span>
                            @elseif($isCorrect)
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold font-heading bg-emerald-100 text-emerald-800 border border-emerald-300">
                                    <x-lucide-check-circle class="w-3.5 h-3.5 text-emerald-600" />
                                    <span>Você Acertou</span>
                                </span>
                            @elseif(($ans?->is_manually_graded && $ans?->manual_score > 0) || ($isSyntactic && ($ans?->score ?? 0) > 0))
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold font-heading bg-broom-100 text-broom-950 border border-broom-300">
                                    <x-lucide-check class="w-3.5 h-3.5 text-broom-800" />
                                    <span>Pontuação Parcial</span>
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold font-heading bg-rose-100 text-rose-800 border border-rose-300">
                                    <x-lucide-x-circle class="w-3.5 h-3.5 text-rose-600" />
                                    <span>Você Errou</span>
                                </span>
                            @endif

                            @if($ans?->is_manually_graded)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold font-heading bg-royal-purple-100 text-royal-purple-900 border border-royal-purple-300">
                                    <x-lucide-user-check class="w-3.5 h-3.5 text-royal-purple-700" />
                                    <span>Avaliação do Professor</span>
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Suporte: Texto com Destaques e/ou Imagem --}}
                    @if($q->hasTextSupport())
                        <div class="bg-magnolia-50/70 p-5 rounded-2xl border border-magnolia-200 space-y-3">
                            @if($q->support_title)
                                <p class="font-bold font-heading text-cloud-burst-950 text-base mb-1" data-math>
                                    {!! \App\Services\TextHighlightService::applyHighlights($q->support_title, $markers, 'title') !!}
                                </p>
                            @endif
                            @if($q->support_text)
                                <div class="rich-text-content text-sm text-cloud-burst-950 leading-relaxed" data-math>
                                    {!! \App\Services\TextHighlightService::applyHighlights($q->support_text, $markers, 'support') !!}
                                </div>
                            @endif
                        </div>
                    @endif
                    @if($q->hasImageSupport())
                        <div class="text-center my-3">
                            <img src="{{ $q->image_url }}" alt="Imagem de apoio" class="max-h-72 mx-auto rounded-2xl border border-magnolia-200">
                        </div>
                    @endif

                    {{-- Comando da questão com Marca-Texto --}}
                    <div>
                        <p class="text-xs font-bold font-heading text-royal-purple-800 uppercase tracking-wider mb-1">Comando da Questão</p>
                        <div class="text-base font-bold font-heading text-cloud-burst-950" data-math>
                            {!! \App\Services\TextHighlightService::applyHighlights($q->prompt, $markers, 'prompt') !!}
                        </div>
                    </div>

                    {{-- Resumo dos Destaques de Marca-Texto Realizados pelo Aluno --}}
                    @if(!empty($markers))
                        <div class="p-4 rounded-2xl bg-royal-purple-50/60 border border-royal-purple-200 text-xs space-y-2">
                            <span class="font-bold font-heading text-cloud-burst-950 uppercase tracking-wider flex items-center gap-1.5">
                                <x-lucide-highlighter class="w-3.5 h-3.5 text-royal-purple-800" />
                                <span>Sentenças e Trechos que Você Marcou nesta Questão:</span>
                            </span>
                            <div class="flex flex-wrap gap-2">
                                @foreach($markers as $m)
                                    @if(is_array($m) && isset($m['text']) && is_string($m['text']))
                                        @php
                                            $isCmd = (($m['kind'] ?? '') === 'command');
                                        @endphp
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold font-heading {{ $isCmd ? 'bg-broom-200 text-broom-950 border border-broom-300' : 'bg-sky-blue-200 text-sky-blue-950 border border-sky-blue-300' }}">
                                            <span class="w-2 h-2 rounded-full {{ $isCmd ? 'bg-broom-600' : 'bg-sky-blue-600' }}"></span>
                                            <span>{{ $isCmd ? 'Comando' : 'Pista' }}: "{{ $m['text'] }}"</span>
                                        </span>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Devolutivas de Comandos e Pistas --}}
                    @if($q->command_feedback || $q->clue_feedback)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @if($q->command_feedback)
                                <div class="bg-broom-50 p-4 rounded-2xl border border-broom-300 text-xs text-broom-950 space-y-1">
                                    <p class="font-bold font-heading flex items-center gap-1.5">
                                        <x-lucide-highlighter class="w-4 h-4 text-broom-800" />
                                        <span>Devolutiva do Comando:</span>
                                    </p>
                                    @if($q->expected_commands)
                                        <p class="font-mono text-[11px] text-broom-900">Trecho esperado: "{{ $q->expected_commands }}"</p>
                                    @endif
                                    <p>{{ $q->command_feedback }}</p>
                                </div>
                            @endif

                            @if($q->clue_feedback)
                                <div class="bg-sky-blue-50 p-4 rounded-2xl border border-sky-blue-300 text-xs text-sky-blue-950 space-y-1">
                                    <p class="font-bold font-heading flex items-center gap-1.5">
                                        <x-lucide-search class="w-4 h-4 text-sky-blue-800" />
                                        <span>Devolutiva das Pistas:</span>
                                    </p>
                                    @if($q->expected_clues)
                                        <p class="font-mono text-[11px] text-sky-blue-900">Pistas no texto: "{{ $q->expected_clues }}"</p>
                                    @endif
                                    <p>{{ $q->clue_feedback }}</p>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Histórico Comparativo de Respostas do Estudante --}}
                    @if($classroom->collective_review_enabled && $initialLetter && ! $isEssay && ! $isDirectInput && ! $isSyntactic)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="p-4 rounded-2xl border border-magnolia-300 bg-white space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider">
                                        1ª Resposta (Individual)
                                    </span>
                                    <span class="px-2.5 py-0.5 rounded text-xs font-bold font-heading {{ $isInitialCorrect ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        Alternativa {{ $initialLetter }}
                                    </span>
                                </div>
                                <div>
                                    <span class="text-[11px] font-bold text-cloud-burst-700 block">Sua Justificativa Inicial:</span>
                                    <p class="text-xs text-cloud-burst-900 italic bg-magnolia-50 p-2.5 rounded-xl border border-magnolia-200 mt-0.5">
                                        "{{ $ans?->initial_reason ?: 'Não informada' }}"
                                    </p>
                                </div>
                            </div>

                            <div class="p-4 rounded-2xl border border-emerald-300 bg-white space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold font-heading text-emerald-950 uppercase tracking-wider">
                                        Resposta Final (Pós-Revisão)
                                    </span>
                                    <span class="px-2.5 py-0.5 rounded text-xs font-bold font-heading {{ $isCorrect ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        Alternativa {{ $chosenLetter }}
                                    </span>
                                </div>
                                <div>
                                    <span class="text-[11px] font-bold text-emerald-800 block">Sua Reflexão na Correção Coletiva:</span>
                                    <p class="text-xs text-cloud-burst-900 italic bg-emerald-50/50 p-2.5 rounded-xl border border-emerald-200 mt-0.5">
                                        "{{ $ans?->review_reflection ?: 'Você manteve sua justificativa inicial' }}"
                                    </p>
                                </div>
                            </div>
                        </div>
                    @elseif($ans?->initial_reason)
                        <div class="bg-royal-purple-50/50 p-4 rounded-xl border border-royal-purple-200 text-xs text-royal-purple-950">
                            <span class="font-bold font-heading block text-cloud-burst-900 mb-1">Sua Justificativa da Alternativa Escolhida:</span>
                            <p class="text-cloud-burst-700 italic m-0">"{{ $ans->initial_reason }}"</p>
                        </div>
                    @endif

                    {{-- Alternativas, Resposta Direta, Dissertativa ou Análise Sintática --}}
                    @if($isSyntactic)
                        @include('partials._syntactic-analysis-review', ['question' => $q, 'answer' => $ans])
                    @elseif($isEssay)
                        <div class="p-5 rounded-2xl border border-magnolia-300 bg-magnolia-50/50 space-y-3">
                            <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider block">
                                Sua Resposta Dissertativa:
                            </span>
                            @if($ans?->initial_answer)
                                <div class="p-4 bg-white rounded-xl border border-magnolia-300 rich-text-content text-sm text-cloud-burst-950 leading-relaxed">
                                    {!! \App\Services\RichTextSanitizer::toEssayHtml($ans->initial_answer) !!}
                                </div>
                            @else
                                <p class="text-xs text-cloud-burst-500 italic">Nenhuma resposta dissertativa enviada.</p>
                            @endif
                            @if(! $ans?->is_manually_graded)
                                <p class="text-[11px] font-bold text-amber-800 bg-amber-50 px-3 py-1.5 rounded-lg border border-amber-200 inline-block">
                                    Aguardando correção manual do professor.
                                </p>
                            @endif
                        </div>
                    @elseif($isDirectInput)
                        <div class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {{-- Sua Resposta --}}
                                <div class="p-5 rounded-2xl border border-magnolia-300 bg-magnolia-50/50 space-y-3">
                                    <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider block">
                                        Sua Resposta Digitada:
                                    </span>
                                    @if($chosenLetter)
                                        <div class="p-3 bg-white rounded-xl border border-magnolia-300 text-cloud-burst-950 font-bold text-base" data-math>
                                            ${{ $chosenLetter }}$
                                        </div>
                                        <p class="text-[11px] font-mono text-cloud-burst-500">Texto bruto: {{ $chosenLetter }}</p>
                                    @else
                                        <p class="text-xs text-cloud-burst-500 italic">Nenhuma resposta em texto ou fórmula digitada.</p>
                                    @endif

                                    @if($ans?->hasResolutionImage())
                                        <div class="pt-2 border-t border-magnolia-200">
                                            <span class="text-xs font-bold font-heading text-cloud-burst-900 block mb-1.5">
                                                Foto da Resolução Enviada:
                                            </span>
                                            <a href="{{ $ans->resolution_image_url }}" target="_blank" class="block group">
                                                <img src="{{ $ans->resolution_image_url }}" alt="Sua Resolução" class="max-h-48 rounded-xl border border-gray-200 shadow-2xs group-hover:opacity-95 transition">
                                                <span class="text-[11px] font-bold text-royal-purple-800 flex items-center gap-1 mt-1 group-hover:underline">
                                                    <x-lucide-external-link class="w-3 h-3" />
                                                    <span>Ver foto em tamanho real</span>
                                                </span>
                                            </a>
                                        </div>
                                    @endif
                                </div>

                                {{-- Gabarito Oficial e Explicação --}}
                                <div class="p-5 rounded-2xl border border-emerald-300 bg-emerald-50/40 space-y-3">
                                    <span class="text-xs font-bold font-heading text-emerald-950 uppercase tracking-wider block">
                                        Gabarito Oficial Esperado:
                                    </span>
                                    <div class="p-3 bg-white rounded-xl border border-emerald-200 text-emerald-950 font-bold text-base" data-math>
                                        ${{ $q->expected_answer }}$
                                    </div>
                                    @if($q->expected_answer_explanation)
                                        <div class="text-xs text-emerald-950 leading-relaxed" data-math>
                                            <b>Devolutiva da Resolução:</b> {{ $q->expected_answer_explanation }}
                                        </div>
                                    @endif

                                    @if($q->hasExpectedAnswerImage())
                                        <div class="pt-2 border-t border-emerald-200">
                                            <span class="text-xs font-bold font-heading text-emerald-950 block mb-1.5">
                                                Foto / Esquema da Resolução do Professor:
                                            </span>
                                            <a href="{{ $q->expected_answer_image_url }}" target="_blank" class="block group">
                                                <img src="{{ $q->expected_answer_image_url }}" alt="Resolução Esperada do Professor" class="max-h-48 rounded-xl border border-gray-200 shadow-2xs group-hover:opacity-95 transition">
                                                <span class="text-[11px] font-bold text-emerald-800 flex items-center gap-1 mt-1 group-hover:underline">
                                                    <x-lucide-external-link class="w-3 h-3" />
                                                    <span>Ver foto da resolução em tamanho real</span>
                                                </span>
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Devolutiva / Comentário do Professor (se houver) --}}
                            @if($ans?->teacher_comment)
                                <div class="p-4 rounded-2xl bg-royal-purple-50 border border-royal-purple-200 text-xs text-royal-purple-950 space-y-1">
                                    <p class="font-bold font-heading flex items-center gap-1.5 text-royal-purple-900">
                                        <x-lucide-message-square class="w-4 h-4 text-royal-purple-700" />
                                        <span>Comentário / Devolutiva Pedagógica do seu Professor:</span>
                                    </p>
                                    <p class="italic text-cloud-burst-900 bg-white p-3 rounded-xl border border-royal-purple-100">
                                        "{{ $ans->teacher_comment }}"
                                    </p>
                                </div>
                            @endif
                        </div>
                    @else
                        {{-- Alternativas e Devolutivas Pedagógicas (Múltipla Escolha) --}}
                        <div class="space-y-3">
                            <p class="text-xs font-bold font-heading text-cloud-burst-800 uppercase tracking-wider">
                                Gabarito e Devolutivas das Alternativas:
                            </p>
                            <div class="space-y-2.5">
                                @foreach($q->options as $opt)
                                    @php
                                        $optLetter = trim(strtoupper($opt->letter));
                                        $isOptionCorrect = ($optLetter === $correctOption);
                                        $isFinalChosen = ($chosenLetter === $optLetter);
                                        $isInitialChosen = ($initialLetter === $optLetter);
                                    @endphp
                                    <div class="p-3.5 rounded-xl border transition {{ $isOptionCorrect ? 'border-emerald-400 bg-emerald-50/70' : ($isFinalChosen ? 'border-rose-400 bg-rose-50/70' : 'border-magnolia-300 bg-white') }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="flex items-start gap-2">
                                                <span class="font-bold font-heading text-sm {{ $isOptionCorrect ? 'text-emerald-900 font-extrabold' : 'text-cloud-burst-950' }}">
                                                    {{ $opt->letter }})
                                                </span>
                                                <span class="text-sm {{ $isOptionCorrect ? 'text-emerald-950 font-bold' : 'text-cloud-burst-900' }}" data-math>
                                                    {{ $opt->text }}
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                                                @if($classroom->collective_review_enabled && $isInitialChosen && !$isFinalChosen)
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold font-heading bg-gray-200 text-gray-800">
                                                        Sua 1ª Escolha
                                                    </span>
                                                @endif
                                                @if($isFinalChosen)
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold font-heading bg-royal-purple-100 text-royal-purple-900">
                                                        {{ $classroom->collective_review_enabled && $hasReviewDifference ? 'Escolha Final' : 'Sua Escolha' }}
                                                    </span>
                                                @endif
                                                @if($isOptionCorrect)
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold font-heading bg-emerald-200 text-emerald-900">
                                                        Gabarito Correto
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        @if($opt->feedback)
                                            <div class="mt-2 pt-2 border-t {{ $isOptionCorrect ? 'border-emerald-200 text-emerald-900' : 'border-gray-100 text-cloud-burst-700' }} text-xs leading-relaxed" data-math>
                                                <b>Devolutiva pedagógica:</b> {{ $opt->feedback }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        <div class="text-center pt-6">
            <a href="{{ route('estudante.entrar') }}" class="cursor-pointer inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white font-bold font-heading text-sm shadow-md transition">
                <span>Concluir e Voltar ao Início</span>
                <x-lucide-arrow-right class="w-4 h-4" />
            </a>
        </div>
    </main>
</x-layouts.app>
