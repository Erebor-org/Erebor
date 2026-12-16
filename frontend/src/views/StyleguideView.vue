<template>
  <div class="styleguide er-vitrine">
    <div class="sg-page">
      <header class="sg-intro">
        <Kicker size="lg">Thème Royaume · guide de style</Kicker>
        <h1 class="sg-h1">Les briques du royaume</h1>
        <p class="sg-lead">
          Composants communs de la refonte (docs/design). Données fictives. Page réservée aux Meneurs.
        </p>
        <div class="sg-themes" role="group" aria-label="Thème de la page">
          <ButtonRoyal
            v-for="t in themeStore.themes"
            :key="t.id"
            size="sm"
            :variant="themeStore.currentTheme === t.id ? 'primary' : 'secondary'"
            :aria-pressed="themeStore.currentTheme === t.id ? 'true' : 'false'"
            @click="themeStore.setTheme(t.id)"
          >
            {{ t.label }}
          </ButtonRoyal>
        </div>
      </header>

      <!-- Couleurs -->
      <section class="sg-section" aria-labelledby="sg-colors">
        <SectionTitle id="sg-colors">Couleurs</SectionTitle>
        <ul class="sg-swatches">
          <li v-for="c in colors" :key="c.var" class="sg-swatch">
            <span class="sg-swatch-chip" :style="{ background: `var(${c.var})` }"></span>
            <span class="sg-swatch-name">{{ c.name }}</span>
            <code>{{ c.var }}</code>
          </li>
        </ul>
      </section>

      <!-- Typographie -->
      <section class="sg-section" aria-labelledby="sg-type">
        <SectionTitle id="sg-type">Typographie</SectionTitle>
        <FramePanel class="sg-stack">
          <Kicker size="lg">Guilde Dofus · depuis 2019</Kicker>
          <p class="sg-h1 sg-h1--demo">La montagne t'attend, Siisko.</p>
          <p class="sg-h2">Cette semaine au royaume</p>
          <p class="sg-h3">La table ronde</p>
          <p class="sg-body">
            Alegreya Sans 17 px pour le texte des pages vitrines (16 px dans les pages outils) : « Huit paliers,
            de Néophyte à Légende. Tu tiens le palier <strong class="sg-gold">Gardien</strong> : encore 43 jours avant Vétéran. »
          </p>
          <p class="sg-small">Petit texte 14 px, pour les dates et les mentions.</p>
        </FramePanel>
      </section>

      <!-- Boutons et cadres -->
      <section class="sg-section" aria-labelledby="sg-buttons">
        <SectionTitle id="sg-buttons" link-to="/accueil" link-label="Lien de section">Boutons et cadres</SectionTitle>
        <div class="sg-row">
          <ButtonRoyal size="lg">Voir mon ascension</ButtonRoyal>
          <ButtonRoyal variant="secondary" size="lg">Ouvrir le registre</ButtonRoyal>
          <ButtonRoyal variant="danger">Je m'inscris</ButtonRoyal>
          <ButtonRoyal variant="secondary" size="sm" disabled>Désactivé</ButtonRoyal>
        </div>
        <div class="sg-grid-3">
          <FramePanel><Kicker>Panneau</Kicker><p class="sg-body">Variante dégradée (vitrines).</p></FramePanel>
          <FramePanel lift tabindex="0"><Kicker>Panneau lift</Kicker><p class="sg-body">Bascule au survol ou au focus.</p></FramePanel>
          <FramePanel variant="tool"><Kicker>Panneau outil</Kicker><p class="sg-body">Sobre, pour les pages denses.</p></FramePanel>
        </div>
        <div class="sg-grid-3">
          <FramePanel variant="pierre" tabindex="0"><Kicker>Dalle de pierre</Kicker><p class="sg-body">Texture, biseau, coins dorés ; le liseré s'éclaire au survol (Royaume seulement).</p></FramePanel>
          <FramePanel variant="pierre" lift tabindex="0"><Kicker>Dalle lift</Kicker><p class="sg-body">Dalle avec bascule, pour les cartes des vitrines.</p></FramePanel>
          <FramePanel variant="pierre"><p class="sg-h1 er-carved">Titre gravé</p><p class="sg-small">Classe <code>.er-carved</code> : or gravé en Royaume, or uni ailleurs.</p></FramePanel>
        </div>
      </section>

      <!-- Rangs -->
      <section class="sg-section" aria-labelledby="sg-ranks">
        <SectionTitle id="sg-ranks">Rangs</SectionTitle>
        <div class="sg-row">
          <span class="sg-inline"><RankDiamond state="done" /> franchi</span>
          <span class="sg-inline"><RankDiamond state="current" /> actuel</span>
          <span class="sg-inline"><RankDiamond state="upcoming" /> à venir</span>
        </div>
        <div class="sg-row">
          <span v-for="(r, i) in ranks" :key="`logo-${r.name}`" class="sg-inline">
            <RankDiamond :state="i < 3 ? 'done' : i === 3 ? 'current' : 'upcoming'" :img="rankLogo(r, i)" :logo-size="22" />
          </span>
        </div>
        <p class="sg-small">Badges de rang (<code>RankBadge</code>, via <code>rankTiers.js</code>) : les 8 paliers d'ancienneté, puis les 5 rangs de fonction, puis un rang inconnu.</p>
        <div class="sg-row">
          <RankBadge v-for="r in badgeRanks" :key="`badge-${r.name}`" :rank="r" />
        </div>
        <div class="sg-row">
          <RankBadge v-for="r in badgeRanks" :key="`badge-sm-${r.name}`" :rank="r" size="sm" />
        </div>
        <FramePanel class="sg-stack">
          <RankList
            :ranks="ranks"
            :current-index="3"
            :active-index="hovered"
            :visited-index="visited"
            @hover="hovered = $event"
            @visit="visited = visited === $event ? -1 : $event"
          />
          <p class="sg-small" aria-live="polite">
            Survolé : {{ hovered >= 0 ? ranks[hovered].name : 'aucun' }} · visité : {{ visited >= 0 ? ranks[visited].name : 'aucun' }}
          </p>
          <ProgressBar :value="64" label="Progression vers Vétéran" value-text="64 %, encore 43 jours" />
        </FramePanel>
        <FramePanel>
          <RankStaircase :ranks="ranks" :current-index="3" />
        </FramePanel>
      </section>

      <!-- Montagne 3D -->
      <section class="sg-section" aria-labelledby="sg-mountain">
        <SectionTitle id="sg-mountain">Montagne 3D</SectionTitle>
        <p class="sg-body">
          Scène Three.js chargée à la demande. La liste des paliers et la montagne partagent le survol et la visite.
          Échap ferme la visite. Avec « réduire les animations », la montagne est figée.
        </p>
        <div class="sg-row">
          <div class="sg-inline">
            <span id="sg-rank">Rang du membre</span>
            <ErSelect v-model="mountainRank" class="sg-pick" trigger-class="sg-select" aria-labelledby="sg-rank" :options="[{ value: -1, label: 'Aucun personnage lié' }, ...ranks.map((r, i) => ({ value: i, label: r.name }))]" />
          </div>
          <label class="sg-inline"><input v-model="mountainFallback" type="checkbox" /> Forcer la version de secours</label>
        </div>
        <p v-if="scene3d !== 'montagne'" class="sg-note">
          Une seule scène 3D par page : la roue est affichée.
          <ButtonRoyal size="sm" variant="secondary" @click="scene3d = 'montagne'">Afficher la montagne</ButtonRoyal>
        </p>
        <div v-else class="sg-mountain">
          <RankList
            layout="row"
            :ranks="ranks"
            :current-index="mountainRank"
            :active-index="mountainHover"
            :visited-index="mountainVisit"
            @hover="mountainHover = $event"
            @visit="mountainVisit = mountainVisit === $event ? -1 : $event"
          />
          <Mountain3D
            v-model:hovered="mountainHover"
            v-model:visited="mountainVisit"
            :ranks="ranks"
            :current-index="mountainRank"
            :days="mountainDays"
            :force-fallback="mountainFallback"
          />
        </div>
      </section>

      <!-- Roue 3D (spec 11, § 3) -->
      <section class="sg-section" aria-labelledby="sg-wheel">
        <SectionTitle id="sg-wheel">Roue 3D</SectionTitle>
        <p class="sg-body">
          <code>WheelStage3D</code> : la roue des trois pages Roues, en Three.js chargé à la demande. Le tirage est décidé
          avant l'animation (<code>pickIndex</code>) ; la roue ne fait que le montrer. Portraits et libellés jusqu'à 48 parts,
          portraits seuls jusqu'à 80, parts seules au-delà ; le bandeau « Sous le pointeur » rend tout lisible.
        </p>
        <p v-if="scene3d !== 'roue'" class="sg-note">
          Une seule scène 3D par page : la montagne est affichée.
          <ButtonRoyal size="sm" variant="secondary" @click="scene3d = 'roue'">Afficher la roue</ButtonRoyal>
        </p>
        <template v-else>
          <div class="sg-row" role="group" aria-label="Nombre de parts">
            <ButtonRoyal
              v-for="n in wheelCounts"
              :key="n"
              size="sm"
              :variant="wheelCount === n ? 'primary' : 'secondary'"
              :aria-pressed="wheelCount === n ? 'true' : 'false'"
              :disabled="wheelSpinning"
              @click="setWheelCount(n)"
            >
              {{ n }} parts
            </ButtonRoyal>
          </div>
          <div class="sg-row">
            <label class="sg-inline"><input v-model="wheelImages" type="checkbox" :disabled="wheelSpinning" /> Portraits</label>
            <label class="sg-inline"><input v-model="wheelHighlightOn" type="checkbox" :disabled="wheelSpinning" /> Une part en valeur</label>
            <label class="sg-inline"><input v-model="wheelFallback" type="checkbox" /> Forcer la version à plat</label>
          </div>
          <div class="sg-wheel">
            <WheelStage3D
              :segments="wheelSegments"
              :highlight="wheelHighlight"
              :spin-request="wheelSpin"
              :force-fallback="wheelFallback"
              @done="onWheelDone"
            />
            <ButtonRoyal size="lg" :disabled="wheelSpinning" @click="spinDemo">Lancer la roue</ButtonRoyal>
            <p class="sg-note" aria-live="polite">{{ wheelStatus }}</p>
          </div>
        </template>
      </section>

      <!-- Cartes de l'accueil -->
      <section class="sg-section" aria-labelledby="sg-cards">
        <SectionTitle id="sg-cards">Cartes</SectionTitle>
        <div class="sg-grid-3">
          <WeekCard icon="scroll" kicker="Entrées et sorties" title="Les mouvements">
            <ul class="sg-feed">
              <li v-for="m in movements" :key="m.t"><RankDiamond :state="m.s" :size="8" /><span>{{ m.t }}</span><span class="sg-small">{{ m.d }}</span></li>
            </ul>
            <template #footer><RouterLink to="/accueil">Tout voir</RouterLink></template>
          </WeekCard>
          <WeekCard icon="stairs" kicker="Ancienneté" title="Montées de rang">
            <div class="sg-inline">
              <AvatarStack :people="avatars" :total="14" />
              <span>14 membres montent cette semaine</span>
            </div>
            <ProgressBar :value="87" label="Remplissage" />
          </WeekCard>
          <WeekCard icon="roundtable" kicker="La direction" title="La table ronde">
            <ul class="sg-feed">
              <li v-for="m in council" :key="m.n"><strong>{{ m.n }}</strong><RankBadge :rank="{ name: m.r }" size="sm" /></li>
            </ul>
            <template #footer><RouterLink to="/accueil">À qui s'adresser ?</RouterLink></template>
          </WeekCard>
        </div>
        <div class="sg-grid-2">
          <ComingSoonCard icon="event" kicker="Événements" title="Les événements de guilde">
            Bientôt : les événements de guilde, avec inscription en un clic. En attendant, tout se passe dans le salon #évènements.
          </ComingSoonCard>
          <ComingSoonCard icon="help" kicker="Entraide" title="L'annuaire d'entraide">
            Bientôt : l'annuaire d'entraide.
          </ComingSoonCard>
        </div>
        <FramePanel>
          <Kicker>La guilde ce mois-ci</Kicker>
          <div class="sg-stats">
            <StatFigure :value="152" label="membres actifs" />
            <StatFigure value="+9" label="arrivées" highlight />
            <StatFigure :value="7" unit="sur 10" label="restent plus de 2 mois">dont 18 des 25 dernières recrues</StatFigure>
          </div>
        </FramePanel>
      </section>

      <!-- Ornements du jeu (lot 10) -->
      <section class="sg-section" aria-labelledby="sg-ornaments">
        <SectionTitle id="sg-ornaments">Ornements du jeu</SectionTitle>
        <p class="sg-note">
          <code>DofusOrnament</code> : plaque et ornement montés comme en jeu depuis le pack (<code>ornaments/ornaments.json</code>).
          La plaque garde 62 % de la largeur, les ailes débordent ; les ornements animés s'arrêtent si le mouvement est réduit.
        </p>
        <div class="sg-ornaments">
          <figure v-for="o in ornaments" :key="o.id" class="sg-ornament">
            <DofusOrnament :asset-id="o.id" :pseudo="ornamentPseudo" :titre="o.name" :width="300" play="loop" />
            <figcaption><code>{{ o.id }}</code> {{ o.name }}<span v-if="o.animated"> · animé</span></figcaption>
          </figure>
        </div>
      </section>

      <!-- Icônes -->
      <section class="sg-section" aria-labelledby="sg-icons">
        <SectionTitle id="sg-icons">Icônes isométriques</SectionTitle>
        <div class="sg-row">
          <span v-for="n in icons" :key="n" class="sg-icon"><IsoIcon :name="n" /><code>{{ n }}</code></span>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, defineAsyncComponent, nextTick, onMounted, ref } from 'vue';
