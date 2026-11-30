@php
    $taxonomyPayload = \App\Support\SyntacticAnalysisTaxonomy::toFrontendPayload();
    $initialSyntacticJson = old('syntactic_config');
    if ($initialSyntacticJson === null && isset($question) && $question->isSyntacticAnalysis()) {
        $initialSyntacticJson = json_encode($question->syntactic_config ?? ['mode' => 'guided', 'allowed_categories' => [], 'sentences' => []], JSON_UNESCAPED_UNICODE);
    }
    if (is_array($initialSyntacticJson)) {
        $initialSyntacticJson = json_encode($initialSyntacticJson, JSON_UNESCAPED_UNICODE);
    }
@endphp

<div id="bloco-analise-sintatica" class="hidden bg-white rounded-2xl p-6 border border-magnolia-200 shadow-xs space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <h2 class="text-base font-bold font-heading text-cloud-burst-950 flex items-center gap-2">
            <span class="w-6 h-6 rounded-full bg-royal-purple-100 text-royal-purple-800 inline-flex items-center justify-center text-xs">3</span>
            <span>Configuração de Análise Sintática de Frases</span>
        </h2>
        <span class="text-xs px-2.5 py-1 rounded-full bg-royal-purple-100 text-royal-purple-800 font-bold font-heading">
            Correção Automática Proporcional
        </span>
    </div>

    <div id="syntactic-analysis-builder" class="space-y-5">
        <input type="hidden" id="syntactic_config_input" name="syntactic_config" value="{{ $initialSyntacticJson ?? '' }}" disabled>

        {{-- Modo de Resposta do Aluno --}}
        <div class="bg-royal-purple-50/70 p-4 rounded-xl border border-royal-purple-200 space-y-2.5">
            <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider block">
                Modo de Resposta do Aluno
            </span>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="cursor-pointer flex items-start gap-3 p-3 bg-white rounded-xl border border-magnolia-300 hover:border-royal-purple-600 transition">
                    <input type="radio" name="syntactic_mode_radio" value="guided" checked class="mt-0.5 text-royal-purple-800 focus:ring-royal-purple-600">
                    <div>
                        <span class="text-xs font-bold font-heading text-cloud-burst-950 block">Guiado (Termos destacados)</span>
                        <span class="text-[11px] text-cloud-burst-600">Os termos/orações já aparecem entre colchetes para o aluno classificar.</span>
                    </div>
                </label>
                <label class="cursor-pointer flex items-start gap-3 p-3 bg-white rounded-xl border border-magnolia-300 hover:border-royal-purple-600 transition">
                    <input type="radio" name="syntactic_mode_radio" value="free" class="mt-0.5 text-royal-purple-800 focus:ring-royal-purple-600">
                    <div>
                        <span class="text-xs font-bold font-heading text-cloud-burst-950 block">Livre (Identificar e classificar)</span>
                        <span class="text-[11px] text-cloud-burst-600">O aluno seleciona as palavras da frase e atribui a função sintática.</span>
                    </div>
                </label>
            </div>
        </div>

        {{-- Filtro de Categorias Visíveis ao Aluno --}}
        <div class="bg-magnolia-50/70 p-4 rounded-xl border border-magnolia-200 space-y-2.5">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <span class="text-xs font-bold font-heading text-cloud-burst-950 uppercase tracking-wider block">
                    Categorias exibidas ao aluno (Opcional)
                </span>
                <span class="text-[11px] text-cloud-burst-600">Se nenhuma for marcada, todas as categorias ficarão disponíveis.</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($taxonomyPayload['categories'] as $cat)
                    <label class="cursor-pointer flex items-center gap-2 p-2 bg-white rounded-lg border border-magnolia-300 hover:border-royal-purple-500 text-xs">
                        <input type="checkbox" name="syntactic_allowed_categories[]" value="{{ $cat['key'] }}"
                               class="rounded text-royal-purple-800 focus:ring-royal-purple-600">
                        <span class="font-medium text-cloud-burst-900">{{ $cat['label'] }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- Lista de N Frases --}}
        <div id="syntactic-sentences-list" class="space-y-4"></div>

        <div>
            <button type="button" id="syntactic-add-sentence-btn"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-royal-purple-100 hover:bg-royal-purple-200 text-royal-purple-900 text-xs font-bold font-heading transition">
                <span>+ Adicionar Frase</span>
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    window.__SYNTACTIC_TAXONOMY__ = @json($taxonomyPayload);
</script>
@endpush
