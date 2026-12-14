// Le socle de la page Apparence (lot 10, spec 10 § 6) : un bloc de pierre d'Erebor liseré d'or,
// un halo, quelques braises, et le personnage (pose d'attente du jeu) en plan face caméra, qui
// respire et se balance doucement. Inclinaison légère à la souris (la page ne demande pas de
// viser). Une seule boucle, en pause hors écran ; figée sous prefers-reduced-motion.
// Comme la montagne, la scène est une « fenêtre » sombre dans tous les thèmes : ses teintes
// reprennent les tokens (or --er-gold, rouge --er-red, braise --er-ember) en valeurs fixes.
import * as THREE from 'three';

const GOLD = 0xd4a648;
const STONE = 0x3a2226;
const STONE_DARK = 0x1c1012;
const EMBER = 0xffb070;
const FIGURE_H = 2.6;

function radialTexture(inner, outer) {
  const c = document.createElement('canvas');
  c.width = 128;
  c.height = 128;
  const g = c.getContext('2d');
  const grad = g.createRadialGradient(64, 64, 0, 64, 64, 64);
  grad.addColorStop(0, inner);
  grad.addColorStop(1, outer);
  g.fillStyle = grad;
  g.fillRect(0, 0, 128, 128);
  const t = new THREE.CanvasTexture(c);
  t.colorSpace = THREE.SRGBColorSpace;
  return t;
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ skinUrl?: string|null, reducedMotion?: boolean, onReady?: () => void, onError?: (reason: string) => void }} opts
 */
