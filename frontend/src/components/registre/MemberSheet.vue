<template>
  <Teleport to="body">
    <div v-if="member" class="sh-overlay" @mousedown.self="$emit('close')">
      <article
        ref="dialog"
        class="sh"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        tabindex="-1"
        @keydown="onKeydown"
      >
        <span class="sh-ribbon" aria-hidden="true" />
        <div class="sh-left">
          <div class="sh-stage" :class="{ 'sh-stage--fallback': !figure }">
            <span class="sh-halo" aria-hidden="true" />
            <span class="sh-sparks" aria-hidden="true"><i v-for="n in 6" :key="n" /></span>
            <img
              :key="member.id"
              :src="figure || FALLBACK_FIGURE"
              alt=""
              class="sh-fig"
              :style="{ objectPosition: member.id % 2 ? '100% 0' : '0 0' }"
            />
            <span class="sh-plinth" aria-hidden="true" />
          </div>
          <p class="sh-class-name">{{ member.classLabel }}</p>
        </div>

        <div class="sh-right">
          <header class="sh-top">
            <p class="sh-kicker">Registre d'Erebor · fiche n° {{ String(member.id).padStart(3, '0') }}</p>
            <button ref="closeBtn" type="button" class="sh-close" aria-label="Fermer la fiche" @click="$emit('close')">×</button>
          </header>

          <div class="sh-id">
            <img :src="member.icon" alt="" width="104" height="104" class="sh-portrait" />
            <div class="sh-id-text">
              <form v-if="renaming" class="sh-rename" @submit.prevent="saveRename">
                <label class="sr-only" for="sh-rename-input">Nouveau pseudo de {{ member.pseudo }}</label>
                <input id="sh-rename-input" ref="renameInput" v-model="renameValue" class="sh-input" maxlength="255" autocomplete="off" />
                <button type="submit" class="sh-btn sh-btn--ink" :disabled="!!renameError || busy">Valider</button>
                <button type="button" class="sh-btn" @click="renaming = false">Annuler</button>
                <p v-if="renameError" class="sh-error" role="alert">{{ renameError }}</p>
              </form>
              <h2 v-else :id="titleId" class="sh-pseudo">{{ member.pseudo }}</h2>
              <p class="sh-sub">
                {{ member.classLabel }}<template v-if="member.rank"> · <strong>{{ member.rank.name }}</strong></template>
              </p>
              <p v-if="member.isArchived" class="sh-badge">Archivé</p>
              <p v-else-if="member.title" class="sh-badge">{{ member.title }}</p>
              <p v-if="canManage && !member.isArchived && !renaming" class="sh-edit-links">
                <button type="button" class="sh-link" @click="startRename">Renommer</button>
                <button type="button" class="sh-link" :aria-expanded="classing ? 'true' : 'false'" @click="classing = !classing">Changer de classe</button>
              </p>
            </div>
          </div>

          <div v-if="classing" class="sh-classes">
            <ClassPicker :model-value="member.classKey" :label="`Classe de ${member.pseudo}`" :disabled="busy" @update:model-value="saveClass" />
            <button type="button" class="sh-btn" @click="classing = false">Annuler</button>
          </div>

          <hr class="sh-rule" />

          <dl class="sh-facts">
            <div>
              <dt>{{ member.isArchived ? 'Arrivé dans la guilde' : 'Dans la guilde depuis' }}</dt>
              <dd>{{ sinceText }}</dd>
            </div>
            <div>
              <dt>Recruté par</dt>
              <dd>{{ member.recruiter?.pseudo || 'Inconnu' }}</dd>
            </div>
            <div>
              <dt>Compte Ankama</dt>
              <dd>
                <template v-if="!member.ankamaPseudo">Non renseigné</template>
                <template v-else-if="showAnkama">{{ member.ankamaPseudo }}</template>
                <template v-else>
                  <span aria-hidden="true">••••••••</span>
                  <button type="button" class="sh-link" @click="showAnkama = true">Afficher</button>
                </template>
              </dd>
            </div>
            <div v-if="!member.isArchived">
              <dt>Prochain palier</dt>
              <dd>{{ nextTierText }}</dd>
            </div>
          </dl>

          <section v-if="tiers.length" class="sh-block" aria-label="L'ascension">
            <h3 class="sh-h">L'ascension</h3>
            <ol class="sh-ascent">
              <li v-for="(t, i) in tiers" :key="t.id || t.name" :class="{ 'is-reached': i <= member.tierIndex, 'is-current': i === member.tierIndex }">
                <img :src="rankLogo(t, i)" :alt="`${t.name}${i <= member.tierIndex ? ' (atteint)' : ''}`" :title="t.name" width="30" height="30" />
              </li>
            </ol>
          </section>

          <SheetMules :member="member" :manage="canManage" @confirm="askConfirm" @add-mule="$emit('add-mule', member)" />

          <SheetChronicle :member-id="member.id" :version="version" />

          <SheetManagement v-if="canManage" :member="member" @confirm="askConfirm" />

          <nav class="sh-nav" aria-label="Fiches voisines">
            <button type="button" class="sh-btn" :disabled="index <= 0" @click="$emit('prev')">← Fiche précédente</button>
            <span class="sh-seal" :aria-label="`Fiche ${index + 1} sur ${total}`">
              <span class="sh-seal-wax" aria-hidden="true">{{ sealLetter }}</span>
              <span class="sh-seal-pos">{{ index + 1 }} / {{ total }}</span>
            </span>
            <button type="button" class="sh-btn" :disabled="index >= total - 1" @click="$emit('next')">Fiche suivante →</button>
          </nav>
        </div>

        <div v-if="confirm" class="sh-confirm" @mousedown.self="confirm = null">
          <div class="sh-confirm-card" role="alertdialog" aria-modal="true" :aria-labelledby="`${titleId}-cf`" :aria-describedby="`${titleId}-cfb`">
            <h3 :id="`${titleId}-cf`" class="sh-confirm-title">{{ confirm.title }}</h3>
            <p :id="`${titleId}-cfb`" class="sh-confirm-body">{{ confirm.body }}</p>
            <div class="sh-confirm-actions">
              <button ref="confirmCancel" type="button" class="sh-btn" @click="confirm = null">Annuler</button>
              <button ref="confirmOk" type="button" class="sh-btn" :class="confirm.danger ? 'sh-btn--red' : 'sh-btn--ink'" :disabled="busy" @click="runConfirm">{{ confirm.ok }}</button>
            </div>
          </div>
        </div>
      </article>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, inject, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import ClassPicker from './ClassPicker.vue';
