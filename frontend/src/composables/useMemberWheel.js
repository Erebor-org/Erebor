// L'état de la roue des membres (spec 11, § 4.2 à 4.4), sans rien d'affichage : les cochés, les
// éliminés (dans l'ordre de sortie), le mode, le tirage en cours, le gagnant et la ligne d'état.
//
// Le tirage est fait ici, avant l'animation (pickIndex : crypto et rejet contre le biais) ; la
// roue ne fait que montrer l'arrivée. Pendant un tirage, rien ne bouge (sélection, mode, rangs).
import { computed, reactive, ref } from 'vue';
import { pickIndex } from '@/utils/wheelMath';
import { MODE_DIRECT, MODE_ELIMINATION, MODES, memberSegment } from '@/utils/wheelMembers';

/** Le temps où la part tirée reste en or avant de quitter la roue (élimination). */
export const LEAVE_MS = 1100;

export function useMemberWheel({ rng, persist = () => {}, timers = globalThis } = {}) {
  const members = ref([]);
  const ranks = ref([]);
  const selected = reactive(new Set());
  const eliminated = ref([]);
  const mode = ref(MODE_ELIMINATION);
  /** idle | spinning | leaving */
  const phase = ref('idle');
  const pickedId = ref(null);
  /** { id, kind: 'last' | 'direct' } */
  const winner = ref(null);
  const spinRequest = ref(null);
  let spinCount = 0;
  let leaveTimer = null;

  const byId = computed(() => new Map(members.value.map((m) => [m.characterId, m])));
  const outSet = computed(() => new Set(eliminated.value));
  const spinning = computed(() => phase.value !== 'idle');
  /** Les parts : les cochés non éliminés, dans l'ordre de la liste. */
  const inPlay = computed(() => members.value.filter((m) => selected.has(m.characterId) && !outSet.value.has(m.characterId)));
  const segments = computed(() => inPlay.value.map(memberSegment));
  const canSpin = computed(() => !spinning.value && inPlay.value.length >= 2);
  /** La part tirée passe en or à l'arrêt de la roue, jamais pendant qu'elle tourne (ce serait dévoiler le tirage). */
  const highlight = computed(() => (pickedId.value == null || phase.value === 'spinning' ? -1 : inPlay.value.findIndex((m) => m.characterId === pickedId.value)));
  const winnerMember = computed(() => (winner.value ? byId.value.get(winner.value.id) ?? null : null));
  const eliminatedMembers = computed(() => eliminated.value.map((id) => byId.value.get(id)).filter(Boolean));

  const status = computed(() => {
    const picked = pickedId.value != null ? byId.value.get(pickedId.value) : null;
    if (phase.value === 'spinning') return 'La roue tourne…';
    if (phase.value === 'leaving' && picked) return `${picked.pseudo} quitte la roue…`;
    if (winnerMember.value) {
      return winner.value.kind === 'last' ? `Dernier debout : ${winnerMember.value.pseudo}` : `Tiré au sort : ${winnerMember.value.pseudo}`;
    }
    const n = inPlay.value.length;
    if (n < 2) return 'Coche au moins 2 membres pour lancer la roue.';
    const e = eliminated.value.length;
    return e ? `${n} en lice · ${e} éliminé${e > 1 ? 's' : ''}` : `${n} en lice`;
  });

  function save() {
    persist({ selected: [...selected], eliminated: [...eliminated.value], mode: mode.value });
  }

  /** Les données du serveur, et l'état gardé sur l'appareil (déjà nettoyé). */
  function load(data, saved = null) {
    members.value = data?.members ?? [];
    ranks.value = [...(data?.ranks ?? [])].sort((a, b) => a.id - b.id);
    selected.clear();
    for (const id of saved?.selected ?? []) selected.add(id);
    eliminated.value = [...(saved?.eliminated ?? [])];
    mode.value = MODES.includes(saved?.mode) ? saved.mode : MODE_ELIMINATION;
    winner.value = null;
    pickedId.value = null;
  }

  /** Un changement de sélection efface le gagnant et l'or de la dernière part tirée. */
  function selectionChanged() {
    winner.value = null;
    pickedId.value = null;
    save();
  }

  function setSelected(ids, on) {
    if (spinning.value) return;
    let changed = false;
    for (const id of ids) {
      if (outSet.value.has(id)) continue;
      if (on && !selected.has(id)) { selected.add(id); changed = true; }
      if (!on && selected.has(id)) { selected.delete(id); changed = true; }
    }
    if (changed) selectionChanged();
  }

  const toggle = (id) => setSelected([id], !selected.has(id));
  const checkAll = () => setSelected(members.value.map((m) => m.characterId), true);
  const uncheckAll = () => setSelected(members.value.map((m) => m.characterId), false);

  /** Les membres d'un rang (enregistré) qui ne sont pas éliminés. */
  const rankIds = (rankId) => members.value.filter((m) => m.rank?.id === rankId && !outSet.value.has(m.characterId)).map((m) => m.characterId);
  /** La puce reste pressée tant que tous ses membres en lice sont cochés. */
  const rankOn = (rankId) => {
    const ids = rankIds(rankId);
    return ids.length > 0 && ids.every((id) => selected.has(id));
  };
  const toggleRank = (rankId) => setSelected(rankIds(rankId), !rankOn(rankId));
  const rankCount = (rankId) => members.value.filter((m) => m.rank?.id === rankId).length;

  function setMode(next) {
    if (spinning.value || !MODES.includes(next) || next === mode.value) return;
    mode.value = next;
    winner.value = null;
    pickedId.value = null;
    save();
  }

  /** Lance un tirage. Rend l'index tiré, ou -1 si on ne peut pas lancer. */
  function spin() {
    if (!canSpin.value) return -1;
    const k = pickIndex(inPlay.value.length, rng);
    pickedId.value = inPlay.value[k].characterId;
    winner.value = null;
    phase.value = 'spinning';
    spinRequest.value = { id: ++spinCount, index: k };
    return k;
  }

  /** La roue est arrivée (l'index qu'elle montre est celui du tirage : on garde pickedId). */
  function onDone() {
    if (phase.value !== 'spinning' || pickedId.value == null) return;
    if (mode.value === MODE_DIRECT) {
      winner.value = { id: pickedId.value, kind: 'direct' };
      phase.value = 'idle';
      return;
    }
    phase.value = 'leaving';
    leaveTimer = timers.setTimeout(leave, LEAVE_MS);
  }

  function leave() {
    leaveTimer = null;
    if (phase.value !== 'leaving') return;
    eliminated.value = [...eliminated.value, pickedId.value];
    pickedId.value = null;
    phase.value = 'idle';
    if (inPlay.value.length === 1) winner.value = { id: inPlay.value[0].characterId, kind: 'last' };
    save();
  }

  function undo() {
    if (spinning.value || !eliminated.value.length) return;
    eliminated.value = eliminated.value.slice(0, -1);
    winner.value = null;
    pickedId.value = null;
    save();
  }

  /** Vide les éliminations et le gagnant, et garde la sélection. */
  function resetAll() {
    if (spinning.value) return;
    eliminated.value = [];
    winner.value = null;
    pickedId.value = null;
    save();
  }

  function dispose() {
    if (leaveTimer) timers.clearTimeout(leaveTimer);
    leaveTimer = null;
  }

  return {
    members, ranks, selected, eliminated, mode, phase, pickedId, winner, spinRequest,
    spinning, inPlay, segments, canSpin, highlight, winnerMember, eliminatedMembers, status, outSet,
    load, toggle, setSelected, checkAll, uncheckAll, toggleRank, rankOn, rankCount, setMode,
    spin, onDone, undo, resetAll, dispose,
  };
}
