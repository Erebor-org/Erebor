// Nœud Code n8n (« Run Once for All Items ») : construit le message Discord du récap recrutement
// à partir de la ligne renvoyée par recap-recrutement.sql.
const SITE = 'https://erebor-dofus.fr';
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return { y, m, d }; };
const dayNum = (d) => (d === 1 ? '1er' : String(d));
const range = (a, b) => {
  const s = parse(a), e = parse(b);
  const from = s.m === e.m ? dayNum(s.d) : `${dayNum(s.d)} ${MONTHS[s.m - 1]}`;
  return `du ${from} au ${dayNum(e.d)} ${MONTHS[e.m - 1]}`;
};
const duration = (days) => {
  if (days < 31) return `${days} jour${days > 1 ? 's' : ''}`;
  if (days < 365) return `${Math.floor(days / 30)} mois`;
  const years = Math.floor(days / 365), rest = Math.floor((days - years * 365) / 30);
  return `${years} an${years > 1 ? 's' : ''}${rest > 0 ? ` et ${rest} mois` : ''}`;
};
const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
// Liste coupée proprement (« … et 4 autres ») : Discord refuse un champ de plus de 1024 caractères.
const lines = (items, max, maxLength = 1024) => {
  let shown = items.slice(0, max), more = items.length - shown.length;
  const suffix = (n) => (n > 0 ? `\n… et ${n} autre${n > 1 ? 's' : ''}` : '');
  while (shown.length && (shown.join('\n') + suffix(more)).length > maxLength) { shown.pop(); more++; }
  return shown.join('\n') + suffix(more);
};

const r = $input.first().json;
// Rien à envoyer (requête sans résultat) : on s'arrête sans message.
if (!r || !r.week_start) return [];
const usual = Math.round(r.usual);
const trend = r.recruits > r.usual ? "📈 Plus que d'habitude." : r.recruits < r.usual ? "📉 Moins que d'habitude." : "Comme d'habitude.";
const description =
  `**${plural(r.recruits, 'recrue')}** (${r.previous === 0 ? 'aucune' : r.previous} la semaine d'avant, ` +
  `${usual === 0 ? 'presque aucune' : `environ ${usual} par semaine`} d'habitude). ${trend}\n` +
  `**${plural(r.departures, 'départ')}** · bilan de la semaine : **${r.net > 0 ? '+' : ''}${r.net}**`;

const fields = [{
  name: `Les recrues de la semaine · ${r.recruits}`,
  value: r.recruits_list.length
    ? lines(r.recruits_list.map((x) => `• **${x.pseudo}** (${x.class})${x.recruiter ? ` · par ${x.recruiter}` : ''}${x.stillHere ? '' : ' · déjà parti'}`), 15)
    : 'Aucune recrue cette semaine.',
  inline: false,
}];
if (r.by_recruiter.length) {
  fields.push({ name: 'Par recruteur', value: r.by_recruiter.map((b) => `${b.name} : ${b.count}`).join(' · '), inline: false });
}
if (r.top.length) {
  const medals = ['🥇', '🥈', '🥉'];
  fields.push({
    name: '🏆 Meilleurs recruteurs (12 derniers mois)',
    value: r.top.map((t, i) => `${medals[i]} **${t.pseudo}** · ${t.stayed} recrue${t.stayed > 1 ? 's' : ''} restée${t.stayed > 1 ? 's' : ''} plus de 2 mois`).join('\n'),
    inline: false,
  });
}
fields.push({
  name: `👀 Recrues à surveiller · ${r.watchlist.length}`,
  value: r.watchlist.length
    ? lines(r.watchlist.map((w) => {
        const facts = [
          w.warnings > 0 ? `${w.warnings} avertissement${w.warnings > 1 ? 's' : ''}` : null,
          w.ghostVotes > 0 ? `${w.ghostVotes} signalement${w.ghostVotes > 1 ? 's' : ''} (veille)` : null,
        ].filter(Boolean).join(', ');
        return `• **${w.pseudo}** · arrivé il y a ${duration(w.days)} · ${facts}${w.recruiter ? ` · recruté par ${w.recruiter}` : ''}`;
      }), 10)
    : "Aucune recrue du dernier mois n'a d'avertissement ni de signalement. 👍",
  inline: false,
});

return [{
  json: {
    embeds: [{
      title: `📊 Recrutement · semaine ${range(r.week_start, r.week_end)}`,
      url: `${SITE}/recrutement`,
      description,
      color: r.net >= 0 ? 13421619 : 15158332,
      fields,
      footer: { text: 'Bilan hebdomadaire · Système Erebor' },
      timestamp: new Date().toISOString(),
    }],
  },
}];
