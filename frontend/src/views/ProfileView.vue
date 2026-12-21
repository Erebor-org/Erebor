<template>
  <div class="mp">
    <header class="mp-hero">
      <div class="mp-hero-text">
        <Kicker size="lg">{{ memberMode ? 'Profil d’un membre' : 'Mon profil' }}</Kicker>
        <h1 class="mp-title er-carved">{{ memberMode ? (profile?.pseudo || '…') : (character?.pseudo || user?.username) }}</h1>
        <p v-if="memberMode" class="mp-intro">
          Son profil d'entraide, tel qu'il le remplit lui-même. Chaque modification est enregistrée aussitôt et visible des membres.
        </p>
        <p v-else class="mp-intro">
          Ta fiche du registre et ton profil d'entraide. Chaque modification est enregistrée aussitôt et visible des membres, sauf mention contraire.
        </p>
      </div>
      <div v-if="memberMode" class="mp-hero-actions">
        <ButtonRoyal :to="journeyLink()">Ouvrir son parcours</ButtonRoyal>
      </div>
      <div v-else class="mp-hero-actions">
        <RouterLink v-if="character" :to="{ path: '/membres', query: { fiche: character.id } }" class="pf-btn mp-public">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2.5 12C4.5 7.5 8 5 12 5s7.5 2.5 9.5 7c-2 4.5-5.5 7-9.5 7s-7.5-2.5-9.5-7z" /><circle cx="12" cy="12" r="3" /></svg>
          Voir ma fiche publique
        </RouterLink>
        <ButtonRoyal to="/profil/parcours">{{ journeyStarted ? 'Reprendre le parcours' : 'Compléter mon profil' }}</ButtonRoyal>
      </div>
    </header>

    <MemberEditBanner v-if="memberMode" :pseudo="profile?.pseudo" :character-id="memberId" />

    <div class="mp-layout">
      <!-- Colonne de gauche : le personnage, l'avancement, le compte (sans le personnage ni le
           compte quand la table ronde modifie le profil d'un autre) -->
      <div class="mp-side">
        <FramePanel v-if="character && !memberMode" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-perso">
          <h2 id="mp-perso" class="mp-h2">Mon personnage</h2>
          <div class="mp-perso">
            <span class="pf-portrait mp-portrait"><img :src="classIcon(character.class, character)" alt="" /></span>
            <p class="mp-perso-name">{{ character.pseudo }}</p>
            <p class="mp-perso-meta">
              {{ classLabel(character.class) }}<template v-if="character.rank"> · <span class="mp-rank"><RankBadge :rank="character.rank" size="sm" /></span></template>
            </p>
            <div class="mp-perso-actions">
              <button type="button" class="pf-btn pf-btn--sm" @click="openRename('character', character)">Renommer</button>
              <button type="button" class="pf-btn pf-btn--sm" @click="openClass('character', character)">Changer de classe</button>
            </div>
          </div>
          <dl class="mp-facts">
            <div>
              <dt>Compte Ankama</dt>
              <dd>
                <span class="mp-mono">{{ ankamaVisible ? character.ankamaPseudo : '•••••••#••••' }}</span>
                <button type="button" class="pf-link" :aria-label="ankamaVisible ? 'Masquer le compte Ankama' : 'Afficher le compte Ankama'" @click="ankamaVisible = !ankamaVisible">
                  {{ ankamaVisible ? 'Masquer' : 'Afficher' }}
                </button>
              </dd>
            </div>
            <div v-if="seniority !== null">
              <dt>Ancienneté</dt>
              <dd>{{ formatDuration(seniority) }}<template v-if="character.rank"> · <strong>{{ character.rank.name }}</strong></template></dd>
            </div>
          </dl>
          <p class="pf-note mp-ankama-note">Le pseudo Ankama ne peut pas être modifié.</p>

          <div v-if="nextRankProgress?.justUnlockedRank" class="mp-unlock" role="status">
            <p class="mp-unlock-title">Nouveau rang débloqué !</p>
            <p><strong>{{ nextRankProgress.achievedRankName }}</strong></p>
            <p class="pf-note">
              Félicitations, tu as atteint ce rang après {{ nextRankProgress.achievedRankRequiredDays }} jour{{ nextRankProgress.achievedRankRequiredDays !== 1 ? 's' : '' }} dans la guilde !
            </p>
          </div>
          <div v-if="nextRankProgress" class="mp-next">
            <div class="mp-next-head">
              <span><span class="pf-label">Prochain rang</span> {{ nextRankProgress.nextRankName }}</span>
              <strong v-if="nextRankProgress.daysRemaining > 0">{{ nextRankProgress.daysRemaining }} jour{{ nextRankProgress.daysRemaining !== 1 ? 's' : '' }}</strong>
              <strong v-else>✓ Dispo</strong>
            </div>
            <div
              v-if="nextRankProgress.daysRemaining > 0"
              class="mp-bar"
              role="progressbar"
              :aria-valuenow="Math.round(nextRankProgress.progressPercentage)"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-label="`Progression vers ${nextRankProgress.nextRankName}`"
            >
              <span :style="{ width: `${nextRankProgress.progressPercentage}%` }"></span>
            </div>
            <p v-if="nextRankProgress.daysRemaining > 0" class="pf-note">
              {{ nextRankProgress.totalDays }} jour{{ nextRankProgress.totalDays !== 1 ? 's' : '' }} dans la guilde · {{ nextRankProgress.requiredDays }} jour{{ nextRankProgress.requiredDays !== 1 ? 's' : '' }} requis
            </p>
          </div>
          <p v-else-if="atSummit" class="pf-note">Sommet de l'ascension atteint.</p>
        </FramePanel>

        <FramePanel v-else-if="!memberMode" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-perso">
          <h2 id="mp-perso" class="mp-h2">Mon personnage</h2>
          <p class="mp-empty">Aucun personnage principal n'est associé à ton compte.</p>
          <p class="pf-note">Un enrôleur doit d'abord t'inscrire au registre : demande-le dans le salon recrutement.</p>
        </FramePanel>

        <!-- Lot 10 : l'apparence de la Taverne (skin, titre, ornement au-dessus de la tête) -->
        <FramePanel v-if="character && !memberMode && look?.card" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-look">
          <h2 id="mp-look" class="mp-h2">Mon apparence</h2>
          <div class="mp-look">
            <StandingFigure
              :pseudo="look.card.pseudo"
              :title="look.card.title || ''"
              :ornament="look.card.ornament"
              :skin="look.card.skin"
              :breed-id="look.card.breedId"
              :sex="look.card.sex"
              :width="260"
              :ornament-width="260"
              :figure-height="180"
              compact
            />
          </div>
          <p class="pf-note">Ton skin, ton titre et ton ornement s'affichent sur ta fiche, ici et dans les classements de la Taverne.</p>
          <ButtonRoyal to="/taverne/apparence" block>Changer mon apparence</ButtonRoyal>
        </FramePanel>

        <FramePanel v-if="profile" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-avance">
          <div class="mp-card-head">
            <h2 id="mp-avance" class="mp-h2">Profil d'entraide</h2>
            <span class="mp-percent">{{ profile.onboarding.percent }} %</span>
          </div>
          <ul class="mp-steps">
            <li v-for="s in steps" :key="s.key" :class="{ 'is-done': s.done }">
              <span class="mp-step-mark" aria-hidden="true">{{ s.done ? '✓' : '' }}</span>
              <span class="mp-step-text">
                {{ s.label }} <small>{{ s.required ? 'obligatoire' : 'facultative' }}</small>
                <span class="pf-sr-only">{{ s.done ? ' : faite' : ' : à faire' }}</span>
              </span>
              <RouterLink v-if="!s.done" class="pf-link" :to="journeyLink(s.slug)">
                Compléter<span class="pf-sr-only"> {{ s.label }}</span>
              </RouterLink>
            </li>
          </ul>
          <p class="pf-note">
            <template v-if="missing.length">Encore {{ missing.length }} étape{{ missing.length > 1 ? 's' : '' }} obligatoire{{ missing.length > 1 ? 's' : '' }} pour terminer le parcours.</template>
            <template v-else>Parcours terminé : les étapes obligatoires sont faites.<template v-if="steps.some((s) => !s.done)"> Le reste attend quand tu veux.</template></template>
          </p>
        </FramePanel>

        <FramePanel v-if="profile && !memberMode" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-compte">
          <h2 id="mp-compte" class="mp-h2">Compte et connexion</h2>
          <template v-if="profile.discord">
            <DiscordIdentity :discord="profile.discord" />
            <p class="pf-note mp-lock">
              <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="1" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
              Ton pseudo et ton avatar Discord sont visibles des membres de la guilde ; ton identifiant, de la table ronde seulement.
            </p>
          </template>
          <template v-else>
            <p class="mp-text">Relie Discord pour être mentionné par la guilde et te connecter en un clic.</p>
            <DiscordLinkButton />
          </template>
          <dl class="mp-facts">
            <div><dt>Identifiant du site</dt><dd>{{ user?.username }}</dd></div>
            <div><dt>Mot de passe</dt><dd>{{ account.hasPassword ? 'défini' : 'aucun' }}</dd></div>
            <div><dt>Connexion</dt><dd>{{ loginMode }}</dd></div>
          </dl>
          <div class="mp-perso-actions mp-account-actions">
            <button type="button" class="pf-btn pf-btn--sm" @click="openPassword">
              {{ account.hasPassword ? 'Changer le mot de passe' : 'Définir un mot de passe' }}
            </button>
            <button
              v-if="profile.discord"
              type="button"
              class="pf-btn pf-btn--sm"
              :disabled="!account.hasPassword"
              :aria-describedby="account.hasPassword ? undefined : 'mp-unlink-hint'"
              @click="confirmUnlink = true"
            >
              Délier Discord
            </button>
          </div>
          <p v-if="profile.discord && !account.hasPassword" id="mp-unlink-hint" class="pf-note mp-warn">
            Définis d'abord un mot de passe : sans lui, tu ne pourrais plus te connecter une fois Discord délié.
          </p>
        </FramePanel>
      </div>

      <!-- Colonne de droite : le profil d'entraide, modifiable section par section -->
      <div class="mp-main">
        <p v-if="loadError" class="pf-callout pf-callout--error" role="alert">{{ loadError }}</p>
        <p v-else-if="!profile" class="pf-note">{{ memberMode ? 'Chargement de son profil d\'entraide…' : 'Chargement de ton profil d\'entraide…' }}</p>

        <template v-else>
          <FramePanel v-if="profile.characters.length && jobLists" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-persos">
            <div class="mp-card-head">
              <h2 id="mp-persos" class="mp-h2">{{ memberMode ? 'Ses' : 'Mes' }} personnages et leurs métiers</h2>
              <span class="mp-visible">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2.5 12C4.5 7.5 8 5 12 5s7.5 2.5 9.5 7c-2 4.5-5.5 7-9.5 7s-7.5-2.5-9.5-7z" /><circle cx="12" cy="12" r="3" /></svg>
                Visible des membres
                <SaveStatus :status="savers.chars.status.value" :error="savers.chars.error.value" />
              </span>
            </div>
            <div class="mp-chars">
              <CharacterJobsRow
                v-for="c in profile.characters"
                :key="jobKey(c)"
                :character="c"
                :list="jobLists.lists[jobKey(c)]"
                :jobs="jobs"
                :saver="savers.chars"
                :open="openRow === jobKey(c)"
                :manage="!memberMode"
                @toggle="toggleRow(c)"
                @update-jobs="(v) => jobLists.update(c, v)"
                @rename="openRename('mule', muleOf(c))"
                @change-class="openClass('mule', muleOf(c))"
              />
            </div>
            <p v-if="!memberMode" class="pf-note">
              Renommer une mule ou changer sa classe se fait toujours ici, avec « Modifier ». Une mule à ajouter ou à archiver : un enrôleur s'en charge depuis ta fiche.
            </p>
          </FramePanel>

          <!-- Lot 08.1 : les stuffs de chaque personnage (5 au plus, un mis en avant) -->
          <FramePanel v-if="profile.characters.length" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-stuffs">
            <div class="mp-card-head">
              <h2 id="mp-stuffs" class="mp-h2">{{ memberMode ? 'Ses' : 'Mes' }} personnages et leurs stuffs</h2>
              <span class="mp-visible">
                <span class="mp-tag">{{ stuffCount }} {{ stuffCount > 1 ? 'stuffs' : 'stuff' }}</span>
                <SaveStatus :status="savers.stuffs.status.value" :error="savers.stuffs.error.value" />
              </span>
            </div>
            <p class="mp-text">Jusqu'à 5 stuffs Dofusbook par personnage. Donne-leur un nom court : « PvM Feu 200 », « XP sagesse 150 »… Celui mis en avant s'affiche dans l'onglet Entraide et dans « Construis ton équipe ».</p>
            <div class="mp-chars">
              <CharacterStuffs v-for="c in profile.characters" :key="`stuffs:${jobKey(c)}`" :character="c" :saver="savers.stuffs" />
            </div>
          </FramePanel>

          <!-- Lot 08.1 : la bibliothèque du compte (6 liens au plus, le site est reconnu) -->
          <FramePanel as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-library">
            <div class="mp-card-head">
              <h2 id="mp-library" class="mp-h2">{{ memberMode ? 'Sa' : 'Ma' }} bibliothèque</h2>
              <span class="mp-visible">
                <span class="mp-tag">{{ (profile.links ?? []).length }} / 6 liens</span>
                <SaveStatus :status="savers.links.status.value" :error="savers.links.error.value" />
              </span>
            </div>
            <p class="mp-text">Pour ceux qui tiennent leurs stuffs ou leur collection ailleurs : Dofusbook, DofusCollection, Barbofus, DofusDB ou un autre site. Le site est reconnu tout seul à partir du lien.</p>
            <LibraryLinks :saver="savers.links" :member-mode="memberMode" />
            <p class="pf-note mp-links-note">Les liens s'ouvrent dans un nouvel onglet. Le site n'affiche ni n'importe leur contenu.</p>
          </FramePanel>

          <div class="mp-pair">
            <FramePanel as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-contact">
              <div class="mp-card-head">
                <h2 id="mp-contact" class="mp-h2">Contact et disponibilités</h2>
                <SaveStatus :status="savers.contact.status.value" :error="savers.contact.error.value" />
              </div>
              <ContactFields :saver="savers.contact" :well="false" stack />
              <!-- Le rappel de l'entraide (lot 09) : réglage personnel, jamais pour un autre membre -->
              <div v-if="!memberMode" class="mp-dm">
                <h3 class="pf-label">Rappel de mes sorties d'entraide</h3>
                <DmReminderSetting :link-to="null" />
              </div>
            </FramePanel>
            <FramePanel as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-envies">
              <div class="mp-card-head">
                <h2 id="mp-envies" class="mp-h2">Envies et rôle</h2>
                <SaveStatus :status="savers.ints.status.value" :error="savers.ints.error.value" />
              </div>
              <InterestFields :saver="savers.ints" :hint="false" />
            </FramePanel>
          </div>

          <FramePanel v-if="profile.onboarding.hasCharacter" as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-donjons">
            <div class="mp-card-head">
              <h2 id="mp-donjons" class="mp-h2">{{ memberMode ? 'Ses' : 'Mes' }} donjons</h2>
              <RouterLink class="pf-btn pf-btn--sm" :to="journeyLink('donjons')">Modifier {{ memberMode ? 'ses' : 'mes' }} donjons</RouterLink>
            </div>
            <div class="mp-counters">
              <div v-for="s in dungeonCounters" :key="s.code" class="mp-counter" :style="{ '--state': s.color }">
                <span class="mp-counter-label"><StateIcon :icon="s.icon" /> {{ s.title }}</span>
                <strong>{{ s.count }}</strong>
                <span class="pf-note">{{ s.text }}</span>
              </div>
            </div>
          </FramePanel>

          <EventHistoryCard :character-id="memberId" />

          <FramePanel as="section" variant="pierre" still class="mp-card" aria-labelledby="mp-entraide">
            <div class="mp-card-head">
              <h2 id="mp-entraide" class="mp-h2">Entraide</h2>
              <SaveStatus :status="savers.help.status.value" :error="savers.help.error.value" />
            </div>
            <HelpFields :saver="savers.help" :well="false" />
          </FramePanel>
        </template>
      </div>
    </div>

    <!-- Renommer (personnage principal ou mule) -->
    <RegistreDialog :open="Boolean(renameTarget)" labelledby="mp-rename-title" variant="pierre" @close="renameTarget = null">
      <form v-if="renameTarget" class="mp-dialog" @submit.prevent="saveRename">
        <h2 id="mp-rename-title" class="mp-dialog-title">Renommer {{ renameTarget.pseudo }}</h2>
        <label class="pf-label" for="mp-rename-input">Nouveau pseudo</label>
        <input id="mp-rename-input" v-model="renameDraft" class="pf-input" maxlength="50" autocomplete="off" />
        <p v-if="dialogError" class="pf-callout pf-callout--error" role="alert">{{ dialogError }}</p>
        <div class="mp-dialog-foot">
          <button type="button" class="pf-btn" @click="renameTarget = null">Annuler</button>
          <ButtonRoyal type="submit" size="sm" :disabled="dialogBusy || !renameDraft.trim()">{{ dialogBusy ? 'Enregistrement…' : 'Renommer' }}</ButtonRoyal>
        </div>
      </form>
    </RegistreDialog>

    <!-- Changer de classe -->
    <RegistreDialog :open="Boolean(classTarget)" labelledby="mp-class-title" variant="pierre" wide @close="classTarget = null">
      <div v-if="classTarget" class="mp-dialog">
        <h2 id="mp-class-title" class="mp-dialog-title">Classe de {{ classTarget.pseudo }}</h2>
        <ClassPicker :model-value="classTarget.class" :disabled="dialogBusy" :label="`Classe de ${classTarget.pseudo}`" @update:model-value="saveClass" />
        <p v-if="dialogError" class="pf-callout pf-callout--error" role="alert">{{ dialogError }}</p>
      </div>
    </RegistreDialog>

    <!-- Mot de passe -->
    <RegistreDialog :open="passwordOpen" labelledby="mp-pw-title" variant="pierre" @close="passwordOpen = false">
      <form class="mp-dialog" @submit.prevent="savePassword">
        <h2 id="mp-pw-title" class="mp-dialog-title">{{ account.hasPassword ? 'Changer le mot de passe' : 'Définir un mot de passe' }}</h2>
        <p v-if="!account.hasPassword" class="pf-note">Avec un mot de passe, tu pourras aussi te connecter avec ton identifiant « {{ user?.username }} ».</p>
        <p v-else-if="skipCurrent" class="pf-note">Tu viens de te connecter avec Discord : pas besoin de l'ancien mot de passe.</p>
        <template v-if="account.hasPassword && !skipCurrent">
          <label class="pf-label" for="mp-pw-current">Mot de passe actuel</label>
          <input id="mp-pw-current" v-model="pw.current" class="pf-input" type="password" autocomplete="current-password" />
        </template>
        <label class="pf-label" for="mp-pw-new">Nouveau mot de passe</label>
        <input id="mp-pw-new" v-model="pw.next" class="pf-input" type="password" autocomplete="new-password" aria-describedby="mp-pw-rule" />
        <p id="mp-pw-rule" class="pf-note">Au moins 6 caractères.</p>
        <label class="pf-label" for="mp-pw-confirm">Confirme le mot de passe</label>
        <input id="mp-pw-confirm" v-model="pw.confirm" class="pf-input" type="password" autocomplete="new-password" />
        <p v-if="dialogError" class="pf-callout pf-callout--error" role="alert">{{ dialogError }}</p>
        <div class="mp-dialog-foot">
          <button type="button" class="pf-btn" @click="passwordOpen = false">Annuler</button>
          <ButtonRoyal type="submit" size="sm" :disabled="dialogBusy">{{ dialogBusy ? 'Enregistrement…' : 'Enregistrer' }}</ButtonRoyal>
        </div>
      </form>
    </RegistreDialog>

    <ToolConfirm
      :open="confirmUnlink"
      title="Délier Discord ?"
      confirm-label="Délier"
      busy-label="Déliaison…"
      :busy="dialogBusy"
      @cancel="confirmUnlink = false"
      @confirm="unlinkDiscord"
    >
      <p>Tu te connecteras avec ton identifiant et ton mot de passe. La guilde ne pourra plus te mentionner depuis le site.</p>
    </ToolConfirm>

    <RegistreToasts />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from '@/config/axios';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import RankBadge from '@/components/RankBadge.vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import RegistreToasts from '@/components/registre/RegistreToasts.vue';
