<template>
  <div class="en-page">
    <RouterLink to="/entraide" class="en-back">← Retour au tableau</RouterLink>

    <p v-if="loadError" class="en-state er-gap" role="alert">{{ loadError }} <button v-if="!notFound" type="button" class="pf-link" @click="load">Réessayer</button></p>
    <p v-else-if="!r" class="en-state er-gap">Chargement de la demande…</p>

    <template v-else>
      <div class="er-layout">
        <div class="er-main">
          <!-- En-tête -->
          <FramePanel as="header" variant="pierre" still class="er-head er-o1">
            <span class="er-head-visual" :class="{ 'is-icon': !r.image }">
              <img v-if="r.image" :src="r.image" alt="" />
              <TypeIcon v-else :icon="typeOf(r.type)?.icon || 'other'" :size="34" />
            </span>
            <div class="er-head-text">
              <div class="er-head-tags">
                <Kicker size="md">{{ r.typeLabel }}</Kicker>
                <span class="en-chip en-chip--sm" :class="{ 'en-chip--open': r.status === 'OUVERTE' }">{{ r.statusLabel }}</span>
                <span v-if="r.match" class="en-chip en-chip--sm en-chip--state"><StateIcon icon="check" :size="12" class="er-match-icon" /> {{ r.match }}</span>
              </div>
              <h1 class="er-title er-carved">{{ r.title }}</h1>
              <p v-if="r.subtitle" class="er-sub">{{ r.subtitle }}</p>
              <dl class="er-facts">
                <div><dt>Quand</dt><dd>{{ r.when.label }}</dd></div>
                <div><dt>Niveau minimum</dt><dd>{{ minLevelLabel(r.minLevel) }}</dd></div>
                <div><dt>Entrée</dt><dd>{{ r.acceptance === 'AUTO' ? 'Premiers inscrits' : 'Le demandeur valide' }}</dd></div>
                <div><dt>Vocal</dt><dd>{{ r.voice ? 'oui, Discord de la guilde' : 'non' }}</dd></div>
              </dl>
              <ul v-if="r.tags.length" class="er-tags" aria-label="Étiquettes">
                <li v-for="t in r.tags" :key="t.code" class="en-chip en-chip--sm">{{ t.label }}</li>
              </ul>
            </div>
          </FramePanel>

          <!-- Succès visés -->
          <FramePanel v-if="r.achievements.length" as="section" variant="pierre" still class="er-card er-o5" aria-labelledby="er-achs">
            <h2 id="er-achs" class="en-h2">Succès visés</h2>
            <ul class="er-achs">
              <li v-for="a in r.achievements" :key="a.id" class="er-ach">
                <span class="er-ach-star" aria-hidden="true">★</span>
                <strong>{{ a.name }}</strong>
                <span class="er-ach-desc">{{ a.description }}</span>
                <span class="er-ach-who">{{ a.othersTargeting ? `${a.othersTargeting} autre${a.othersTargeting > 1 ? 's le visent' : ' le vise'}` : '' }}</span>
              </li>
            </ul>
          </FramePanel>

          <!-- Auteur et description -->
          <FramePanel v-if="r.author" as="section" variant="pierre" still class="er-card er-author er-o6" aria-label="Auteur">
            <MemberPortrait :character-id="r.author.characterId" :pseudo="r.author.pseudo"><span class="pf-portrait er-author-portrait"><img :src="classIcon(authorChar.class, authorChar)" alt="" /></span></MemberPortrait>
            <div class="er-author-text">
              <p class="er-author-name">
                <strong>{{ authorChar.pseudo }}</strong><ChampionCrown v-if="r.author.crown" :rank="r.author.crown.rank" :season="r.author.crown.season" />
                <span class="en-muted"> · {{ classLevel(classLabel(authorChar.class), authorChar.level) }}<template v-if="r.author.rank?.name"> · {{ r.author.rank.name }}</template></span>
              </p>
              <p v-if="r.description" class="er-quote">« {{ r.description }} »</p>
              <p class="en-note">Publiée {{ ago(r.createdAt) }}<template v-if="r.discordPosted"> · annoncée dans #entraide</template></p>
            </div>
            <RouterLink :to="{ path: '/membres', query: { fiche: r.author.characterId } }" class="pf-link er-author-link">Voir sa fiche</RouterLink>
          </FramePanel>
        </div>

        <div class="er-side">
          <!-- Le groupe -->
          <FramePanel as="section" variant="pierre" still class="er-card er-o2" aria-labelledby="er-group">
            <div class="er-card-head">
              <h2 id="er-group" class="en-h2">Le groupe</h2>
              <span class="en-muted">{{ r.slots.accepted }} / {{ places(r.slots.total) }}</span>
            </div>
            <ul class="er-group">
              <li v-for="m in r.group" :key="m.userId" class="er-member">
                <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo"><span class="pf-portrait pf-portrait--sm er-member-portrait"><img :src="classIcon(m.character?.class || m.class, m.character || m)" alt="" /></span></MemberPortrait>
                <span class="er-member-text">
                  <strong>{{ m.character?.pseudo || m.pseudo }}<template v-if="m.userId === myUserId"> (toi)</template></strong><ChampionCrown v-if="m.crown" :rank="m.crown.rank" :season="m.crown.season" />
                  <span class="en-muted">{{ classLevel(classLabel(m.character?.class || m.class), m.character?.level ?? m.level) }}</span>
                </span>
                <span v-if="m.role === 'AUTEUR'" class="er-member-role">Auteur</span>
              </li>
              <li v-for="n in freePlaces" :key="`free${n}`" class="er-member is-free">
                <span class="er-free-ring" aria-hidden="true" />
                <span class="er-member-text"><strong>Place libre</strong><span>{{ r.minLevel > 0 ? `niveau ${r.minLevel} et plus` : 'tout niveau' }}</span></span>
              </li>
            </ul>
            <p v-if="me.isAuthor && r.applications?.pending.length" class="en-note er-gap-sm">
              {{ r.applications.pending.length }} inscription{{ r.applications.pending.length > 1 ? 's' : '' }} en attente de validation
            </p>
          </FramePanel>

          <!-- Auteur : sa demande -->
          <FramePanel v-if="me.isAuthor" as="section" variant="pierre" still class="er-card er-o3" aria-labelledby="er-mine">
            <h2 id="er-mine" class="en-h2">Ta demande</h2>
            <template v-if="isActive">
              <div v-if="!confirmClose" class="er-actions">
                <RouterLink :to="{ path: '/entraide/poster', query: { modifier: r.id } }" class="pf-btn">Modifier</RouterLink>
                <ButtonRoyal variant="danger" size="sm" @click="confirmClose = true">Clore la demande</ButtonRoyal>
              </div>
              <CloseConfirm v-else :busy="busy" @confirm="closeRequest" @cancel="confirmClose = false" />
              <p class="en-note er-gap-sm">{{ expiryNote }} La table ronde peut aussi clore une demande.</p>
            </template>
            <p v-else class="en-text">{{ closedText }}</p>
          </FramePanel>

          <!-- Membre : s'inscrire, son état -->
          <FramePanel v-if="!me.isAuthor" as="section" variant="pierre" still class="er-card er-join er-o3" aria-labelledby="er-join">
            <!-- Accepté -->
            <template v-if="status === 'ACCEPTE'">
              <span id="er-join" class="en-chip en-chip--sm en-chip--open"><StateIcon icon="check" :size="12" /> Tu fais partie du groupe</span>
              <p class="en-text er-gap-sm er-strong-text">
                <template v-if="r.when.mode === 'DATE'">Rendez-vous <strong>{{ r.when.label }}</strong>.</template>
                <template v-else>Le groupe se cale dès que possible.</template>
                Contacte {{ authorChar.pseudo }} en jeu ou sur Discord pour les derniers détails.
              </p>
              <p v-if="reminderText" class="en-note er-gap-sm">{{ reminderText }}</p>
              <div class="er-contact"><span class="en-chip en-chip--sm">En jeu : /w {{ authorChar.pseudo }}</span></div>
              <button type="button" class="pf-btn er-gap" :disabled="busy" @click="leave">Me désister</button>
            </template>

            <!-- En attente -->
            <template v-else-if="status === 'EN_ATTENTE'">
              <h2 id="er-join" class="en-h2">Inscription envoyée</h2>
              <p class="en-text">{{ authorChar.pseudo }} doit l'accepter. Tu reçois une notification dès sa réponse.</p>
              <p v-if="me.participation.character" class="en-note er-gap-sm">Avec {{ me.participation.character.pseudo }} ({{ classLevel(classLabel(me.participation.character.class), me.participation.character.level) }}).</p>
              <button type="button" class="pf-btn er-gap" :disabled="busy" @click="leave">Retirer mon inscription</button>
            </template>

            <!-- Fermée -->
            <template v-else-if="!isActive">
              <h2 id="er-join" class="en-h2">{{ r.status === 'EXPIREE' ? 'Demande terminée' : 'Demande close' }}</h2>
              <p class="en-text">{{ closedText }}</p>
            </template>

            <!-- Inscription, invitation, réinscription -->
            <template v-else>
              <h2 id="er-join" class="en-h2">{{ status === 'INVITE' ? 'Tu es invité' : 'Tu viens ?' }}</h2>
              <p v-if="status === 'INVITE'" class="en-text er-gap-xs">
                {{ me.participation.invitedBy?.pseudo || authorChar.pseudo }} t'invite dans son groupe. Si tu acceptes, tu le rejoins sans attendre de validation.
              </p>
              <p v-else-if="status === 'REFUSE'" class="pf-callout er-gap-xs">Ton inscription n'a pas été retenue. Tu peux te réinscrire si la situation change.</p>
              <p v-else-if="status === 'RETIRE'" class="pf-callout er-gap-xs">{{ withdrawnText }}</p>

              <p v-if="r.status === 'COMPLETE' && status !== 'INVITE'" class="en-text">Le groupe est complet pour le moment.</p>
              <template v-else>
                <h3 class="pf-label er-gap-sm">Avec quel personnage</h3>
                <p v-if="!me.characters.length" class="en-note">Aucun personnage actif sur ton compte.</p>
                <div class="er-chars" role="radiogroup" aria-label="Personnage">
                  <button
                    v-for="c in me.characters"
                    :key="`${c.type}${c.id}`"
                    type="button"
                    role="radio"
                    class="er-char"
                    :aria-checked="isChosen(c)"
                    :disabled="c.tooLow || c.levelUnknown"
                    @click="chosen = c"
                  >
                    <span class="pf-portrait pf-portrait--sm"><img :src="classIcon(c.class, c)" alt="" /></span>
                    <span class="er-char-text"><strong>{{ c.pseudo }}</strong><span class="en-muted"> · {{ classLevel(classLabel(c.class), c.level) }}</span></span>
                    <span v-if="c.tooLow" class="er-char-note">niveau trop bas</span>
                    <span v-else-if="c.levelUnknown" class="er-char-note">niveau à renseigner</span>
                  </button>
                </div>

                <p v-if="me.characters.some((c) => c.levelUnknown)" class="en-note er-gap-xs">
                  Un niveau minimum est demandé : renseigne le niveau de tes personnages dans <RouterLink to="/profil" class="pf-link">Mon profil</RouterLink> pour venir avec eux.
                </p>

                <label v-if="status !== 'INVITE'" class="er-field">
                  <span class="pf-label">Un mot pour {{ authorChar.pseudo }} <span class="er-optional">facultatif</span></span>
                  <textarea v-model="message" class="pf-textarea" :maxlength="MESSAGE_MAX" rows="2" placeholder="Ce que tu apportes, ta dispo…" />
                </label>

                <div v-for="c in me.conflicts" :key="c.id" class="pf-well er-conflict">
                  <p class="er-conflict-title">Même créneau qu'une autre sortie</p>
                  <p class="en-text">{{ conflictText(c) }}</p>
                </div>

                <p v-if="actionError" class="pf-callout pf-callout--error er-gap-sm" role="alert">{{ actionError }}</p>
                <div class="er-join-actions">
                  <template v-if="status === 'INVITE'">
                    <ButtonRoyal block :disabled="busy || !chosen" @click="acceptInvitation">Accepter l'invitation</ButtonRoyal>
                    <button type="button" class="pf-btn" :disabled="busy" @click="declineInvitation">Décliner</button>
                  </template>
                  <ButtonRoyal v-else block :disabled="busy || !chosen" @click="join">{{ joinLabel }}</ButtonRoyal>
                </div>
              </template>
            </template>
            <p v-if="actionError && (status === 'ACCEPTE' || status === 'EN_ATTENTE')" class="pf-callout pf-callout--error er-gap-sm" role="alert">{{ actionError }}</p>
          </FramePanel>

          <!-- Table ronde : modération -->
          <FramePanel v-if="me.canModerate && isActive" as="section" variant="pierre" still class="er-card er-o4" aria-labelledby="er-mod">
            <h2 id="er-mod" class="en-h2">Table ronde</h2>
            <p class="en-text er-gap-xs">Tu peux clore cette demande ; l'auteur et les inscrits sont prévenus.</p>
            <ButtonRoyal v-if="!confirmClose" variant="danger" size="sm" class="er-gap-sm" @click="confirmClose = true">Clore la demande</ButtonRoyal>
            <CloseConfirm v-else :busy="busy" @confirm="closeRequest" @cancel="confirmClose = false" />
          </FramePanel>
        </div>
      </div>

      <!-- Auteur : inscriptions et membres qui correspondent -->
      <div v-if="me.isAuthor && r.applications" class="er-author-grid">
        <FramePanel as="section" variant="pierre" still class="er-card" aria-labelledby="er-apps">
          <h2 id="er-apps" class="en-h2">Inscriptions</h2>
          <div class="er-tabs" role="tablist" aria-label="Inscriptions">
            <button v-for="t in appTabs" :key="t.key" type="button" role="tab" class="er-tab" :aria-selected="appTab === t.key" @click="appTab = t.key">
              {{ t.label }} ({{ r.applications[t.key].length }})
            </button>
          </div>
          <p v-if="!r.applications[appTab].length" class="en-note er-gap-sm">{{ appTabs.find((t) => t.key === appTab).empty }}</p>
          <ul class="er-apps" role="tabpanel">
            <li v-for="a in r.applications[appTab]" :key="a.userId" class="er-app">
              <MemberPortrait :character-id="a.characterId" :pseudo="a.pseudo"><span class="pf-portrait er-app-portrait"><img :src="classIcon(a.character?.class || a.class, a.character || a)" alt="" /></span></MemberPortrait>
              <div class="er-app-text">
                <p class="er-app-name"><strong>{{ a.character?.pseudo || a.pseudo }}</strong><span class="en-muted"> · {{ classLevel(classLabel(a.character?.class || a.class), a.character?.level ?? a.level) }}</span></p>
                <div class="er-app-meta">
                  <RelationChip :dungeon="a.relation.dungeon" />
                  <span v-if="a.relation.jobLevel" class="en-chip en-chip--sm">Métier niveau {{ a.relation.jobLevel }}</span>
                  <span v-for="t in a.relation.targets" :key="t" class="en-chip en-chip--sm"><span aria-hidden="true">★</span>{{ t }}</span>
                  <span class="en-avail" :class="{ 'is-on': a.available }">{{ a.available ? 'Dispo' : 'Pas dispo' }} {{ r.slotLabel }}</span>
                </div>
                <p v-if="a.message" class="er-quote er-quote--sm">« {{ a.message }} »</p>
                <p v-if="a.belowMinLevel" class="er-warn">Sous le niveau minimum ({{ r.minLevel }})</p>
                <p v-else-if="a.levelUnknown" class="er-warn">Niveau inconnu : à vérifier en jeu</p>
              </div>
              <div class="er-app-actions">
                <template v-if="appTab === 'pending'">
                  <button type="button" class="pf-btn" :disabled="busy || isFull" :title="isFull ? 'Le groupe est complet' : undefined" @click="decide(a, 'accept')">Accepter</button>
                  <button type="button" class="pf-btn" :disabled="busy" @click="decide(a, 'refuse')">Refuser</button>
                </template>
                <button v-else-if="appTab === 'accepted'" type="button" class="pf-btn" :disabled="busy" @click="decide(a, 'remove')">Retirer du groupe</button>
                <button v-else-if="appTab === 'refused'" type="button" class="pf-btn" :disabled="busy || isFull" @click="decide(a, 'accept')">Accepter</button>
                <span v-else class="en-note">Invitation envoyée</span>
              </div>
            </li>
          </ul>
          <p v-if="actionError" class="pf-callout pf-callout--error er-gap-sm" role="alert">{{ actionError }}</p>
        </FramePanel>

        <FramePanel as="section" variant="pierre" still class="er-card" aria-labelledby="er-match">
          <h2 id="er-match" class="en-h2">Membres qui correspondent</h2>
          <template v-if="r.status === 'OUVERTE'">
            <p class="en-text">{{ matchingIntro }}</p>
            <p v-if="!r.matchingMembers.length" class="en-note er-gap-sm">Personne ne correspond pour l'instant d'après les fiches.</p>
            <ul class="er-apps">
              <li v-for="m in r.matchingMembers" :key="m.userId" class="er-app">
                <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo"><span class="pf-portrait er-app-portrait"><img :src="classIcon(m.class, m)" alt="" /></span></MemberPortrait>
                <div class="er-app-text">
                  <p class="er-app-name"><strong>{{ m.pseudo }}</strong><span class="en-muted"> · {{ classLevel(classLabel(m.class), m.level) }}</span></p>
                  <div class="er-app-meta">
                    <RelationChip :dungeon="m.relation.dungeon" />
                    <span v-if="m.relation.jobLevel" class="en-chip en-chip--sm">Métier niveau {{ m.relation.jobLevel }}</span>
                    <span v-for="t in m.relation.targets" :key="t" class="en-chip en-chip--sm"><span aria-hidden="true">★</span>{{ t }}</span>
                    <span class="en-avail" :class="{ 'is-on': m.available }">{{ m.available ? 'Dispo' : 'Pas dispo' }} {{ r.slotLabel }}</span>
                  </div>
                </div>
                <div class="er-app-actions">
                  <span v-if="m.invited" class="en-chip en-chip--sm en-chip--open"><StateIcon icon="check" :size="12" /> Invité</span>
                  <button v-else type="button" class="pf-btn" :disabled="busy" @click="inviteMember(m)">Inviter</button>
                </div>
              </li>
            </ul>
            <p class="en-note er-gap-sm">Une invitation arrive dans ses notifications. S'il accepte, il rejoint le groupe sans passer par ta validation.</p>
          </template>
          <p v-else class="en-note">{{ r.status === 'COMPLETE' ? 'Le groupe est complet : plus d’invitation possible.' : 'La demande est fermée.' }}</p>
        </FramePanel>
      </div>
    </template>
  </div>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import RelationChip from '@/components/entraide/RelationChip.vue';
