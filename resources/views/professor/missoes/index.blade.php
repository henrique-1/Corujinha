<x-layouts.admin title="Oficina de Missões · Corujinha">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold text-cloud-burst-950 font-heading tracking-tight">
                    Oficina de Missões
                </h1>
                <p class="text-sm text-cloud-burst-900/70 mt-1">
                    Crie propostas com temas de missão para que os grupos de alunos produzam e troquem desafios entre si
                </p>
            </div>
            <a href="{{ route('professor.missoes.create') }}"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold shadow-xs transition">
                <x-lucide-plus class="w-4 h-4" />
                <span>Nova Proposta</span>
            </a>
        </div>

        @if($proposals->isEmpty())
            <div class="bg-white rounded-2xl p-12 text-center border border-royal-purple-200/60 shadow-xs space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-royal-purple-50 text-royal-purple-800 flex items-center justify-center mx-auto">
                    <x-lucide-compass class="w-6 h-6" />
                </div>
                <h2 class="text-lg font-bold font-heading text-cloud-burst-950">Nenhuma proposta criada ainda</h2>
                <p class="text-sm text-cloud-burst-700 max-w-md mx-auto">
                    Comece criando uma proposta da Oficina de Missões com instruções gerais e os temas de missão que os grupos poderão escolher.
                </p>
                <div class="pt-2">
                    <a href="{{ route('professor.missoes.create') }}"
                       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-royal-purple-800 hover:bg-royal-purple-900 text-white text-sm font-bold transition">
                        <x-lucide-plus class="w-4 h-4" />
                        <span>Criar Primeira Proposta</span>
                    </a>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach($proposals as $proposal)
                    <div class="bg-white rounded-2xl p-6 border border-royal-purple-200/60 shadow-xs flex flex-col justify-between gap-4">
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <h2 class="text-lg font-bold font-heading text-cloud-burst-950 leading-snug">
                                    {{ $proposal->title }}
                                </h2>
                                <span class="shrink-0 text-xs font-bold px-2.5 py-1 rounded-full bg-royal-purple-50 text-royal-purple-800 border border-royal-purple-200">
                                    {{ $proposal->themes_count }} {{ $proposal->themes_count === 1 ? 'tema' : 'temas' }}
                                </span>
                            </div>
                            @if($proposal->description)
                                <p class="text-sm text-cloud-burst-700 line-clamp-3">
                                    {{ $proposal->description }}
                                </p>
                            @endif
                            <p class="text-xs text-cloud-burst-600 pt-1">
                                Usada em {{ $proposal->classrooms_count }} {{ $proposal->classrooms_count === 1 ? 'sala' : 'salas' }} de aula
                            </p>
                        </div>

                        <div class="flex items-center justify-between pt-3 border-t border-royal-purple-100">
                            <a href="{{ route('professor.salas.create') }}" class="text-xs font-bold text-royal-purple-800 hover:underline">
                                Aplicar em Sala →
                            </a>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('professor.missoes.edit', $proposal) }}"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-royal-purple-200 text-xs font-bold text-cloud-burst-900 hover:bg-royal-purple-50 transition">
                                    <x-lucide-pencil class="w-3.5 h-3.5" />
                                    <span>Editar</span>
                                </a>
                                @if($proposal->classrooms_count === 0)
                                    <form action="{{ route('professor.missoes.destroy', $proposal) }}" method="POST"
                                          onsubmit="return confirm('Tem certeza que deseja excluir esta proposta?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-rose-200 text-xs font-bold text-rose-700 hover:bg-rose-50 transition">
                                            <x-lucide-trash-2 class="w-3.5 h-3.5" />
                                            <span>Excluir</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div>
                {{ $proposals->links() }}
            </div>
        @endif
    </div>
</x-layouts.admin>
