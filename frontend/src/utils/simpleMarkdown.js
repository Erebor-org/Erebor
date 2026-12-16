// Le Markdown simple des descriptions d'événements (spec 12, § 8) : paragraphes, listes à puces,
// **gras**, *italique* (ou _italique_) et liens [texte](https://…). Aucun HTML : le texte est
// découpé en nœuds que SimpleMarkdown.vue rend avec des éléments Vue (jamais v-html).
//
// Nœuds de bloc : { t: 'p', lines: [inline[]] } · { t: 'ul', items: [inline[]] }
// Nœuds en ligne : { t: 'text', v } · { t: 'b', c } · { t: 'i', c } · { t: 'a', href, c }

const PATTERNS = [
  { t: 'a', re: /\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/ },
  { t: 'b', re: /\*\*([^*\n]+?)\*\*/ },
  { t: 'i', re: /\*([^*\n]+?)\*/ },
  { t: 'i', re: /(?<![\w])_([^_\n]+?)_(?![\w])/ },
];

/** Les nœuds en ligne d'un texte. */
export function parseInline(text) {
  const out = [];
  let rest = String(text ?? '');
  while (rest) {
    let best = null;
    for (const p of PATTERNS) {
      const m = p.re.exec(rest);
      if (m && (best === null || m.index < best.m.index)) best = { p, m };
    }
    if (!best) {
      out.push({ t: 'text', v: rest });
      break;
    }
    if (best.m.index > 0) out.push({ t: 'text', v: rest.slice(0, best.m.index) });
    const inner = parseInline(best.m[1]);
    out.push(best.p.t === 'a' ? { t: 'a', href: best.m[2], c: inner } : { t: best.p.t, c: inner });
    rest = rest.slice(best.m.index + best.m[0].length);
  }
  return out;
}

const BULLET = /^\s*[-*•]\s+/;

/** Les blocs d'un texte : paragraphes (lignes gardées) et listes. */
export function parseMarkdown(text) {
  const blocks = [];
  const lines = String(text ?? '').replace(/\r\n?/g, '\n').split('\n');
  let para = null;
  let list = null;
  const flush = () => {
    if (para) blocks.push({ t: 'p', lines: para.map(parseInline) });
    if (list) blocks.push({ t: 'ul', items: list.map(parseInline) });
    para = null;
    list = null;
  };
  for (const line of lines) {
    if (!line.trim()) {
      flush();
    } else if (BULLET.test(line)) {
      if (para) flush();
      (list ??= []).push(line.replace(BULLET, ''));
    } else {
      if (list) flush();
      (para ??= []).push(line.trim());
    }
  }
  flush();
  return blocks;
}