import CloseConfirm from '@/components/entraide/CloseConfirm.vue';
import { helpRequests, entraideError } from '@/services/entraideApi';
import { useAuthStore } from '@/stores/authStore';
import { classIcon, classLabel } from '@/utils/classes';
import { ASAP_EXPIRY_DAYS, DATED_EXPIRY_HOURS, ago, classLevel, minLevelLabel, places, typeOf } from '@/utils/entraide';
import '@/components/entraide/entraide.css';

// M3 : le détail d'une demande. Le membre s'inscrit, accepte une invitation ou se désiste ;
// l'auteur modifie, clôt, valide les inscriptions et invite ; la table ronde peut clore.
// Chaque action renvoie le détail à jour. Jamais d'ID ni de pseudo Discord ici.
const MESSAGE_MAX = 200;
const route = useRoute();
const auth = useAuthStore();

const r = ref(null);
const loadError = ref('');
const notFound = ref(false);
const busy = ref(false);
const actionError = ref('');
const confirmClose = ref(false);
const chosen = ref(null);
const message = ref('');
const appTab = ref('pending');

const me = computed(() => r.value?.viewer || {});
const myUserId = computed(() => auth.user?.id ?? (me.value.isAuthor ? r.value?.author?.userId : null));
const status = computed(() => me.value.participation?.status || null);
const isActive = computed(() => r.value && ['OUVERTE', 'COMPLETE'].includes(r.value.status));
const isFull = computed(() => r.value && r.value.slots.accepted >= r.value.slots.total);
const authorChar = computed(() => {
  const a = r.value?.author || {};
  return { pseudo: a.character?.pseudo || a.pseudo, class: a.character?.class || a.class, level: a.character?.level ?? a.level ?? null };
});
const freePlaces = computed(() => (r.value ? Math.max(0, r.value.slots.total - r.value.slots.accepted) : 0));

