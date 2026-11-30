import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';
import { normalizeTextToHtml } from './html-highlight';

const EssayTextAlign = Extension.create({
    name: 'essayTextAlign',
    addGlobalAttributes() {
        return [
            {
                types: ['heading', 'paragraph'],
                attributes: {
                    textAlign: {
                        default: 'left',
                        parseHTML: (element) => element.style.textAlign || 'left',
                        renderHTML: (attributes) => {
                            if (!attributes.textAlign || attributes.textAlign === 'left') {
                                return {};
                            }
                            return { style: `text-align: ${attributes.textAlign}` };
                        },
                    },
                },
            },
        ];
    },
    addCommands() {
        return {
            setTextAlign:
                (alignment) =>
                ({ commands }) => {
                    return ['paragraph', 'heading'].some((type) =>
                        commands.updateAttributes(type, { textAlign: alignment })
                    );
                },
        };
    },
});

/**
 * Inicializa o editor complexo (TipTap) conectado ao textarea #support_text
 * com suporte a Bold, Itálico, Sublinhado, Taxado e Hyperlink.
 */
export function initRichTextEditor() {
    const textarea = document.getElementById('support_text');
    const mountEl = document.getElementById('support-text-editor');
    const toolbarEl = document.getElementById('support-text-toolbar');

    if (!textarea || !mountEl || !toolbarEl) {
        return null;
    }

    const initialContent = normalizeTextToHtml(textarea.value || '');

    const editor = new Editor({
        element: mountEl,
        extensions: [
            StarterKit.configure({
                heading: false,
                bulletList: false,
                orderedList: false,
                listItem: false,
                listKeymap: false,
                blockquote: false,
                code: false,
                codeBlock: false,
                horizontalRule: false,
                gapcursor: false,
                link: {
                    openOnClick: false,
                    autolink: true,
                    linkOnPaste: true,
                    defaultProtocol: 'https',
                    HTMLAttributes: {
                        target: '_blank',
                        rel: 'noopener noreferrer',
                    },
                },
            }),
            TableKit.configure({
                table: {
                    resizable: false,
                },
            }),
        ],
        content: initialContent,
        editorProps: {
            attributes: {
                class: 'rich-text-content min-h-[150px] px-4 py-3 text-sm text-cloud-burst-950 focus:outline-none',
                'aria-label': 'Corpo do Texto de Apoio',
            },
        },
        onUpdate({ editor: ed }) {
            textarea.value = ed.isEmpty ? '' : ed.getHTML();
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            updateToolbarState();
            if (window.MathHelper?.updateSupportMathPreview) {
                window.MathHelper.updateSupportMathPreview();
            }
        },
        onSelectionUpdate() {
            updateToolbarState();
        },
        onTransaction() {
            updateToolbarState();
        },
    });

    window.__SUPPORT_TEXT_EDITOR__ = editor;
    if (window.MathHelper?.updateSupportMathPreview) {
        window.MathHelper.updateSupportMathPreview();
    }

    const buttons = toolbarEl.querySelectorAll('[data-rte-action]');
    const tableControlsEl = document.getElementById('rte-table-controls');
    const tableButtons = document.querySelectorAll('[data-rte-table-action]');

    function updateToolbarState() {
        buttons.forEach((btn) => {
            const action = btn.dataset.rteAction;
            const isActive = editor.isActive(action);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            if (isActive) {
                btn.classList.add('bg-royal-purple-100', 'text-royal-purple-900', 'border-royal-purple-400');
                btn.classList.remove('bg-white', 'text-cloud-burst-800', 'border-magnolia-300');
            } else {
                btn.classList.remove('bg-royal-purple-100', 'text-royal-purple-900', 'border-royal-purple-400');
                btn.classList.add('bg-white', 'text-cloud-burst-800', 'border-magnolia-300');
            }
        });

        if (tableControlsEl) {
            tableControlsEl.classList.toggle('hidden', !editor.isActive('table'));
        }
    }

    // Dialog nativo para Hyperlink
    const linkDialog = document.getElementById('rte-link-dialog');
    const linkUrlInput = document.getElementById('rte-link-url');
    const linkErrorEl = document.getElementById('rte-link-error');
    const linkApplyBtn = document.getElementById('rte-link-apply');
    const linkRemoveBtn = document.getElementById('rte-link-remove');
    const linkCancelBtn = document.getElementById('rte-link-cancel');

    function openLinkDialog() {
        if (!linkDialog || !linkUrlInput) return;

        const currentHref = editor.getAttributes('link').href || '';
        linkUrlInput.value = currentHref;
        if (linkErrorEl) {
            linkErrorEl.textContent = '';
            linkErrorEl.classList.add('hidden');
        }
        if (linkRemoveBtn) {
            linkRemoveBtn.classList.toggle('hidden', !currentHref);
        }
        linkDialog.showModal();
        linkUrlInput.focus();
    }

    function applyLink() {
        if (!linkUrlInput || !linkDialog) return;

        let rawUrl = linkUrlInput.value.trim();
        if (!rawUrl) {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            linkDialog.close();
            return;
        }

        if (!/^(https?:\/\/|mailto:)/i.test(rawUrl)) {
            if (/^[a-z0-9.-]+\.[a-z]{2,}/i.test(rawUrl)) {
                rawUrl = `https://${rawUrl}`;
            } else {
                if (linkErrorEl) {
                    linkErrorEl.textContent = 'Informe uma URL válida iniciando com http://, https:// ou mailto:.';
                    linkErrorEl.classList.remove('hidden');
                }
                return;
            }
        }

        editor.chain().focus().extendMarkRange('link').setLink({ href: rawUrl }).run();
        linkDialog.close();
    }

    linkApplyBtn?.addEventListener('click', applyLink);
    linkRemoveBtn?.addEventListener('click', () => {
        editor.chain().focus().extendMarkRange('link').unsetLink().run();
        linkDialog?.close();
    });
    linkCancelBtn?.addEventListener('click', () => linkDialog?.close());
    linkUrlInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            applyLink();
        }
    });

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const action = btn.dataset.rteAction;
            if (action === 'bold') {
                editor.chain().focus().toggleBold().run();
            } else if (action === 'italic') {
                editor.chain().focus().toggleItalic().run();
            } else if (action === 'underline') {
                editor.chain().focus().toggleUnderline().run();
            } else if (action === 'strike') {
                editor.chain().focus().toggleStrike().run();
            } else if (action === 'link') {
                openLinkDialog();
            }
        });
    });

    tableButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const action = btn.dataset.rteTableAction;
            if (action === 'insert-table') {
                editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run();
            } else if (action === 'add-row-after') {
                editor.chain().focus().addRowAfter().run();
            } else if (action === 'delete-row') {
                editor.chain().focus().deleteRow().run();
            } else if (action === 'add-column-after') {
                editor.chain().focus().addColumnAfter().run();
            } else if (action === 'delete-column') {
                editor.chain().focus().deleteColumn().run();
            } else if (action === 'toggle-header-row') {
                editor.chain().focus().toggleHeaderRow().run();
            } else if (action === 'delete-table') {
                editor.chain().focus().deleteTable().run();
            }
        });
    });

    updateToolbarState();
    return editor;
}

