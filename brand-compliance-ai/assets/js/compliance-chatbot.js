/**
 * Compliance AI Assistant – Floating Enterprise Chat Client
 *
 * Security & Accessibility:
 * - Zero raw innerHTML injection: all Markdown rendered via safe DOM node creation (textContent)
 * - IME-safe Enter-to-submit (event.isComposing || event.keyCode === 229)
 * - Native <dialog> PDF Source Viewer with direct #page=N navigation + external tab fallback
 * - Strict WordPress REST cookie + X-WP-Nonce authentication
 */
(function () {
    'use strict';

    var cfg = window.PCS_COMPLIANCE_CHAT_CONFIG;
    if (!cfg || !cfg.restBase) {
        return;
    }
    if (document.getElementById('pcs-chat-root')) {
        return;
    }

    var state = {
        open: false,
        loading: false,
        historyLoaded: false,
        usePageContext: Boolean(cfg.context && (cfg.context.campaign_id || cfg.context.asset_id || cfg.context.version_id)),
        messages: []
    };

    // -------------------------------------------------------------------------
    // Safe DOM Helper & XSS-Immune Markdown Renderer
    // -------------------------------------------------------------------------
    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function createSvgIcon(paths, size) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('width', String(size || 18));
        svg.setAttribute('height', String(size || 18));
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        paths.forEach(function (d) {
            var p = document.createElementNS(ns, 'path');
            p.setAttribute('d', d);
            svg.appendChild(p);
        });
        return svg;
    }

    /**
     * Render inline Markdown (**bold**, *italic*, `code`) safely into a parent element
     * using ONLY text nodes and safe inline elements (no innerHTML).
     */
    function appendInlineMarkdown(parent, text) {
        var regex = /(\*\*[^*]+\*\*|`[^`]+`|\*[^*]+\*)/g;
        var lastIdx = 0;
        var match;
        while ((match = regex.exec(text)) !== null) {
            if (match.index > lastIdx) {
                parent.appendChild(document.createTextNode(text.slice(lastIdx, match.index)));
            }
            var token = match[0];
            if (token.startsWith('**') && token.endsWith('**')) {
                parent.appendChild(el('strong', '', token.slice(2, -2)));
            } else if (token.startsWith('`') && token.endsWith('`')) {
                parent.appendChild(el('code', '', token.slice(1, -1)));
            } else if (token.startsWith('*') && token.endsWith('*')) {
                parent.appendChild(el('em', '', token.slice(1, -1)));
            } else {
                parent.appendChild(document.createTextNode(token));
            }
            lastIdx = regex.lastIndex;
        }
        if (lastIdx < text.length) {
            parent.appendChild(document.createTextNode(text.slice(lastIdx)));
        }
    }

    /**
     * Render block Markdown (headings, bullet lists, numbered lists, blockquotes, paragraphs)
     * safely into a container element.
     */
    function renderSafeMarkdown(container, markdown) {
        var lines = String(markdown || '').replace(/\r\n/g, '\n').split('\n');
        var listEl = null;
        var listTag = '';

        function closeList() {
            if (listEl) {
                container.appendChild(listEl);
                listEl = null;
                listTag = '';
            }
        }

        for (var i = 0; i < lines.length; i++) {
            var raw = lines[i];
            var line = raw.trim();
            if (!line) {
                closeList();
                continue;
            }

            // Headings (# ## ###)
            var hMatch = line.match(/^#{1,4}\s+(.+)$/);
            if (hMatch) {
                closeList();
                var h = el('h4');
                appendInlineMarkdown(h, hMatch[1]);
                container.appendChild(h);
                continue;
            }

            // Blockquote
            var bqMatch = line.match(/^>\s?(.*)$/);
            if (bqMatch) {
                closeList();
                var bq = el('blockquote');
                appendInlineMarkdown(bq, bqMatch[1]);
                container.appendChild(bq);
                continue;
            }

            // Unordered list (- or *)
            var ulMatch = line.match(/^[-*•]\s+(.+)$/);
            if (ulMatch) {
                if (listTag !== 'ul') {
                    closeList();
                    listEl = el('ul');
                    listTag = 'ul';
                }
                var li = el('li');
                appendInlineMarkdown(li, ulMatch[1]);
                listEl.appendChild(li);
                continue;
            }

            // Ordered list (1. 2. ...)
            var olMatch = line.match(/^\d+\.\s+(.+)$/);
            if (olMatch) {
                if (listTag !== 'ol') {
                    closeList();
                    listEl = el('ol');
                    listTag = 'ol';
                }
                var oli = el('li');
                appendInlineMarkdown(oli, olMatch[1]);
                listEl.appendChild(oli);
                continue;
            }

            // Regular paragraph
            closeList();
            var p = el('p');
            appendInlineMarkdown(p, line);
            container.appendChild(p);
        }
        closeList();
    }

    function isSafeUrl(url) {
        if (!url || typeof url !== 'string') return false;
        var trimmed = url.trim();
        return trimmed.startsWith('/') || trimmed.startsWith('https://') || trimmed.startsWith('http://');
    }

    // -------------------------------------------------------------------------
    // Build Root Widget DOM
    // -------------------------------------------------------------------------
    var root = el('div');
    root.id = 'pcs-chat-root';

    // Launcher FAB
    var fab = el('button', 'pcs-chat-fab');
    fab.type = 'button';
    fab.setAttribute('aria-expanded', 'false');
    fab.setAttribute('aria-controls', 'pcs-chat-panel');
    fab.setAttribute('aria-label', 'Open Compliance AI Assistant');

    var fabIcon = el('span', 'pcs-chat-fab-icon');
    fabIcon.appendChild(createSvgIcon([
        'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
        'M9 12l2 2 4-4'
    ], 16));
    var fabLabel = el('span', 'pcs-chat-fab-label', 'Compliance AI Assistant');
    var fabDot = el('span', 'pcs-chat-fab-dot');
    fabDot.setAttribute('aria-hidden', 'true');
    fab.appendChild(fabIcon);
    fab.appendChild(fabLabel);
    fab.appendChild(fabDot);

    // Chat Panel (Non-Modal Accessible Dialog)
    var panel = el('section', 'pcs-chat-panel');
    panel.id = 'pcs-chat-panel';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-labelledby', 'pcs-chat-title');
    panel.hidden = true;

    // Header
    var header = el('header', 'pcs-chat-header');
    var brand = el('div', 'pcs-chat-brand');
    var avatar = el('div', 'pcs-chat-avatar');
    avatar.appendChild(createSvgIcon([
        'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
        'M9 12l2 2 4-4'
    ], 18));
    var titleWrap = el('div', 'pcs-chat-title-wrap');
    var titleRow = el('div', 'pcs-chat-title-row');
    var titleEl = el('h2', 'pcs-chat-title', 'Compliance AI Assistant');
    titleEl.id = 'pcs-chat-title';
    var roleBadge = el('span', 'pcs-chat-role-badge', cfg.role || 'USER');
    titleRow.appendChild(titleEl);
    titleRow.appendChild(roleBadge);
    var subtitleEl = el('p', 'pcs-chat-subtitle', 'Your intelligent brand and regulatory compliance assistant.');
    titleWrap.appendChild(titleRow);
    titleWrap.appendChild(subtitleEl);
    brand.appendChild(avatar);
    brand.appendChild(titleWrap);

    var headerActions = el('div', 'pcs-chat-header-actions');
    var newChatBtn = el('button', 'pcs-chat-icon-btn');
    newChatBtn.type = 'button';
    newChatBtn.setAttribute('aria-label', 'Start new chat and clear history');
    newChatBtn.title = 'New Chat';
    newChatBtn.appendChild(createSvgIcon(['M12 5v14', 'M5 12h14'], 15));

    var closeBtn = el('button', 'pcs-chat-icon-btn');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', 'Close Compliance AI Assistant');
    closeBtn.title = 'Close';
    closeBtn.appendChild(createSvgIcon(['M18 6L6 18', 'M6 6l12 12'], 15));

    headerActions.appendChild(newChatBtn);
    headerActions.appendChild(closeBtn);
    header.appendChild(brand);
    header.appendChild(headerActions);
    panel.appendChild(header);

    // Optional Active Page Context Banner
    var contextBar = null;
    if (cfg.context && cfg.context.label) {
        contextBar = el('div', 'pcs-chat-context-bar');
        var ctxLabel = el('span', 'pcs-chat-context-label', 'Context: ' + cfg.context.label);
        var ctxToggle = el('button', 'pcs-chat-context-toggle', 'Use general mode');
        ctxToggle.type = 'button';
        ctxToggle.addEventListener('click', function () {
            state.usePageContext = !state.usePageContext;
            if (state.usePageContext) {
                ctxLabel.textContent = 'Context: ' + cfg.context.label;
                ctxToggle.textContent = 'Use general mode';
            } else {
                ctxLabel.textContent = 'General compliance mode (page context paused)';
                ctxToggle.textContent = 'Restore context';
            }
        });
        contextBar.appendChild(ctxLabel);
        contextBar.appendChild(ctxToggle);
        panel.appendChild(contextBar);
    }

    // Message Log
    var messagesEl = el('div', 'pcs-chat-messages');
    messagesEl.setAttribute('role', 'log');
    messagesEl.setAttribute('aria-live', 'polite');
    messagesEl.setAttribute('aria-relevant', 'additions');
    panel.appendChild(messagesEl);

    // Composer
    var composer = el('div', 'pcs-chat-composer');
    var form = el('form', 'pcs-chat-form');
    var inputLabel = el('label', 'pcs-visually-hidden', 'Ask the Compliance AI Assistant');
    inputLabel.setAttribute('for', 'pcs-chat-input');

    var textarea = el('textarea', 'pcs-chat-input');
    textarea.id = 'pcs-chat-input';
    textarea.rows = 1;
    textarea.maxLength = 1500;
    textarea.placeholder = 'Ask about MAS rules, flagged results, or how to fix...';

    var sendBtn = el('button', 'pcs-chat-send-btn');
    sendBtn.type = 'submit';
    sendBtn.setAttribute('aria-label', 'Send message');
    sendBtn.appendChild(createSvgIcon(['M22 2L11 13', 'M22 2l-7 20-4-9-9-4 20-7z'], 16));

    form.appendChild(inputLabel);
    form.appendChild(textarea);
    form.appendChild(sendBtn);
    composer.appendChild(form);
    composer.appendChild(el('p', 'pcs-chat-disclaimer', 'Advisory assistance only — not legal certification. Final approval remains with the Checker.'));
    panel.appendChild(composer);

    // Native <dialog> for Viewing Cited PDF Sources at Exact Page
    var pdfDialog = el('dialog', 'pcs-chat-pdf-dialog');
    pdfDialog.setAttribute('aria-labelledby', 'pcs-chat-pdf-title');
    var pdfShell = el('div', 'pcs-chat-pdf-shell');
    var pdfHeader = el('div', 'pcs-chat-pdf-header');
    var pdfTitle = el('h3', 'pcs-chat-pdf-title', 'Regulatory Source Document');
    pdfTitle.id = 'pcs-chat-pdf-title';
    var pdfActions = el('div', 'pcs-chat-pdf-actions');
    var pdfOpenExt = el('a', 'pcs-chat-pdf-open-ext', 'Open in New Tab');
    pdfOpenExt.target = '_blank';
    pdfOpenExt.rel = 'noopener noreferrer';
    var pdfCloseBtn = el('button', 'pcs-chat-icon-btn');
    pdfCloseBtn.type = 'button';
    pdfCloseBtn.setAttribute('aria-label', 'Close source viewer');
    pdfCloseBtn.appendChild(createSvgIcon(['M18 6L6 18', 'M6 6l12 12'], 15));
    pdfActions.appendChild(pdfOpenExt);
    pdfActions.appendChild(pdfCloseBtn);
    pdfHeader.appendChild(pdfTitle);
    pdfHeader.appendChild(pdfActions);

    var pdfFrame = el('iframe', 'pcs-chat-pdf-frame');
    pdfFrame.title = 'Compliance Source PDF Viewer';
    pdfShell.appendChild(pdfHeader);
    pdfShell.appendChild(pdfFrame);
    pdfDialog.appendChild(pdfShell);

    pdfCloseBtn.addEventListener('click', function () {
        if (typeof pdfDialog.close === 'function') pdfDialog.close();
        pdfFrame.src = 'about:blank';
    });
    pdfDialog.addEventListener('close', function () {
        pdfFrame.src = 'about:blank';
    });

    root.appendChild(fab);
    root.appendChild(panel);
    root.appendChild(pdfDialog);
    document.body.appendChild(root);

    function openSourcePdf(citation) {
        if (!citation || !isSafeUrl(citation.source_url)) return;
        var title = (citation.filename || citation.title || 'Source Document') + ' — Page ' + (citation.page || 1);
        pdfTitle.textContent = title;
        pdfOpenExt.href = citation.source_url;
        if (typeof pdfDialog.showModal === 'function') {
            pdfFrame.src = citation.source_url;
            pdfDialog.showModal();
        } else {
            window.open(citation.source_url, '_blank', 'noopener,noreferrer');
        }
    }

    // -------------------------------------------------------------------------
    // Rendering Messages, Citations, Asset Refs & Suggested Prompts
    // -------------------------------------------------------------------------
    function scrollToBottom() {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    function appendWelcomeMessage() {
        var wrap = el('div', 'pcs-chat-msg pcs-chat-msg--assistant');
        var bubble = el('div', 'pcs-chat-bubble');
        renderSafeMarkdown(bubble, cfg.welcome);
        wrap.appendChild(bubble);

        var suggestions = Array.isArray(cfg.suggestions) && cfg.suggestions.length
            ? cfg.suggestions
            : ['Explain MAS advertising requirements.', 'Why was my asset flagged?', 'How can I fix this compliance issue?'];

        var chips = el('div', 'pcs-chat-chips');
        suggestions.forEach(function (q) {
            var chip = el('button', 'pcs-chat-chip', q);
            chip.type = 'button';
            chip.addEventListener('click', function () {
                sendMessage(q);
            });
            chips.appendChild(chip);
        });
        wrap.appendChild(chips);
        messagesEl.appendChild(wrap);
        scrollToBottom();
    }

    function appendMessageToUI(role, text, citations, assetRefs, followUps) {
        var isUser = role === 'user';
        var wrap = el('div', 'pcs-chat-msg ' + (isUser ? 'pcs-chat-msg--user' : 'pcs-chat-msg--assistant'));
        var bubble = el('div', 'pcs-chat-bubble');
        if (isUser) {
            bubble.textContent = text;
        } else {
            renderSafeMarkdown(bubble, text);
        }
        wrap.appendChild(bubble);

        // Render clickable citations
        if (!isUser && Array.isArray(citations) && citations.length > 0) {
            var citeBox = el('div', 'pcs-chat-citations');
            citeBox.appendChild(el('div', 'pcs-chat-citations-title', 'Verified Sources'));
            citations.forEach(function (c) {
                var card = el('div', 'pcs-chat-cite-card');
                var meta = el('div', 'pcs-chat-cite-meta');

                var badgeCls = c.category === 'official_regulatory'
                    ? 'pcs-chat-cite-badge pcs-chat-cite-badge--mas'
                    : (c.category === 'campaign_guideline'
                        ? 'pcs-chat-cite-badge pcs-chat-cite-badge--campaign'
                        : 'pcs-chat-cite-badge pcs-chat-cite-badge--brand');
                var badgeText = c.category_label || (c.category === 'official_regulatory' ? 'Official MAS Regulation' : 'Brand Guideline');
                meta.appendChild(el('span', badgeCls, badgeText));

                var sourceLine = 'Source: ' + (c.filename || c.title || 'Document') + ', Page ' + (c.page || 1) + '.';
                meta.appendChild(el('span', 'pcs-chat-cite-name', sourceLine));
                if (c.section) {
                    meta.appendChild(el('span', 'pcs-chat-cite-sec', c.section));
                }
                card.appendChild(meta);

                if (isSafeUrl(c.source_url)) {
                    var btn = el('button', 'pcs-chat-view-src-btn', 'View Source');
                    btn.type = 'button';
                    btn.setAttribute('aria-label', 'View source ' + sourceLine);
                    btn.addEventListener('click', function () {
                        openSourcePdf(c);
                    });
                    card.appendChild(btn);
                }
                citeBox.appendChild(card);
            });
            wrap.appendChild(citeBox);
        }

        // Render authorized asset references
        if (!isUser && Array.isArray(assetRefs) && assetRefs.length > 0) {
            var refBox = el('div', 'pcs-chat-asset-refs');
            assetRefs.forEach(function (ref) {
                var href = isSafeUrl(ref.scoring_url) ? ref.scoring_url : (isSafeUrl(ref.detail_url) ? ref.detail_url : '');
                if (!href) return;
                var a = el('a', 'pcs-chat-asset-link', 'Open ' + (ref.asset_name || 'Asset') + ' (' + (ref.version_label || 'V1') + ')');
                a.href = href;
                refBox.appendChild(a);
            });
            if (refBox.childNodes.length > 0) {
                wrap.appendChild(refBox);
            }
        }

        // Render follow-up chips
        if (!isUser && Array.isArray(followUps) && followUps.length > 0) {
            var chips = el('div', 'pcs-chat-chips');
            followUps.forEach(function (q) {
                var chip = el('button', 'pcs-chat-chip', q);
                chip.type = 'button';
                chip.addEventListener('click', function () {
                    sendMessage(q);
                });
                chips.appendChild(chip);
            });
            wrap.appendChild(chips);
        }

        messagesEl.appendChild(wrap);
        scrollToBottom();
    }

    function showTypingIndicator() {
        var wrap = el('div', 'pcs-chat-msg pcs-chat-msg--assistant');
        wrap.id = 'pcs-chat-typing-row';
        var dots = el('div', 'pcs-chat-typing');
        dots.setAttribute('role', 'status');
        dots.setAttribute('aria-label', 'Compliance AI Assistant is analyzing');
        dots.appendChild(el('span'));
        dots.appendChild(el('span'));
        dots.appendChild(el('span'));
        wrap.appendChild(dots);
        messagesEl.appendChild(wrap);
        scrollToBottom();
    }

    function removeTypingIndicator() {
        var t = document.getElementById('pcs-chat-typing-row');
        if (t && t.parentNode) t.parentNode.removeChild(t);
    }

    function appendErrorNotice(msg) {
        var box = el('div', 'pcs-chat-error', msg);
        box.setAttribute('role', 'alert');
        messagesEl.appendChild(box);
        scrollToBottom();
    }

    // -------------------------------------------------------------------------
    // REST API Calls
    // -------------------------------------------------------------------------
    function apiFetch(path, options) {
        var opts = options || {};
        opts.credentials = 'same-origin';
        opts.headers = Object.assign({
            'Content-Type': 'application/json',
            'X-WP-Nonce': cfg.nonce || ''
        }, opts.headers || {});
        return fetch(cfg.restBase + path, opts).then(function (res) {
            return res.json().catch(function () { return { success: false, message: 'Unexpected server response.' }; }).then(function (data) {
                return { status: res.status, ok: res.ok, data: data };
            });
        });
    }

    function loadHistoryIfNeeded() {
        if (state.historyLoaded) return;
        state.historyLoaded = true;
        messagesEl.textContent = '';

        apiFetch('/history', { method: 'GET' })
            .then(function (res) {
                var hist = (res.ok && res.data && Array.isArray(res.data.history)) ? res.data.history : [];
                if (hist.length === 0) {
                    appendWelcomeMessage();
                    return;
                }
                appendWelcomeMessage();
                hist.forEach(function (item) {
                    appendMessageToUI(item.role, item.content, item.citations || [], item.asset_references || [], []);
                });
            })
            .catch(function () {
                appendWelcomeMessage();
            });
    }

    function clearHistoryAndStartNew() {
        if (state.loading) return;
        apiFetch('/history', { method: 'DELETE' })
            .finally(function () {
                messagesEl.textContent = '';
                appendWelcomeMessage();
                textarea.focus();
            });
    }

    function sendMessage(rawText) {
        var text = String(rawText || '').trim();
        if (!text || state.loading) return;

        state.loading = true;
        sendBtn.disabled = true;
        textarea.value = '';
        textarea.style.height = 'auto';

        appendMessageToUI('user', text);
        showTypingIndicator();

        var body = { message: text };
        if (state.usePageContext && cfg.context) {
            if (cfg.context.campaign_id) body.campaign_id = cfg.context.campaign_id;
            if (cfg.context.asset_id) body.asset_id = cfg.context.asset_id;
            if (cfg.context.version_id) body.version_id = cfg.context.version_id;
        }

        apiFetch('/message', {
            method: 'POST',
            body: JSON.stringify(body)
        })
            .then(function (res) {
                removeTypingIndicator();
                if (!res.ok || !res.data || !res.data.success) {
                    var errMsg = (res.data && res.data.message) ? res.data.message : 'Unable to reach Compliance AI Assistant right now. Please try again.';
                    appendErrorNotice(errMsg);
                    return;
                }
                appendMessageToUI(
                    'assistant',
                    res.data.reply,
                    res.data.citations || [],
                    res.data.asset_references || [],
                    res.data.follow_ups || []
                );
            })
            .catch(function () {
                removeTypingIndicator();
                appendErrorNotice('Network error while contacting the Compliance AI Assistant. Please try again.');
            })
            .finally(function () {
                state.loading = false;
                sendBtn.disabled = false;
                textarea.focus();
            });
    }

    // -------------------------------------------------------------------------
    // Panel Open/Close & Keyboard/IME Accessibility
    // -------------------------------------------------------------------------
    function openPanel() {
        state.open = true;
        panel.hidden = false;
        fab.setAttribute('aria-expanded', 'true');
        loadHistoryIfNeeded();
        textarea.focus();
    }

    function closePanel() {
        state.open = false;
        panel.hidden = true;
        fab.setAttribute('aria-expanded', 'false');
        fab.focus();
    }

    fab.addEventListener('click', function () {
        if (state.open) closePanel();
        else openPanel();
    });

    closeBtn.addEventListener('click', closePanel);
    newChatBtn.addEventListener('click', clearHistoryAndStartNew);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && state.open && !pdfDialog.open) {
            closePanel();
        }
    });

    // Auto-resize textarea
    textarea.addEventListener('input', function () {
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(112, textarea.scrollHeight) + 'px';
    });

    // IME-safe Enter-to-submit (handles Safari keyCode 229 & isComposing)
    textarea.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            if (event.isComposing || event.keyCode === 229) {
                return;
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                sendMessage(textarea.value);
            }
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        sendMessage(textarea.value);
    });
})();