async function load() {
  loadError.value = '';
  notFound.value = false;
  try {
    show(await helpRequests.detail(route.params.id));
  } catch (e) {
    notFound.value = e?.response?.status === 404;
    loadError.value = notFound.value ? 'Cette demande n’existe pas ou plus.' : entraideError(e, 'La demande n’a pas pu être chargée.');
  }
}

function show(detail) {
  r.value = detail;
  confirmClose.value = false;
  const v = detail.viewer;
  // Le personnage proposé : celui déjà choisi, sinon le premier assez haut.
  const current = v.participation?.character;
  chosen.value = (current && v.characters.find((c) => c.type === current.type && c.id === current.id && !c.tooLow && !c.levelUnknown))
    || v.characters.find((c) => !c.tooLow && !c.levelUnknown) || null;
  if (v.isAuthor && detail.applications && !detail.applications.pending.length && detail.applications.accepted.length && appTab.value === 'pending') {
    appTab.value = 'accepted';
  }
}

watch(() => route.params.id, load, { immediate: true });

const isChosen = (c) => chosen.value && chosen.value.type === c.type && chosen.value.id === c.id;

async function act(fn) {
  busy.value = true;
  actionError.value = '';
  try {
    show(await fn());
  } catch (e) {
    actionError.value = entraideError(e);
  } finally {
    busy.value = false;
  }
}

