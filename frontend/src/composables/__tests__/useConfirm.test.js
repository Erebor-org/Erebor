// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { answerConfirm, confirmAction, confirmState } from '../useConfirm';

// Les confirmations du site : une promesse, une seule fenêtre ouverte à la fois.
describe('useConfirm', () => {
  it('ouvre la fenêtre et rend la réponse', async () => {
    const answer = confirmAction({ title: 'Publier « Loto » ?', body: 'Les inscriptions s’ouvrent.', confirmLabel: 'Publier' });
    expect(confirmState).toMatchObject({ open: true, title: 'Publier « Loto » ?', confirmLabel: 'Publier', danger: false });
    answerConfirm(true);
    await expect(answer).resolves.toBe(true);
    expect(confirmState.open).toBe(false);
  });

  it('une nouvelle question annule la précédente et reprend les libellés par défaut', async () => {
    const first = confirmAction({ title: 'Supprimer ?', confirmLabel: 'Supprimer', danger: true });
    const second = confirmAction({ title: 'Clore le vote ?' });
    await expect(first).resolves.toBe(false);
    expect(confirmState).toMatchObject({ title: 'Clore le vote ?', confirmLabel: 'Confirmer', danger: false, body: '' });
    answerConfirm(false);
    await expect(second).resolves.toBe(false);
  });
});
