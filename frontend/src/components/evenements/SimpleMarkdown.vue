<script>
// Rend le Markdown simple d'une description (utils/simpleMarkdown.js) avec des éléments Vue :
// jamais de v-html. Les liens s'ouvrent dans un nouvel onglet, sans référent.
import { h } from 'vue';
import { parseMarkdown } from '@/utils/simpleMarkdown';

function inline(nodes) {
  return nodes.map((n) => {
    if (n.t === 'text') return n.v;
    if (n.t === 'b') return h('strong', inline(n.c));
    if (n.t === 'i') return h('em', inline(n.c));
    return h('a', { href: n.href, target: '_blank', rel: 'noopener noreferrer nofollow' }, inline(n.c));
  });
}

export default {
  name: 'SimpleMarkdown',
  props: { text: { type: String, default: '' } },
  setup(props) {
    return () => h('div', { class: 'smd' }, parseMarkdown(props.text).map((b) => (b.t === 'ul'
      ? h('ul', b.items.map((item) => h('li', inline(item))))
      : h('p', b.lines.flatMap((line, i) => (i ? [h('br'), ...inline(line)] : inline(line)))))));
  },
};
</script>

<style scoped>
.smd { display: flex; flex-direction: column; gap: 10px; line-height: 1.6; color: var(--er-text); }
.smd :deep(p), .smd :deep(ul) { margin: 0; }
.smd :deep(ul) { padding-left: 20px; list-style: disc; }
.smd :deep(li) { margin: 2px 0; }
.smd :deep(li::marker) { color: var(--er-gold); }
.smd :deep(strong) { color: var(--er-gold-pale); }
.smd :deep(a) { color: var(--er-gold-light); text-decoration: underline; text-underline-offset: 2px; }
</style>
