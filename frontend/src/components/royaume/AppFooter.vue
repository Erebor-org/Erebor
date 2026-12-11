<template>
  <footer class="app-footer">
    <div class="app-footer-inner">
      <span class="app-footer-brand">Erebor</span>
      <span class="app-footer-note">Dofus et les illustrations de classes, de métiers et de boss © Ankama Games. Site de fans non officiel.</span>
    </div>
  </footer>
</template>

<style scoped>
.app-footer {
  border-top: 1px solid var(--er-line-soft);
  background-color: rgba(var(--bg-rgb), 0.94);
}
.app-footer-inner {
  max-width: 1340px;
  margin: 0 auto;
  padding: 1.25rem 1rem;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem 1.5rem;
}
@media (min-width: 768px) {
  .app-footer-inner { padding: 1.5rem 2.5rem; }
}
.app-footer-brand {
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 15px;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--er-gold);
}
.app-footer-note {
  font-family: var(--er-font-body);
  font-size: 13px;
  color: var(--er-muted);
}
</style>