import { useThemeStore } from '@/stores/themeStore';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import SectionTitle from '@/components/royaume/SectionTitle.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import RankDiamond from '@/components/royaume/RankDiamond.vue';
import RankList from '@/components/royaume/RankList.vue';
import AvatarStack from '@/components/royaume/AvatarStack.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import IsoIcon from '@/components/royaume/IsoIcon.vue';
import StatFigure from '@/components/royaume/StatFigure.vue';
import WeekCard from '@/components/royaume/WeekCard.vue';
import ComingSoonCard from '@/components/royaume/ComingSoonCard.vue';
import RankStaircase from '@/components/royaume/RankStaircase.vue';
import RankBadge from '@/components/RankBadge.vue';
import DofusOrnament from '@/components/dofus/DofusOrnament.vue';
import { useAuthStore } from '@/stores/authStore';
import { rankLogo } from '@/utils/rankTiers';
import { CLASS_KEYS, classIcon } from '@/utils/classes';
import { pickIndex } from '@/utils/wheelMath';
// Chargée à la demande : Three.js n'est téléchargé que si la section est affichée.
const Mountain3D = defineAsyncComponent(() => import('@/components/royaume/Mountain3D.vue'));
const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const themeStore = useThemeStore();
const authStore = useAuthStore();

// Ornements du catalogue (spec 10, § 6 ; numéro = assetId du pack) : les 12 de la maquette,
// puis trois des cinq animés. Le pseudo est celui du compte connecté.
const ornaments = [
  { id: 4, name: 'Honorable' }, { id: 48, name: 'Remarquable' }, { id: 57, name: 'Vénérable' },
  { id: 58, name: 'Glorieux' }, { id: 129, name: 'Or' }, { id: 170, name: 'Gargandyas #1' },
  { id: 174, name: 'Draconiros' }, { id: 110, name: 'Omega 25' }, { id: 151, name: 'Songeur 13' },
  { id: 177, name: 'Recrue' }, { id: 179, name: 'Vétéran' }, { id: 180, name: 'Héros de guilde' },
  { id: 158, name: 'Vertigineux', animated: true }, { id: 176, name: 'Extraordinaire', animated: true },
  { id: 159, name: 'Eliocalypse', animated: true },
];
const ornamentPseudo = computed(() => authStore.user?.character?.pseudo || authStore.user?.username || 'Pseudo');
// Lien direct vers une section (/styleguide#sg-mountain) : la page défile dans le conteneur
// de l'application, il faut donc amener la section à l'écran nous-mêmes.
onMounted(async () => {
  if (!window.location.hash) return;
  await nextTick();
  document.getElementById(decodeURIComponent(window.location.hash.slice(1)))?.scrollIntoView();
});
const hovered = ref(-1);
const visited = ref(-1);
const mountainRank = ref(3);
const mountainHover = ref(-1);
const mountainVisit = ref(-1);
const mountainFallback = ref(false);
// Ancienneté fictive : au milieu du palier choisi (Gardien : 165 jours, encore 200 avant Vétéran).
const mountainDays = computed(() => {
  const i = mountainRank.value;
  if (i < 0) return null;
  const next = ranks[i + 1]?.requiredDays ?? ranks[i].requiredDays + 365;
  return Math.round((ranks[i].requiredDays + next) / 2);
});