import ClassPicker from '@/components/registre/ClassPicker.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import SaveStatus from '@/components/profil/SaveStatus.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import DiscordIdentity from '@/components/profil/DiscordIdentity.vue';
import DiscordLinkButton from '@/components/profil/DiscordLinkButton.vue';
import CharacterJobsRow from '@/components/profil/CharacterJobsRow.vue';
import ContactFields from '@/components/profil/ContactFields.vue';
import DmReminderSetting from '@/components/entraide/DmReminderSetting.vue';
import InterestFields from '@/components/profil/InterestFields.vue';
import HelpFields from '@/components/profil/HelpFields.vue';
import MemberEditBanner from '@/components/profil/MemberEditBanner.vue';
import StandingFigure from '@/components/taverne/StandingFigure.vue';
import EventHistoryCard from '@/components/profil/EventHistoryCard.vue';
import CharacterStuffs from '@/components/profil/CharacterStuffs.vue';
import LibraryLinks from '@/components/profil/LibraryLinks.vue';
import { appearance } from '@/services/taverneApi';
import '@/components/profil/profil.css';
import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';
import { useSaver } from '@/composables/useSaver';
import { provideProfileEditor } from '@/composables/useProfileEditor';
import { jobKey, useJobLists } from '@/composables/useJobLists';
import { discordLogin, me, referentials, errorMessage, errorCode } from '@/services/profileApi';
import { DUNGEON_STATES, EMPTY_TAGS, journeySteps, missingRequired } from '@/utils/helpVocabulary';
import { classIcon, classLabel } from '@/utils/classes';
import { formatDuration, seniorityDays } from '@/utils/seniority';

