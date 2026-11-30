<x-layouts.admin title="Editar Proposta · Oficina de Missões · Corujinha">
    <div class="max-w-3xl mx-auto space-y-6">
        <div>
            <a href="{{ route('professor.missoes.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-royal-purple-800 hover:text-royal-purple-900 hover:underline mb-2 transition">
                <x-lucide-arrow-left class="w-4 h-4" />
                <span>Voltar para Oficina de Missões</span>
            </a>
            <h1 class="text-2xl font-extrabold text-cloud-burst-950 font-heading tracking-tight">
                Editar Proposta: {{ $proposal->title }}
            </h1>
            <p class="text-sm text-cloud-burst-900/70 mt-1">
                Atualize o título, instruções ou os temas de missão disponíveis
            </p>
        </div>

        <form action="{{ route('professor.missoes.update', $proposal) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')
            @include('professor.missoes._form', ['proposal' => $proposal])

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('professor.missoes.index') }}"
                   class="px-5 py-2.5 rounded-xl border border-royal-purple-200 text-sm font-bold text-cloud-burst-800 hover:bg-white transition">
                    Cancelar
                </a>
                <button type="submit"
                        class="cursor-pointer px-6 py-2.5 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold shadow-xs transition">
                    Atualizar Proposta
                </button>
            </div>
        </form>
    </div>
</x-layouts.admin>