export function createPedestal(canvas, opts = {}) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
  } catch {
    opts.onError?.('no-webgl');
    return null;
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(23, 1, 0.1, 100);
  camera.position.set(0, 2.0, 9.5);
  camera.lookAt(0, 0.98, 0);

  scene.add(new THREE.AmbientLight(0xffffff, 0.55));
  const key = new THREE.DirectionalLight(0xffe2b0, 1.3);
  key.position.set(3, 6, 5);
  scene.add(key);
  const rim = new THREE.PointLight(GOLD, 8, 10);
  rim.position.set(0, 1.4, -1.5);
  scene.add(rim);

  const world = new THREE.Group();
  scene.add(world);

  // Le bloc de pierre, tourné de 45° : on voit deux faces et le dessus, comme une dalle isométrique.
  const block = new THREE.Mesh(
    new THREE.BoxGeometry(2.3, 0.55, 2.3),
    [STONE, STONE, STONE, STONE_DARK, STONE, STONE].map((color) => new THREE.MeshStandardMaterial({ color, roughness: 0.92, metalness: 0.05 })),
  );
  block.rotation.y = Math.PI / 4;
  block.position.y = -0.275;
  world.add(block);
  const edges = new THREE.LineSegments(new THREE.EdgesGeometry(block.geometry), new THREE.LineBasicMaterial({ color: GOLD }));
  edges.rotation.copy(block.rotation);
  edges.position.copy(block.position);
  world.add(edges);
  // Le losange doré gravé sur le dessus.
  const inlay = new THREE.LineLoop(
    new THREE.BufferGeometry().setFromPoints([[0, 0.8], [0.8, 0], [0, -0.8], [-0.8, 0]].map(([x, z]) => new THREE.Vector3(x, 0.005, z))),
    new THREE.LineBasicMaterial({ color: GOLD, transparent: true, opacity: 0.7 }),
  );
  world.add(inlay);

  // Le halo derrière le personnage.
  const halo = new THREE.Sprite(new THREE.SpriteMaterial({
    map: radialTexture('rgba(212,166,72,0.55)', 'rgba(212,166,72,0)'),
    transparent: true,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
  }));
  halo.scale.set(4.2, 4.2, 1);
  halo.position.set(0, 1.4, -0.6);
  world.add(halo);

  // Les braises : quelques points qui montent en s'estompant.
  const EMBERS = 26;
  const emberGeo = new THREE.BufferGeometry();
  const pos = new Float32Array(EMBERS * 3);
  const seeds = Array.from({ length: EMBERS }, () => ({ x: (Math.random() - 0.5) * 3, z: (Math.random() - 0.5) * 1.6, speed: 0.15 + Math.random() * 0.25, phase: Math.random() * 3 }));
  emberGeo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
  const embers = new THREE.Points(emberGeo, new THREE.PointsMaterial({
    color: EMBER, size: 0.06, transparent: true, opacity: 0.8, depthWrite: false, blending: THREE.AdditiveBlending,
    map: radialTexture('rgba(255,176,112,1)', 'rgba(232,98,44,0)'),
  }));
  world.add(embers);

  // Le personnage : un plan face caméra, pied posé sur le dessus du bloc.
  const figure = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), new THREE.MeshBasicMaterial({ transparent: true, alphaTest: 0.05, depthWrite: false }));
  figure.visible = false;
  const figureRoot = new THREE.Group();
  figureRoot.position.set(0, 0, 0.1);
  figureRoot.add(figure);
  world.add(figureRoot);

  const loader = new THREE.TextureLoader();
  let texture = null;
  function setSkin(url) {
    if (!url) {
      figure.visible = false;
      render();
      return;
    }
    loader.load(url, (t) => {
      t.colorSpace = THREE.SRGBColorSpace;
      texture?.dispose();
      texture = t;
      const aspect = t.image.width / t.image.height;
      figure.material.map = t;
      figure.material.needsUpdate = true;
      figure.scale.set(FIGURE_H * aspect, FIGURE_H, 1);
      figure.position.y = FIGURE_H / 2;
      figure.visible = true;
      render();
    }, undefined, () => {
      figure.visible = false;
      render();
    });
  }

  // Taille : le canvas suit son bloc.
  function resize() {
    const w = canvas.clientWidth || 1;
    const h = canvas.clientHeight || 1;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    render();
  }
  const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
  ro?.observe(canvas);

  // Inclinaison à la souris (page Apparence seulement : rien à viser).
  const tilt = { x: 0, y: 0, tx: 0, ty: 0 };
  function setTilt(nx, ny) {
    tilt.tx = nx * 0.12;
    tilt.ty = ny * 0.05;
    if (opts.reducedMotion) return;
    if (!running) render();
  }

  let running = false;
  let raf = 0;
  const clock = new THREE.Clock();
  function step() {
    const t = clock.getElapsedTime();
    // Respiration et léger balancement.
    figure.scale.y = FIGURE_H * (1 + Math.sin(t * 1.6) * 0.012);
    figure.position.y = figure.scale.y / 2;
    figureRoot.rotation.z = Math.sin(t * 0.7) * 0.015;
    tilt.x += (tilt.tx - tilt.x) * 0.08;
    tilt.y += (tilt.ty - tilt.y) * 0.08;
    world.rotation.y = tilt.x;
    world.rotation.x = tilt.y;
    halo.material.opacity = 0.85 + Math.sin(t * 1.1) * 0.15;
    for (let i = 0; i < EMBERS; i++) {
      const s = seeds[i];
      const life = ((t * s.speed + s.phase) % 3) / 3;
      pos[i * 3] = s.x + Math.sin(t + s.phase) * 0.08;
      pos[i * 3 + 1] = life * 3.2;
      pos[i * 3 + 2] = s.z;
    }
    emberGeo.attributes.position.needsUpdate = true;
    render();
    raf = requestAnimationFrame(step);
  }
  function render() {
    renderer.render(scene, camera);
  }
  function setRunning(on) {
    if (opts.reducedMotion) on = false;
    if (on === running) return;
    running = on;
    if (on) {
      clock.start();
      raf = requestAnimationFrame(step);
    } else {
      cancelAnimationFrame(raf);
    }
  }

  // Braises posées une fois (image figée sous prefers-reduced-motion).
  seeds.forEach((s, i) => { pos[i * 3] = s.x; pos[i * 3 + 1] = ((s.phase / 3) % 1) * 3; pos[i * 3 + 2] = s.z; });
  emberGeo.attributes.position.needsUpdate = true;

  canvas.addEventListener('webglcontextlost', () => opts.onError?.('context-lost'));
  resize();
  setSkin(opts.skinUrl || null);
  opts.onReady?.();

  return {
    setSkin,
    setTilt,
    setRunning,
    destroy() {
      setRunning(false);
      ro?.disconnect();
      texture?.dispose();
      scene.traverse((o) => {
        o.geometry?.dispose?.();
        const m = o.material;
        (Array.isArray(m) ? m : [m]).forEach((x) => { x?.map?.dispose?.(); x?.dispose?.(); });
      });
      renderer.dispose();
    },
  };
}
