<?php

namespace App\Services\Reports;

use App\Models\Classroom;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;

class MissionClassroomReportDataService
{
    /**
     * Extrai e estrutura todos os dados da sala em modo Oficina das Missões.
     *
     * @return array<string, mixed>
     */
    public function getData(Classroom $classroom): array
    {
        $classroom->loadMissing([
            'user',
            'missionProposal.themes',
            'groups.theme',
            'groups.members',
            'groups.cards',
            'groups.submissions.members',
        ]);

        $groupsData = [];
        $totalCreators = 0;
        $totalCards = 0;
        $totalSubmissions = 0;
        $completedSubmissions = 0;
        $publishedGroups = 0;

        foreach ($classroom->groups as $group) {
            if ($group->isPublished()) {
                $publishedGroups++;
            }

            $creators = $group->members->pluck('student_name')->values()->all();
            $totalCreators += count($creators);

            $cardsByUuid = $group->cards->keyBy('uuid');
            $cardsData = [];
            foreach ($group->cards as $card) {
                $totalCards++;
                $cardsData[] = [
                    'uuid' => $card->uuid,
                    'type' => $card->type,
                    'type_label' => match ($card->type) {
                        MissionCard::TYPE_CHALLENGE => 'Cartão de Desafio',
                        MissionCard::TYPE_CLUE => 'Cartão de Pista',
                        MissionCard::TYPE_SOLUTION => 'Carta de Solução',
                        default => 'Cartão',
                    },
                    'card_mode' => $card->card_mode ?? MissionCard::MODE_TEXT,
                    'mode_label' => match ($card->card_mode ?? MissionCard::MODE_TEXT) {
                        MissionCard::MODE_CHOICE => 'Alternativas',
                        MissionCard::MODE_ORDERING => 'Ordenação',
                        default => 'Texto Livre',
                    },
                    'title' => $card->title ?: 'Sem título',
                    'content_text' => $this->cleanText($card->content),
                    'extra_summary' => $this->formatCardExtra($card),
                    'has_image' => $card->hasImage(),
                ];
            }

            $submissionsData = [];
            foreach ($group->submissions as $submission) {
                $totalSubmissions++;
                if ($submission->isSubmitted()) {
                    $completedSubmissions++;
                }

                $studentNames = $submission->members->pluck('student_name')->values()->all();

                $usedCluesTitles = collect($submission->used_clues ?? [])
                    ->map(fn (string $uuid) => $cardsByUuid->get($uuid)?->title ?: 'Pista')
                    ->values()
                    ->all();

                $clueResponsesFormatted = [];
                foreach ((array) ($submission->clue_responses ?? []) as $clueUuid => $values) {
                    $clueCard = $cardsByUuid->get($clueUuid);
                    $clueTitle = $clueCard?->title ?: 'Pista';
                    $valList = array_values(array_filter(array_map('strval', (array) $values)));
                    if (! empty($valList)) {
                        $clueResponsesFormatted[] = [
                            'clue_title' => $clueTitle,
                            'values' => $valList,
                            'formatted' => implode(' | ', $valList),
                        ];
                    }
                }

                $submissionsData[] = [
                    'uuid' => $submission->uuid,
                    'student_names' => $studentNames,
                    'students_label' => ! empty($studentNames) ? implode(', ', $studentNames) : 'Sem participantes registrados',
                    'status' => $submission->isSubmitted() ? 'Concluído' : 'Em andamento',
                    'raw_status' => $submission->status,
                    'completed_at' => $submission->completed_at?->format('d/m/Y H:i') ?? '-',
                    'used_clues' => $usedCluesTitles,
                    'clue_responses' => $clueResponsesFormatted,
                    'answer_text' => trim((string) ($submission->answer_text ?? '')),
                ];
            }

            $groupsData[] = [
                'uuid' => $group->uuid,
                'name' => $group->name,
                'join_code' => $group->join_code,
                'play_code' => $group->play_code,
                'status' => $group->status,
                'status_label' => match ($group->status) {
                    ClassroomGroup::STATUS_PUBLISHED => 'Publicada',
                    ClassroomGroup::STATUS_DRAFTING => 'Em criação',
                    default => 'Aguardando grupo',
                },
                'theme_title' => $group->theme?->title ?? 'Nenhum tema selecionado',
                'challenge_title' => $group->challenge_title ?: 'Desafio sem título',
                'published_at' => $group->published_at?->format('d/m/Y H:i') ?? '-',
                'creators' => $creators,
                'creators_label' => ! empty($creators) ? implode(', ', $creators) : 'Nenhum participante entrou',
                'cards' => $cardsData,
                'submissions' => $submissionsData,
            ];
        }

        return [
            'is_mission_mode' => true,
            'classroom' => $classroom,
            'proposal' => $classroom->missionProposal,
            'total_groups' => count($groupsData),
            'published_groups' => $publishedGroups,
            'total_creators' => $totalCreators,
            'total_cards' => $totalCards,
            'total_submissions' => $totalSubmissions,
            'completed_submissions' => $completedSubmissions,
            'groups' => $groupsData,
        ];
    }

    private function cleanText(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private function formatCardExtra(MissionCard $card): string
    {
        $extra = $card->extra_data;
        if (! is_array($extra)) {
            return '';
        }

        $parts = [];
        if (! empty($extra['options']) && is_array($extra['options'])) {
            $parts[] = 'Alternativas: '.implode(' | ', $extra['options']);
        }
        if (! empty($extra['items']) && is_array($extra['items'])) {
            $parts[] = 'Itens p/ ordenar: '.implode(' -> ', $extra['items']);
        }
        if (! empty($extra['columns']) && is_array($extra['columns'])) {
            $colLabels = collect($extra['columns'])
                ->map(fn ($c) => trim(($c['title'] ?? '').': '.($c['body'] ?? ''), ': '))
                ->filter()
                ->all();
            if (! empty($colLabels)) {
                $parts[] = 'Colunas: '.implode(' | ', $colLabels);
            }
        }
        if (! empty($extra['tables']) && is_array($extra['tables'])) {
            $parts[] = count($extra['tables']).' tabela(s) anexa(s)';
        }

        return implode(' · ', $parts);
    }
}