// Données fictives (maquette validée)
const ranks = [
  { name: 'Néophyte', requiredDays: 1, memberCount: 3, sample: ['Brumefer', 'Tisseline', 'Orvan'] },
  { name: 'Explorateur', requiredDays: 14, memberCount: 11, sample: ['Kaelith', 'Mirabelle', 'Zarko'] },
  { name: 'Sentinelle', requiredDays: 61, memberCount: 18, sample: ['Pépin-Doré', 'Ysolde', 'Gravelin'] },
  { name: 'Gardien', requiredDays: 122, memberCount: 24, sample: ['Siisko', 'Oxalis', 'Fendragon'] },
  { name: 'Vétéran', requiredDays: 365, memberCount: 37, sample: ['Lunesang', 'Corvax', 'Elwyn'] },
  { name: 'Seigneur', requiredDays: 547, memberCount: 21, sample: ['Vorgan', 'Mélisse', 'Dravik'] },
  { name: 'Héro', requiredDays: 730, memberCount: 16, sample: ['Aldaric', 'Sylvène', 'Torvak'] },
  { name: 'Légende', requiredDays: 912, memberCount: 22, sample: ['Ombrelune', 'Galadrin', 'Fenrir'] },
];
const badgeRanks = [
  ...ranks,
  { name: 'Enroleur', requiredDays: null },
  { name: 'Troubadour', requiredDays: null },
  { name: 'Conseiller', lead: true, requiredDays: null },
  { name: 'Main du roi', lead: true, requiredDays: null },
  { name: 'Vieux roi', lead: true, requiredDays: null },
  { name: 'Rang inconnu', requiredDays: null },
];
const movements = [
  { t: 'Brumefer rejoint la guilde', d: 'il y a 2 h', s: 'done' },
  { t: 'Lunesang devient Vétéran', d: 'hier', s: 'current' },
  { t: 'Tonnerrine quitte la guilde', d: 'il y a 3 j', s: 'upcoming' },
];
const council = [
  { n: 'Vorgan', r: 'Vieux roi' },
  { n: 'Siisko', r: 'Main du roi' },
  { n: 'Oxalis', r: 'Conseillère' },
  { n: 'Pépin-Doré', r: 'Troubadour' },
];
const avatars = [{ name: 'Kaelith' }, { name: 'Oxalis' }, { name: 'Vorgan' }, { name: 'Lunesang' }];
const icons = ['event', 'scroll', 'roundtable', 'stairs', 'help', 'chest'];

