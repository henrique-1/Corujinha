/**
 * Helpers leves de animação nativa (View Transitions API, Web Animations API e Skeletons)
 * alinhados à identidade visual do Corujinha, respeitando prefers-reduced-motion.
 */

export function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Executa uma atualização de DOM usando View Transitions API quando disponível.
 */
export function withViewTransition(callback) {
    if (typeof callback !== 'function') {
        return;
    }

    if (
        prefersReducedMotion()
        || typeof document === 'undefined'
        || typeof document.startViewTransition !== 'function'
    ) {
        callback();
        return;
    }

    try {
        document.startViewTransition(() => {
            callback();
        });
    } catch {
        callback();
    }
}

/**
 * Anima uma lista ou coleção de elementos em cascata usando Web Animations API.
 */
export function animateStaggerIn(elements, { delayStep = 45, duration = 240, y = 8 } = {}) {
    if (prefersReducedMotion() || !elements) {
        return;
    }

    const list = Array.from(elements);
    list.forEach((el, idx) => {
        if (!el || typeof el.animate !== 'function') {
            return;
        }
        el.animate(
            [
                { opacity: 0, transform: `translateY(${y}px) scale(0.99)` },
                { opacity: 1, transform: 'translateY(0) scale(1)' },
            ],
            {
                duration,
                delay: Math.min(idx * delayStep, 320),
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                fill: 'backwards',
            }
        );
    });
}

/**
 * Pulso sutil de confirmação/destaque em um elemento via Web Animations API.
 */
export function animatePulseFeedback(element) {
    if (prefersReducedMotion() || !element || typeof element.animate !== 'function') {
        return;
    }

    element.animate(
        [
            { transform: 'scale(0.992)', boxShadow: '0 0 0 0 rgba(98, 59, 174, 0.25)' },
            { transform: 'scale(1.005)', boxShadow: '0 0 0 6px rgba(98, 59, 174, 0)' },
            { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(98, 59, 174, 0)' },
        ],
        {
            duration: 360,
            easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
        }
    );
}

/**
 * Renderiza um skeleton estruturado enquanto a sandbox isolada executa o código.
 */
export function renderSandboxSkeleton(container, { dark = false, rows = 2 } = {}) {
    if (!container) {
        return;
    }

    container.classList.remove('hidden');
    container.innerHTML = '';

    const skeletonClass = dark ? 'corujinha-skeleton-dark' : 'corujinha-skeleton';
    const cardClass = dark
        ? 'rounded-xl border border-slate-700/80 bg-slate-800/80 p-3.5 space-y-2.5'
        : 'rounded-2xl border border-magnolia-200 bg-white p-3.5 shadow-2xs space-y-2.5';
    const boxClass = dark
        ? 'rounded-lg bg-slate-900/70 p-2.5 space-y-2'
        : 'rounded-xl bg-magnolia-50 border border-magnolia-200 p-2.5 space-y-2';

    const wrap = document.createElement('div');
    wrap.className = 'space-y-2.5';
    wrap.setAttribute('aria-busy', 'true');
    wrap.setAttribute('aria-label', 'Executando na sandbox isolada...');

    for (let i = 0; i < rows; i++) {
        const card = document.createElement('div');
        card.className = cardClass;
        card.innerHTML = `
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-4 w-24 rounded-lg ${skeletonClass}"></span>
                    <span class="inline-block h-4 w-16 rounded-full ${skeletonClass}"></span>
                </div>
                <span class="inline-block h-3.5 w-12 rounded-md ${skeletonClass}"></span>
            </div>
            <div class="${boxClass}">
                <span class="block h-3 w-3/4 rounded ${skeletonClass}"></span>
                <span class="block h-3 w-1/2 rounded ${skeletonClass}"></span>
            </div>
        `;
        wrap.appendChild(card);
    }

    container.appendChild(wrap);
}

/**
 * Renderiza skeleton temporário enquanto editores pesados (Blockly / Autômatos) montam.
 */
export function createWorkspaceSkeletonOverlay({ height = '360px', label = 'Carregando ambiente interativo...' } = {}) {
    const overlay = document.createElement('div');
    overlay.className = 'w-full rounded-2xl border border-magnolia-200 bg-magnolia-50/90 p-5 flex flex-col justify-between gap-4';
    overlay.style.minHeight = height;
    overlay.setAttribute('aria-busy', 'true');
    overlay.innerHTML = `
        <div class="flex items-center justify-between gap-3">
            <span class="inline-block h-5 w-44 rounded-lg corujinha-skeleton"></span>
            <div class="flex items-center gap-2">
                <span class="inline-block h-7 w-7 rounded-lg corujinha-skeleton"></span>
                <span class="inline-block h-7 w-7 rounded-lg corujinha-skeleton"></span>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 flex-1">
            <div class="rounded-xl bg-white/80 border border-magnolia-200 p-3 space-y-2.5">
                <span class="block h-4 w-20 rounded corujinha-skeleton"></span>
                <span class="block h-4 w-24 rounded corujinha-skeleton"></span>
                <span class="block h-4 w-16 rounded corujinha-skeleton"></span>
                <span class="block h-4 w-24 rounded corujinha-skeleton"></span>
            </div>
            <div class="md:col-span-3 rounded-xl bg-white/80 border border-magnolia-200 p-4 flex flex-col justify-center gap-3">
                <span class="block h-8 w-48 rounded-xl corujinha-skeleton"></span>
                <span class="block h-8 w-64 rounded-xl corujinha-skeleton"></span>
                <span class="block h-3 w-40 rounded corujinha-skeleton mt-2"></span>
                <span class="text-xs font-medium text-cloud-burst-600">${label}</span>
            </div>
        </div>
    `;
    return overlay;
}