import SheetChronicle from './SheetChronicle.vue';
import SheetManagement from './SheetManagement.vue';
import SheetMules from './SheetMules.vue';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';
import { pseudoOwner, pseudoTakenText } from '@/utils/registre';
import { classFigure, FALLBACK_FIGURE } from '@/utils/classes';
import { rankLogo } from '@/utils/rankTiers';
import { formatDuration } from '@/utils/seniority';
import { parseLocalDate } from '@/utils/dashboardFormat';
import { lockScroll, unlockScroll } from '@/utils/scrollLock';

// Fiche parchemin d'un membre (lecture) : figure de classe animée, identité, ancienneté,
// recruteur, compte Ankama masqué, prochain palier, ascension, mules, et navigation dans la
// liste filtrée (boutons ou flèches ←/→), chronique. Dialogue accessible : focus piégé, Échap,
// clic dehors, défilement de la page bloqué.
// Gestion (ROLE_ADMIN, le serveur reste juge) : renommer, changer de classe, mules, bloc de
// gestion, archivage et réintégration, avec une confirmation dans la fiche pour les départs
// et l'échange principal / mule.
const props = defineProps({
  member: { type: Object, default: null },
  index: { type: Number, default: 0 },
  total: { type: Number, default: 0 },
  tiers: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'prev', 'next', 'add-mule', 'select']);

const registre = inject(REGISTRE_KEY, null);
const canManage = computed(() => !!registre?.canManage.value);
const busy = ref(false);

// Une fiche rechargée (même membre, nouvel objet) relit sa chronique ouverte.
const version = ref(0);
watch(() => props.member, (m, old) => { if (m && old && m.id === old.id) version.value += 1; });