// Mon profil (lot 08, maquette L2). À gauche : le personnage (renommage, classe, compte Ankama
// masqué, ancienneté et prochain rang, comme avant la refonte), l'avancement du parcours et le
// compte (Discord, mot de passe). À droite : le profil d'entraide, enregistré section par section.

const API_URL = import.meta.env.VITE_API_URL;
const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const { toast, toastError } = useToasts();

const user = computed(() => authStore.user);
const character = computed(() => user.value?.character ?? null);
// Étape 6 : /profil?membre={id} ouvre le profil d'un autre membre pour la table ronde (le
// routeur règle l'API sur ce membre ; le serveur vérifie le droit).
const memberId = computed(() => {
  const id = Number(route.query.membre);
  return id > 0 && id !== user.value?.characterId ? id : null;
});
const memberMode = computed(() => memberId.value !== null);
// Mon apparence (lot 10) : lue une fois ; sans réponse, le bloc ne s'affiche pas.
const look = ref(null);
onMounted(async () => {
  try { look.value = await appearance.get(); } catch { look.value = null; }
});
const journeyLink = (etape) => ({
  path: '/profil/parcours',
  query: { ...(etape ? { etape } : {}), ...(memberId.value ? { membre: memberId.value } : {}) },
});
const allRanks = ref([]);
const ankamaVisible = ref(false);

