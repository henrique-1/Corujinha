<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório Pedagógico · {{ $classroom->name }} ({{ $classroom->code }})</title>
    @php
        $logoPath = public_path('images/logo/corujinha-horizontal-300dpi.png');
        $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null;

        $iconPath = public_path('images/logo/corujinha-icone.png');
        $iconBase64 = file_exists($iconPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($iconPath)) : null;

        $poppinsRegular = public_path('fonts/Poppins/Poppins-Regular.ttf');
        $poppinsSemiBold = public_path('fonts/Poppins/Poppins-SemiBold.ttf');
        $poppinsBold = public_path('fonts/Poppins/Poppins-Bold.ttf');
    @endphp
    <style>
        @page {
            margin: 20px 25px 30px 25px;
            size: a4 portrait;
        }

        @if(file_exists($poppinsRegular))
        @font-face {
            font-family: 'Poppins';
            font-style: normal;
            font-weight: 400;
            src: url('{{ $poppinsRegular }}') format('truetype');
        }
        @endif

        @if(file_exists($poppinsSemiBold))
        @font-face {
            font-family: 'Poppins';
            font-style: normal;
            font-weight: 600;
            src: url('{{ $poppinsSemiBold }}') format('truetype');
        }
        @endif

        @if(file_exists($poppinsBold))
        @font-face {
            font-family: 'Poppins';
            font-style: normal;
            font-weight: 700;
            src: url('{{ $poppinsBold }}') format('truetype');
        }
        @endif

        body {
            font-family: 'Poppins', DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #24304a;
            margin: 0;
            padding: 0;
            line-height: 1.35;
            background-color: #ffffff;
        }

        .header-banner {
            background-color: #250048;
            border-bottom: 3.5px solid #FFDE00;
            padding: 14px 18px 12px 18px;
            border-radius: 8px;
            margin-bottom: 14px;
            color: #ffffff;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table td {
            vertical-align: middle;
            border: none;
            padding: 0;
            background: transparent;
        }

        .inst-title {
            font-size: 8px;
            font-weight: 600;
            color: #FFDE00;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 3px;
        }

        .report-title {
            font-size: 16px;
            font-weight: 700;
            color: #ffffff;
            margin: 0 0 2px 0;
            line-height: 1.2;
        }

        .meta-line {
            font-size: 9px;
            color: #eeecfb;
            margin-top: 4px;
        }

        .meta-line strong {
            color: #ffffff;
        }

        .badges-container {
            text-align: right;
        }

        .badge-mode-corujinha {
            display: inline-block;
            background-color: #FFDE00;
            color: #250048;
            font-weight: 700;
            font-size: 8.5px;
            padding: 4px 10px;
            border-radius: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-official {
            display: inline-block;
            background-color: rgba(255, 255, 255, 0.15);
            color: #ffffff;
            font-size: 7.5px;
            font-weight: 600;
            padding: 2px 7px;
            border-radius: 8px;
            margin-top: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .metrics-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin-bottom: 12px;
        }

        .metric-card {
            background-color: #f6f5fd;
            border: 1px solid #dfdcf8;
            border-radius: 7px;
            padding: 8px 10px;
            text-align: center;
            vertical-align: top;
        }

        .metric-label {
            font-size: 8px;
            font-weight: 700;
            color: #623bae;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .metric-number {
            font-size: 19px;
            font-weight: 700;
            color: #250048;
            line-height: 1.1;
        }

        .metric-help {
            font-size: 7.5px;
            color: #553280;
            margin-top: 2px;
        }

        .section-heading {
            font-size: 10.5px;
            font-weight: 700;
            color: #250048;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #FFDE00;
            padding-bottom: 3px;
            margin: 14px 0 8px 0;
        }

        .group-card {
            border: 1px solid #dfdcf8;
            border-radius: 8px;
            margin-bottom: 14px;
            page-break-inside: avoid;
            overflow: hidden;
        }

        .group-card-header {
            background-color: #250048;
            border-bottom: 2px solid #FFDE00;
            color: #ffffff;
            padding: 8px 12px;
        }

        .group-card-title {
            font-size: 11.5px;
            font-weight: 700;
            color: #FFDE00;
            margin: 0;
        }

        .group-card-sub {
            font-size: 8.5px;
            color: #eeecfb;
            margin-top: 2px;
        }

        .group-card-body {
            padding: 10px 12px;
            background-color: #ffffff;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .data-table th {
            background-color: #eeecfb;
            color: #250048;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 6px 7px;
            border: 1px solid #dfdcf8;
            text-align: left;
        }

        .data-table td {
            padding: 5px 7px;
            border: 1px solid #eeecfb;
            font-size: 8.5px;
            color: #24304a;
            vertical-align: top;
        }

        .data-table tr:nth-child(even) td {
            background-color: #faf9fd;
        }

        .code-box {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 8px;
            background-color: #f6f5fd;
            border: 1px solid #dfdcf8;
            padding: 1px 4px;
            border-radius: 4px;
            color: #250048;
            font-weight: bold;
        }

        .badge-pill-green {
            background-color: #d1fae5;
            color: #065f46;
            font-weight: 700;
            font-size: 7.5px;
            padding: 1.5px 5px;
            border-radius: 4px;
            display: inline-block;
        }

        .badge-pill-yellow {
            background-color: #fef3c7;
            color: #854d0e;
            font-weight: 700;
            font-size: 7.5px;
            padding: 1.5px 5px;
            border-radius: 4px;
            display: inline-block;
        }

        .page-footer {
            margin-top: 18px;
            padding-top: 8px;
            border-top: 1px solid #dfdcf8;
            text-align: center;
            font-size: 7.5px;
            color: #6c41c0;
        }
    </style>
</head>
<body>

    {{-- Top Header Banner --}}
    <div class="header-banner">
        <table class="header-table">
            <tr>
                <td style="width: 58%;">
                    <div style="margin-bottom: 4px;">
                        @if($logoBase64)
                            <img src="{{ $logoBase64 }}" height="32" style="max-height: 32px; vertical-align: middle;" alt="Corujinha">
                        @else
                            <span style="font-size: 18px; font-weight: 700; color: #FFDE00;">CORUJINHA</span>
                        @endif
                    </div>
                    <div class="inst-title">Prepara Avalia+ · Diagnóstico & Aprendizagem Formativa</div>
                    <div class="report-title">Relatório da Oficina das Missões</div>
                    <div class="meta-line">
                        <strong>Turma:</strong> {{ $classroom->name }} &nbsp;|&nbsp;
                        <strong>Código:</strong> <span style="color: #FFDE00; font-weight: bold;">{{ $classroom->code }}</span> &nbsp;|&nbsp;
                        <strong>Professor(a):</strong> {{ $classroom->user?->name ?? 'Não Informado' }}
                    </div>
                    <div class="meta-line" style="font-size: 8px; color: #e2d4f5;">
                        <strong>Proposta:</strong> {{ $proposal?->title ?? 'Oficina das Missões' }}
                    </div>
                </td>
                <td class="badges-container" style="width: 42%;">
                    <div class="badge-mode-corujinha">
                        @if($iconBase64)
                            <img src="{{ $iconBase64 }}" width="11" height="11" style="vertical-align: middle; margin-right: 3px;" alt="Corujinha">
                        @endif
                        Oficina das Missões
                    </div>
                    <br>
                    <span class="badge-official">Documento Oficial da Oficina</span>
                    <div style="font-size: 7.5px; color: #dfdcf8; margin-top: 4px;">
                        Aplicação: {{ $classroom->applicationDateFormatted() }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Summary Metrics Grid --}}
    <table class="metrics-table">
        <tr>
            <td class="metric-card" style="width: 25%;">
                <div class="metric-label">Grupos na Sala</div>
                <div class="metric-number">{{ $total_groups }}</div>
                <div class="metric-help">Equipes participantes</div>
            </td>
            <td class="metric-card" style="width: 25%;">
                <div class="metric-label">Missões Publicadas</div>
                <div class="metric-number">{{ $published_groups }}/{{ $total_groups }}</div>
                <div class="metric-help">Disponíveis para jogar</div>
            </td>
            <td class="metric-card" style="width: 25%;">
                <div class="metric-label">Cartões Criados</div>
                <div class="metric-number">{{ $total_cards }}</div>
                <div class="metric-help">Desafios, pistas e soluções</div>
            </td>
            <td class="metric-card" style="width: 25%;">
                <div class="metric-label">Resoluções Concluídas</div>
                <div class="metric-number">{{ $completed_submissions }}/{{ $total_submissions }}</div>
                <div class="metric-help">Respostas registradas</div>
            </td>
        </tr>
    </table>

    <div class="section-heading">Detalhamento Completo por Grupo</div>

    @forelse($groups as $group)
        <div class="group-card">
            <div class="group-card-header">
                <div class="group-card-title">{{ $group['name'] }} — {{ $group['challenge_title'] }}</div>
                <div class="group-card-sub">
                    Status: <strong>{{ $group['status_label'] }}</strong>
                    &nbsp;|&nbsp; Código do Grupo: <strong>{{ $group['join_code'] }}</strong>
                    &nbsp;|&nbsp; Código da Missão: <strong>{{ $group['play_code'] ?? 'Não publicada' }}</strong>
                </div>
            </div>
            <div class="group-card-body">
                <table class="data-table">
                    <tbody>
                        <tr>
                            <th style="width: 22%;">Tema Escolhido</th>
                            <td style="width: 28%;">{{ $group['theme_title'] }}</td>
                            <th style="width: 22%;">Código do Grupo</th>
                            <td style="width: 28%;"><span class="code-box">{{ $group['join_code'] }}</span></td>
                        </tr>
                        <tr>
                            <th>Participantes (Criadores)</th>
                            <td>{{ $group['creators_label'] }}</td>
                            <th>Código da Missão</th>
                            <td><span class="code-box">{{ $group['play_code'] ?? 'Não publicada' }}</span></td>
                        </tr>
                    </tbody>
                </table>

                <div style="font-size: 8.5px; font-weight: 700; color: #250048; text-transform: uppercase; margin: 6px 0 4px 0;">
                    Cartões Criados ({{ count($group['cards']) }})
                </div>
                @if(! empty($group['cards']))
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width: 18%;">Tipo / Modo</th>
                                <th style="width: 22%;">Título</th>
                                <th style="width: 60%;">Conteúdo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($group['cards'] as $card)
                                <tr>
                                    <td>
                                        <strong>{{ $card['type_label'] }}</strong><br>
                                        <span style="color: #6c41c0; font-size: 7.5px;">{{ $card['mode_label'] }}</span>
                                    </td>
                                    <td>{{ $card['title'] }}</td>
                                    <td>
                                        {{ $card['content_text'] ?: '—' }}
                                        @if($card['extra_summary'])
                                            <br><span style="color: #553280; font-size: 7.5px;">{{ $card['extra_summary'] }}</span>
                                        @endif
                                        @if($card['has_image'])
                                            <br><span style="color: #047857; font-size: 7.5px;">[Contém imagem anexa]</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p style="color: #6b7280; font-size: 8.5px; margin: 0 0 8px 0;">Nenhum cartão criado por este grupo até o momento.</p>
                @endif

                <div style="font-size: 8.5px; font-weight: 700; color: #250048; text-transform: uppercase; margin: 6px 0 4px 0;">
                    Respostas dos Alunos que Acessaram a Missão ({{ count($group['submissions']) }})
                </div>
                @if(! empty($group['submissions']))
                    <table class="data-table" style="margin-bottom: 0;">
                        <thead>
                            <tr>
                                <th style="width: 22%;">Alunos Participantes</th>
                                <th style="width: 14%;">Status / Data</th>
                                <th style="width: 30%;">Respostas nas Pistas</th>
                                <th style="width: 34%;">Conclusão e Justificativa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($group['submissions'] as $sub)
                                <tr>
                                    <td><strong>{{ $sub['students_label'] }}</strong></td>
                                    <td>
                                        <span class="{{ $sub['raw_status'] === 'submitted' ? 'badge-pill-green' : 'badge-pill-yellow' }}">
                                            {{ $sub['status'] }}
                                        </span><br>
                                        <span style="color: #6b7280; font-size: 7.5px;">{{ $sub['completed_at'] }}</span>
                                    </td>
                                    <td>
                                        @if(! empty($sub['clue_responses']))
                                            @foreach($sub['clue_responses'] as $cr)
                                                <div><strong>{{ $cr['clue_title'] }}:</strong> {{ $cr['formatted'] }}</div>
                                            @endforeach
                                        @else
                                            <span style="color: #6b7280;">—</span>
                                        @endif
                                        @if(! empty($sub['used_clues']))
                                            <div style="color: #6c41c0; font-size: 7.5px; margin-top: 2px;">
                                                Pistas marcadas: {{ implode(', ', $sub['used_clues']) }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $sub['answer_text'] !== '' ? $sub['answer_text'] : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p style="color: #6b7280; font-size: 8.5px; margin: 0;">Nenhum aluno acessou esta missão para resolução até o momento.</p>
                @endif
            </div>
        </div>
    @empty
        <p style="text-align: center; color: #6b7280; padding: 20px;">Nenhum grupo cadastrado nesta sala.</p>
    @endforelse

    {{-- Footer --}}
    <div class="page-footer">
        Relatório gerado em {{ now()->format('d/m/Y \à\s H:i') }} pelo <strong>Sistema Corujinha · Prepara Avalia+</strong><br>
        Documento pedagógico oficial para uso diagnóstico e formativo institucional.
    </div>

</body>
</html>
