<x-layouts.app :title="$group->name . ' · Oficina de Missões · Corujinha'">
    <div class="min-h-screen bg-magnolia-100 py-8 px-4 sm:px-6 lg:px-8">
        <div id="workspace-collab-area" class="relative max-w-4xl mx-auto space-y-6">
            <div id="collab-cursors-layer" class="pointer-events-none absolute inset-0 z-50 overflow-hidden" aria-hidden="true"></div>
            {{-- Cabeçalho --}}
            <header class="bg-royal-purple-950 text-white rounded-3xl p-6 md:p-8 shadow-lg border-b-4 border-royal-purple-400">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-royal-purple-200">
                            <x-lucide-compass class="w-4 h-4" />
                            <span>Oficina de Missões · {{ $classroom->name }}</span>
                        </div>
                        <h1 class="text-2xl md:text-3xl font-extrabold font-heading mt-1">
                            {{ $group->name }}
                        </h1>
                        <p class="text-xs text-royal-purple-200 mt-1">
                            Você entrou como <strong class="text-white">{{ $memberName }}</strong>
                            · Integrantes no grupo: <span id="group-members-list">{{ $group->members->pluck('student_name')->join(', ') }}</span>
                        </p>
                    </div>
                    <div class="bg-royal-purple-900/80 border border-royal-purple-700 rounded-2xl px-4 py-2.5 text-center shrink-0">
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-royal-purple-200">Código do Grupo</span>
                        <code class="text-base font-mono font-extrabold tracking-widest text-white">{{ $group->join_code }}</code>
                    </div>
                </div>

                @if($proposal)
                    <div class="mt-5 pt-4 border-t border-royal-purple-800/80 text-sm text-royal-purple-100 space-y-1">
                        <p class="font-bold text-white">{{ $proposal->title }}</p>
                        @if($proposal->description)
                            <p class="text-xs md:text-sm text-royal-purple-200 whitespace-pre-line">{{ $proposal->description }}</p>
                        @endif
                    </div>
                @endif
            </header>

            {{-- Aviso em tempo real quando o professor resetar o grupo --}}
            <div id="group-reset-banner" class="hidden rounded-2xl bg-amber-50 border-2 border-amber-300 p-4 text-sm text-amber-950 flex items-center gap-2.5 shadow-sm">
                <x-lucide-rotate-ccw class="w-5 h-5 text-amber-700 shrink-0 animate-spin" />
                <span><strong>Grupo resetado pelo professor!</strong> Recarregando a tela para escolherem um novo tema...</span>
            </div>

            {{-- Flash / Erros --}}
            @if(session('success'))
                <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-900 flex items-center gap-2.5 shadow-xs">
                    <x-lucide-check-circle class="w-5 h-5 text-emerald-600 shrink-0" />
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900 flex items-center gap-2.5 shadow-xs">
                    <x-lucide-alert-triangle class="w-5 h-5 text-rose-600 shrink-0" />
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm text-amber-900 shadow-xs">
                    <p class="font-bold mb-1">Verifique os seguintes campos:</p>
                    <ul class="list-disc pl-5 space-y-0.5 text-xs">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Código Gerado após Publicação --}}
            @if($group->isPublished())
                <section class="bg-emerald-50 border-2 border-emerald-300 rounded-3xl p-6 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-emerald-800">
                            <x-lucide-sparkles class="w-4 h-4" />
                            <span>Missão Publicada!</span>
                        </span>
                        <h2 class="text-lg font-extrabold font-heading text-emerald-950">
                            Compartilhe este código para outros grupos jogarem:
                        </h2>
                        <p class="text-xs text-emerald-800">
                            Vocês ainda podem revisar e salvar alterações nos cartões abaixo se precisarem ajustar algo.
                        </p>
                    </div>
                    <div class="bg-white border border-emerald-300 rounded-2xl px-5 py-3 text-center shrink-0 shadow-xs">
                        <code class="text-xl font-mono font-extrabold tracking-widest text-emerald-900 select-all">{{ $group->play_code }}</code>
                        <button type="button" onclick="navigator.clipboard.writeText('{{ $group->play_code }}')"
                                class="cursor-pointer block mx-auto mt-1 text-[11px] font-bold text-emerald-700 hover:underline">
                            Copiar código
                        </button>
                    </div>
                </section>
            @endif

            {{-- Etapa 1: Escolha do Tema de Missão --}}
            @if(! $group->hasLockedTheme())
                <section class="bg-white rounded-3xl p-6 md:p-8 border border-royal-purple-200/70 shadow-xs space-y-5">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-royal-purple-800">Etapa 1</span>
                        <h2 class="text-xl font-extrabold font-heading text-cloud-burst-950 mt-0.5">
                            Escolham um Tema de Missão
                        </h2>
                        <p class="text-sm text-cloud-burst-700 mt-1">
                            Atenção: após confirmar o tema, a escolha fica travada para o grupo. Caso precisem trocar depois, solicitem ao professor.
                        </p>
                    </div>

                    <form action="{{ route('estudante.grupo.tema', $group->join_code) }}" method="POST" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @foreach($proposal?->themes ?? [] as $theme)
                                <label class="relative flex items-start gap-3 p-4 rounded-2xl border-2 border-magnolia-200 hover:border-royal-purple-400 cursor-pointer transition has-[:checked]:border-royal-purple-800 has-[:checked]:bg-royal-purple-50/70">
                                    <input type="radio" name="mission_theme_uuid" value="{{ $theme->uuid }}" required class="mt-1 text-royal-purple-800">
                                    <div class="space-y-1 grow">
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <span class="font-bold font-heading text-cloud-burst-950 text-base">
                                                {{ $theme->title }}
                                            </span>
                                            <span data-theme-selected-by class="hidden text-[10px] font-bold px-2 py-0.5 rounded-full bg-royal-purple-100 text-royal-purple-900 border border-royal-purple-200"></span>
                                        </div>
                                        <p class="text-xs text-cloud-burst-700 leading-relaxed">{{ $theme->description }}</p>
                                    </div>
                                </label>
                            @endforeach
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit"
                                    class="cursor-pointer inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold shadow-sm transition">
                                <span>Confirmar Tema e Montar Cartões</span>
                                <x-lucide-arrow-right class="w-4 h-4" />
                            </button>
                        </div>
                    </form>
                </section>
            @else
                {{-- Tema Travado --}}
                <section class="bg-white rounded-2xl p-5 border border-royal-purple-200/70 shadow-xs flex items-start justify-between gap-4">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-royal-purple-800">Tema Selecionado (Travado)</span>
                        <h2 class="text-lg font-bold font-heading text-cloud-burst-950 mt-0.5">
                            {{ $group->theme?->title }}
                        </h2>
                        <p class="text-xs text-cloud-burst-700 mt-1">{{ $group->theme?->description }}</p>
                    </div>
                </section>

                {{-- Etapa 2: Construção dos Cartões --}}
                @php
                    $challengeCard = $group->cards->firstWhere('type', \App\Models\MissionCard::TYPE_CHALLENGE);
                    $challengeExtra = $challengeCard?->extra_data ?? [];
                    $challengeColumns = old('challenge.columns', $challengeExtra['columns'] ?? []);
                    $challengeTables = old('challenge.tables', $challengeExtra['tables'] ?? []);

                    $clueCards = $group->cards->where('type', \App\Models\MissionCard::TYPE_CLUE)->values();
                    if ($clueCards->isEmpty()) {
                        $clueCards = collect([new \App\Models\MissionCard(['type' => 'clue', 'card_mode' => 'text', 'title' => 'Pista 1', 'content' => ''])]);
                    }
                    $solutionCards = $group->cards->where('type', \App\Models\MissionCard::TYPE_SOLUTION)->values();
                    if ($solutionCards->isEmpty()) {
                        $solutionCards = collect([new \App\Models\MissionCard(['type' => 'solution', 'title' => 'Solução', 'content' => ''])]);
                    }
                @endphp

                {{-- Barra de Status Colaborativo + Alternador Edição / Pré-visualização --}}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-4 py-3 rounded-2xl bg-white border border-royal-purple-200/70 shadow-2xs text-xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="inline-flex rounded-xl bg-magnolia-100 p-1 border border-royal-purple-200/60" role="tablist">
                            <button type="button" id="tab-edit-mission" role="tab" aria-selected="true"
                                    class="cursor-pointer px-3.5 py-1.5 rounded-lg font-bold bg-royal-purple-800 text-white transition">
                                Editar Cartões
                            </button>
                            <button type="button" id="tab-preview-mission" role="tab" aria-selected="false"
                                    class="cursor-pointer px-3.5 py-1.5 rounded-lg font-bold text-cloud-burst-800 hover:text-royal-purple-900 transition">
                                Pré-visualizar Missão
                            </button>
                        </div>
                        <a href="{{ route('estudante.grupo.preview', $group->join_code) }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-royal-purple-200 text-royal-purple-800 font-bold hover:bg-royal-purple-50 transition">
                            <x-lucide-external-link class="w-3.5 h-3.5" />
                            <span>Abrir em nova aba</span>
                        </a>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span id="collab-sync-status" class="text-cloud-burst-700 font-medium">Todas as alterações salvas</span>
                    </div>
                </div>

                {{-- Painel de Pré-visualização Instantânea --}}
                <div id="mission-live-preview-panel" class="hidden space-y-6"></div>

                <form id="mission-cards-form" action="{{ route('estudante.grupo.cartoes', $group->join_code) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                    @csrf

                    {{-- Título do Jogo --}}
                    <div class="bg-white rounded-3xl p-6 border border-royal-purple-200/70 shadow-xs" data-focus-target="title">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="challenge_title" class="block text-xs font-bold uppercase tracking-wider text-cloud-burst-950">
                                Título do Desafio / Jogo do Grupo <span class="text-shocking-pink-600">*</span>
                            </label>
                            <span data-focus-badge class="hidden text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                        </div>
                        <input id="challenge_title" name="challenge_title" type="text" required
                               value="{{ old('challenge_title', $group->challenge_title) }}"
                               placeholder="Ex.: O Mistério do Armário 12"
                               class="w-full px-4 py-3 text-sm border border-royal-purple-200 rounded-xl focus:border-royal-purple-800 focus:outline-none">
                    </div>

                    {{-- 1. Cartão de Desafio --}}
                    <section class="bg-white rounded-3xl p-6 border border-royal-purple-200/70 shadow-xs space-y-5"
                             data-card-uuid="{{ $challengeCard?->uuid }}" data-focus-target="card-{{ $challengeCard?->uuid }}">
                        <div class="flex items-start justify-between gap-2 flex-wrap">
                            <div>
                                <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-royal-purple-100 text-royal-purple-900">1. Cartão de Desafio</span>
                                <p class="text-xs text-cloud-burst-700 mt-1">Apresentem a situação com texto formatado, colunas informativas, tabelas e/ou imagem.</p>
                            </div>
                            <span data-focus-badge class="hidden text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                        </div>

                        <input type="hidden" name="challenge[uuid]" value="{{ $challengeCard?->uuid }}">
                        <input type="text" name="challenge[title]" value="{{ old('challenge.title', $challengeCard?->title ?? 'O Desafio') }}"
                               placeholder="Subtítulo do cartão (opcional)"
                               class="w-full px-3.5 py-2 text-sm border border-royal-purple-200 rounded-xl focus:border-royal-purple-800 focus:outline-none">

                        {{-- Editor de Texto Complexo (mesmo editor das questões descritivas) --}}
                        <div class="space-y-1.5">
                            <span class="block text-xs font-bold text-cloud-burst-900">Texto Principal do Desafio <span class="text-shocking-pink-600">*</span></span>
                            <div class="border border-magnolia-300 rounded-2xl overflow-hidden bg-white shadow-2xs focus-within:border-royal-purple-800 transition">
                                <div id="challenge-toolbar" class="flex flex-wrap items-center gap-1.5 p-2.5 bg-magnolia-50 border-b border-magnolia-200">
                                    <select id="challenge-block-type" aria-label="Tipo de texto"
                                            class="cursor-pointer h-8 px-2.5 text-xs font-bold font-heading bg-white text-cloud-burst-900 border border-magnolia-300 rounded-lg focus:border-royal-purple-800 focus:outline-none">
                                        <option value="paragraph">Corpo</option>
                                        <option value="h1">Título</option>
                                        <option value="h2">Subtítulo</option>
                                    </select>
                                    <span class="w-px h-5 bg-magnolia-300 mx-0.5"></span>
                                    <button type="button" data-essay-action="bold" title="Negrito"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 text-xs font-extrabold hover:bg-magnolia-100 transition">B</button>
                                    <button type="button" data-essay-action="italic" title="Itálico"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 text-xs italic font-serif font-bold hover:bg-magnolia-100 transition">I</button>
                                    <button type="button" data-essay-action="underline" title="Sublinhado"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 text-xs underline font-bold hover:bg-magnolia-100 transition">U</button>
                                    <button type="button" data-essay-action="strike" title="Tachado"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 text-xs line-through font-bold hover:bg-magnolia-100 transition">S</button>
                                    <span class="w-px h-5 bg-magnolia-300 mx-0.5"></span>
                                    <button type="button" data-essay-align="left" title="Alinhar à esquerda"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 hover:bg-magnolia-100 transition">
                                        <x-lucide-align-left class="w-3.5 h-3.5" />
                                    </button>
                                    <button type="button" data-essay-align="center" title="Centralizar"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 hover:bg-magnolia-100 transition">
                                        <x-lucide-align-center class="w-3.5 h-3.5" />
                                    </button>
                                    <button type="button" data-essay-align="right" title="Alinhar à direita"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 hover:bg-magnolia-100 transition">
                                        <x-lucide-align-right class="w-3.5 h-3.5" />
                                    </button>
                                    <button type="button" data-essay-align="justify" title="Justificar"
                                            class="cursor-pointer w-8 h-8 inline-flex items-center justify-center rounded-lg border border-magnolia-300 bg-white text-cloud-burst-800 hover:bg-magnolia-100 transition">
                                        <x-lucide-align-justify class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <div id="challenge-editor"></div>
                            </div>
                            <textarea id="challenge-content-input" name="challenge[content]" required class="sr-only" aria-hidden="true">{{ old('challenge.content', $challengeCard?->content ?? '') }}</textarea>
                        </div>

                        {{-- Campos de Texto em Coluna (Título + Corpo) --}}
                        <div class="pt-3 border-t border-royal-purple-100 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="text-xs font-bold text-cloud-burst-950">Blocos de Texto em Colunas (Opcional)</span>
                                    <p class="text-[11px] text-cloud-burst-600">Exibidos lado a lado com título e corpo (ex.: Aviso da horta | Legenda da foto).</p>
                                </div>
                                <button type="button" id="add-challenge-column-btn"
                                        class="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-royal-purple-50 hover:bg-royal-purple-100 text-royal-purple-800 text-xs font-bold border border-royal-purple-200 transition">
                                    <x-lucide-plus class="w-3.5 h-3.5" />
                                    <span>Adicionar Coluna</span>
                                </button>
                            </div>
                            <div id="challenge-columns-container" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach($challengeColumns as $cIdx => $col)
                                    <div class="p-3.5 rounded-2xl bg-royal-purple-50/70 border border-royal-purple-200 space-y-2" data-challenge-column>
                                        <div class="flex items-center justify-between">
                                            <span class="text-[11px] font-bold text-royal-purple-900">Coluna #{{ $cIdx + 1 }}</span>
                                            <button type="button" data-remove-challenge-column class="cursor-pointer text-[11px] font-bold text-rose-700 hover:underline">Remover</button>
                                        </div>
                                        <input type="text" name="challenge[columns][{{ $cIdx }}][title]" value="{{ $col['title'] ?? '' }}"
                                               placeholder="Título da coluna"
                                               class="w-full px-3 py-1.5 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white focus:outline-none">
                                        <textarea name="challenge[columns][{{ $cIdx }}][body]" rows="3"
                                                  placeholder="Corpo do texto..."
                                                  class="w-full px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg bg-white focus:outline-none">{{ $col['body'] ?? '' }}</textarea>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Tabelas --}}
                        <div class="pt-3 border-t border-royal-purple-100 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="text-xs font-bold text-cloud-burst-950">Tabelas (Opcional)</span>
                                    <p class="text-[11px] text-cloud-burst-600">Adicione mapas em grade ou quadros comparativos (a primeira linha é o cabeçalho).</p>
                                </div>
                                <button type="button" id="add-challenge-table-btn"
                                        class="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-royal-purple-50 hover:bg-royal-purple-100 text-royal-purple-800 text-xs font-bold border border-royal-purple-200 transition">
                                    <x-lucide-plus class="w-3.5 h-3.5" />
                                    <span>Adicionar Tabela</span>
                                </button>
                            </div>
                            <div id="challenge-tables-container" class="space-y-4">
                                @foreach($challengeTables as $tIdx => $tbl)
                                    @php $rows = $tbl['rows'] ?? [['Coluna A', 'Coluna B'], ['', '']]; @endphp
                                    <div class="p-4 rounded-2xl border border-royal-purple-200 bg-magnolia-50/50 space-y-3" data-challenge-table>
                                        <div class="flex items-center justify-between gap-2">
                                            <input type="text" name="challenge[tables][{{ $tIdx }}][caption]" value="{{ $tbl['caption'] ?? '' }}"
                                                   placeholder="Título / Legenda da tabela (opcional)"
                                                   class="grow px-3 py-1.5 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white focus:outline-none">
                                            <button type="button" data-remove-challenge-table class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover tabela</button>
                                        </div>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-xs border-collapse" data-table-grid>
                                                @foreach($rows as $rIdx => $row)
                                                    <tr>
                                                        @foreach($row as $cIdx => $cell)
                                                            <td class="p-1">
                                                                <input type="text" name="challenge[tables][{{ $tIdx }}][rows][{{ $rIdx }}][{{ $cIdx }}]"
                                                                       value="{{ $cell }}"
                                                                       placeholder="{{ $rIdx === 0 ? 'Cabeçalho' : 'Célula' }}"
                                                                       class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-white text-center {{ $rIdx === 0 ? 'font-bold bg-royal-purple-50' : '' }}">
                                                            </td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </div>
                                        <div class="flex gap-2">
                                            <button type="button" data-add-table-row class="cursor-pointer text-[11px] font-bold px-2.5 py-1 rounded bg-white border border-royal-purple-200 text-royal-purple-800 hover:bg-royal-purple-50">+ Linha</button>
                                            <button type="button" data-add-table-col class="cursor-pointer text-[11px] font-bold px-2.5 py-1 rounded bg-white border border-royal-purple-200 text-royal-purple-800 hover:bg-royal-purple-50">+ Coluna</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 text-xs pt-2 border-t border-royal-purple-100">
                            <label class="inline-flex items-center gap-2 text-cloud-burst-800 font-semibold">
                                <span>Imagem opcional:</span>
                                <input type="file" name="challenge[image]" accept="image/*" class="text-xs">
                            </label>
                            @if($challengeCard?->hasImage())
                                <img src="{{ route('midia.missao_card', $challengeCard) }}" alt="Imagem do desafio" class="h-16 rounded-lg border border-royal-purple-200">
                                <label class="inline-flex items-center gap-1 text-rose-700 font-semibold">
                                    <input type="checkbox" name="challenge[remove_image]" value="1">
                                    <span>Remover imagem</span>
                                </label>
                            @endif
                        </div>
                    </section>

                    {{-- 2. Cartões de Pista --}}
                    <section class="bg-white rounded-3xl p-6 border border-royal-purple-200/70 shadow-xs space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-blue-100 text-sky-blue-950">2. Cartões de Pista</span>
                                <p class="text-xs text-cloud-burst-700 mt-1">Cada pista pode ser um texto informativo, uma pergunta com alternativas ou um desafio de ordenação.</p>
                            </div>
                            <button type="button" data-add-card="clues"
                                    class="cursor-pointer inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-royal-purple-50 hover:bg-royal-purple-100 text-royal-purple-800 text-xs font-bold border border-royal-purple-200 transition">
                                <x-lucide-plus class="w-4 h-4" />
                                <span>Adicionar Pista</span>
                            </button>
                        </div>

                        <div id="clues-container" class="space-y-4">
                            @foreach($clueCards as $idx => $clue)
                                @php
                                    $clueMode = old("clues.{$idx}.card_mode", $clue->card_mode ?? 'text');
                                    $clueExtra = $clue->extra_data ?? [];
                                    $clueOptions = old("clues.{$idx}.options", $clueExtra['options'] ?? ['', '']);
                                    $clueItems = old("clues.{$idx}.items", $clueExtra['items'] ?? ['', '']);
                                    $allowMultiple = old("clues.{$idx}.allow_multiple", $clueExtra['allow_multiple'] ?? false);
                                @endphp
                                <div class="p-4 rounded-2xl border border-royal-purple-200 bg-magnolia-50/50 space-y-3"
                                     data-card-item="clues" data-card-uuid="{{ $clue->uuid }}" data-focus-target="card-{{ $clue->uuid }}">
                                    <input type="hidden" name="clues[{{ $idx }}][uuid]" value="{{ $clue->uuid }}">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-royal-purple-900" data-card-label>Pista #{{ $idx + 1 }}</span>
                                            <span data-focus-badge class="hidden text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <select name="clues[{{ $idx }}][card_mode]" data-clue-mode-select
                                                    class="px-2.5 py-1 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white text-royal-purple-900 focus:outline-none">
                                                <option value="text" {{ $clueMode === 'text' ? 'selected' : '' }}>Texto / Pista simples</option>
                                                <option value="choice" {{ $clueMode === 'choice' ? 'selected' : '' }}>Alternativas</option>
                                                <option value="ordering" {{ $clueMode === 'ordering' ? 'selected' : '' }}>Ordenação</option>
                                            </select>
                                            <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                                        </div>
                                    </div>
                                    <input type="text" name="clues[{{ $idx }}][title]" value="{{ old("clues.{$idx}.title", $clue->title) }}"
                                           placeholder="Título da pista (ex.: Monte a linha do tempo)"
                                           class="w-full px-3.5 py-2 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none">
                                    <textarea name="clues[{{ $idx }}][content]" rows="3" required
                                              placeholder="Conteúdo ou comando da pista..."
                                              class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none">{{ old("clues.{$idx}.content", strip_tags((string) $clue->content)) }}</textarea>

                                    {{-- Subpainel: Alternativas --}}
                                    <div data-clue-panel="choice" class="{{ $clueMode === 'choice' ? '' : 'hidden' }} p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs font-bold text-royal-purple-900">Alternativas</span>
                                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-cloud-burst-800">
                                                <input type="checkbox" name="clues[{{ $idx }}][allow_multiple]" value="1" {{ $allowMultiple ? 'checked' : '' }}>
                                                <span>Permitir marcar mais de uma</span>
                                            </label>
                                        </div>
                                        <div data-clue-options-list class="space-y-2">
                                            @foreach($clueOptions as $opt)
                                                <div class="flex items-center gap-2" data-clue-option-row>
                                                    <input type="text" name="clues[{{ $idx }}][options][]" value="{{ $opt }}"
                                                           placeholder="Texto da alternativa"
                                                           class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                                    <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                                                </div>
                                            @endforeach
                                        </div>
                                        <button type="button" data-add-clue-option class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Alternativa</button>
                                    </div>

                                    {{-- Subpainel: Ordenação --}}
                                    <div data-clue-panel="ordering" class="{{ $clueMode === 'ordering' ? '' : 'hidden' }} p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                                        <div>
                                            <span class="text-xs font-bold text-royal-purple-900">Itens para Ordenação</span>
                                            <p class="text-[11px] text-cloud-burst-600">Cadastrem os itens na ordem correta; para quem for jogar eles aparecerão embaralhados.</p>
                                        </div>
                                        <div data-clue-items-list class="space-y-2">
                                            @foreach($clueItems as $item)
                                                <div class="flex items-center gap-2" data-clue-item-row>
                                                    <input type="text" name="clues[{{ $idx }}][items][]" value="{{ $item }}"
                                                           placeholder="Item da sequência..."
                                                           class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                                    <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                                                </div>
                                            @endforeach
                                        </div>
                                        <button type="button" data-add-clue-order-item class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Item</button>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-3 text-xs">
                                        <label class="inline-flex items-center gap-2 text-cloud-burst-800 font-semibold">
                                            <span>Imagem opcional:</span>
                                            <input type="file" name="clues[{{ $idx }}][image]" accept="image/*" class="text-xs">
                                        </label>
                                        @if($clue->exists && $clue->hasImage())
                                            <img src="{{ route('midia.missao_card', $clue) }}" alt="Imagem da pista" class="h-16 rounded-lg border border-royal-purple-200">
                                            <label class="inline-flex items-center gap-1 text-rose-700 font-semibold">
                                                <input type="checkbox" name="clues[{{ $idx }}][remove_image]" value="1">
                                                <span>Remover imagem</span>
                                            </label>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- 3. Cartas de Solução --}}
                    <section class="bg-white rounded-3xl p-6 border border-royal-purple-200/70 shadow-xs space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-900">3. Cartas de Solução</span>
                                <p class="text-xs text-cloud-burst-700 mt-1">Registrem a resposta esperada e expliquem como as pistas sustentam a solução.</p>
                            </div>
                            <button type="button" data-add-card="solutions"
                                    class="cursor-pointer inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold border border-emerald-200 transition">
                                <x-lucide-plus class="w-4 h-4" />
                                <span>Adicionar Carta de Solução</span>
                            </button>
                        </div>

                        <div id="solutions-container" class="space-y-4">
                            @foreach($solutionCards as $idx => $solution)
                                <div class="p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 space-y-3"
                                     data-card-item="solutions" data-card-uuid="{{ $solution->uuid }}" data-focus-target="card-{{ $solution->uuid }}">
                                    <input type="hidden" name="solutions[{{ $idx }}][uuid]" value="{{ $solution->uuid }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-emerald-900" data-card-label>Carta de Solução #{{ $idx + 1 }}</span>
                                            <span data-focus-badge class="hidden text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300"></span>
                                        </div>
                                        <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                                    </div>
                                    <input type="text" name="solutions[{{ $idx }}][title]" value="{{ old("solutions.{$idx}.title", $solution->title) }}"
                                           placeholder="Título da carta de solução (ex.: Resposta comentada)"
                                           class="w-full px-3.5 py-2 text-sm border border-emerald-200 rounded-xl bg-white focus:border-emerald-700 focus:outline-none">
                                    <textarea name="solutions[{{ $idx }}][content]" rows="3" required
                                              placeholder="Expliquem a resposta correta e como as pistas levam até ela..."
                                              class="w-full px-3.5 py-2.5 text-sm border border-emerald-200 rounded-xl bg-white focus:border-emerald-700 focus:outline-none">{{ old("solutions.{$idx}.content", strip_tags((string) $solution->content)) }}</textarea>
                                    <div class="flex flex-wrap items-center gap-3 text-xs">
                                        <label class="inline-flex items-center gap-2 text-cloud-burst-800 font-semibold">
                                            <span>Imagem opcional:</span>
                                            <input type="file" name="solutions[{{ $idx }}][image]" accept="image/*" class="text-xs">
                                        </label>
                                        @if($solution->exists && $solution->hasImage())
                                            <img src="{{ route('midia.missao_card', $solution) }}" alt="Imagem da solução" class="h-16 rounded-lg border border-emerald-200">
                                            <label class="inline-flex items-center gap-1 text-rose-700 font-semibold">
                                                <input type="checkbox" name="solutions[{{ $idx }}][remove_image]" value="1">
                                                <span>Remover imagem</span>
                                            </label>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    {{-- Ações --}}
                    <div class="flex flex-col sm:flex-row items-center justify-end gap-3 pt-2">
                        <button type="submit"
                                class="w-full sm:w-auto cursor-pointer px-5 py-3 rounded-xl border border-royal-purple-300 bg-white hover:bg-royal-purple-50 text-royal-purple-900 text-sm font-bold transition">
                            Salvar Rascunho
                        </button>
                        <button type="submit" formaction="{{ route('estudante.grupo.publicar', $group->join_code) }}"
                                class="w-full sm:w-auto cursor-pointer px-6 py-3 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold shadow-md transition flex items-center justify-center gap-2">
                            <x-lucide-send class="w-4 h-4" />
                            <span>{{ $group->isPublished() ? 'Atualizar Missão Publicada' : 'Publicar Missão e Gerar Código' }}</span>
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <script>
        window.__MISSION_GROUP_WORKSPACE__ = {
            groupUuid: @json($group->uuid),
            joinCode: @json($group->join_code),
            memberName: @json($memberName),
            csrfToken: @json(csrf_token()),
            endpoints: {
                updateTitle: @json(route('estudante.grupo.titulo', $group->join_code)),
                storeCard: @json(route('estudante.grupo.cartoes.store', $group->join_code)),
                updateCardBase: @json(url('/grupo/' . $group->join_code . '/cartoes')),
                destroyCardBase: @json(url('/grupo/' . $group->join_code . '/cartoes')),
                focus: @json(route('estudante.grupo.foco', $group->join_code)),
                cursor: @json(route('estudante.grupo.cursor', $group->join_code)),
                selection: @json(route('estudante.grupo.selecao', $group->join_code)),
            },
        };

        document.addEventListener('DOMContentLoaded', () => {
            // Colunas do Cartão de Desafio
            const colsContainer = document.getElementById('challenge-columns-container');
            const addColBtn = document.getElementById('add-challenge-column-btn');
            const reindexColumns = () => {
                if (!colsContainer) return;
                colsContainer.querySelectorAll('[data-challenge-column]').forEach((el, idx) => {
                    el.querySelectorAll('input, textarea').forEach((field) => {
                        const name = field.getAttribute('name');
                        if (name) field.setAttribute('name', name.replace(/challenge\[columns\]\[\d+\]/, `challenge[columns][${idx}]`));
                    });
                });
            };
            addColBtn?.addEventListener('click', () => {
                const idx = colsContainer.querySelectorAll('[data-challenge-column]').length;
                const div = document.createElement('div');
                div.className = 'p-3.5 rounded-2xl bg-royal-purple-50/70 border border-royal-purple-200 space-y-2';
                div.setAttribute('data-challenge-column', '');
                div.innerHTML = `
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-royal-purple-900">Coluna #${idx + 1}</span>
                        <button type="button" data-remove-challenge-column class="cursor-pointer text-[11px] font-bold text-rose-700 hover:underline">Remover</button>
                    </div>
                    <input type="text" name="challenge[columns][${idx}][title]" placeholder="Título da coluna"
                           class="w-full px-3 py-1.5 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white focus:outline-none">
                    <textarea name="challenge[columns][${idx}][body]" rows="3" placeholder="Corpo do texto..."
                              class="w-full px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg bg-white focus:outline-none"></textarea>
                `;
                colsContainer.appendChild(div);
                reindexColumns();
            });
            colsContainer?.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-remove-challenge-column]');
                if (!btn) return;
                btn.closest('[data-challenge-column]')?.remove();
                reindexColumns();
            });

            // Tabelas do Cartão de Desafio
            const tablesContainer = document.getElementById('challenge-tables-container');
            const addTableBtn = document.getElementById('add-challenge-table-btn');
            const reindexTables = () => {
                if (!tablesContainer) return;
                tablesContainer.querySelectorAll('[data-challenge-table]').forEach((tbl, tIdx) => {
                    const cap = tbl.querySelector('input[name*="[caption]"]');
                    if (cap) cap.setAttribute('name', `challenge[tables][${tIdx}][caption]`);
                    tbl.querySelectorAll('tr').forEach((tr, rIdx) => {
                        tr.querySelectorAll('input').forEach((inp, cIdx) => {
                            inp.setAttribute('name', `challenge[tables][${tIdx}][rows][${rIdx}][${cIdx}]`);
                        });
                    });
                });
            };
            addTableBtn?.addEventListener('click', () => {
                const tIdx = tablesContainer.querySelectorAll('[data-challenge-table]').length;
                const div = document.createElement('div');
                div.className = 'p-4 rounded-2xl border border-royal-purple-200 bg-magnolia-50/50 space-y-3';
                div.setAttribute('data-challenge-table', '');
                div.innerHTML = `
                    <div class="flex items-center justify-between gap-2">
                        <input type="text" name="challenge[tables][${tIdx}][caption]" placeholder="Título / Legenda da tabela (opcional)"
                               class="grow px-3 py-1.5 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white focus:outline-none">
                        <button type="button" data-remove-challenge-table class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover tabela</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs border-collapse" data-table-grid>
                            <tr>
                                <td class="p-1"><input type="text" placeholder="Cabeçalho" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-royal-purple-50 text-center font-bold"></td>
                                <td class="p-1"><input type="text" placeholder="Cabeçalho" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-royal-purple-50 text-center font-bold"></td>
                            </tr>
                            <tr>
                                <td class="p-1"><input type="text" placeholder="Célula" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-white text-center"></td>
                                <td class="p-1"><input type="text" placeholder="Célula" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-white text-center"></td>
                            </tr>
                        </table>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" data-add-table-row class="cursor-pointer text-[11px] font-bold px-2.5 py-1 rounded bg-white border border-royal-purple-200 text-royal-purple-800 hover:bg-royal-purple-50">+ Linha</button>
                        <button type="button" data-add-table-col class="cursor-pointer text-[11px] font-bold px-2.5 py-1 rounded bg-white border border-royal-purple-200 text-royal-purple-800 hover:bg-royal-purple-50">+ Coluna</button>
                    </div>
                `;
                tablesContainer.appendChild(div);
                reindexTables();
            });
            tablesContainer?.addEventListener('click', (e) => {
                if (e.target.closest('[data-remove-challenge-table]')) {
                    e.target.closest('[data-challenge-table]')?.remove();
                    reindexTables();
                    return;
                }
                if (e.target.closest('[data-add-table-row]')) {
                    const grid = e.target.closest('[data-challenge-table]')?.querySelector('[data-table-grid]');
                    if (!grid) return;
                    const colCount = grid.rows[0]?.cells.length || 2;
                    const tr = grid.insertRow();
                    for (let c = 0; c < colCount; c++) {
                        const td = tr.insertCell();
                        td.className = 'p-1';
                        td.innerHTML = '<input type="text" placeholder="Célula" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-white text-center">';
                    }
                    reindexTables();
                    return;
                }
                if (e.target.closest('[data-add-table-col]')) {
                    const grid = e.target.closest('[data-challenge-table]')?.querySelector('[data-table-grid]');
                    if (!grid) return;
                    Array.from(grid.rows).forEach((tr, rIdx) => {
                        const td = tr.insertCell();
                        td.className = 'p-1';
                        td.innerHTML = rIdx === 0
                            ? '<input type="text" placeholder="Cabeçalho" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-royal-purple-50 text-center font-bold">'
                            : '<input type="text" placeholder="Célula" class="w-full px-2 py-1.5 border border-royal-purple-200 rounded bg-white text-center">';
                    });
                    reindexTables();
                }
            });

            // Cartões de Pista e Solução
            const reindexCards = (type, labelPrefix) => {
                const container = document.getElementById(`${type}-container`);
                if (!container) return;
                const items = container.querySelectorAll(`[data-card-item="${type}"]`);
                items.forEach((item, idx) => {
                    const label = item.querySelector('[data-card-label]');
                    if (label) label.textContent = `${labelPrefix} #${idx + 1}`;
                    item.querySelectorAll('input, textarea, select').forEach((el) => {
                        const name = el.getAttribute('name');
                        if (name) {
                            el.setAttribute('name', name.replace(new RegExp(`${type}\\[\\d+\\]`), `${type}[${idx}]`));
                        }
                    });
                    const removeBtn = item.querySelector('[data-remove-card]');
                    if (removeBtn) removeBtn.classList.toggle('hidden', items.length <= 1);
                });
            };

            const cluesContainer = document.getElementById('clues-container');
            document.querySelector('[data-add-card="clues"]')?.addEventListener('click', () => {
                const idx = cluesContainer.querySelectorAll('[data-card-item="clues"]').length;
                const div = document.createElement('div');
                div.className = 'p-4 rounded-2xl border border-royal-purple-200 bg-magnolia-50/50 space-y-3';
                div.setAttribute('data-card-item', 'clues');
                div.innerHTML = `
                    <input type="hidden" name="clues[${idx}][uuid]" value="">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="text-xs font-bold text-royal-purple-900" data-card-label>Pista #${idx + 1}</span>
                        <div class="flex items-center gap-2">
                            <select name="clues[${idx}][card_mode]" data-clue-mode-select class="px-2.5 py-1 text-xs font-bold border border-royal-purple-200 rounded-lg bg-white text-royal-purple-900 focus:outline-none">
                                <option value="text" selected>Texto / Pista simples</option>
                                <option value="choice">Alternativas</option>
                                <option value="ordering">Ordenação</option>
                            </select>
                            <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                        </div>
                    </div>
                    <input type="text" name="clues[${idx}][title]" placeholder="Título da pista" class="w-full px-3.5 py-2 text-sm border border-royal-purple-200 rounded-xl bg-white focus:outline-none">
                    <textarea name="clues[${idx}][content]" rows="3" required placeholder="Conteúdo ou comando da pista..." class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:outline-none"></textarea>
                    <div data-clue-panel="choice" class="hidden p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-royal-purple-900">Alternativas</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-cloud-burst-800">
                                <input type="checkbox" name="clues[${idx}][allow_multiple]" value="1">
                                <span>Permitir marcar mais de uma</span>
                            </label>
                        </div>
                        <div data-clue-options-list class="space-y-2">
                            <div class="flex items-center gap-2" data-clue-option-row>
                                <input type="text" name="clues[${idx}][options][]" placeholder="Texto da alternativa" class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                            </div>
                            <div class="flex items-center gap-2" data-clue-option-row>
                                <input type="text" name="clues[${idx}][options][]" placeholder="Texto da alternativa" class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                            </div>
                        </div>
                        <button type="button" data-add-clue-option class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Alternativa</button>
                    </div>
                    <div data-clue-panel="ordering" class="hidden p-3 rounded-xl bg-white border border-royal-purple-200 space-y-2.5">
                        <div>
                            <span class="text-xs font-bold text-royal-purple-900">Itens para Ordenação</span>
                            <p class="text-[11px] text-cloud-burst-600">Cadastrem os itens na ordem correta; para quem for jogar eles aparecerão embaralhados.</p>
                        </div>
                        <div data-clue-items-list class="space-y-2">
                            <div class="flex items-center gap-2" data-clue-item-row>
                                <input type="text" name="clues[${idx}][items][]" placeholder="Item da sequência..." class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                            </div>
                            <div class="flex items-center gap-2" data-clue-item-row>
                                <input type="text" name="clues[${idx}][items][]" placeholder="Item da sequência..." class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none">
                                <button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>
                            </div>
                        </div>
                        <button type="button" data-add-clue-order-item class="cursor-pointer text-xs font-bold text-royal-purple-800 hover:underline">+ Adicionar Item</button>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <label class="inline-flex items-center gap-2 text-cloud-burst-800 font-semibold">
                            <span>Imagem opcional:</span>
                            <input type="file" name="clues[${idx}][image]" accept="image/*" class="text-xs">
                        </label>
                    </div>
                `;
                cluesContainer.appendChild(div);
                reindexCards('clues', 'Pista');
            });

            cluesContainer?.addEventListener('change', (e) => {
                const select = e.target.closest('[data-clue-mode-select]');
                if (!select) return;
                const card = select.closest('[data-card-item="clues"]');
                card.querySelectorAll('[data-clue-panel]').forEach((panel) => {
                    panel.classList.toggle('hidden', panel.dataset.cluePanel !== select.value);
                });
            });

            cluesContainer?.addEventListener('click', (e) => {
                if (e.target.closest('[data-remove-card]')) {
                    const items = cluesContainer.querySelectorAll('[data-card-item="clues"]');
                    if (items.length <= 1) return;
                    e.target.closest('[data-card-item="clues"]').remove();
                    reindexCards('clues', 'Pista');
                    return;
                }
                if (e.target.closest('[data-add-clue-option]')) {
                    const card = e.target.closest('[data-card-item="clues"]');
                    const list = card.querySelector('[data-clue-options-list]');
                    const idx = Array.from(cluesContainer.querySelectorAll('[data-card-item="clues"]')).indexOf(card);
                    const row = document.createElement('div');
                    row.className = 'flex items-center gap-2';
                    row.setAttribute('data-clue-option-row', '');
                    row.innerHTML = `<input type="text" name="clues[${idx}][options][]" placeholder="Texto da alternativa" class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none"><button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>`;
                    list.appendChild(row);
                    return;
                }
                if (e.target.closest('[data-add-clue-order-item]')) {
                    const card = e.target.closest('[data-card-item="clues"]');
                    const list = card.querySelector('[data-clue-items-list]');
                    const idx = Array.from(cluesContainer.querySelectorAll('[data-card-item="clues"]')).indexOf(card);
                    const row = document.createElement('div');
                    row.className = 'flex items-center gap-2';
                    row.setAttribute('data-clue-item-row', '');
                    row.innerHTML = `<input type="text" name="clues[${idx}][items][]" placeholder="Item da sequência..." class="grow px-3 py-1.5 text-xs border border-royal-purple-200 rounded-lg focus:outline-none"><button type="button" data-remove-subitem class="cursor-pointer text-xs text-rose-700 font-bold">✕</button>`;
                    list.appendChild(row);
                    return;
                }
                if (e.target.closest('[data-remove-subitem]')) {
                    const row = e.target.closest('[data-clue-option-row], [data-clue-item-row]');
                    if (row && row.parentElement.children.length > 1) {
                        row.remove();
                    }
                }
            });

            const solutionsContainer = document.getElementById('solutions-container');
            document.querySelector('[data-add-card="solutions"]')?.addEventListener('click', () => {
                const idx = solutionsContainer.querySelectorAll('[data-card-item="solutions"]').length;
                const div = document.createElement('div');
                div.className = 'p-4 rounded-2xl border border-emerald-200 bg-emerald-50/30 space-y-3';
                div.setAttribute('data-card-item', 'solutions');
                div.innerHTML = `
                    <input type="hidden" name="solutions[${idx}][uuid]" value="">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-emerald-900" data-card-label>Carta de Solução #${idx + 1}</span>
                        <button type="button" data-remove-card class="cursor-pointer text-xs font-bold text-rose-700 hover:underline">Remover</button>
                    </div>
                    <input type="text" name="solutions[${idx}][title]" placeholder="Título (opcional)" class="w-full px-3.5 py-2 text-sm border border-emerald-200 rounded-xl bg-white focus:outline-none">
                    <textarea name="solutions[${idx}][content]" rows="3" required placeholder="Conteúdo..." class="w-full px-3.5 py-2.5 text-sm border border-emerald-200 rounded-xl bg-white focus:outline-none"></textarea>
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <label class="inline-flex items-center gap-2 text-cloud-burst-800 font-semibold">
                            <span>Imagem opcional:</span>
                            <input type="file" name="solutions[${idx}][image]" accept="image/*" class="text-xs">
                        </label>
                    </div>
                `;
                solutionsContainer.appendChild(div);
                reindexCards('solutions', 'Carta de Solução');
            });
            solutionsContainer?.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-remove-card]');
                if (!btn) return;
                const items = solutionsContainer.querySelectorAll('[data-card-item="solutions"]');
                if (items.length <= 1) return;
                btn.closest('[data-card-item="solutions"]').remove();
                reindexCards('solutions', 'Carta de Solução');
            });

            reindexCards('clues', 'Pista');
            reindexCards('solutions', 'Carta de Solução');
        });
    </script>
</x-layouts.app>
