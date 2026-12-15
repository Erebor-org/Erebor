// Un tirage simple, sans élimination (roues des classes et des nombres, spec 11, § 5 et § 6) :
// les parts viennent de la vue, le tirage est fait ici avant l'animation (pickIndex : crypto et
// rejet contre le biais), la roue ne fait que le montrer. La part tirée passe en or à l'arrêt et
// y reste jusqu'au tirage suivant (tant qu'elle est encore sur la roue).
//
//   const d = useDrawWheel({ items: computed(() => [...]), historySize: 6 });
//   d.spin({ min, max });     // le contexte est rendu avec le résultat
//   <WheelStage3D :highlight="d.highlight.value" :spin-request="d.spinRequest.value" @done="d.onDone" />
import { computed, ref } from 'vue';
import { pickIndex } from '@/utils/wheelMath';

export function useDrawWheel({ items, keyOf = (item) => item.key, historySize = 6, rng } = {}) {
  const spinning = ref(false);
  /** La clé de la part tirée (en cours ou dernière). */
  const pickedKey = ref(null);
  /** { item, context } : le dernier résultat, connu à l'arrêt de la roue. */
  const result = ref(null);
  /** Les derniers résultats de la session, du plus récent au plus ancien. */
  const history = ref([]);
  const spinRequest = ref(null);
  let pending = null;
  let spinCount = 0;

  const canSpin = computed(() => !spinning.value && items.value.length >= 2);
  /** Jamais d'or pendant la rotation : ce serait dévoiler le tirage. */
  const highlight = computed(() => (spinning.value || pickedKey.value == null
    ? -1
    : items.value.findIndex((item) => keyOf(item) === pickedKey.value)));

  /** Lance un tirage. Rend l'index tiré, ou -1 si on ne peut pas lancer. */
  function spin(context = null) {
    if (!canSpin.value) return -1;
    const list = items.value;
    const k = pickIndex(list.length, rng);
    pending = { item: list[k], context };
    pickedKey.value = keyOf(list[k]);
    result.value = null;
    spinning.value = true;
    spinRequest.value = { id: ++spinCount, index: k };
    return k;
  }

  /** La roue est arrivée : elle montre l'index tiré, on publie le résultat. */
  function onDone() {
    if (!spinning.value || !pending) return;
    spinning.value = false;
    result.value = pending;
    history.value = [pending, ...history.value].slice(0, historySize);
    pending = null;
  }

  return { spinning, pickedKey, result, history, spinRequest, canSpin, highlight, spin, onDone };
}