async function act(call) {
  busy.value = true;
  try { return await call(); } finally { busy.value = false; }
}

// ── renommer, changer de classe ─────────────────────────────────────────
const renaming = ref(false);
const renameValue = ref('');
const renameInput = ref(null);
const classing = ref(false);
const renameError = computed(() => {
  if (!renaming.value) return '';
  if (!renameValue.value.trim()) return 'Le pseudo ne peut pas être vide.';
  return pseudoTakenText(pseudoOwner(renameValue.value, registre?.members.value || [], { character: props.member.id }));
});
async function startRename() {
  renameValue.value = props.member.pseudo;
  renaming.value = true;
  classing.value = false;
  await nextTick();
  renameInput.value?.select();
}
async function saveRename() {
  const value = renameValue.value.trim();
  if (renameError.value) return;
  if (value === props.member.pseudo) { renaming.value = false; return; }
  if (await act(() => registre.rename(props.member, value))) renaming.value = false;
}
async function saveClass(cls) {
  if (cls === props.member.classKey) { classing.value = false; return; }
  if (await act(() => registre.changeClass(props.member, cls))) classing.value = false;
}

// ── confirmations : départ, retour, mule archivée, échange ──────────────
const confirm = ref(null);
const confirmOk = ref(null);
const confirmCancel = ref(null);
function askConfirm({ kind, mule }) {
  const m = props.member;
  const mules = m.activeMules.length;
  const texts = {
    leave: {
      title: `Archiver ${m.pseudo} ?`,
      body: `${m.pseudo} quittera le registre actif${mules ? `, avec ${mules > 1 ? `ses ${mules} mules` : 'sa mule'}` : ''}. Sa fiche, ses notes et son historique sont conservés : il pourra être réintégré depuis l’onglet Archivés.`,
      ok: 'Archiver', danger: true, run: () => registre.archive(m),
    },
    return: {
      title: `Réintégrer ${m.pseudo} ?`,
      body: `${m.pseudo} revient dans le registre actif, avec ses mules. Sa date d’arrivée et son historique sont gardés.`,
      ok: 'Réintégrer', danger: false, run: () => registre.unarchive(m),
    },
    muleOut: {
      title: `Archiver la mule ${mule?.pseudo} ?`,
      body: `La mule restera visible, grisée, sur la fiche de ${m.pseudo} et pourra être restaurée.`,
      ok: 'Archiver la mule', danger: true, run: () => registre.archiveMule(m, mule),
    },
    switch: {
      title: `Échanger ${m.pseudo} et ${mule?.pseudo} ?`,
      body: `${mule?.pseudo} devient le personnage principal et garde l’ancienneté, le recruteur, les notes et les avertissements. ${m.pseudo} devient une mule.`,
      ok: 'Échanger', danger: false,
      run: async () => {
        const newId = await registre.promoteMule(m, mule);
        if (newId) emit('select', newId);
        return newId !== null;
      },
    },
  }[kind];
  if (!texts) return;
  confirm.value = texts;
  // un départ ou un archivage : le focus va sur « Annuler », jamais sur le geste risqué
  nextTick(() => (texts.danger ? confirmCancel : confirmOk).value?.focus());
}
async function runConfirm() {
  const current = confirm.value;
  if (!current) return;
  const ok = await act(current.run);
  if (ok) confirm.value = null;
}

const titleId = `fiche-${useId()}`;
const dialog = ref(null);
const closeBtn = ref(null);
const showAnkama = ref(false);
let returnFocus = null;

const figure = computed(() => (props.member ? classFigure(props.member.classKey) : null));
const sealLetter = computed(() => (props.member?.tierName || props.member?.pseudo || '?').charAt(0).toUpperCase());

const longDate = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });
const sinceText = computed(() => {
  const m = props.member;
  const date = parseLocalDate(m?.createdAt);
  if (!date) return 'Date inconnue';
  // Archivé : la durée jusqu'à aujourd'hui n'a plus de sens (date de départ non exposée).
  return m.isArchived ? longDate.format(date) : `${longDate.format(date)} (${formatDuration(m.days)})`;
});

