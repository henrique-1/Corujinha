<x-layouts.admin :title="'Painel da Oficina · ' . $classroom->name . ' · Corujinha'">
    <div class="space-y-6">
        {{-- Header --}}
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <a href="{{ route('professor.salas.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-royal-purple-800 hover:underline mb-2">
                    <x-lucide-arrow-left class="w-4 h-4" />
                    <span>Voltar para Minhas Salas</span>
                </a>
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-2xl font-extrabold text-cloud-burst-950 font-heading tracking-tight">
                        {{ $classroom->name }}
                    </h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-royal-purple-100 text-royal-purple-900 border border-royal-purple-200">
                        Oficina de Missões
                    </span>
                    @if($classroom->is_active)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            Sala Aberta
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-royal-purple-50 text-royal-purple-800 border border-royal-purple-200">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span>Tempo Real</span>
                        </span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-gray-100 text-gray-700 border border-gray-200">
                            Sala Encerrada
                        </span>
                    @endif
                </div>
                <p class="text-sm text-cloud-burst-700 mt-1">
                    Proposta: <strong class="text-cloud-burst-950">{{ $classroom->missionProposal?->title ?? '—' }}</strong>
                    · {{ $classroom->scheduleDescription() }}
                </p>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                <a href="{{ route('professor.salas.edit', $classroom) }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-royal-purple-200 bg-white text-xs font-bold text-cloud-burst-900 hover:bg-royal-purple-50 transition">
                    <x-lucide-settings class="w-4 h-4" />
                    <span>Configurar Grupos</span>
                </a>
                @if($classroom->is_active)
                    <form action="{{ route('professor.salas.toggle_status', $classroom) }}" method="POST"
                          data-confirm="Deseja fechar definitivamente esta sala para novas criações e resoluções?"
                          data-confirm-title="Encerrar Sala"
                          data-confirm-ok="Fechar Sala">
                        @csrf
                        <button type="submit" class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition">
                            <x-lucide-lock class="w-4 h-4" />
                            <span>Encerrar Sala</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        {{-- Resumo --}}
        @php
            $totalGroups = $classroom->groups->count();
            $publishedCount = $classroom->groups->where('status', \App\Models\ClassroomGroup::STATUS_PUBLISHED)->count();
            $submissionsCount = $classroom->groups->sum(fn ($g) => $g->submissions->where('status', \App\Models\MissionSubmission::STATUS_SUBMITTED)->count());
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" id="mission-summary-cards">
            <div class="bg-white rounded-2xl p-5 border border-royal-purple-200/60 shadow-xs">
                <span class="text-xs font-bold uppercase tracking-wider text-cloud-burst-600">Grupos na Sala</span>
                <p class="text-2xl font-extrabold font-heading text-cloud-burst-950 mt-1">{{ $totalGroups }}</p>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-royal-purple-200/60 shadow-xs">
                <span class="text-xs font-bold uppercase tracking-wider text-cloud-burst-600">Missões Publicadas</span>
                <p class="text-2xl font-extrabold font-heading text-emerald-700 mt-1">{{ $publishedCount }} / {{ $totalGroups }}</p>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-royal-purple-200/60 shadow-xs">
                <span class="text-xs font-bold uppercase tracking-wider text-cloud-burst-600">Resoluções Concluídas</span>
                <p class="text-2xl font-extrabold font-heading text-royal-purple-800 mt-1">{{ $submissionsCount }}</p>
            </div>
        </div>

        {{-- Lista de Grupos --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5" id="mission-groups-grid">
            @foreach($classroom->groups as $group)
                @php
                    $statusLabel = match($group->status) {
                        \App\Models\ClassroomGroup::STATUS_PUBLISHED => ['Publicada', 'bg-emerald-100 text-emerald-800 border-emerald-200'],
                        \App\Models\ClassroomGroup::STATUS_DRAFTING => ['Em criação', 'bg-amber-100 text-amber-900 border-amber-200'],
                        default => ['Aguardando grupo', 'bg-gray-100 text-gray-700 border-gray-200'],
                    };
                    $challengeCards = $group->cards->where('type', \App\Models\MissionCard::TYPE_CHALLENGE);
                    $clueCards = $group->cards->where('type', \App\Models\MissionCard::TYPE_CLUE);
                    $solutionCards = $group->cards->where('type', \App\Models\MissionCard::TYPE_SOLUTION);
                    $completedSubmissions = $group->submissions->where('status', \App\Models\MissionSubmission::STATUS_SUBMITTED);
                @endphp
                <div class="bg-white rounded-2xl p-6 border border-royal-purple-200/60 shadow-xs space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold font-heading text-cloud-burst-950">{{ $group->name }}</h2>
                            @if($group->challenge_title)
                                <p class="text-xs font-semibold text-royal-purple-800 mt-0.5">Jogo: {{ $group->challenge_title }}</p>
                            @endif
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $statusLabel[1] }}">
                            {{ $statusLabel[0] }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-magnolia-50 border border-royal-purple-200/70">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-cloud-burst-700">Código do Grupo (Criação)</span>
                            <div class="flex items-center justify-between gap-2 mt-1">
                                <code class="text-sm font-mono font-extrabold text-royal-purple-900 tracking-wider">{{ $group->join_code }}</code>
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $group->join_code }}')"
                                        class="cursor-pointer text-[11px] font-bold text-royal-purple-800 hover:underline">
                                    Copiar
                                </button>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl {{ $group->play_code ? 'bg-emerald-50 border-emerald-200' : 'bg-gray-50 border-gray-200' }} border">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-cloud-burst-700">Código da Missão (Jogar)</span>
                            @if($group->play_code)
                                <div class="flex items-center justify-between gap-2 mt-1">
                                    <code class="text-sm font-mono font-extrabold text-emerald-900 tracking-wider">{{ $group->play_code }}</code>
                                    <button type="button" onclick="navigator.clipboard.writeText('{{ $group->play_code }}')"
                                            class="cursor-pointer text-[11px] font-bold text-emerald-800 hover:underline">
                                        Copiar
                                    </button>
                                </div>
                            @else
                                <span class="block text-xs text-cloud-burst-600 mt-1">Gerado ao publicar</span>
                            @endif
                        </div>
                    </div>

                    <div class="text-xs text-cloud-burst-800 space-y-1">
                        <p>
                            <b>Tema escolhido:</b>
                            {{ $group->theme ? $group->theme->title : 'Nenhum ainda' }}
                        </p>
                        <p>
                            <b>Integrantes ({{ $group->members->count() }}):</b>
                            {{ $group->members->isEmpty() ? 'Nenhum aluno entrou ainda' : $group->members->pluck('student_name')->join(', ') }}
                        </p>
                        <p>
                            <b>Cartões:</b>
                            {{ $challengeCards->count() }} desafio · {{ $clueCards->count() }} pista(s) · {{ $solutionCards->count() }} solução(ões)
                        </p>
                    </div>

                    @if($group->cards->isNotEmpty())
                        <details data-details-key="cards-{{ $group->uuid }}" class="rounded-xl border border-royal-purple-200/70 bg-magnolia-50/50 p-3 text-xs">
                            <summary class="cursor-pointer font-bold text-royal-purple-900">Ver cartões criados pelo grupo</summary>
                            <div class="mt-3 space-y-2.5">
                                @foreach($group->cards as $card)
                                    <div class="p-3 rounded-lg bg-white border border-royal-purple-100 space-y-2">
                                        <span class="inline-block text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-royal-purple-50 text-royal-purple-800">
                                            {{ $card->type === 'challenge' ? 'Desafio' : ($card->type === 'clue' ? 'Pista' : 'Solução') }}
                                            @if($card->card_mode === 'choice') · Alternativas @elseif($card->card_mode === 'ordering') · Ordenação @endif
                                        </span>
                                        @include('estudante.missoes._card-display', ['card' => $card])
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    @if($completedSubmissions->isNotEmpty())
                        <details data-details-key="submissions-{{ $group->uuid }}" class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 text-xs">
                            <summary class="cursor-pointer font-bold text-emerald-900">
                                Ver resoluções recebidas ({{ $completedSubmissions->count() }})
                            </summary>
                            <div class="mt-3 space-y-2.5">
                                @foreach($completedSubmissions as $submission)
                                    <div class="p-3 rounded-lg bg-white border border-emerald-100 space-y-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <strong class="text-cloud-burst-950">
                                                {{ $submission->members->pluck('student_name')->join(', ') ?: 'Equipe' }}
                                            </strong>
                                            <span class="text-[11px] text-cloud-burst-600">{{ $submission->completed_at?->format('d/m H:i') }}</span>
                                        </div>
                                        <p class="text-cloud-burst-800 whitespace-pre-line">{{ $submission->answer_text }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    @if($group->mission_theme_id !== null || $group->cards->isNotEmpty())
                        <div class="pt-2 border-t border-royal-purple-100 flex justify-end">
                            <form action="{{ route('professor.salas.grupos.reset', [$classroom, $group]) }}" method="POST"
                                  data-confirm="Isso apagará o tema escolhido, todos os cartões criados e o código de jogo deste grupo para que eles comecem do zero. Deseja continuar?"
                                  data-confirm-title="Resetar Grupo"
                                  data-confirm-ok="Resetar do Zero">
                                @csrf
                                <button type="submit" class="cursor-pointer inline-flex items-center gap-1 text-xs font-bold text-rose-700 hover:text-rose-900 hover:underline">
                                    <x-lucide-rotate-ccw class="w-3.5 h-3.5" />
                                    <span>Resetar escolha e cartões do grupo</span>
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    @push('scripts')
        <script>
            window.__MISSION_CLASSROOM_MONITOR__ = {
                classroomId: @json($classroom->uuid),
            };
        </script>
    @endpush
</x-layouts.admin>