const profile = ref(null);
const jobs = ref([]);
const loadError = ref('');
const savers = { chars: useSaver(), stuffs: useSaver(), links: useSaver(), contact: useSaver(), ints: useSaver(), help: useSaver() };
const stuffCount = computed(() => (profile.value?.characters ?? []).reduce((n, c) => n + (c.stuffs?.length ?? 0), 0));
provideProfileEditor(profile, savers.chars);
const jobLists = shallowRef(null);

const account = computed(() => profile.value?.account ?? { hasPassword: Boolean(user.value?.hasPassword), discordLinked: Boolean(user.value?.discordLinked) });
const steps = computed(() => journeySteps(profile.value?.onboarding));
const missing = computed(() => missingRequired(profile.value?.onboarding));
const journeyStarted = computed(() => steps.value.some((s) => s.done));
const loginMode = computed(() => {
  if (!account.value.hasPassword) return 'Discord uniquement';
  return profile.value?.discord ? 'Identifiant ou Discord' : 'Identifiant';
});

// ── Ancienneté et prochain rang (règles d'avant la refonte, inchangées) ──
const seniority = computed(() => seniorityDays(character.value?.recruitedAt));

const nextRankProgress = computed(() => {
  if (!character.value || !allRanks.value.length) return null;
  const currentRank = character.value.rank;
  if (!currentRank || !character.value.recruitedAt) return null;
  // Le décompte ne concerne que les rangs d'ancienneté (mis à jour selon les jours).
  if (!currentRank.needUpdate) return null;

  const totalDays = Math.floor((new Date() - new Date(character.value.recruitedAt)) / (1000 * 60 * 60 * 24));
  const ranksWithDays = [...allRanks.value]
    .sort((a, b) => (a.requiredDays || 0) - (b.requiredDays || 0))
    .filter((r) => r.requiredDays !== null);
  let achievedRank = ranksWithDays[0];
  for (const rank of ranksWithDays) {
    if (totalDays >= rank.requiredDays && rank.requiredDays > achievedRank.requiredDays) achievedRank = rank;
  }
  const nextRank = ranksWithDays.find((rank) => rank.requiredDays > achievedRank.requiredDays);
  if (!nextRank || !nextRank.requiredDays) return null;

  const requiredDays = nextRank.requiredDays;
  // Le bandeau reste une semaine après le passage de rang ; le rang de départ n'en a jamais.
  const daysInCurrentRank = totalDays - achievedRank.requiredDays;
  const isStartingRank = achievedRank === ranksWithDays[0];
  return {
    nextRankName: nextRank.name,
    achievedRankName: achievedRank.name,
    achievedRankRequiredDays: achievedRank.requiredDays,
    totalDays,
    requiredDays,
    daysRemaining: Math.max(0, requiredDays - totalDays),
    progressPercentage: Math.min(100, (totalDays / requiredDays) * 100),
    justUnlockedRank: !isStartingRank && daysInCurrentRank >= 0 && daysInCurrentRank < 7,
  };
});
const atSummit = computed(() => Boolean(character.value?.rank?.needUpdate && allRanks.value.length && !nextRankProgress.value));

