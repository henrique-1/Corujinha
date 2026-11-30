@php
    $decodedStudent = null;
    if (! empty($answer?->initial_answer)) {
        $decodedStudent = json_decode((string) $answer->initial_answer, true);
    }
    $questionPoints = (float) ($question->pivot?->points ?? 1.0);
    $grading = app(\App\Services\SyntacticAnalysisGrader::class)->grade(
        $question,
        is_array($decodedStudent) ? $decodedStudent : null,
        $questionPoints
    );
@endphp

<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-2 bg-royal-purple-50/70 px-4 py-2.5 rounded-xl border border-royal-purple-200">
        <span class="text-xs font-extrabold font-heading text-royal-purple-950 uppercase tracking-wider">
            Análise Sintática ({{ $grading['correct_count'] }} de {{ $grading['total_expected'] }} acertos)
        </span>
        <span class="px-2.5 py-1 rounded-lg text-xs font-bold font-heading {{ $grading['is_correct'] ? 'bg-emerald-100 text-emerald-800' : ($grading['score'] > 0 ? 'bg-amber-100 text-amber-900' : 'bg-rose-100 text-rose-800') }}">
            Pontos: {{ number_format($answer?->score ?? $grading['score'], 2, ',', '.') }} / {{ number_format($questionPoints, 2, ',', '.') }}
        </span>
    </div>

    @foreach($grading['sentences'] as $sIdx => $sentence)
        <div class="bg-white p-4 rounded-xl border border-magnolia-200 space-y-3">
            <div>
                <span class="text-[11px] font-bold font-heading text-cloud-burst-600 uppercase tracking-wider block mb-1">
                    Frase {{ $sIdx + 1 }}
                </span>
                <p class="text-sm font-semibold text-cloud-burst-950">{{ $sentence['text'] }}</p>
            </div>

            <div class="space-y-2">
                @foreach($sentence['annotations'] as $ann)
                    <div class="p-3 rounded-xl border {{ $ann['is_correct'] ? 'bg-emerald-50/60 border-emerald-200' : 'bg-rose-50/60 border-rose-200' }} space-y-1">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="px-2 py-0.5 rounded bg-white border border-magnolia-300 font-bold text-cloud-burst-950">
                                [{{ $ann['text'] }}]
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $ann['is_correct'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $ann['is_correct'] ? 'Correto' : 'Incorreto' }}
                            </span>
                        </div>
                        <div class="text-xs text-cloud-burst-800 flex flex-wrap gap-x-4 gap-y-1 pt-1">
                            <span><b>Resposta:</b> {{ $ann['student_label_name'] }}</span>
                            @if(! $ann['is_correct'])
                                <span class="text-emerald-800"><b>Gabarito:</b> {{ $ann['expected_label_name'] }}</span>
                            @endif
                        </div>
                        @if(! empty($ann['feedback']))
                            <p class="text-[11px] text-cloud-burst-700 italic pt-0.5">{{ $ann['feedback'] }}</p>
                        @endif
                    </div>
                @endforeach

                @if(! empty($sentence['extra_student_annotations']))
                    <div class="pt-1 space-y-1">
                        <span class="text-[11px] font-bold text-cloud-burst-600 block">Outras marcações enviadas:</span>
                        @foreach($sentence['extra_student_annotations'] as $extra)
                            <div class="px-3 py-2 rounded-lg bg-magnolia-50 border border-magnolia-200 text-xs text-cloud-burst-800">
                                <span class="font-bold">[{{ $extra['text'] }}]</span> → {{ $extra['student_label_name'] }}
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endforeach
</div>
