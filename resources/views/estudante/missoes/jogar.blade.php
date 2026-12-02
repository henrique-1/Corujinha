@php
    $isPreview = $isPreview ?? false;
@endphp
<x-layouts.app :title="($isPreview ? 'Pré-visualização · ' : '') . ($group->challenge_title ?? 'Missão') . ' · Corujinha'">
    <div class="min-h-screen bg-magnolia-100 py-8 px-4 sm:px-6 lg:px-8">
        <div id="player-collab-area" class="max-w-3xl mx-auto space-y-6 relative">
            <div id="collab-cursors-layer" class="pointer-events-none fixed inset-0 z-40 overflow-hidden"></div>
            @if($isPreview)
                <div class="rounded-2xl bg-amber-50 border-2 border-amber-300 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
                    <div class="flex items-start gap-2.5 text-xs sm:text-sm text-amber-950">
                        <x-lucide-eye class="w-5 h-5 text-amber-700 shrink-0 mt-0.5" />
                        <div>
                            <strong class="block">Modo Pré-visualização (em tempo real)</strong>
                            <span class="text-xs text-amber-900">É assim que os colegas verão a missão. Qualquer alteração feita na edição atualiza esta tela automaticamente.</span>
                        </div>
                    </div>
                    <a href="{{ route('estudante.grupo.workspace', $group->join_code) }}"
                       class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-900 hover:bg-amber-950 text-white text-xs font-bold transition">
                        <x-lucide-arrow-left class="w-3.5 h-3.5" />
                        <span>Voltar para Edição</span>
                    </a>
                </div>
            @endif

            {{-- Cabeçalho --}}
            <header class="bg-royal-purple-950 text-white rounded-3xl p-6 md:p-8 shadow-lg border-b-4 border-royal-purple-400">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-royal-purple-200">
                            <x-lucide-mail-open class="w-4 h-4" />
                            <span>{{ $group->theme?->title ?? 'Missão de Leitura' }} · Criada por {{ $group->name }}</span>
                        </div>
                        <h1 class="text-2xl md:text-3xl font-extrabold font-heading mt-1">
                            {{ $group->challenge_title ?: 'Desafio sem título' }}
                        </h1>
                        <p class="text-xs text-royal-purple-200 mt-1">
                            @if($isPreview)
                                Visualizando como <strong class="text-white">{{ $playerName }}</strong> (Pré-visualização do grupo criador)
                            @else
                                Você entrou como <strong class="text-white">{{ $playerName }}</strong>
                                · Equipe de resolução: <span id="submission-members-list">{{ $submission?->members->pluck('student_name')->join(', ') }}</span>
                            @endif
                        </p>
                        @if(! $isPreview && ! $submission?->isSubmitted())
                            <div class="inline-flex items-center gap-1.5 mt-2 px-2.5 py-1 rounded-full bg-royal-purple-900/80 border border-royal-purple-700 text-[11px] font-semibold text-royal-purple-100">
                                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                <span id="collab-sync-status">Sincronizado em tempo real</span>
                            </div>
                        @endif
                    </div>
                    <div class="bg-royal-purple-900/80 border border-royal-purple-700 rounded-2xl px-4 py-2.5 text-center shrink-0">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-royal-purple-200">
                            {{ $isPreview ? 'Status' : 'Código da Missão' }}
                        </span>
                        <code class="text-base font-mono font-extrabold tracking-widest text-white">
                            {{ $group->play_code ?? 'NÃO PUBLICADA' }}
                        </code>
                    </div>
                </div>
            </header>

            @if(session('success'))
                <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-900 flex items-center gap-2.5 shadow-xs">
                    <x-lucide-check-circle class="w-5 h-5 text-emerald-600 shrink-0" />
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900 shadow-xs">
                    <ul class="list-disc pl-5 space-y-0.5 text-xs">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Cartão de Desafio --}}
            <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-royal-purple-100 text-royal-purple-900">
                    Cartão de Desafio
                </span>
                @foreach($challengeCards as $card)
                    @include('estudante.missoes._card-display', ['card' => $card])
                @endforeach
            </section>

            @if($isPreview || ! $submission?->isSubmitted())
                @php
                    $savedClueResponses = $submission?->clue_responses ?? [];
                    $savedUsedClues = $submission?->used_clues ?? [];
                    $savedAnswerText = old('answer_text', $submission?->answer_text ?? '');
                @endphp
                <form id="mission-player-form" action="{{ $isPreview ? '#' : route('estudante.jogar.submit', $group->play_code) }}" method="POST"
                      @if($isPreview) onsubmit="event.preventDefault();" @endif
                      class="space-y-6">
                    @csrf

                    {{-- Cartões de Pista --}}
                    <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                        <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-sky-blue-100 text-sky-blue-950">
                            Cartões de Pista ({{ $clueCards->count() }})
                        </span>
                        <div class="grid grid-cols-1 gap-4">
                            @foreach($clueCards as $idx => $clue)
                                @php
                                    $extra = $clue->extra_data ?? [];
                                    $mode = $clue->card_mode ?? 'text';
                                    $savedClueVal = (array) ($savedClueResponses[$clue->uuid] ?? []);
                                @endphp
                                <div class="p-4 rounded-2xl bg-magnolia-50 border border-royal-purple-200/70 space-y-3"
                                     data-clue-uuid="{{ $clue->uuid }}"
                                     data-focus-target="clue:{{ $clue->uuid }}">
                                    <span class="sr-only" data-clue-label>{{ $clue->title ?: 'Pista #' . ($idx + 1) }}</span>
                                    @include('estudante.missoes._card-display', ['card' => $clue])

                                    @if($mode === 'choice' && ! empty($extra['options']))
                                        @php $isMultiple = ! empty($extra['allow_multiple']); @endphp
                                        <div class="space-y-2 pt-1">
                                            @foreach($extra['options'] as $optIdx => $optText)
                                                <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-white border border-royal-purple-200 cursor-pointer hover:border-royal-purple-400 transition has-[:checked]:bg-royal-purple-50 has-[:checked]:border-royal-purple-700">
                                                    <input type="{{ $isMultiple ? 'checkbox' : 'radio' }}"
                                                           name="clue_responses[{{ $clue->uuid }}][]"
                                                           value="{{ $optText }}"
                                                           @checked(in_array($optText, $savedClueVal, true))
                                                           class="mt-0.5 text-royal-purple-800">
                                                    <span class="text-sm text-cloud-burst-950">{{ $optText }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif($mode === 'ordering' && ! empty($extra['items']))
                                        @php
                                            if (! empty($savedClueVal) && count($savedClueVal) === count($extra['items'])) {
                                                $shuffledItems = $savedClueVal;
                                            } else {
                                                $shuffledItems = $extra['items'];
                                                if (count($shuffledItems) > 1) {
                                                    shuffle($shuffledItems);
                                                }
                                            }
                                        @endphp
                                        <div class="space-y-2 pt-1" data-ordering-widget>
                                            <p class="text-[11px] font-bold text-royal-purple-800 uppercase tracking-wider">
                                                Use as setas para ordenar as pistas:
                                            </p>
                                            <ol class="space-y-2" data-ordering-list>
                                                @foreach($shuffledItems as $itemText)
                                                    <li class="flex items-center justify-between gap-3 p-3 rounded-xl bg-white border border-royal-purple-200" data-ordering-item>
                                                        <input type="hidden" name="clue_responses[{{ $clue->uuid }}][]" value="{{ $itemText }}">
                                                        <span class="text-sm text-cloud-burst-950">{{ $itemText }}</span>
                                                        <div class="flex items-center gap-1.5 shrink-0">
                                                            <button type="button" data-move-up title="Subir"
                                                                    class="cursor-pointer w-8 h-8 rounded-lg border border-royal-purple-200 bg-magnolia-50 hover:bg-royal-purple-100 text-royal-purple-900 font-bold text-sm">↑</button>
                                                            <button type="button" data-move-down title="Descer"
                                                                    class="cursor-pointer w-8 h-8 rounded-lg border border-royal-purple-200 bg-magnolia-50 hover:bg-royal-purple-100 text-royal-purple-900 font-bold text-sm">↓</button>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ol>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- Formulário de Resposta --}}
                    <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                        <div>
                            <h2 class="text-lg font-extrabold font-heading text-cloud-burst-950">
                                Registrem a resposta da equipe
                            </h2>
                            <p class="text-xs text-cloud-burst-700 mt-0.5">
                                Depois de enviar a resposta, as Cartas de Solução serão abertas para vocês conferirem.
                            </p>
                        </div>

                        @if($clueCards->count() > 1)
                            <div class="space-y-2">
                                <span class="block text-xs font-bold uppercase tracking-wider text-cloud-burst-900">
                                    Quais pistas vocês usaram? (Opcional)
                                </span>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($clueCards as $idx => $clue)
                                        <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-royal-purple-200 bg-magnolia-50 text-xs font-semibold cursor-pointer">
                                            <input type="checkbox" name="used_clues[]" value="{{ $clue->uuid }}" @checked(in_array($clue->uuid, $savedUsedClues, true)) class="text-royal-purple-800">
                                            <span>{{ $clue->title ?: 'Pista #' . ($idx + 1) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div data-focus-target="answer" class="rounded-2xl p-1 -m-1 transition">
                            <label for="answer_text" class="block text-xs font-bold uppercase tracking-wider text-cloud-burst-950 mb-1.5">
                                Conclusão e Justificativa <span class="text-shocking-pink-600">*</span>
                            </label>
                            <textarea id="answer_text" name="answer_text" rows="5" required
                                      placeholder="Escrevam aqui a resposta do grupo e expliquem como chegaram a ela usando as pistas..."
                                      class="w-full px-4 py-3 text-sm border border-royal-purple-200 rounded-xl focus:border-royal-purple-800 focus:outline-none">{{ $savedAnswerText }}</textarea>
                        </div>

                        <div class="flex justify-end">
                            @if($isPreview)
                                <span class="px-5 py-2.5 rounded-xl bg-gray-100 text-cloud-burst-700 text-xs font-bold border border-gray-200">
                                    Pré-visualização — envio habilitado apenas para quem jogar
                                </span>
                            @else
                                <button type="submit"
                                        class="cursor-pointer inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold shadow-md transition">
                                    <span>Enviar Resposta e Abrir Solução</span>
                                    <x-lucide-unlock class="w-4 h-4" />
                                </button>
                            @endif
                        </div>
                    </section>
                </form>

                @if($isPreview && $solutionCards->isNotEmpty())
                    <details class="bg-emerald-50 rounded-3xl p-6 border-2 border-emerald-300 shadow-xs">
                        <summary class="cursor-pointer font-bold text-sm text-emerald-950">
                            Ver Cartas de Solução (ocultas até o envio para quem jogar)
                        </summary>
                        <div class="space-y-4 mt-4">
                            @foreach($solutionCards as $solution)
                                <div class="p-4 rounded-2xl bg-white border border-emerald-200 space-y-2">
                                    @include('estudante.missoes._card-display', ['card' => $solution])
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            @else
                {{-- Cartões de Pista + Respostas registradas --}}
                <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-4">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-sky-blue-100 text-sky-blue-950">
                        Cartões de Pista ({{ $clueCards->count() }})
                    </span>
                    <div class="grid grid-cols-1 gap-4">
                        @foreach($clueCards as $idx => $clue)
                            @php
                                $clueAnswer = $submission->clue_responses[$clue->uuid] ?? [];
                            @endphp
                            <div class="p-4 rounded-2xl bg-magnolia-50 border border-royal-purple-200/70 space-y-2.5">
                                @include('estudante.missoes._card-display', ['card' => $clue])
                                @if(! empty($clueAnswer))
                                    <div class="p-3 rounded-xl bg-white border border-royal-purple-200 text-xs">
                                        <strong class="text-royal-purple-900 block mb-1">Resposta da equipe nesta pista:</strong>
                                        <ol class="list-decimal pl-4 space-y-0.5 text-cloud-burst-900">
                                            @foreach($clueAnswer as $ans)
                                                <li>{{ $ans }}</li>
                                            @endforeach
                                        </ol>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- Resposta Enviada + Cartas de Solução Desbloqueadas --}}
                <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-3">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900">
                        Resposta da Equipe
                    </span>
                    <p class="text-sm text-cloud-burst-900 whitespace-pre-line">{{ $submission->answer_text }}</p>
                </section>

                <section class="bg-emerald-50 rounded-3xl p-6 md:p-8 border-2 border-emerald-300 shadow-xs space-y-4">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-200 text-emerald-950">
                        <x-lucide-unlock class="w-3.5 h-3.5" />
                        <span>Cartas de Solução Desbloqueadas</span>
                    </span>
                    <div class="space-y-4">
                        @foreach($solutionCards as $idx => $solution)
                            <div class="p-4 rounded-2xl bg-white border border-emerald-200 space-y-2">
                                @include('estudante.missoes._card-display', ['card' => $solution])
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>

    <script>
        @if($isPreview)
            window.__MISSION_PREVIEW__ = {
                groupUuid: @json($group->uuid),
            };
        @elseif(! $submission?->isSubmitted())
            window.__MISSION_PLAYER_COLLAB__ = {
                submissionUuid: @json($submission->uuid),
                playCode: @json($group->play_code),
                csrfToken: @json(csrf_token()),
                resultUrl: @json(route('estudante.jogar.result', $group->play_code)),
                endpoints: {
                    draft: @json(route('estudante.jogar.rascunho', $group->play_code)),
                    focus: @json(route('estudante.jogar.foco', $group->play_code)),
                    cursor: @json(route('estudante.jogar.cursor', $group->play_code)),
                },
            };
        @endif

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-ordering-widget]').forEach((widget) => {
                const list = widget.querySelector('[data-ordering-list]');
                if (!list) return;

                list.addEventListener('click', (e) => {
                    const upBtn = e.target.closest('[data-move-up]');
                    const downBtn = e.target.closest('[data-move-down]');
                    if (!upBtn && !downBtn) return;

                    const item = e.target.closest('[data-ordering-item]');
                    if (!item) return;

                    if (upBtn && item.previousElementSibling) {
                        list.insertBefore(item, item.previousElementSibling);
                    } else if (downBtn && item.nextElementSibling) {
                        list.insertBefore(item.nextElementSibling, item);
                    }
                });
            });
        });
    </script>
</x-layouts.app>