// Roue 3D : une seule scène 3D par page, montagne ou roue au choix.
const scene3d = ref('montagne');
const wheelCounts = [2, 12, 48, 80, 150];
const wheelCount = ref(12);
const wheelImages = ref(true);
const wheelHighlightOn = ref(false);
const wheelFallback = ref(false);
const wheelSpin = ref(null);
const wheelSpinning = ref(false);
const wheelResult = ref(-1);
const wheelNames = ranks.flatMap((r) => r.sample);
const wheelSegments = computed(() => Array.from({ length: wheelCount.value }, (_, i) => {
  const name = wheelNames[i % wheelNames.length] + (i >= wheelNames.length ? ` ${Math.floor(i / wheelNames.length) + 1}` : '');
  return { key: i, label: name, image: wheelImages.value ? classIcon(CLASS_KEYS[i % CLASS_KEYS.length], { id: i }) : null };
}));
const wheelHighlight = computed(() => (wheelResult.value >= 0 ? wheelResult.value : (wheelHighlightOn.value ? 0 : -1)));
const wheelStatus = computed(() => {
  if (wheelSpinning.value) return 'La roue tourne…';
  if (wheelResult.value >= 0) return `Tiré au sort : ${wheelSegments.value[wheelResult.value]?.label}`;
  return `${wheelCount.value} parts en lice`;
});
function setWheelCount(n) {
  wheelCount.value = n;
  wheelResult.value = -1;
}
function spinDemo() {
  if (wheelSpinning.value) return;
  wheelResult.value = -1;
  wheelSpinning.value = true;
  wheelSpin.value = { id: (wheelSpin.value?.id || 0) + 1, index: pickIndex(wheelSegments.value.length) };
}
function onWheelDone(k) {
  wheelSpinning.value = false;
  wheelResult.value = k;
}
const colors = [
  { name: 'Fond', var: '--er-bg' },
  { name: 'Panneau', var: '--er-panel' },
  { name: 'Panneau clair', var: '--er-panel-2' },
  { name: 'Or', var: '--er-gold' },
  { name: 'Or clair', var: '--er-gold-light' },
  { name: 'Or pâle', var: '--er-gold-pale' },
  { name: 'Rouge Erebor', var: '--er-red' },
  { name: 'Rouge vif', var: '--er-red-bright' },
  { name: 'Texte', var: '--er-text' },
  { name: 'Texte doux', var: '--er-text-soft' },
  { name: 'Texte discret', var: '--er-muted' },
  { name: 'Très discret', var: '--er-faint' },
];
</script>