const played = () => ({ characterType: chosen.value.type, characterId: chosen.value.id });
const join = () => act(() => helpRequests.join(r.value.id, { ...played(), message: message.value.trim() || null }));
const leave = () => act(() => helpRequests.leave(r.value.id));
const acceptInvitation = () => act(() => helpRequests.acceptInvitation(r.value.id, played()));
const declineInvitation = () => act(() => helpRequests.declineInvitation(r.value.id));
const decide = (a, decision) => act(() => helpRequests.decide(r.value.id, a.userId, decision));
const inviteMember = (m) => act(() => helpRequests.invite(r.value.id, m.userId));
const closeRequest = () => act(() => helpRequests.close(r.value.id));

const joinLabel = computed(() => {
  if (status.value === 'REFUSE' || status.value === 'RETIRE') return 'Me réinscrire';
  return r.value.acceptance === 'AUTO' ? 'Rejoindre le groupe' : 'Je viens';
});

const appTabs = [
  { key: 'pending', label: 'En attente', empty: 'Aucune inscription en attente.' },
  { key: 'accepted', label: 'Acceptées', empty: 'Personne n’est encore dans le groupe.' },
  { key: 'refused', label: 'Refusées', empty: 'Aucune inscription refusée.' },
  { key: 'invited', label: 'Invités', empty: 'Aucune invitation en attente de réponse.' },
];