// ── Donjons : les trois états gardent leurs couleurs et leurs icônes ──
const dungeonCounters = computed(() => {
  const d = profile.value?.dungeons ?? {};
  const done = Boolean(profile.value?.onboarding?.steps?.dungeons);
  const texts = {
    PARTANT: done ? 'Ceux où tu veux bien venir en groupe.' : 'L\'étape Donjons n\'est pas encore faite.',
    CARRY: 'Tes donjons « carry » aideront les plus jeunes.',
    CHERCHE: 'Ceux pour lesquels tu cherches un groupe.',
  };
  const titles = { PARTANT: 'Partant', CARRY: 'Je fais passer', CHERCHE: 'Je cherche' };
  return [
    ...DUNGEON_STATES.map((s) => ({ code: s.code, icon: s.icon, color: s.color, title: titles[s.code], count: (d[s.code] || []).length, text: texts[s.code] })),
    {
      code: 'SUCCES',
      icon: 'trophy',
      color: 'var(--er-gold-light)',
      title: 'Succès visés',
      count: (profile.value?.achievementTargets || []).reduce((n, g) => n + g.achievements.length, 0),
      text: 'Un ou plusieurs succès d\'un donjon, à faire en groupe.',
    },
  ];
});

// ── Personnages : une ligne ouverte à la fois ──
const openRow = ref(null);
async function toggleRow(c) {
  const key = jobKey(c);
  if (openRow.value === key) await savers.chars.flush();
  openRow.value = openRow.value === key ? null : key;
}
const muleOf = (c) => character.value?.mules?.find((m) => m.id === c.id) ?? { id: c.id, pseudo: c.pseudo, class: c.class };