const nextTierText = computed(() => {
  const m = props.member;
  if (!m || !props.tiers.length || m.days === null) return '—';
  const next = props.tiers[m.tierIndex + 1];
  if (!next) return 'Sommet atteint';
  const date = parseLocalDate(m.createdAt);
  if (!date) return next.name;
  date.setDate(date.getDate() + next.requiredDays);
  return `${next.name}, vers le ${longDate.format(date)} (dans ${formatDuration(next.requiredDays - m.days)})`;
});

let locked = false;
function lock(on) {
  if (on === locked) return;
  locked = on;
  if (on) lockScroll(); else unlockScroll();
}

watch(() => props.member?.id, () => {
  renaming.value = false;
  classing.value = false;
  confirm.value = null;
});

watch(() => props.member, async (m, old) => {
  if (m?.id !== old?.id) showAnkama.value = false;
  if (m && !old) {
    returnFocus = document.activeElement;
    lock(true);
    await nextTick();
    closeBtn.value?.focus();
  } else if (!m && old) {
    lock(false);
    returnFocus?.focus?.();
    returnFocus = null;
  }
}, { immediate: true });

onBeforeUnmount(() => lock(false));

function onKeydown(e) {
  const inField = e.target.closest?.('input, textarea, select');
  if (e.key === 'Escape') {
    e.preventDefault();
    if (confirm.value) { confirm.value = null; return; }
    if (renaming.value) { renaming.value = false; return; }
    if (inField) { e.target.blur(); dialog.value?.focus(); return; } // ne pas perdre une saisie
    emit('close');
    return;
  }
  if (!inField && e.key === 'ArrowLeft' && props.index > 0) { e.preventDefault(); emit('prev'); return; }
  if (!inField && e.key === 'ArrowRight' && props.index < props.total - 1) { e.preventDefault(); emit('next'); return; }
  if (e.key !== 'Tab') return;
  const scope = dialog.value.querySelector('.sh-confirm') || dialog.value;
  const items = [...scope.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), textarea, select, [tabindex]:not([tabindex="-1"])')];
  if (!items.length) return;
  const first = items[0];
  const last = items[items.length - 1];
  if (e.shiftKey && (document.activeElement === first || document.activeElement === dialog.value)) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
}
</script>

