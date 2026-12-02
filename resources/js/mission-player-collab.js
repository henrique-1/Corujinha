/**
 * mission-player-collab.js
 * Sincronização colaborativa em tempo real durante a resolução da missão via Laravel Reverb.
 */

export function initMissionPlayerCollab() {
    const config = window.__MISSION_PLAYER_COLLAB__;
    if (!config || !config.submissionUuid || !window.Echo) {
        return;
    }

    const clientId = (window.crypto?.randomUUID ? window.crypto.randomUUID() : `${Date.now()}-${Math.random()}`).slice(0, 64);
    const statusEl = document.getElementById('collab-sync-status');
    const membersEl = document.getElementById('submission-members-list');
    const form = document.getElementById('mission-player-form');
    const collabArea = document.getElementById('player-collab-area');
    const cursorsLayer = document.getElementById('collab-cursors-layer');
    const answerTextarea = document.getElementById('answer_text');

    const focusTimers = new Map();
    const cursorElements = new Map();
    const cursorTimers = new Map();
    let draftSaveTimer = null;
    let isApplyingRemote = false;

    const CURSOR_COLORS = ['#6d28d9', '#db2777', '#0284c7', '#059669', '#d97706'];
    const colorForClient = (id) => {
        let hash = 0;
        for (let i = 0; i < String(id).length; i++) {
            hash = (hash * 31 + String(id).charCodeAt(i)) >>> 0;
        }
        return CURSOR_COLORS[hash % CURSOR_COLORS.length];
    };

    const setStatus = (text) => {
        if (statusEl) {
            statusEl.textContent = text;
        }
    };

    const jsonHeaders = () => ({
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': config.csrfToken,
        'X-Mission-Client-Id': clientId,
    });

    const renderRemoteCursor = (remoteClientId, actorName, cursorData) => {
        if (!cursorsLayer || !remoteClientId || !cursorData) return;
        const x = Math.min(98, Math.max(0, Number(cursorData.x_pct ?? 0)));
        const y = Math.min(98, Math.max(0, Number(cursorData.y_pct ?? 0)));
        const color = colorForClient(remoteClientId);
        const labelText = cursorData.field_hint
            ? `${actorName || 'Colega'} · ${cursorData.field_hint}`
            : (actorName || 'Colega');

        let el = cursorElements.get(remoteClientId);
        if (!el) {
            el = document.createElement('div');
            el.className = 'absolute pointer-events-none transition-all duration-150 ease-linear flex items-start gap-1';
            el.innerHTML = `
                <svg width="18" height="18" viewBox="0 0 24 24" fill="${color}" stroke="white" stroke-width="2" class="drop-shadow-sm shrink-0">
                    <path d="M4 4l7.07 17 2.51-7.39L21 11.07z"/>
                </svg>
                <span data-cursor-label class="px-2 py-0.5 rounded-full text-[10px] font-bold text-white shadow-sm whitespace-nowrap" style="background:${color}"></span>
            `;
            cursorsLayer.appendChild(el);
            cursorElements.set(remoteClientId, el);
        }

        el.style.left = `${x}%`;
        el.style.top = `${y}%`;
        const labelEl = el.querySelector('[data-cursor-label]');
        if (labelEl) labelEl.textContent = labelText;

        if (cursorTimers.has(remoteClientId)) {
            clearTimeout(cursorTimers.get(remoteClientId));
        }
        cursorTimers.set(remoteClientId, setTimeout(() => {
            el.remove();
            cursorElements.delete(remoteClientId);
            cursorTimers.delete(remoteClientId);
        }, 4000));
    };

    const collectDraftPayload = () => {
        const clueResponses = {};
        if (form) {
            form.querySelectorAll('[data-clue-uuid]').forEach((clueEl) => {
                const uuid = clueEl.dataset.clueUuid;
                if (!uuid) return;

                const orderingInputs = clueEl.querySelectorAll('[data-ordering-list] input[type="hidden"]');
                if (orderingInputs.length > 0) {
                    clueResponses[uuid] = Array.from(orderingInputs).map((i) => i.value);
                    return;
                }

                const checkedInputs = clueEl.querySelectorAll(`input[name="clue_responses[${uuid}][]"]:checked`);
                if (checkedInputs.length > 0) {
                    clueResponses[uuid] = Array.from(checkedInputs).map((i) => i.value);
                }
            });
        }

        const usedClues = form
            ? Array.from(form.querySelectorAll('input[name="used_clues[]"]:checked')).map((i) => i.value)
            : [];

        return {
            answer_text: answerTextarea ? answerTextarea.value : '',
            used_clues: usedClues,
            clue_responses: clueResponses,
        };
    };

    const saveDraftNow = () => {
        if (!config.endpoints?.draft || isApplyingRemote) return;
        setStatus('Salvando...');

        fetch(config.endpoints.draft, {
            method: 'PATCH',
            headers: jsonHeaders(),
            body: JSON.stringify(collectDraftPayload()),
        })
            .then(async (res) => {
                if (res.status === 409) {
                    const data = await res.json().catch(() => ({}));
                    if (data.redirect_url) {
                        window.location.href = data.redirect_url;
                    }
                    return;
                }
                if (res.ok) {
                    setStatus('Sincronizado em tempo real');
                } else {
                    setStatus('Erro ao sincronizar');
                }
            })
            .catch(() => setStatus('Sem conexão para sincronizar'));
    };

    const scheduleDraftSave = (delayMs = 350) => {
        if (isApplyingRemote) return;
        if (draftSaveTimer) {
            clearTimeout(draftSaveTimer);
        }
        draftSaveTimer = setTimeout(saveDraftNow, delayMs);
    };

    const applyRemoteState = (submissionData, actorName) => {
        if (!submissionData || !form) return;
        isApplyingRemote = true;

        try {
            if (Array.isArray(submissionData.members) && membersEl) {
                membersEl.textContent = submissionData.members.join(', ');
            }

            if (answerTextarea && document.activeElement !== answerTextarea) {
                const incomingText = submissionData.answer_text ?? '';
                if (answerTextarea.value !== incomingText) {
                    answerTextarea.value = incomingText;
                }
            }

            const usedSet = new Set(Array.isArray(submissionData.used_clues) ? submissionData.used_clues : []);
            form.querySelectorAll('input[name="used_clues[]"]').forEach((checkbox) => {
                checkbox.checked = usedSet.has(checkbox.value);
            });

            const remoteClueResponses = submissionData.clue_responses || {};
            form.querySelectorAll('[data-clue-uuid]').forEach((clueEl) => {
                const uuid = clueEl.dataset.clueUuid;
                if (!uuid) return;

                const values = Array.isArray(remoteClueResponses[uuid]) ? remoteClueResponses[uuid] : [];
                const orderingList = clueEl.querySelector('[data-ordering-list]');

                if (orderingList && values.length > 0) {
                    const itemsByValue = new Map();
                    orderingList.querySelectorAll('[data-ordering-item]').forEach((li) => {
                        const hidden = li.querySelector('input[type="hidden"]');
                        if (hidden) {
                            itemsByValue.set(hidden.value, li);
                        }
                    });
                    values.forEach((val) => {
                        const li = itemsByValue.get(val);
                        if (li) {
                            orderingList.appendChild(li);
                        }
                    });
                    return;
                }

                const valueSet = new Set(values);
                clueEl.querySelectorAll(`input[name="clue_responses[${uuid}][]"]`).forEach((input) => {
                    input.checked = valueSet.has(input.value);
                });
            });

            setStatus(actorName ? `Atualizado por ${actorName}` : 'Sincronizado em tempo real');
        } finally {
            isApplyingRemote = false;
        }
    };

    const showFocusBadge = (targetKey, actorName, active) => {
        if (!targetKey) return;
        const container = document.querySelector(`[data-focus-target="${CSS.escape(targetKey)}"]`);
        if (!container) return;

        let badge = container.querySelector('[data-remote-focus-badge]');
        if (!active) {
            if (badge) badge.remove();
            container.classList.remove('ring-2', 'ring-amber-400');
            return;
        }

        container.classList.add('ring-2', 'ring-amber-400');
        if (!badge) {
            badge = document.createElement('span');
            badge.setAttribute('data-remote-focus-badge', 'true');
            badge.className = 'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300 mb-2';
            container.prepend(badge);
        }
        badge.textContent = `${actorName || 'Colega'} está editando...`;

        if (focusTimers.has(targetKey)) {
            clearTimeout(focusTimers.get(targetKey));
        }
        focusTimers.set(targetKey, setTimeout(() => {
            badge?.remove();
            container.classList.remove('ring-2', 'ring-amber-400');
        }, 4500));
    };

    const sendFocus = (targetKey, active) => {
        if (!config.endpoints?.focus || !targetKey) return;
        fetch(config.endpoints.focus, {
            method: 'POST',
            headers: jsonHeaders(),
            body: JSON.stringify({ target_key: targetKey, active }),
        }).catch(() => {});
    };

    if (form) {
        form.addEventListener('input', (e) => {
            if (e.target === answerTextarea) {
                scheduleDraftSave(400);
            }
        });

        form.addEventListener('change', (e) => {
            if (e.target.matches('input[name="used_clues[]"], input[name^="clue_responses["]')) {
                scheduleDraftSave(120);
            }
        });

        form.addEventListener('click', (e) => {
            if (e.target.closest('[data-move-up], [data-move-down]')) {
                setTimeout(() => scheduleDraftSave(150), 20);
            }
        });

        form.addEventListener('focusin', (e) => {
            const target = e.target.closest('[data-focus-target]');
            if (target?.dataset.focusTarget) {
                sendFocus(target.dataset.focusTarget, true);
            }
        });

        form.addEventListener('focusout', (e) => {
            const target = e.target.closest('[data-focus-target]');
            if (target?.dataset.focusTarget) {
                sendFocus(target.dataset.focusTarget, false);
            }
        });
    }

    if (collabArea && config.endpoints?.cursor) {
        let lastSentAt = 0;
        let lastX = -1;
        let lastY = -1;

        collabArea.addEventListener('mousemove', (e) => {
            const now = Date.now();
            if (now - lastSentAt < 130) return;

            const rect = collabArea.getBoundingClientRect();
            if (!rect.width || !rect.height) return;

            const xPct = Math.min(100, Math.max(0, ((e.clientX - rect.left) / rect.width) * 100));
            const yPct = Math.min(100, Math.max(0, ((e.clientY - rect.top) / rect.height) * 100));

            if (Math.abs(xPct - lastX) < 0.8 && Math.abs(yPct - lastY) < 0.8) {
                return;
            }

            lastSentAt = now;
            lastX = xPct;
            lastY = yPct;

            const target = e.target.closest('[data-focus-target]');
            let fieldHint = null;
            if (target) {
                if (target.dataset.focusTarget === 'answer') {
                    fieldHint = 'Conclusão';
                } else {
                    fieldHint = target.querySelector('[data-clue-label]')?.textContent?.trim() || 'Pista';
                }
            }

            fetch(config.endpoints.cursor, {
                method: 'POST',
                headers: jsonHeaders(),
                body: JSON.stringify({ x_pct: xPct, y_pct: yPct, field_hint: fieldHint }),
            }).catch(() => {});
        });
    }

    window.Echo.channel(`mission.submission.${config.submissionUuid}`)
        .listen('.mission.submission.synced', (e) => {
            if (!e) return;

            if (e.action === 'submission_completed') {
                window.location.href = config.resultUrl;
                return;
            }

            if (e.action === 'player_joined') {
                if (Array.isArray(e.submission?.members) && membersEl) {
                    membersEl.textContent = e.submission.members.join(', ');
                }
                if (e.actor_name) {
                    setStatus(`${e.actor_name} entrou na equipe`);
                }
                return;
            }

            if (e.client_id && e.client_id === clientId) {
                return;
            }

            if (e.action === 'state_updated') {
                applyRemoteState(e.submission, e.actor_name);
                return;
            }

            if (e.action === 'editing_focus' && e.focus) {
                showFocusBadge(e.focus.target_key, e.actor_name, Boolean(e.focus.active));
                return;
            }

            if (e.action === 'editing_cursor' && e.focus) {
                renderRemoteCursor(e.client_id, e.actor_name, e.focus);
            }
        });
}