// ── Renommer et changer de classe (mêmes routes qu'avant la refonte) ──
const renameTarget = ref(null);
const classTarget = ref(null);
const renameDraft = ref('');
const dialogBusy = ref(false);
const dialogError = ref('');

function openRename(type, entity) {
  dialogError.value = '';
  renameDraft.value = entity.pseudo || '';
  renameTarget.value = { type, id: entity.id, pseudo: entity.pseudo };
}
function openClass(type, entity) {
  dialogError.value = '';
  classTarget.value = { type, id: entity.id, pseudo: entity.pseudo, class: entity.class };
}

// Reporte un changement sur le compte (registre) et sur le profil d'entraide.
function applyToCharacter(type, id, fields) {
  const owner = character.value;
  if (owner) {
    const target = type === 'character' ? owner : owner.mules?.find((m) => m.id === id);
    if (target) Object.assign(target, fields);
    authStore.patchUser({ character: { ...owner } });
  }
  const played = profile.value?.characters.find((c) => c.type === type && c.id === id);
  if (played) Object.assign(played, fields);
}

async function saveRename() {
  const t = renameTarget.value;
  const pseudo = renameDraft.value.trim();
  if (!t || !pseudo) return;
  if (pseudo === t.pseudo) { renameTarget.value = null; return; }
  dialogBusy.value = true;
  dialogError.value = '';
  try {
    await axios.put(`${API_URL}/${t.type === 'character' ? 'characters' : 'mules'}/${t.id}/update-pseudo`, { pseudo });
    applyToCharacter(t.type, t.id, { pseudo });
    toast(`${t.pseudo} s'appelle maintenant ${pseudo}.`);
    renameTarget.value = null;
  } catch (e) {
    dialogError.value = errorMessage(e, 'Le pseudo n\'a pas pu être modifié.');
  } finally {
    dialogBusy.value = false;
  }
}

async function saveClass(cls) {
  const t = classTarget.value;
  if (!t || cls === t.class) { classTarget.value = null; return; }
  dialogBusy.value = true;
  dialogError.value = '';
  try {
    await axios.put(`${API_URL}/${t.type === 'character' ? 'characters' : 'mules'}/${t.id}/update-class`, { class: cls });
    applyToCharacter(t.type, t.id, { class: cls });
    toast(`Classe de ${t.pseudo} : ${classLabel(cls)}.`);
    classTarget.value = null;
  } catch (e) {
    dialogError.value = errorMessage(e, 'La classe n\'a pas pu être modifiée.');
  } finally {
    dialogBusy.value = false;
  }
}

// ── Compte : mot de passe et Discord ──
const passwordOpen = ref(false);
const pw = reactive({ current: '', next: '', confirm: '' });
const confirmUnlink = ref(false);

// Mot de passe oublié (étape 6d) : juste après une connexion par Discord, le serveur n'exige pas
// l'ancien. Le serveur reste juge : s'il le réclame quand même, le champ réapparaît.
const skipCurrent = ref(false);

function openPassword() {
  skipCurrent.value = account.value.discordLinked && discordLogin.isFresh();
  Object.assign(pw, { current: '', next: '', confirm: '' });
  dialogError.value = '';
  passwordOpen.value = true;
}

