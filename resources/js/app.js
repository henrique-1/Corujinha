import { initDialogSystem } from './dialog-modal';
import './math-helper';

document.addEventListener('DOMContentLoaded', () => {
    initDialogSystem();

    if (window.__CLASSROOM_DATA__) {
        Promise.all([
            import('./echo'),
            import('./classroom-player'),
        ]).then(([, { initClassroomPlayer }]) => {
            initClassroomPlayer();
        });
    }

    if (window.__WAITING_AUTHORIZATION__) {
        import('./echo').then(() => {
            const cfg = window.__WAITING_AUTHORIZATION__;
            if (window.Echo && cfg?.broadcastKey) {
                window.Echo.channel(`classroom.player.${cfg.broadcastKey}`)
                    .listen('.student.device.authorized', (e) => {
                        if (e?.attempt_id === cfg.attemptId && e?.is_device_authorized) {
                            window.__HANDLE_DEVICE_AUTHORIZED__?.(e.redirect_url || cfg.playerUrl);
                        }
                    });
            }
        });
    }

    if (document.getElementById('support-text-editor')) {
        import('./rich-text-editor').then(({ initRichTextEditor }) => {
            initRichTextEditor();
        });
    }

    if (document.getElementById('syntactic-analysis-builder')) {
        import('./syntactic-analysis-builder').then(({ initSyntacticAnalysisBuilder }) => {
            initSyntacticAnalysisBuilder();
        });
    }

    if (document.getElementById('programming-question-builder')) {
        import('./programming-question-builder').then(({ initProgrammingQuestionBuilder }) => {
            initProgrammingQuestionBuilder();
        });
    }

    if (document.getElementById('challenge-editor')) {
        import('./rich-text-editor').then(({ initEssayEditor }) => {
            const textarea = document.getElementById('challenge-content-input');
            if (!textarea) return;
            window.__CHALLENGE_TIPTAP_EDITOR__ = initEssayEditor({
                mountId: 'challenge-editor',
                toolbarId: 'challenge-toolbar',
                blockTypeId: 'challenge-block-type',
                initialContent: textarea.value || '',
                onChange: (html) => {
                    textarea.value = html;
                    textarea.dispatchEvent(new Event('input', { bubbles: true }));
                },
            });
        });
    }

    if (document.getElementById('preview-support-text')) {
        import('./question-highlighter').then(({ initQuestionHighlighter }) => {
            initQuestionHighlighter();
        });
    }

    if (window.__CLASSROOM_MONITOR__) {
        Promise.all([
            import('./echo'),
            import('./classroom-monitor'),
        ]).then(([, { initClassroomMonitor }]) => {
            initClassroomMonitor();
        });
    }

    if (window.__MISSION_CLASSROOM_MONITOR__) {
        Promise.all([
            import('./echo'),
            import('./mission-classroom-monitor'),
        ]).then(([, { initMissionClassroomMonitor }]) => {
            initMissionClassroomMonitor();
        });
    }

    if (window.__MISSION_GROUP_WORKSPACE__) {
        Promise.all([
            import('./echo'),
            import('./mission-group-workspace'),
        ]).then(([, { initMissionGroupWorkspace }]) => {
            initMissionGroupWorkspace();
        });
    }

    if (window.__MISSION_PLAYER_COLLAB__) {
        Promise.all([
            import('./echo'),
            import('./mission-player-collab'),
        ]).then(([, { initMissionPlayerCollab }]) => {
            initMissionPlayerCollab();
        });
    }

    if (window.__MISSION_PREVIEW__) {
        import('./echo').then(() => {
            window.Echo.channel(`mission.group.${window.__MISSION_PREVIEW__.groupUuid}`)
                .listen('.mission.card.synced', (e) => {
                    if (['title_updated', 'card_created', 'card_updated', 'card_deleted', 'published'].includes(e?.action)) {
                        window.location.reload();
                    }
                })
                .listen('.mission.group.updated', (e) => {
                    if (e?.action === 'group_reset') {
                        window.location.reload();
                    }
                });
        });
    }

    if (document.getElementById('professores-table-body')) {
        Promise.all([
            import('./echo'),
            import('./professors-monitor'),
        ]).then(([, { initProfessorsMonitor }]) => {
            initProfessorsMonitor();
        });
    }

    if (window.__CLASSROOMS_LIST_CONFIG__) {
        Promise.all([
            import('./echo'),
            import('./classrooms-list-monitor'),
        ]).then(([, { initClassroomsListMonitor }]) => {
            initClassroomsListMonitor();
        });
    }

    if (document.getElementById('classroom-closed-modal')) {
        import('./echo');
    }

    if (document.getElementById('btn-login-passkey')) {
        import('./passkey-auth').then(({ initPasskeyLogin }) => {
            initPasskeyLogin();
        });
    }

    if (document.getElementById('btn-register-passkey')) {
        import('./passkey-auth').then(({ initPasskeyRegister }) => {
            initPasskeyRegister();
        });
    }
});