<style scoped>
.sh-overlay {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: grid;
  place-items: start center;
  padding: 24px 12px;
  overflow-y: auto;
  background: var(--er-overlay);
}
.sh {
  position: relative;
  margin: auto 0;
  width: min(900px, 100%);
  display: grid;
  grid-template-columns: 210px 1fr;
  gap: 28px;
  padding: 40px 44px 34px;
  color: var(--er-ink);
  font-family: var(--er-font-body);
  background:
    radial-gradient(ellipse at 18% 12%, var(--er-parchment-light), transparent 55%),
    radial-gradient(ellipse at 85% 90%, var(--er-parchment-stain), transparent 50%),
    var(--er-parchment);
  clip-path: polygon(0 1%, 6% 0, 14% .8%, 25% .2%, 38% 1%, 52% 0, 66% .9%, 79% .1%, 91% .8%, 100% 0, 99.4% 12%, 100% 27%, 99.3% 44%, 100% 61%, 99.5% 78%, 100% 100%, 88% 99.2%, 74% 100%, 61% 99.1%, 47% 100%, 33% 99.3%, 19% 100%, 7% 99.2%, 0 100%, .6% 83%, 0 66%, .7% 48%, 0 31%, .5% 15%);
  outline: none;
  animation: sh-in .28s ease-out;
}
/* grain du papier */
.sh::before {
  content: '';
  position: absolute;
  inset: 0;
  pointer-events: none;
  opacity: .18;
  mix-blend-mode: multiply;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.85' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .3 0 0 0 0 .2 0 0 0 0 .1 0 0 0 .9 0'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
}
.sh-ribbon {
  position: absolute;
  top: 0;
  right: 104px;
  width: 26px;
  height: 64px;
  background: var(--er-ink-red);
  clip-path: polygon(0 0, 100% 0, 100% 100%, 50% 80%, 0 100%);
}
.sh-left { display: flex; flex-direction: column; align-items: center; gap: 10px; }
.sh-stage { position: relative; width: 196px; height: 438px; display: grid; place-items: end center; }
.sh-halo {
  position: absolute;
  inset: 12% -6% 18%;
  border-radius: 50%;
  background: radial-gradient(ellipse, color-mix(in srgb, var(--er-ink-gold) 45%, transparent), transparent 70%);
}
.sh-sparks i {
  position: absolute;
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: var(--er-ink-gold);
  opacity: 0;
  animation: sh-spark 4s ease-in-out infinite;
}
.sh-sparks i:nth-child(1) { left: 14%; top: 60%; }
.sh-sparks i:nth-child(2) { left: 80%; top: 52%; animation-delay: .7s; }
.sh-sparks i:nth-child(3) { left: 30%; top: 30%; animation-delay: 1.4s; }
.sh-sparks i:nth-child(4) { left: 70%; top: 24%; animation-delay: 2.1s; }
.sh-sparks i:nth-child(5) { left: 50%; top: 70%; animation-delay: 2.8s; }
.sh-sparks i:nth-child(6) { left: 22%; top: 44%; animation-delay: 3.4s; }
.sh-fig {
  position: relative;
  width: 196px;
  height: 438px;
  object-fit: cover;
  transform-origin: 50% 100%;
  filter: drop-shadow(0 10px 12px rgba(58, 36, 20, .35));
  animation: sh-figin .5s ease-out both, sh-breathe 4.5s ease-in-out .5s infinite;
}
.sh-stage--fallback .sh-fig { object-fit: contain; opacity: .55; }
.sh-plinth {
  position: absolute;
  bottom: -6px;
  width: 150px;
  height: 18px;
  border-radius: 50%;
  background: radial-gradient(ellipse, rgba(58, 36, 20, .45), transparent 70%);
}
.sh-class-name { margin: 0; font-family: var(--er-font-display); font-size: 15px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-muted); }