const expiryNote = computed(() => (r.value.when.mode === 'DATE'
  ? `Fermeture automatique ${DATED_EXPIRY_HOURS} heures après l'heure prévue.`
  : `Fermeture automatique ${ASAP_EXPIRY_DAYS} jours après la publication.`));

const closedText = computed(() => {
  if (r.value.status === 'EXPIREE') return 'L’heure est passée : la demande est terminée.';
  return r.value.closedByTableRonde ? 'La table ronde a clos cette demande.' : 'L’auteur a clos cette demande.';
});

const withdrawnText = computed(() => {
  const p = me.value.participation;
  switch (p?.withdrawnReason) {
    case 'CONFLIT_CRENEAU': return `Tu as été retiré de ce groupe : tu es accepté sur « ${p.conflictRequest?.title || 'une autre sortie'} » au même créneau.`;
    case 'AUTEUR': return 'L’auteur t’a retiré du groupe.';
    case 'MEMBRE': return 'Tu t’es désisté de cette demande.';
    default: return 'Ta participation a été retirée.';
  }
});

function conflictText(c) {
  const mine = c.myStatus === 'AUTEUR' ? `Tu as posté « ${c.title} »` : c.myStatus === 'ACCEPTE' ? `Tu es accepté sur « ${c.title} »` : `Tu es inscrit à « ${c.title} »`;
  const rule = r.value.acceptance === 'AUTO'
    ? 'Si tu rejoins ce groupe, tu seras retiré de cette sortie.'
    : `Si ${authorChar.value.pseudo} t’accepte ici, tu seras retiré de cette sortie.`;
  return `${mine}, ${c.when}. ${c.myStatus === 'AUTEUR' ? 'Vérifie que tu peux faire les deux.' : rule}`;
}

