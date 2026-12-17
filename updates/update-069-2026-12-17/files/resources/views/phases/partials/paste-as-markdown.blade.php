{{--
    Paste into a textarea[data-paste-markdown] keeps the formatting of a rendered page (e.g. a Claude chat):
    the clipboard's HTML is turned into markdown (headings, bold/italic, bullets, numbered lists, tables, code)
    instead of the browser's plain text, which drops all of it. Text copied from a plain source pastes as usual.
--}}
<script>
(function () {
    const BLOCK = new Set(['P', 'DIV', 'SECTION', 'ARTICLE', 'HEADER', 'FOOTER', 'MAIN', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6',
        'UL', 'OL', 'LI', 'PRE', 'TABLE', 'BLOCKQUOTE', 'HR', 'DL', 'DT', 'DD', 'FIGURE']);

    // inline content of a node, one line
    function inline(node) {
        let out = '';
        node.childNodes.forEach(child => {
            if (child.nodeType === Node.TEXT_NODE) {
                out += child.textContent.replace(/\s+/g, ' ');
                return;
            }
            if (child.nodeType !== Node.ELEMENT_NODE) return;
            const tag = child.tagName;
            const inner = () => inline(child);
            if (tag === 'BR') out += '  \n';
            else if (tag === 'STRONG' || tag === 'B') out += wrap(inner(), '**');
            else if (tag === 'EM' || tag === 'I') out += wrap(inner(), '*');
            else if (tag === 'DEL' || tag === 'S') out += wrap(inner(), '~~');
            else if (tag === 'CODE') out += code(child.textContent);
            else if (tag === 'A') {
                const text = inner().trim();
                const href = child.getAttribute('href') || '';
                out += href && /^https?:/i.test(href) && text !== href ? `[${text}](${href})` : text;
            } else if (tag === 'BUTTON' || tag === 'SVG' || tag === 'svg' || tag === 'STYLE' || tag === 'SCRIPT') {
                // copy buttons and icons of the chat UI
            } else if (BLOCK.has(tag)) out += ' ' + blocks(child).trim() + ' ';
            else out += inner();
        });
        return out;
    }

    function wrap(text, mark) {
        const t = text.trim();
        if (!t) return text;
        const lead = text.match(/^\s*/)[0], trail = text.match(/\s*$/)[0];
        return lead + mark + t + mark + trail;
    }

    function code(text) {
        const ticks = text.includes('`') ? '`` ' : '`';
        return ticks + text + (ticks === '`` ' ? ' ``' : '`');
    }

    function list(node, depth) {
        const ordered = node.tagName === 'OL';
        let n = parseInt(node.getAttribute('start') || '1', 10);
        const lines = [];
        Array.from(node.children).filter(li => li.tagName === 'LI').forEach(li => {
            const marker = ordered ? `${n++}. ` : '- ';
            const pad = '   '.repeat(depth);
            let text = '';
            const nested = [];
            li.childNodes.forEach(child => {
                if (child.nodeType === Node.ELEMENT_NODE && (child.tagName === 'UL' || child.tagName === 'OL')) {
                    nested.push(list(child, depth + 1));
                } else if (child.nodeType === Node.ELEMENT_NODE && child.tagName === 'P') {
                    text += ' ' + inline(child);
                } else {
                    const holder = document.createElement('span');
                    holder.appendChild(child.cloneNode(true));
                    text += inline(holder);
                }
            });
            lines.push(pad + marker + text.replace(/\s+/g, ' ').trim());
            nested.forEach(block => lines.push(block));
        });
        return lines.join('\n');
    }

    function table(node) {
        const rows = Array.from(node.querySelectorAll('tr')).map(tr =>
            Array.from(tr.children).map(cell => inline(cell).replace(/\s+/g, ' ').trim().replace(/\|/g, '\\|')));
        if (!rows.length) return '';
        const width = Math.max(...rows.map(r => r.length));
        const line = r => '| ' + Array.from({ length: width }, (_, i) => r[i] || '').join(' | ') + ' |';
        return [line(rows[0]), '|' + ' --- |'.repeat(width), ...rows.slice(1).map(line)].join('\n');
    }

    // block-level content of a node, blocks separated by blank lines
    function blocks(node) {
        const out = [];
        let run = '';
        const flushRun = () => { if (run.trim()) out.push(run.trim()); run = ''; };

        node.childNodes.forEach(child => {
            if (child.nodeType === Node.TEXT_NODE) { run += child.textContent.replace(/\s+/g, ' '); return; }
            if (child.nodeType !== Node.ELEMENT_NODE) return;
            const tag = child.tagName;
            if (!BLOCK.has(tag)) {
                const holder = document.createElement('span');
                holder.appendChild(child.cloneNode(true));
                run += inline(holder);
                return;
            }
            flushRun();
            const h = tag.match(/^H([1-6])$/);
            if (h) out.push('#'.repeat(+h[1]) + ' ' + inline(child).replace(/\s+/g, ' ').trim());
            else if (tag === 'P') out.push(inline(child).trim());
            else if (tag === 'UL' || tag === 'OL') out.push(list(child, 0));
            else if (tag === 'TABLE') out.push(table(child));
            else if (tag === 'HR') out.push('---');
            else if (tag === 'PRE') {
                const codeEl = child.querySelector('code');
                const lang = ((codeEl && codeEl.className) || '').match(/language-([\w+-]+)/);
                out.push('```' + (lang ? lang[1] : '') + '\n' + (codeEl || child).textContent.replace(/\n$/, '') + '\n```');
            } else if (tag === 'BLOCKQUOTE') out.push(blocks(child).split('\n').map(l => '> ' + l).join('\n'));
            else out.push(blocks(child));
        });
        flushRun();
        return out.filter(b => b.trim() !== '').join('\n\n');
    }

    function htmlToMarkdown(html) {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        return blocks(doc.body).replace(/\n{3,}/g, '\n\n').trim();
    }

    document.querySelectorAll('textarea[data-paste-markdown]').forEach(box => {
        box.addEventListener('paste', event => {
            const html = event.clipboardData && event.clipboardData.getData('text/html');
            // only rich pastes with real structure; plain text and single words paste as the browser does
            if (!html || !/<(h[1-6]|ul|ol|li|table|strong|b|em|pre|code|p)[\s>]/i.test(html)) return;
            const md = htmlToMarkdown(html);
            if (!md) return;
            event.preventDefault();
            box.setRangeText(md, box.selectionStart, box.selectionEnd, 'end');
            box.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    window.htmlToMarkdown = htmlToMarkdown;   // for checking a conversion from the browser console
})();
</script>