.sh-right { position: relative; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
.sh-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding-right: 48px; }
.sh-kicker { margin: 0; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-ink-muted); }
.sh-close {
  position: absolute;
  top: -14px;
  right: -8px;
  width: 36px;
  height: 36px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font-size: 24px;
  line-height: 1;
  cursor: pointer;
}
.sh-id { display: flex; align-items: center; gap: 18px; }
.sh-portrait { flex: none; width: 104px; height: 104px; border-radius: 50%; border: 3px solid var(--er-ink-gold); object-fit: cover; }
.sh-id-text { min-width: 0; }
.sh-pseudo { margin: 0; font-family: var(--er-font-display); font-size: 40px; line-height: 1.1; color: var(--er-ink); overflow-wrap: anywhere; }
.sh-sub { margin: 4px 0 0; font-size: 17px; color: var(--er-ink-red); }
.sh-badge {
  display: inline-block;
  margin: 8px 0 0;
  padding: 1px 10px;
  border: 1px solid var(--er-ink-gold);
  font-size: 13px;
  color: var(--er-ink-soft);
}
.sh-rule { margin: 0; border: 0; border-top: 1px solid var(--er-parchment-line); }
.sh-facts { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; }
.sh-facts dt { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: var(--er-ink-muted); }
.sh-facts dd { margin: 2px 0 0; font-size: 16px; color: var(--er-ink); }
.sh-link { margin-left: 8px; padding: 0; border: 0; background: none; color: var(--er-ink-red); font: inherit; text-decoration: underline; cursor: pointer; }
.sh-h { margin: 0 0 8px; font-family: var(--er-font-display); font-size: 14px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }
.sh-ascent { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(8, 30px); gap: 10px; }
.sh-ascent img { width: 30px; height: 30px; filter: grayscale(1); opacity: .35; }
.sh-ascent .is-reached img { filter: none; opacity: 1; }
.sh-ascent .is-current img { outline: 2px solid var(--er-ink-red); outline-offset: 2px; border-radius: 50%; }
.sh-edit-links { margin: 8px 0 0; display: flex; flex-wrap: wrap; gap: 4px 16px; }
.sh-edit-links .sh-link { margin-left: 0; font-size: 15px; }
.sh-rename { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.sh-input {
  flex: 1;
  min-width: 160px;
  padding: 6px 9px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font-family: var(--er-font-display);
  font-size: 24px;
}
.sh-error { flex-basis: 100%; margin: 0; font-size: 14px; color: var(--er-ink-red); }
.sh-classes { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
.sh-classes > :first-child { align-self: stretch; }
.sh-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.sh-btn--red { background: var(--er-ink-red); border-color: var(--er-ink-red); color: var(--er-parchment); }
.sh-btn--ink:hover:not(:disabled) { background: var(--er-ink); filter: brightness(1.25); }
.sh-btn--red:hover:not(:disabled) { background: var(--er-ink-red); filter: brightness(1.2); }
.sh-confirm {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: grid;
  place-items: center;
  padding: 20px;
  background: color-mix(in srgb, var(--er-ink) 45%, transparent);
}
.sh-confirm-card {
  width: min(460px, 100%);
  padding: 22px 24px 18px;
  background: var(--er-parchment);
  border: 1px solid var(--er-parchment-line);
  box-shadow: 0 16px 36px rgba(20, 12, 6, .5);
}
.sh-confirm-title { margin: 0 0 8px; font-family: var(--er-font-display); font-size: 22px; color: var(--er-ink); }
.sh-confirm-body { margin: 0 0 16px; font-size: 16px; color: var(--er-ink-soft); }
.sh-confirm-actions { display: flex; justify-content: flex-end; gap: 8px; }
.sh-input:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
.sh-nav { margin-top: auto; padding-top: 8px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.sh-btn {
  padding: 8px 14px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.sh-btn:hover:not(:disabled) { background: color-mix(in srgb, var(--er-ink-gold) 15%, transparent); }
.sh-btn:disabled { opacity: .4; cursor: default; }
.sh-close:focus-visible, .sh-btn:focus-visible, .sh-link:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
.sh-seal { display: flex; flex-direction: column; align-items: center; gap: 4px; }
.sh-seal-wax {
  width: 78px;
  height: 78px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: var(--er-wax);
  color: var(--er-wax-text);
  font-family: var(--er-font-display);
  font-size: 30px;
  box-shadow: 0 4px 8px rgba(58, 36, 20, .4);
}
.sh-seal-pos { font-size: 13px; color: var(--er-ink-muted); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 760px) {
  .sh { grid-template-columns: 1fr; padding: 32px 20px 24px; gap: 12px; }
  .sh-right { position: static; }
  .sh-close { top: 14px; right: 14px; }
  .sh-top { padding-right: 0; }
  .sh-left { flex-direction: row; justify-content: center; }
  .sh-stage, .sh-fig { width: 110px; height: 246px; }
  .sh-halo, .sh-sparks { display: none; }
  .sh-pseudo { font-size: 30px; }
  .sh-portrait { width: 72px; height: 72px; }
  .sh-facts { grid-template-columns: 1fr; }
  .sh-ascent { grid-template-columns: repeat(8, 26px); gap: 6px; }
  .sh-ascent img { width: 26px; height: 26px; }
  .sh-nav { flex-wrap: wrap; justify-content: center; }
  .sh-seal { order: -1; width: 100%; }
  .sh-seal-wax { width: 56px; height: 56px; font-size: 22px; }
}

@keyframes sh-in { from { opacity: 0; transform: translateY(12px) scale(.98); } }
@keyframes sh-figin { from { opacity: 0; transform: translateY(16px); } }
@keyframes sh-breathe { 50% { transform: scaleY(1.012); } }
@keyframes sh-spark { 0%, 100% { opacity: 0; transform: translateY(0); } 40% { opacity: .9; } 80% { opacity: 0; transform: translateY(-40px); } }

@media (prefers-reduced-motion: reduce) {
  .sh, .sh-fig, .sh-sparks i { animation: none; }
  .sh-sparks { display: none; }
}
</style>
