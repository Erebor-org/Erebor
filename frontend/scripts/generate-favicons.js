#!/usr/bin/env node

// Génère les favicons et le logo du menu à partir du logo d'Erebor en 512 px.
// Redimensionnement avec `sips` (outil intégré à macOS) : aucune dépendance npm.
// Usage : node scripts/generate-favicons.js

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const sourceLogo = path.join(__dirname, '../src/assets/logo/logo-erebor-512.png');
const publicDir = path.join(__dirname, '../public');
const logoDir = path.join(__dirname, '../src/assets/logo');

// Fichier → taille en px (carré)
const publicIcons = {
  'favicon-16x16.png': 16,
  'favicon-32x32.png': 32,
  'favicon-48x48.png': 48,
  'apple-touch-icon.png': 180,
  'android-chrome-192x192.png': 192,
  'android-chrome-512x512.png': 512,
  'og-image.png': 512,
  'erebor_logo.png': 512,
};
// Logo du menu (46 px : 1x, 2x, 3x) et de la page d'inscription (96 px : 192 en 2x)
const menuLogos = { 'logo-erebor-46.png': 46, 'logo-erebor-92.png': 92, 'logo-erebor-138.png': 138, 'logo-erebor-192.png': 192 };

function resize(size, target) {
  execFileSync('sips', ['-Z', String(size), sourceLogo, '--out', target], { stdio: 'ignore' });
}

// Un .ico qui contient des PNG (accepté par tous les navigateurs actuels).
function writeIco(target, pngPaths) {
  const images = pngPaths.map((p) => fs.readFileSync(p));
  const header = Buffer.alloc(6);
  header.writeUInt16LE(0, 0);
  header.writeUInt16LE(1, 2);
  header.writeUInt16LE(images.length, 4);
  const entries = [];
  let offset = 6 + 16 * images.length;
  images.forEach((img) => {
    const width = img.readUInt32BE(16);
    const height = img.readUInt32BE(20);
    const entry = Buffer.alloc(16);
    entry.writeUInt8(width >= 256 ? 0 : width, 0);
    entry.writeUInt8(height >= 256 ? 0 : height, 1);
    entry.writeUInt8(0, 2);
    entry.writeUInt8(0, 3);
    entry.writeUInt16LE(1, 4);
    entry.writeUInt16LE(32, 6);
    entry.writeUInt32LE(img.length, 8);
    entry.writeUInt32LE(offset, 12);
    offset += img.length;
    entries.push(entry);
  });
  fs.writeFileSync(target, Buffer.concat([header, ...entries, ...images]));
}

if (!fs.existsSync(sourceLogo)) {
  console.error('Logo source introuvable :', sourceLogo);
  process.exit(1);
}

let hasSips = true;
try {
  execFileSync('sips', ['--help'], { stdio: 'ignore' });
} catch {
  hasSips = false;
}

if (hasSips) {
  Object.entries(publicIcons).forEach(([file, size]) => {
    resize(size, path.join(publicDir, file));
    console.log(`${file} (${size} px)`);
  });
  Object.entries(menuLogos).forEach(([file, size]) => {
    resize(size, path.join(logoDir, file));
    console.log(`src/assets/logo/${file} (${size} px)`);
  });
} else {
  // Dans le conteneur Docker (Linux), pas de sips : on ne refait que le .ico à partir des PNG existants.
  console.log('sips absent (pas sur macOS) : PNG non régénérés, seul favicon.ico est reconstruit.');
}

writeIco(
  path.join(publicDir, 'favicon.ico'),
  ['favicon-16x16.png', 'favicon-32x32.png', 'favicon-48x48.png'].map((f) => path.join(publicDir, f)),
);
console.log('favicon.ico (16, 32 et 48 px)');