const reminderText = computed(() => {
  const rem = me.value.reminder;
  if (!rem || r.value.when.mode !== 'DATE') return '';
  if (!rem.enabled) return 'Ton rappel en message privé est désactivé (Mon profil, onglet Contact).';
  if (!rem.discordLinked) return 'Relie Discord dans Mon profil pour recevoir un rappel en message privé.';
  const delay = rem.minutes >= 60 ? '1 h' : `${rem.minutes} min`;
  if (!rem.at) return `Rappel en message privé Discord ${delay} avant.`;
  const at = new Date(rem.at).toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit' }).replace(':', ' h ');
  return `Rappel en message privé Discord ${delay} avant, à ${at}.`;
});

const matchingIntro = computed(() => {
  const what = { DONJON: 'ce donjon, ces succès', METIER: 'ce métier à ce niveau', QUETE: 'leur niveau', AUTRE: 'leur niveau' }[r.value.type];
  return `D’après leur fiche : ${what}, et leurs dispos ${r.value.slotLabel === 'maintenant' ? 'du moment' : `de ${r.value.slotLabel}`}.`;
});
</script>

<style scoped>
.er-gap { margin-top: 20px; }
.er-gap-sm { margin-top: 12px; }
.er-gap-xs { margin-top: 6px; }
.er-layout { display: grid; grid-template-columns: minmax(0, 1fr) 420px; gap: 24px; align-items: start; margin-top: 14px; }
.er-main, .er-side { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
.er-card { padding: 22px 24px; }
.er-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.er-card-head .en-h2 { margin: 0; }
.er-optional { font-family: var(--er-font-body); font-size: 13px; letter-spacing: 0; text-transform: none; color: var(--er-muted); }

/* En-tête */
.er-head { display: flex; gap: 24px; padding: 28px; }
.er-head-visual { display: grid; place-items: center; flex: none; width: 110px; height: 110px; }
.er-head-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.er-head-visual.is-icon { width: 84px; height: 84px; color: var(--er-gold-light); border: 1px solid var(--er-line); border-radius: 50%; }
.er-head-text { flex: 1; min-width: 0; }
.er-head-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.er-match-icon { color: var(--er-state-partant); }
.er-title { margin: 10px 0 4px; font-family: var(--er-font-display); font-size: clamp(28px, 3.6vw, 44px); font-weight: 600; line-height: 1.1; overflow-wrap: anywhere; }
.er-sub { margin: 0; font-size: 17px; color: var(--er-text-soft); }
.er-facts { display: flex; flex-wrap: wrap; gap: 10px 22px; margin: 18px 0 14px; }
.er-facts dt { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.er-facts dd { margin: 2px 0 0; font-size: 15px; font-weight: 700; color: var(--er-text); }
.er-tags { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }

/* Succès */
.er-achs { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.er-ach { display: grid; grid-template-columns: 20px 140px minmax(0, 1fr) auto; align-items: center; gap: 12px; min-height: 48px; padding: 8px 12px; border: 1px solid var(--er-line-soft); background: color-mix(in srgb, var(--er-bg) 40%, transparent); }
.er-ach-star { color: var(--er-state-cherche); }
.er-ach-desc { font-size: 15px; color: var(--er-text-soft); }
.er-ach-who { font-size: 13px; color: var(--er-muted); white-space: nowrap; }

/* Auteur */
.er-author { display: flex; gap: 18px; align-items: flex-start; }
.er-author-portrait { width: 64px; height: 64px; }
.er-author-text { flex: 1; min-width: 0; }
.er-author-text p { margin: 0 0 6px; }
.er-author-name { font-size: 18px; }
.er-author-link { flex: none; }
.er-quote { font-size: 17px; font-style: italic; line-height: 1.45; color: var(--er-text); overflow-wrap: anywhere; }
.er-quote--sm { margin: 6px 0 0; font-size: 15px; color: var(--er-text-soft); }

/* Groupe */
.er-group { margin: 0; padding: 0; list-style: none; }
.er-member { display: flex; align-items: center; gap: 12px; min-height: 58px; padding: 6px 0; border-bottom: 1px solid var(--er-line-soft); }
.er-member-portrait { width: 40px; height: 40px; }
.er-member-text { display: flex; flex-direction: column; flex: 1; min-width: 0; font-size: 15px; line-height: 1.3; }
.er-member-text strong { font-size: 16px; }
.er-member-role { font-size: 13px; color: var(--er-gold-light); }
.er-member.is-free { color: var(--er-muted); }
.er-member.is-free strong { color: var(--er-text-soft); }
.er-free-ring { flex: none; width: 40px; height: 40px; border: 1px dashed var(--er-line); border-radius: 50%; }

/* Actions */
.er-actions { display: flex; flex-wrap: wrap; gap: 10px; }
.er-join { display: flex; flex-direction: column; align-items: stretch; }
.er-join > .en-chip, .er-join > .pf-btn { align-self: flex-start; }
.er-strong-text strong { color: var(--er-text); }
.er-contact { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.er-chars { display: flex; flex-direction: column; gap: 8px; }
.er-char {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 48px;
  padding: 6px 12px;
  font: inherit;
  text-align: left;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.er-char:not(:disabled):hover { border-color: var(--er-gold); }
.er-char:disabled { opacity: .5; cursor: not-allowed; }
.er-char:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.er-char[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 16%, transparent); border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); }
.er-char-text { flex: 1; min-width: 0; font-size: 16px; }
.er-char-note { font-size: 13px; color: var(--er-muted); }
.er-field { display: block; margin-top: 16px; }
.er-conflict { margin-top: 14px; padding: 14px 16px; }
.er-conflict-title { margin: 0 0 6px; font-weight: 700; color: var(--er-gold-pale); }
.er-join-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 16px; }

/* Inscriptions et membres qui correspondent */
.er-author-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; align-items: start; margin-top: 24px; }
.er-tabs { display: flex; gap: 6px; overflow-x: auto; border-bottom: 1px solid var(--er-line); }
.er-tab {
  min-height: 44px;
  padding: 0 14px;
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .14em;
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--er-text-soft);
  background: transparent;
  border: 1px solid var(--er-line-soft);
  border-bottom: 0;
  cursor: pointer;
}
.er-tab:hover { color: var(--er-gold-pale); }
.er-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.er-tab[aria-selected='true'] { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 14%, transparent); border-color: var(--er-line); box-shadow: inset 0 2px 0 var(--er-gold); }
.er-apps { margin: 0; padding: 0; list-style: none; }
.er-app { display: flex; align-items: flex-start; gap: 14px; padding: 16px 0; border-bottom: 1px solid var(--er-line-soft); }
.er-app-portrait { width: 48px; height: 48px; }
.er-app-text { flex: 1; min-width: 0; }
.er-app-name { margin: 0 0 6px; font-size: 16px; }
.er-app-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
.er-warn { margin: 8px 0 0; padding-left: 10px; font-size: 14px; color: var(--er-text); border-left: 3px solid var(--er-gold); }
.er-app-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; flex: none; }

