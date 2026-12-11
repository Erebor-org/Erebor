import { journeySteps } from '@/utils/helpVocabulary';

// Le texte de la carte « Complète ton profil » de l'accueil (maquette L4), qui suit
// l'avancement du parcours : pas commencé, obligatoires en cours, puis facultatives.

const WHAT = { characters: 'tes personnages', jobs: 'tes métiers', contact: 'ton contact', dungeons: 'tes donjons', interests: 'tes envies', help: 'ton entraide' };
const DONE = { characters: 'Tes personnages sont enregistrés.', jobs: 'Tes métiers sont enregistrés.', contact: 'Ton contact est enregistré.' };
const OPTIONAL = {
  dungeons: { text: 'Ajoute les donjons que tu passes ou fais passer : c\'est ce que les plus jeunes chercheront en premier.', action: 'Ajouter mes donjons' },
  interests: { text: 'Dis à la guilde ce que tu aimes faire et quel rôle tu tiens en groupe.', action: 'Ajouter mes envies' },
  help: { text: 'Dis pour quoi tu peux aider et ce que tu cherches : la guilde saura vers qui se tourner.', action: 'Remplir l\'entraide' },
};
const NUMBERS = { 2: 'deux', 3: 'trois' };
const word = (n) => NUMBERS[n] ?? String(n);
const capital = (text) => text.charAt(0).toUpperCase() + text.slice(1);
const journey = (step) => (step ? { path: '/profil/parcours', query: { etape: step.slug } } : '/profil/parcours');

/** {badge, title, text, action, to} pour l'état du parcours donné (GET /user/profile). */
export function journeyCardContent(onboarding) {
  const all = journeySteps(onboarding);
  const required = all.filter((s) => s.required);
  const missing = required.filter((s) => !s.done);

  if (!all.some((s) => s.done)) {
    const list = required.map((s) => WHAT[s.key]).join(', ');
    const n = required.length;
    return {
      badge: 'Nouveau',
      title: 'Complète ton profil d\'entraide',
      text: n > 1
        ? `${capital(word(n))} étapes, ${word(n)} minutes : ${list}. La guilde saura qui peut aider qui.`
        : `Une étape, une minute : ${list}. La guilde saura qui peut aider qui.`,
      action: 'Commencer',
      to: journey(null),
    };
  }
  if (missing.length) {
    const doneRequired = required.filter((s) => s.done);
    const done = doneRequired.length ? DONE[doneRequired[doneRequired.length - 1].key] : '';
    return {
      badge: 'À reprendre',
      title: missing.length > 1 ? `Plus que ${word(missing.length)} étapes` : 'Plus qu\'une étape',
      text: `${done ? `${done} ` : ''}Prochaine étape : ${WHAT[missing[0].key]}.`,
      action: 'Continuer le parcours',
      to: journey(missing[0]),
    };
  }
  const next = all.find((s) => !s.done);
  const optional = OPTIONAL[next?.key] ?? { text: 'Il te reste quelques détails.', action: 'Continuer le parcours' };
  return {
    badge: 'Pour aller plus loin',
    title: 'Ton profil est prêt ✓',
    text: optional.text,
    action: optional.action,
    to: journey(next),
  };
}
