<template>
  <article class="en-card" :class="{ 'is-match': request.match, 'is-preview': preview }">
    <span v-if="request.match" class="en-card-match"><StateIcon icon="check" :size="12" /> {{ request.match }}</span>

    <header class="en-card-head">
      <span class="en-card-visual" :class="{ 'is-icon': !request.image }">
        <img v-if="request.image" :src="request.image" alt="" loading="lazy" />
        <TypeIcon v-else :icon="typeOf(request.type)?.icon || 'other'" :size="24" />
      </span>
      <div class="en-card-titles">
        <span class="en-card-kicker">{{ request.typeLabel }}</span>
        <h3 class="en-card-title">
          <RouterLink v-if="!preview" :to="`/entraide/demandes/${request.id}`" class="en-card-link">{{ request.title }}</RouterLink>
          <template v-else>{{ request.title }}</template>
        </h3>
        <p v-if="request.subtitle" class="en-card-sub">{{ request.subtitle }}</p>
      </div>
    </header>

    <div class="en-card-when">
      <TypeIcon icon="clock" :size="16" class="en-card-clock" />
      <strong>{{ request.when.label }}</strong>
      <span v-if="request.voice" class="en-chip en-chip--sm">Vocal</span>
      <span v-if="request.minLevel > 0" class="en-card-level">niv. {{ request.minLevel }}+</span>
    </div>

    <ul v-if="request.tags.length || request.achievements.length" class="en-card-tags" aria-label="Étiquettes et succès">
      <li v-for="tag in request.tags" :key="tag.code" class="en-chip en-chip--sm">{{ tag.label }}</li>
      <li v-for="a in request.achievements" :key="`a${a.id}`" class="en-chip en-chip--sm"><span aria-hidden="true">★</span>{{ a.name }}</li>
    </ul>

    <p v-if="request.description" class="en-card-quote">« {{ request.description }} »</p>

    <div class="en-card-foot">
      <PlacesBar :accepted="request.slots.accepted" :total="request.slots.total" />
      <div class="en-card-people">
        <span v-if="request.author" class="en-card-author">
          <MemberPortrait :character-id="request.author.characterId" :pseudo="request.author.pseudo"><span class="pf-portrait pf-portrait--sm"><img :src="classIcon(authorClass, request.author?.character || request.author)" alt="" /></span></MemberPortrait>
          <span><strong>{{ authorName }}</strong><ChampionCrown v-if="request.author.crown" :rank="request.author.crown.rank" :season="request.author.crown.season" /><span class="en-muted"> · {{ classLevel(classLabel(authorClass), authorLevel) }}</span></span>
        </span>
        <span class="en-card-slots">
          <span v-if="request.members.length" class="en-avatars" aria-hidden="true">
            <span v-for="m in request.members.slice(0, 4)" :key="m.userId" class="pf-portrait pf-portrait--sm"><img :src="classIcon(m.class, m)" alt="" /></span>
          </span>
          {{ request.slots.accepted }} / {{ places(request.slots.total) }}
        </span>
      </div>
    </div>
  </article>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed } from 'vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import TypeIcon from './TypeIcon.vue';
import PlacesBar from './PlacesBar.vue';
import { classIcon, classLabel } from '@/utils/classes';
import { classLevel, places, typeOf } from '@/utils/entraide';

// Une carte du tableau (M1), aussi utilisée pour l'aperçu de l'assistant (M2, preview : sans
// lien). La carte prend la forme renvoyée par GET /help-requests. Une demande qui « me
// correspond » porte la raison en haut à droite et une bordure bleue.
const props = defineProps({
  request: { type: Object, required: true },
  preview: { type: Boolean, default: false },
});

// Le personnage avec lequel l'auteur vient, à défaut son principal.
const authorName = computed(() => props.request.author?.character?.pseudo || props.request.author?.pseudo);
const authorClass = computed(() => props.request.author?.character?.class || props.request.author?.class);
const authorLevel = computed(() => props.request.author?.character?.level ?? props.request.author?.level ?? null);
</script>

<style scoped>
.en-card {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 22px 22px 18px;
  color: var(--er-text);
  background: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
  border: 1px solid var(--er-line);
}
[data-theme='royaume'] .en-card {
  background: var(--er-slab-tint), url('@/assets/textures/pierre.webp') 0 0 / 380px;
  border-color: var(--er-slab-line);
  box-shadow: var(--er-slab-shadow);
}
/* Coins dorés aux quatre angles */
.en-card::before {
  content: '';
  position: absolute;
  inset: 4px;
  pointer-events: none;
  --c: var(--er-gold);
  background:
    linear-gradient(var(--c), var(--c)) 0 0 / 14px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 0 / 2px 14px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 0 / 14px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 0 / 2px 14px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 100% / 14px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 100% / 2px 14px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 100% / 14px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 100% / 2px 14px no-repeat;
  opacity: .85;
}
.en-card:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.en-card:not(.is-preview):hover { border-color: var(--er-gold); }
.en-card.is-match { border-color: color-mix(in srgb, var(--er-state-partant) 70%, transparent); }

.en-card-match {
  position: absolute;
  top: -11px;
  right: 14px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: calc(100% - 28px);
  padding: 3px 10px;
  font-size: 13px;
  color: var(--er-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  background: var(--er-panel-2);
  border: 1px solid color-mix(in srgb, var(--er-state-partant) 70%, transparent);
}
.en-card-match svg { flex: none; color: var(--er-state-partant); }

.en-card-head { display: flex; gap: 14px; align-items: flex-start; }
.en-card-visual { display: grid; place-items: center; flex: none; width: 60px; height: 60px; }
.en-card-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.en-card-visual.is-icon { color: var(--er-gold-light); border: 1px solid var(--er-line); border-radius: 50%; }
.en-card-titles { min-width: 0; }
.en-card-kicker { display: block; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .22em; text-transform: uppercase; color: var(--er-gold-light); }
.en-card-title { margin: 2px 0 2px; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; line-height: 1.2; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.en-card-link { color: inherit; text-decoration: none; }
/* Toute la carte est cliquable, le lien reste le titre (lecteurs d'écran). */
.en-card-link::after { content: ''; position: absolute; inset: 0; }
/* Le portrait de l'auteur reste cliquable au-dessus du lien étiré de la carte (spec 10.1, § 10). */
.en-card-author :deep(.mpo) { z-index: 1; }
.en-card-link:focus-visible { outline: none; }
.en-card-sub { margin: 0; font-size: 15px; color: var(--er-muted); }

.en-card-when { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; font-size: 16px; }
.en-card-clock { color: var(--er-gold-light); }
.en-card-level { font-size: 14px; color: var(--er-muted); }

.en-card-tags { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
.en-card-quote { margin: 0; font-size: 15px; font-style: italic; line-height: 1.45; color: var(--er-text-soft); overflow-wrap: anywhere; }

.en-card-foot { display: flex; flex-direction: column; gap: 12px; margin-top: auto; }
.en-card-people { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 15px; }
.en-card-author { display: flex; align-items: center; gap: 8px; min-width: 0; }
.en-card-author > span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.en-card-slots { display: flex; align-items: center; gap: 8px; flex: none; color: var(--er-text-soft); }
.en-avatars { display: flex; }
.en-avatars .pf-portrait + .pf-portrait { margin-left: -10px; }
.en-muted { color: var(--er-muted); }

@media (max-width: 640px) {
  .en-card { padding: 18px 16px 14px; gap: 12px; }
  .en-card-visual { width: 48px; height: 48px; }
  .en-card-title { font-size: 18px; }
}
</style>