@media (max-width: 1100px) {
  .er-layout { grid-template-columns: minmax(0, 1fr) 360px; }
  .er-author-grid { grid-template-columns: minmax(0, 1fr); }
  .er-ach { grid-template-columns: 20px minmax(0, 1fr) auto; }
  .er-ach-desc { grid-column: 2 / -1; grid-row: 2; }
}
@media (max-width: 860px) {
  /* Une colonne : l'essentiel en haut, le groupe ensuite, puis l'action et le reste */
  .er-layout { display: flex; flex-direction: column; align-items: stretch; gap: 22px; }
  .er-main, .er-side { display: contents; }
  .er-o1 { order: 1; } .er-o2 { order: 2; } .er-o3 { order: 3; } .er-o4 { order: 4; } .er-o5 { order: 5; } .er-o6 { order: 6; }
}
@media (max-width: 640px) {
  .er-head { flex-direction: column; gap: 12px; padding: 22px 18px; }
  .er-head-visual { width: 72px; height: 72px; }
  .er-card { padding: 20px 16px; }
  .er-author { flex-wrap: wrap; }
  .er-app { flex-wrap: wrap; }
  .er-app-actions { width: 100%; justify-content: flex-start; padding-left: 62px; }
  .er-ach { grid-template-columns: 20px minmax(0, 1fr); }
  .er-ach-who { grid-column: 2; }
  /* « Je viens » toujours à portée de pouce, fixé en bas de l'écran */
  .er-join-actions { position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; margin: 0; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: var(--er-panel); border-top: 1px solid var(--er-line); }
  .en-page:has(.er-join-actions) { padding-bottom: 96px; }
}
</style>