<style scoped>
.styleguide {
  min-height: 100%;
  color: var(--er-text);
  font-size: 17px;
}
.sg-page {
  max-width: 1340px;
  margin: 0 auto;
  padding: 32px 16px 72px;
  display: flex;
  flex-direction: column;
  gap: 40px;
}
@media (min-width: 768px) {
  .sg-page { padding: 40px 40px 72px; }
}
.sg-intro { display: flex; flex-direction: column; gap: 14px; }
.sg-h1 {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: clamp(40px, 4.6vw, 62px);
  line-height: 1.06;
  text-wrap: balance;
}
.sg-h1--demo { font-size: clamp(32px, 3.6vw, 48px); }
.sg-h2 { margin: 0; font-family: var(--er-font-display); font-weight: 600; font-size: 28px; }
.sg-h3 { margin: 0; font-family: var(--er-font-display); font-weight: 600; font-size: 21px; }
.sg-lead { margin: 0; max-width: 620px; font-size: 20px; color: var(--er-text-soft); }
.sg-body { margin: 0; color: var(--er-text-soft); }
.sg-small { font-size: 14px; color: var(--er-faint); }
.sg-gold { color: var(--er-gold-light); }
.sg-themes, .sg-row { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
.sg-section { display: flex; flex-direction: column; gap: 22px; }
.sg-note { margin: 0; color: var(--er-text-soft); }
.sg-ornaments { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(360px, 100%), 1fr)); gap: 48px 24px; padding: 24px 0; }
.sg-ornament { margin: 0; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 10px; min-width: 0; }
.sg-ornament figcaption { font-size: 13px; color: var(--er-muted); }
.sg-stack { display: flex; flex-direction: column; gap: 16px; }
.sg-inline { display: inline-flex; align-items: center; gap: 10px; }
.sg-pick { min-width: 240px; }
:deep(.sg-select) {
  min-height: 40px;
  padding: 0 10px;
  font: inherit;
  color: var(--er-text);
  background: var(--er-panel);
  border: 1px solid var(--er-line);
}
.sg-wheel { display: flex; flex-direction: column; align-items: center; gap: 16px; max-width: 620px; margin: 0 auto; width: 100%; }
.sg-mountain {
  display: flex;
  flex-direction: column;
  gap: 18px;
  --m3d-height: 600px;
  --m3d-height-sm: 420px;
}
.sg-grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: 24px; }
.sg-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap: 24px; }
.sg-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px; margin-top: 16px; }
.sg-swatches { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 14px; }
.sg-swatch { display: flex; flex-direction: column; gap: 4px; font-size: 14px; }
.sg-swatch-chip { height: 56px; border: 1px solid var(--er-line); }
.sg-swatch-name { color: var(--er-text); }
.sg-swatch code, .sg-icon code { font-size: 12px; color: var(--er-faint); }
.sg-feed { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.sg-feed li { display: flex; align-items: baseline; gap: 12px; }
.sg-feed li > span:nth-child(2) { flex: 1; }
.sg-icon { display: inline-flex; flex-direction: column; align-items: center; gap: 6px; }
</style>
