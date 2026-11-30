/**
 * mission-classroom-monitor.js
 * Atualiza em tempo real o painel da Sala de Oficina de Missões via Laravel Reverb e Echo.
 */

export function initMissionClassroomMonitor() {
    const config = window.__MISSION_CLASSROOM_MONITOR__;
    if (!config || !config.classroomId || !window.Echo) {
        return;
    }

    let isRefreshing = false;
    let pendingRefresh = false;

    const refreshBoard = async () => {
        if (isRefreshing) {
            pendingRefresh = true;
            return;
        }

        isRefreshing = true;
        try {
            const response = await fetch(window.location.href, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
            });

            if (!response.ok) {
                return;
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            const openDetailsKeys = new Set();
            document.querySelectorAll('details[data-details-key][open]').forEach((el) => {
                openDetailsKeys.add(el.dataset.detailsKey);
            });

            const newSummary = doc.getElementById('mission-summary-cards');
            const currentSummary = document.getElementById('mission-summary-cards');
            if (newSummary && currentSummary) {
                currentSummary.replaceWith(newSummary);
            }

            const newGrid = doc.getElementById('mission-groups-grid');
            const currentGrid = document.getElementById('mission-groups-grid');
            if (newGrid && currentGrid) {
                newGrid.querySelectorAll('details[data-details-key]').forEach((el) => {
                    if (openDetailsKeys.has(el.dataset.detailsKey)) {
                        el.setAttribute('open', '');
                    }
                });
                currentGrid.replaceWith(newGrid);
            }
        } catch {
            // Silencioso: próxima atualização via Reverb tentará novamente
        } finally {
            isRefreshing = false;
            if (pendingRefresh) {
                pendingRefresh = false;
                refreshBoard();
            }
        }
    };

    window.Echo.private(`classroom.monitor.${config.classroomId}`)
        .listen('.mission.group.updated', () => {
            refreshBoard();
        });
}