async function savePassword() {
  dialogError.value = '';
  if (pw.next.length < 6) { dialogError.value = 'Le mot de passe doit faire au moins 6 caractères.'; return; }
  if (pw.next !== pw.confirm) { dialogError.value = 'Les deux mots de passe ne sont pas identiques.'; return; }
  dialogBusy.value = true;
  try {
    await me.setPassword(pw.next, account.value.hasPassword && !skipCurrent.value ? pw.current : undefined);
    const had = account.value.hasPassword;
    profile.value.account = { ...profile.value.account, hasPassword: true };
    authStore.patchUser({ hasPassword: true });
    passwordOpen.value = false;
    toast(had ? 'Mot de passe changé.' : 'Mot de passe défini : tu peux aussi te connecter avec ton identifiant.');
  } catch (e) {
    if (errorCode(e) === 'current_password' && skipCurrent.value) {
      skipCurrent.value = false;
      dialogError.value = 'Le délai après la connexion Discord est passé : indique ton mot de passe actuel.';
      return;
    }
    dialogError.value = errorCode(e) === 'current_password'
      ? 'Le mot de passe actuel n\'est pas le bon.'
      : errorMessage(e, 'Le mot de passe n\'a pas pu être enregistré.');
  } finally {
    dialogBusy.value = false;
  }
}

async function unlinkDiscord() {
  dialogBusy.value = true;
  try {
    const result = await me.discordUnlink();
    profile.value.discord = null;
    profile.value.account = { ...profile.value.account, hasPassword: result.hasPassword, discordLinked: false };
    authStore.patchUser({ discordLinked: false });
    confirmUnlink.value = false;
    toast('Discord délié de ton compte.');
  } catch (e) {
    confirmUnlink.value = false;
    toastError(errorMessage(e, 'Discord n\'a pas pu être délié.'));
  } finally {
    dialogBusy.value = false;
  }
}

// ── Retour de Discord (/profil?discord=… ou ?erreur=indisponible) ──
const DISCORD_RETURNS = {
  relie: ['ok', 'Discord est relié à ton compte. Tu peux maintenant te connecter avec Discord.'],
  pris: ['error', 'Ce Discord est déjà relié à un autre compte. Contacte la table ronde sur Discord : le Meneur peut délier l\'ancien compte.'],
  autre: ['error', 'Ton compte est déjà relié à un autre Discord. Délie-le d\'abord pour en relier un nouveau.'],
  expire: ['error', 'La demande a expiré. Clique de nouveau sur « Lier mon Discord ».'],
  annule: ['ok', 'Liaison annulée : rien n\'a changé.'],
  discord: ['error', 'Discord n\'a pas répondu. Réessaie dans un instant.'],
};
function readDiscordReturn() {
  const { discord, erreur, ...rest } = route.query;
  if (!discord && !erreur) return;
  const [tone, text] = erreur === 'indisponible'
    ? ['error', 'La connexion Discord n\'est pas disponible pour le moment.']
    : DISCORD_RETURNS[discord] ?? ['error', 'La liaison Discord n\'a pas abouti.'];
  (tone === 'ok' ? toast : toastError)(text);
  router.replace({ query: rest });
}

onMounted(async () => {
  readDiscordReturn();
  const ranks = axios.get(`${API_URL}/ranks`).then(({ data }) => { allRanks.value = data; }).catch(() => {});
  const fresh = authStore.fetchUserProfile().catch(() => {});
  // Les métiers arrivent à part : un référentiel lent ne retient pas le profil.
  referentials.jobs().then((list) => { jobs.value = list; }).catch(() => {});
  await loadProfile();
  // Arrivée depuis « Mot de passe oublié » par Discord : la fenêtre s'ouvre directement.
  if (route.query.motdepasse === 'nouveau') {
    const { motdepasse, ...rest } = route.query; // eslint-disable-line no-unused-vars
    router.replace({ query: rest });
    if (profile.value && !memberMode.value) openPassword();
  }
  await Promise.all([ranks, fresh]);
});

async function loadProfile() {
  profile.value = null;
  jobLists.value = null;
  loadError.value = '';
  openRow.value = null;
  try {
    const data = await me.profile();
    data.tags = { ...EMPTY_TAGS(), ...data.tags };
    profile.value = data;
    // Les listes suivent les personnages du profil partagé (réactifs), pas l'objet reçu.
    jobLists.value = useJobLists(profile.value.characters, savers.chars);
  } catch (e) {
    loadError.value = errorMessage(e, memberMode.value
      ? 'Impossible de charger le profil de ce membre.'
      : 'Impossible de charger ton profil d\'entraide. Recharge la page.');
  }
}
// D'un profil à l'autre (fiche d'un membre, puis « Revenir à mon profil ») : la page reste, on relit.
watch(memberId, async () => {
  await Promise.all(Object.values(savers).map((s) => s.flush()));
  await loadProfile();
});
</script>

<style scoped>
.mp { max-width: 1340px; margin: 0 auto; padding: 32px 40px 48px; }
.mp-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 18px 40px; margin-bottom: 26px; }
.mp-hero-text { flex: 1 1 520px; max-width: 820px; }
.mp-look { display: flex; justify-content: center; margin-bottom: 8px; }
.mp-title { margin: 8px 0 10px; font-family: var(--er-font-display); font-size: clamp(36px, 4.6vw, 60px); font-weight: 600; line-height: 1.05; overflow-wrap: anywhere; }
.mp-intro { margin: 0; font-size: 18px; line-height: 1.55; color: var(--er-text-soft); }
.mp-hero-actions { display: flex; flex-wrap: wrap; gap: 10px; }
.mp-public { gap: 8px; min-height: 46px; text-decoration: none; }

