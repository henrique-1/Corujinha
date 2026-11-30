@php
    $initialThemes = old('themes');
    if ($initialThemes === null && isset($proposal)) {
        $initialThemes = $proposal->themes->map(fn ($theme) => [
            'uuid' => $theme->uuid,
            'title' => $theme->title,
            'description' => $theme->description,
        ])->values()->all();
    }
    if (empty($initialThemes)) {
        $initialThemes = [
            ['uuid' => '', 'title' => '', 'description' => ''],
        ];
    }
@endphp

<div class="bg-white rounded-2xl p-6 md:p-8 border border-royal-purple-200/60 shadow-xs space-y-5">
    <div>
        <label for="title" class="block text-xs font-bold text-cloud-burst-950 uppercase tracking-wider mb-1.5">
            Título da Proposta <span class="text-shocking-pink-600">*</span>
        </label>
        <input id="title" name="title" type="text" required value="{{ old('title', $proposal->title ?? '') }}"
               placeholder="Ex.: Missões de Leitura · Pistas no Envelope"
               class="w-full px-4 py-3 text-sm border border-royal-purple-200 rounded-xl focus:border-royal-purple-800 focus:ring-2 focus:ring-royal-purple-200 focus:outline-none transition">
    </div>

    <div>
        <label for="description" class="block text-xs font-bold text-cloud-burst-950 uppercase tracking-wider mb-1.5">
            Descrição / Instruções Gerais para os Alunos
        </label>
        <textarea id="description" name="description" rows="4"
                  placeholder="Explique o objetivo da atividade e como os grupos devem construir o Cartão de Desafio, os Cartões de Pista e as Cartas de Solução."
                  class="w-full px-4 py-3 text-sm border border-royal-purple-200 rounded-xl focus:border-royal-purple-800 focus:ring-2 focus:ring-royal-purple-200 focus:outline-none transition">{{ old('description', $proposal->description ?? '') }}</textarea>
    </div>
</div>

<div class="bg-white rounded-2xl p-6 md:p-8 border border-royal-purple-200/60 shadow-xs space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold font-heading text-cloud-burst-950">
                Temas de Missão Disponíveis <span class="text-shocking-pink-600">*</span>
            </h2>
            <p class="text-xs text-cloud-burst-700 mt-0.5">
                Os grupos escolherão um destes temas como ponto de partida para criar seu desafio.
            </p>
        </div>
        <button type="button" id="add-theme-btn"
                class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-royal-purple-50 hover:bg-royal-purple-100 text-royal-purple-800 text-xs font-bold border border-royal-purple-200 transition">
            <x-lucide-plus class="w-4 h-4" />
            <span>Adicionar Tema</span>
        </button>
    </div>

    <div id="themes-container" class="space-y-4">
        @foreach($initialThemes as $index => $theme)
            <div class="theme-item rounded-xl border border-royal-purple-200 bg-magnolia-50/60 p-4 space-y-3" data-theme-item>
                <input type="hidden" name="themes[{{ $index }}][uuid]" value="{{ $theme['uuid'] ?? '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-royal-purple-800" data-theme-label>
                        Tema #{{ $index + 1 }}
                    </span>
                    <button type="button" data-remove-theme
                            class="cursor-pointer text-xs font-bold text-rose-700 hover:text-rose-900 hover:underline">
                        Remover
                    </button>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-cloud-burst-900 uppercase mb-1">
                        Título do Tema <span class="text-shocking-pink-600">*</span>
                    </label>
                    <input type="text" name="themes[{{ $index }}][title]" required
                           value="{{ $theme['title'] ?? '' }}" placeholder="Ex.: Detetives do recreio"
                           class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-cloud-burst-900 uppercase mb-1">
                        Descrição do que deve ser feito <span class="text-shocking-pink-600">*</span>
                    </label>
                    <textarea name="themes[{{ $index }}][description]" rows="2" required
                              placeholder="Ex.: Criem um mistério da escola com registros embaralhados. Quem joga monta a sequência e identifica qual registro ajuda a resolver o caso."
                              class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none">{{ $theme['description'] ?? '' }}</textarea>
                </div>
            </div>
        @endforeach
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('themes-container');
    const addBtn = document.getElementById('add-theme-btn');
    if (!container || !addBtn) return;

    const reindex = () => {
        const items = container.querySelectorAll('[data-theme-item]');
        items.forEach((item, idx) => {
            const label = item.querySelector('[data-theme-label]');
            if (label) label.textContent = `Tema #${idx + 1}`;
            item.querySelectorAll('input, textarea').forEach((el) => {
                const name = el.getAttribute('name');
                if (name) {
                    el.setAttribute('name', name.replace(/themes\[\d+\]/, `themes[${idx}]`));
                }
            });
            const removeBtn = item.querySelector('[data-remove-theme]');
            if (removeBtn) {
                removeBtn.classList.toggle('hidden', items.length <= 1);
            }
        });
    };

    addBtn.addEventListener('click', () => {
        const count = container.querySelectorAll('[data-theme-item]').length;
        const wrapper = document.createElement('div');
        wrapper.className = 'theme-item rounded-xl border border-royal-purple-200 bg-magnolia-50/60 p-4 space-y-3';
        wrapper.setAttribute('data-theme-item', '');
        wrapper.innerHTML = `
            <input type="hidden" name="themes[${count}][uuid]" value="">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-royal-purple-800" data-theme-label>Tema #${count + 1}</span>
                <button type="button" data-remove-theme class="cursor-pointer text-xs font-bold text-rose-700 hover:text-rose-900 hover:underline">Remover</button>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-cloud-burst-900 uppercase mb-1">Título do Tema <span class="text-shocking-pink-600">*</span></label>
                <input type="text" name="themes[${count}][title]" required placeholder="Ex.: A senha da biblioteca"
                       class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-cloud-burst-900 uppercase mb-1">Descrição do que deve ser feito <span class="text-shocking-pink-600">*</span></label>
                <textarea name="themes[${count}][description]" rows="2" required placeholder="Descreva o que os alunos devem construir neste tema..."
                          class="w-full px-3.5 py-2.5 text-sm border border-royal-purple-200 rounded-xl bg-white focus:border-royal-purple-800 focus:outline-none"></textarea>
            </div>
        `;
        container.appendChild(wrapper);
        reindex();
    });

    container.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-remove-theme]');
        if (!removeBtn) return;
        const items = container.querySelectorAll('[data-theme-item]');
        if (items.length <= 1) return;
        removeBtn.closest('[data-theme-item]').remove();
        reindex();
    });

    reindex();
});
</script>
@endpush
