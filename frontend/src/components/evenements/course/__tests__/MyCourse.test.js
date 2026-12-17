// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import MyCourse from '../MyCourse.vue';

// « Ma course » (spec 12.2 § 5.1) : l'indice et les aides pendant la course, l'arrivée, l'abandon.
// Les décomptes partent de `nowMs` (l'heure du serveur) ; le serveur décide du reste.
const T0 = Date.parse('2026-12-20T20:00:00Z');
const at = (min) => new Date(T0 + min * 60000).toISOString();

function mine(over = {}) {
  return {
    eventId: 12,
    participation: 'TEAM',
    stepCount: 3,
    startedAt: at(0),
    settings: { backupAfterMin: 10, zoneAfterMin: 5 },
    runner: { id: 3, name: 'Équipe 3', state: 'RUNNING', isCaptain: true, captain: { pseudo: 'Lezec' }, chrono: null, place: 4, members: [] },
    passed: [{ index: 1, characterName: 'Lord-Julietta', startedAt: at(0), validatedAt: at(8), backup: false, zone: false }],
    current: { index: 2, last: false, characterName: 'Fasciolose', clue: 'Tu fais moins le malin', startedAt: at(8), hasBackup: true, backupAt: at(18), backupSeenAt: null, backup: null, hasZone: true, zoneAt: null, zoneSeenAt: null, zone: null },
    message: null,
    ranking: [],
    ...over,
  };
}

const mountIt = (m, course = {}, nowMs = T0 + 14 * 60000) => mount(MyCourse, {
  props: { mine: m, course: { code: vi.fn(), backup: vi.fn(), zone: vi.fn(), abandon: vi.fn(), ...course }, nowMs },
  global: { stubs: { RouterLink: true } },
});

describe('« Ma course »', () => {
  it('montre l’indice, le décompte du secours et la zone fermée', () => {
    const w = mountIt(mine());
    expect(w.text()).toContain('Ma course · Équipe 3');
    expect(w.text()).toContain('Étape 2 sur 3');
    expect(w.text()).toContain('« Tu fais moins le malin »');
    expect(w.text()).toContain('Disponible dans 04:00');
    expect(w.text()).toContain('Lezec lui écrit');
    const buttons = w.findAll('button').filter((b) => b.text().startsWith('Voir'));
    expect(buttons.map((b) => b.attributes('disabled') !== undefined)).toEqual([true, true]);
  });

  it('envoie le mot de passe et annonce l’indice suivant', async () => {
    const code = vi.fn().mockResolvedValue({ validated: { characterName: 'Fasciolose', finished: false } });
    const w = mountIt(mine(), { code });
    await w.find('input').setValue('ménottes');
    await w.find('form').trigger('submit');
    await flushPromises();
    expect(code).toHaveBeenCalledWith('ménottes');
    expect(w.text()).toContain('Fasciolose trouvé');
  });

  it('affiche l’erreur du serveur sur un mauvais mot de passe', async () => {
    const code = vi.fn().mockRejectedValue({ response: { data: { message: 'Ce n’est pas le bon mot de passe.' } } });
    const w = mountIt(mine(), { code });
    await w.find('input').setValue('faux');
    await w.find('form').trigger('submit');
    await flushPromises();
    expect(w.find('[role="alert"]').text()).toBe('Ce n’est pas le bon mot de passe.');
  });

  it('dit l’arrivée avec le chrono, sans indice', () => {
    const w = mountIt(mine({ current: null, runner: { ...mine().runner, state: 'FINISHED', chrono: 2164, place: 1 } }));
    expect(w.text()).toContain('Arrivée');
    expect(w.text()).toContain('36:04');
    expect(w.find('form').exists()).toBe(false);
  });

  it('dit l’abandon, et ne propose l’abandon qu’au capitaine', () => {
    expect(mountIt(mine({ current: null, runner: { ...mine().runner, state: 'ABANDONED' } })).text()).toContain('Ton équipe a abandonné');
    const member = mountIt(mine({ runner: { ...mine().runner, isCaptain: false } }));
    expect(member.text()).not.toContain('Abandonner pour l’équipe');
  });
});