.mp-layout { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 22px; align-items: start; }
.mp-side, .mp-main { display: flex; flex-direction: column; gap: 20px; min-width: 0; }
.mp-card { padding: 22px 24px; }
.mp-dm { display: flex; flex-direction: column; gap: 10px; margin-top: 20px; padding-top: 18px; border-top: 1px solid var(--er-line-soft); }
.mp-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; margin-bottom: 16px; }
.mp-card-head .mp-h2 { margin: 0; }
.mp-h2 { margin: 0 0 16px; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.mp-text { margin: 0 0 12px; font-size: 16px; line-height: 1.5; color: var(--er-text-soft); }
.mp-empty { margin: 0 0 8px; font-size: 16px; color: var(--er-text); }

.mp-perso { display: flex; flex-direction: column; align-items: center; text-align: center; }
.mp-portrait { width: 112px; height: 112px; border-width: 2px; }
.mp-perso-name { margin: 12px 0 2px; font-family: var(--er-font-display); font-size: 28px; font-weight: 600; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.mp-perso-meta { margin: 0; font-size: 16px; color: var(--er-text-soft); }
.mp-rank { display: inline-flex; align-items: center; gap: 6px; color: var(--er-gold-light); }
.mp-perso-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 14px; }
.mp-account-actions { justify-content: flex-start; }

.mp-facts { margin: 18px 0 0; padding-top: 12px; border-top: 1px solid var(--er-line-soft); }
.mp-facts > div { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 6px 0; }
.mp-facts dt { font-size: 15px; color: var(--er-text-soft); }
.mp-facts dd { display: flex; align-items: baseline; gap: 10px; margin: 0; font-size: 15px; color: var(--er-text); text-align: right; }
.mp-facts strong { color: var(--er-gold-light); }
.mp-mono { font-family: ui-monospace, 'SF Mono', Menlo, monospace; font-size: 14px; }
.mp-ankama-note { margin: 4px 0 0; }

.mp-unlock { margin-top: 16px; padding: 14px; text-align: center; background: color-mix(in srgb, var(--er-gold) 12%, transparent); border: 1px solid color-mix(in srgb, var(--er-gold) 50%, transparent); }
.mp-unlock p { margin: 0 0 4px; }
.mp-unlock-title { font-family: var(--er-font-display); font-size: 20px; color: var(--er-gold-pale); }
.mp-unlock strong { color: var(--er-gold-light); }
.mp-next { margin-top: 16px; }
.mp-next-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; font-size: 16px; color: var(--er-text); }
.mp-next-head .pf-label { display: block; margin-bottom: 2px; }
.mp-next-head strong { font-family: var(--er-font-display); font-size: 20px; color: var(--er-gold-light); white-space: nowrap; }
.mp-bar { height: 8px; margin: 10px 0 6px; background: color-mix(in srgb, var(--er-bg) 70%, transparent); border: 1px solid var(--er-line-soft); }
.mp-bar span { display: block; height: 100%; background: var(--er-gold); }

.mp-percent { font-family: var(--er-font-display); font-size: 24px; color: var(--er-gold-light); }
.mp-steps { margin: 0 0 14px; padding: 0; list-style: none; }
.mp-steps li { display: flex; align-items: center; gap: 12px; min-height: 40px; }
.mp-step-mark { flex: none; display: grid; place-items: center; width: 26px; height: 26px; font-size: 14px; color: var(--er-on-gold); border: 1px solid var(--er-line); border-radius: 50%; }
.mp-steps .is-done .mp-step-mark { background: var(--er-gold); border-color: var(--er-gold); }
.mp-step-text { flex: 1; font-size: 15px; color: var(--er-text); }
.mp-step-text small { font-size: 12px; color: var(--er-faint); }
.mp-steps .pf-link { font-size: 15px; }

.mp-lock { display: flex; gap: 8px; align-items: flex-start; margin: 10px 0 0; }
.mp-lock svg { flex: none; margin-top: 3px; }
.mp-warn { margin-top: 10px; color: var(--er-gold-pale); }

.mp-visible { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: var(--er-text-soft); }
.mp-chars { display: flex; flex-direction: column; gap: 10px; margin-bottom: 12px; }
.mp-tag { padding: 2px 8px; font-size: 13px; color: var(--er-gold-light); border: 1px solid var(--er-line); white-space: nowrap; }
.mp-links-note { margin: 14px 0 0; }

.mp-pair { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 20px; align-items: start; }

.mp-counters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
.mp-counter { display: flex; flex-direction: column; gap: 4px; padding: 14px 16px; background: color-mix(in srgb, var(--er-bg) 62%, transparent); border: 1px solid var(--er-line-soft); border-top: 3px solid var(--state); }
.mp-counter-label { display: inline-flex; align-items: center; gap: 6px; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--state); }
.mp-counter strong { font-family: var(--er-font-display); font-size: 34px; line-height: 1.1; color: var(--er-text); }
.mp-counter .pf-note { margin: 0; }

.mp-dialog { display: flex; flex-direction: column; gap: 10px; }
.mp-dialog-title { margin: 0 40px 6px 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.mp-dialog-foot { display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px; flex-wrap: wrap; }

@media (max-width: 1180px) {
  .mp-pair { grid-template-columns: minmax(0, 1fr); }
  .mp-counters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 1000px) {
  .mp { padding: 24px 20px 40px; }
  .mp-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .mp { padding: 16px 12px 32px; }
  .mp-intro { font-size: 16px; }
  .mp-hero-actions { width: 100%; }
  .mp-hero-actions > * { flex: 1; justify-content: center; }
  .mp-card { padding: 18px 14px; }
  .mp-h2 { font-size: 20px; }
  .mp-dialog-foot > * { flex: 1; }
}
</style>