/**
 * Inicializa o editor dissertativo do estudante com suporte a:
 * Corpo / Título / Subtítulo, Alinhamentos (esquerda, centro, direita, justificado),
 * Negrito, Itálico, Sublinhado e Taxado.
 */
export function initEssayEditor({ onChange, mountId = 'essay-editor', toolbarId = 'essay-toolbar', blockTypeId = 'essay-block-type', initialContent = '' } = {}) {
    const mountEl = document.getElementById(mountId);
    const toolbarEl = document.getElementById(toolbarId);
    const blockTypeSelect = document.getElementById(blockTypeId);

    if (!mountEl || !toolbarEl) {
        return null;
    }

    const editor = new Editor({
        element: mountEl,
        extensions: [
            StarterKit.configure({
                heading: { levels: [1, 2] },
                bulletList: false,
                orderedList: false,
                listItem: false,
                listKeymap: false,
                blockquote: false,
                code: false,
                codeBlock: false,
                horizontalRule: false,
                gapcursor: false,
                link: false,
            }),
            EssayTextAlign,
        ],
        content: normalizeTextToHtml(initialContent || ''),
        editorProps: {
            attributes: {
                class: 'rich-text-content min-h-[220px] px-4 py-3 text-sm text-cloud-burst-950 focus:outline-none',
                'aria-label': 'Editor de Texto Complexo',
            },
        },
        onUpdate({ editor: ed }) {
            const html = ed.isEmpty ? '' : ed.getHTML();
            if (typeof onChange === 'function') {
                onChange(html);
            }
            updateToolbarState();
        },
        onSelectionUpdate() {
            updateToolbarState();
        },
        onTransaction() {
            updateToolbarState();
        },
    });

    const actionButtons = toolbarEl.querySelectorAll('[data-essay-action]');
    const alignButtons = toolbarEl.querySelectorAll('[data-essay-align]');

    function updateToolbarState() {
        if (blockTypeSelect) {
            if (editor.isActive('heading', { level: 1 })) {
                blockTypeSelect.value = 'h1';
            } else if (editor.isActive('heading', { level: 2 })) {
                blockTypeSelect.value = 'h2';
            } else {
                blockTypeSelect.value = 'paragraph';
            }
        }

        actionButtons.forEach((btn) => {
            const action = btn.dataset.essayAction;
            const isActive = editor.isActive(action);
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            btn.classList.toggle('bg-royal-purple-100', isActive);
            btn.classList.toggle('text-royal-purple-900', isActive);
            btn.classList.toggle('border-royal-purple-400', isActive);
            btn.classList.toggle('bg-white', !isActive);
            btn.classList.toggle('text-cloud-burst-800', !isActive);
            btn.classList.toggle('border-magnolia-300', !isActive);
        });

        const currentAlign = editor.getAttributes('heading')?.textAlign || editor.getAttributes('paragraph')?.textAlign || 'left';
        alignButtons.forEach((btn) => {
            const align = btn.dataset.essayAlign;
            const isActive = currentAlign === align;
            btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            btn.classList.toggle('bg-royal-purple-100', isActive);
            btn.classList.toggle('text-royal-purple-900', isActive);
            btn.classList.toggle('border-royal-purple-400', isActive);
            btn.classList.toggle('bg-white', !isActive);
            btn.classList.toggle('text-cloud-burst-800', !isActive);
            btn.classList.toggle('border-magnolia-300', !isActive);
        });
    }

    blockTypeSelect?.addEventListener('change', () => {
        const val = blockTypeSelect.value;
        if (val === 'h1') {
            editor.chain().focus().setHeading({ level: 1 }).run();
        } else if (val === 'h2') {
            editor.chain().focus().setHeading({ level: 2 }).run();
        } else {
            editor.chain().focus().setParagraph().run();
        }
    });

    actionButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const action = btn.dataset.essayAction;
            if (action === 'bold') {
                editor.chain().focus().toggleBold().run();
            } else if (action === 'italic') {
                editor.chain().focus().toggleItalic().run();
            } else if (action === 'underline') {
                editor.chain().focus().toggleUnderline().run();
            } else if (action === 'strike') {
                editor.chain().focus().toggleStrike().run();
            }
        });
    });

    alignButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const align = btn.dataset.essayAlign || 'left';
            editor.chain().focus().setTextAlign(align).run();
        });
    });

    updateToolbarState();
    return editor;
}
