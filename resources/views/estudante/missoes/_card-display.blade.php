@php
    $extra = $card->extra_data ?? [];
    $columns = $extra['columns'] ?? [];
    $tables = $extra['tables'] ?? [];
@endphp

<div class="space-y-3">
    @if($card->title)
        <h3 class="text-base font-bold font-heading text-cloud-burst-950">{{ $card->title }}</h3>
    @endif

    <div class="rich-text-content prose prose-sm max-w-none text-cloud-burst-900">{!! $card->content !!}</div>

    @if(! empty($columns))
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            @foreach($columns as $col)
                <div class="rounded-2xl bg-royal-purple-50/80 border border-royal-purple-200/70 p-4 space-y-1">
                    @if(! empty($col['title']))
                        <strong class="block text-sm font-bold text-royal-purple-900">{{ $col['title'] }}</strong>
                    @endif
                    @if(! empty($col['body']))
                        <p class="text-sm text-cloud-burst-900 whitespace-pre-line leading-relaxed">{{ $col['body'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if(! empty($tables))
        <div class="space-y-3 pt-1">
            @foreach($tables as $tbl)
                @php $rows = $tbl['rows'] ?? []; @endphp
                @if(! empty($rows))
                    <div class="overflow-x-auto rounded-xl border border-royal-purple-200">
                        <table class="w-full text-sm text-center border-collapse bg-white">
                            @if(! empty($tbl['caption']))
                                <caption class="text-xs font-bold text-cloud-burst-700 py-2 bg-magnolia-50 border-b border-royal-purple-200">
                                    {{ $tbl['caption'] }}
                                </caption>
                            @endif
                            @foreach($rows as $rIdx => $row)
                                <tr class="{{ $rIdx === 0 ? 'bg-royal-purple-50 font-bold text-royal-purple-950' : 'border-t border-royal-purple-100' }}">
                                    @foreach($row as $cell)
                                        @if($rIdx === 0)
                                            <th class="px-3 py-2 border-r last:border-r-0 border-royal-purple-200">{{ $cell }}</th>
                                        @else
                                            <td class="px-3 py-2 border-r last:border-r-0 border-royal-purple-100 text-cloud-burst-900">{{ $cell }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    @if($card->hasImage())
        <img src="{{ route('midia.missao_card', $card) }}" alt="Imagem do cartão" class="max-h-72 rounded-2xl border border-royal-purple-200">
    @endif
</div>
