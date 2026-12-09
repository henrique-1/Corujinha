/**
 * Renderizador amigável de resultados da Sandbox (Programação por Blocos, Código e LFA).
 */

import { animateStaggerIn, animatePulseFeedback } from './motion-helpers';

function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

export function renderFriendlyExecutionResult(container, data, mode = 'code_programming') {
    if (!container) return;
    container.classList.remove('hidden');
    container.innerHTML = '';

    if (!data || typeof data !== 'object') {
        container.innerHTML = '<div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">Resposta inválida do servidor de execução.</div>';
        return;
    }

    if (data.error || data.compilation_error) {
        const errBox = document.createElement('div');
        errBox.className = 'p-4 rounded-2xl bg-rose-950 text-rose-100 border border-rose-700 space-y-2 text-xs';
        errBox.innerHTML = `
            <div class="flex items-center gap-2 font-bold font-heading text-rose-300">
                <span>✕ Erro de ${data.compilation_error ? 'Compilação / Sintaxe' : 'Execução'}</span>
            </div>
            <pre class="font-mono whitespace-pre-wrap text-rose-100 bg-black/30 p-3 rounded-xl overflow-x-auto">${escapeHtml(data.compilation_error || data.error)}</pre>
        `;
        container.appendChild(errBox);
        animatePulseFeedback(errBox);
        return;
    }

    const results = Array.isArray(data.results) ? data.results : [];
    if (results.length === 0) {
        container.innerHTML = '<div class="p-3 rounded-xl bg-magnolia-50 border border-magnolia-200 text-xs text-cloud-burst-700">Nenhum resultado retornado.</div>';
        return;
    }

    const list = document.createElement('div');
    list.className = 'space-y-2.5';

    results.forEach((r, idx) => {
        const card = document.createElement('div');
        card.className = 'rounded-2xl border border-magnolia-200 bg-white p-3.5 shadow-2xs text-xs space-y-2';

        if (mode === 'formal_automata') {
            const accepted = Boolean(r.accepted);
            const badgeCls = accepted
                ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                : 'bg-rose-100 text-rose-800 border-rose-200';
            const tapeHtml = r.output_tape !== undefined
                ? `<div class="mt-1 text-cloud-burst-700">Fita resultante: <code class="font-mono bg-magnolia-100 px-1.5 py-0.5 rounded">${escapeHtml(r.output_tape)}</code></div>`
                : '';

            card.innerHTML = `
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="font-mono font-bold text-cloud-burst-950">Cadeia: "${escapeHtml(r.input ?? '')}"</span>
                    <span class="px-2.5 py-0.5 rounded-full border font-bold font-heading ${badgeCls}">
                        ${accepted ? 'ACEITA ✓' : 'REJEITA ✗'}
                    </span>
                </div>
                ${tapeHtml}
            `;
            list.appendChild(card);
            return;
        }

        const isTimeout = Boolean(r.timed_out);
        const isOk = !isTimeout && Number(r.exit_code) === 0;
        const statusBadge = isTimeout
            ? '<span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 font-bold font-heading">Tempo excedido ⏱</span>'
            : isOk
                ? '<span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold font-heading">Executado ✓</span>'
                : `<span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200 font-bold font-heading">Erro (código ${escapeHtml(r.exit_code)})</span>`;

        const inputHtml = r.input !== undefined && String(r.input) !== ''
            ? `<div><div class="text-[11px] font-bold font-heading text-cloud-burst-600 uppercase mb-1">Entrada (stdin)</div><pre class="font-mono bg-magnolia-50 border border-magnolia-200 rounded-xl p-2.5 text-cloud-burst-900 whitespace-pre-wrap">${escapeHtml(r.input)}</pre></div>`
            : '';

        const stdoutText = r.stdout !== undefined && String(r.stdout) !== '' ? escapeHtml(r.stdout) : '<span class="italic text-slate-400">(sem saída)</span>';
        const stderrHtml = r.stderr
            ? `<div><div class="text-[11px] font-bold font-heading text-rose-600 uppercase mb-1">Erros (stderr)</div><pre class="font-mono bg-rose-50 border border-rose-200 rounded-xl p-2.5 text-rose-800 whitespace-pre-wrap">${escapeHtml(r.stderr)}</pre></div>`
            : '';

        card.innerHTML = `
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="font-bold font-heading text-cloud-burst-950">${escapeHtml(r.label || `Teste ${idx + 1}`)}</span>
                <div class="flex items-center gap-2">
                    <span class="text-[11px] font-mono text-cloud-burst-500">${Number(r.execution_time_ms || 0)} ms</span>
                    ${statusBadge}
                </div>
            </div>
            ${inputHtml}
            <div>
                <div class="text-[11px] font-bold font-heading text-cloud-burst-600 uppercase mb-1">Saída (stdout)</div>
                <pre class="font-mono bg-[#1e1e1e] text-emerald-300 rounded-xl p-2.5 whitespace-pre-wrap overflow-x-auto">${stdoutText}</pre>
            </div>
            ${stderrHtml}
        `;
        list.appendChild(card);
    });

    container.appendChild(list);
    animateStaggerIn(list.children, { delayStep: 50, duration: 240, y: 10 });
}
