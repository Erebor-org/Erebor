// Nœud Code n8n (« Run Once for All Items ») : construit le message Discord du rappel fantômes
// à partir de la ligne renvoyée par rappel-fantomes.sql.
const SITE = 'https://erebor-dofus.fr';
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return { y, m, d }; };
const day = (s) => { const { m, d } = parse(s); return `${d === 1 ? '1er' : d} ${MONTHS[m - 1]}`; };
const lines = (items, max, maxLength = 1024) => {
  let shown = items.slice(0, max), more = items.length - shown.length;
  const suffix = (n) => (n > 0 ? `\n… et ${n} autre${n > 1 ? 's' : ''}` : '');
  while (shown.length && (shown.join('\n') + suffix(more)).length > maxLength) { shown.pop(); more++; }
  return shown.join('\n') + suffix(more);
};

const r = $input.first().json;
// Rien à envoyer (pas le bon jour, personne de signalé ou tout le monde a répondu) : on s'arrête sans message.
if (!r || !r.closes_on) return [];
const t = r.threshold;

const fields = [{
  name: `Signalés ce mois-ci · ${r.nominees.length}`,
  value: lines(r.nominees.map((n) => {
    const progress = n.reached
      ? `✅ retenu (${n.retained} sur ${t})`
      : `${n.retained} signalement${n.retained > 1 ? 's' : ''} sur ${t}`;
    const missing = n.missing > 0 ? ` · ${n.missing} avis manquant${n.missing > 1 ? 's' : ''}` : '';
    return `• **${n.pseudo}** · ${progress}${missing}`;
  }), 20),
  inline: false,
}, {
  name: "Leads qui n'ont pas encore donné leur avis",
  value: lines(r.waiting.map((w) => `${w.name} (${w.count} membre${w.count > 1 ? 's' : ''})`), 25),
  inline: false,
}, {
  name: 'Donner son avis',
  value: `[Ouvrir la page Fantômes](${SITE}/fantomes)`,
  inline: false,
}];

return [{
  json: {
    embeds: [{
      title: r.days_left <= 1 ? '⏳ Dernier jour pour les membres fantômes' : `⏳ Plus que ${r.days_left} jours pour les membres fantômes`,
      url: `${SITE}/fantomes`,
      description:
        `La manche de ${MONTHS[parse(r.opened_on).m - 1]} se termine le **${day(r.closes_on)}**. ` +
        `Il faut **${t} signalement${t > 1 ? 's' : ''}** pour être retenu comme inactif.\n` +
        "Signalez, répondez dans la discussion ou indiquez l'avoir vu actif.",
      color: 13421619,
      fields,
      footer: { text: 'Membres fantômes · Système Erebor' },
      timestamp: new Date().toISOString(),
    }],
  },
}];
