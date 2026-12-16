<?php

namespace App\Tests\Events;

use App\Events\PotItems;

/**
 * Lot 12, étape 6h : les objets de la cagnotte choisis comme dans les jeux de la Taverne (objets
 * du jeu avec icône et type, ou lots libres, avec leur quantité).
 */
class PotItemsTest extends EventsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->em->getConnection();
        $db->executeStatement("INSERT INTO dofus_item_type (id, name, super_type_id, is_active, synced_at) VALUES (16, 'Chapeau', 10, true, now()), (18, 'Familier', 12, true, now())");
        foreach ([[1, 'Coiffe du Bouftou Royal', 101, 16, true], [5, 'Boufcoiffe', 105, 16, true], [2, 'Coiffe du Bouftou', 102, 16, true], [3, 'Wabbit', 103, 18, true], [4, 'Coiffe oubliée', 104, 16, false]] as [$id, $name, $icon, $type, $active]) {
            $db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, ?, ?, 1, NULL, ?, now())', [$id, $name, $icon, $type, $active ? 'true' : 'false']);
        }
    }

    public function testTheSearchProposesActiveItemsWithTheirType(): void
    {
        $host = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $found = $this->requestAs($host, 'GET', '/admin/events/items?q=coiffe bou');
        $this->assertSame(200, $this->status());
        $this->assertSame(['Coiffe du Bouftou', 'Coiffe du Bouftou Royal', 'Boufcoiffe'], array_column($found['items'], 'name'), 'chaque mot, le plus court devant, pas les inactifs');
        $this->assertSame(
            ['Coiffe du Bouftou', 'Coiffe du Bouftou Royal', 'Boufcoiffe'],
            array_column($this->requestAs($host, 'GET', '/admin/events/items?q=coif')['items'], 'name'),
            'ce qui commence par le premier mot passe devant',
        );
        $this->assertSame('Chapeau', $found['items'][0]['type']);
        $this->assertSame([], $this->requestAs($host, 'GET', '/admin/events/items?q=c')['items'], 'deux lettres au moins');
    }

    public function testTheChosenItemsAreSavedWithQuantitiesAndShownOnThePage(): void
    {
        $host = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $e = $this->event();
        $id = $e->getId();

        $this->requestAs($host, 'PUT', "/admin/events/$id/pot", ['kamas' => 1_000_000, 'itemList' => [
            ['id' => 1, 'name' => 'nom ignoré', 'quantity' => 2],
            ['name' => '  Un tour en donjon  '],
            ['id' => 1, 'quantity' => 1],
        ]]);
        $this->assertSame(200, $this->status());
        $this->em->clear();
        $saved = $this->em->find($e::class, $id);
        $this->assertSame('3 × Coiffe du Bouftou Royal, Un tour en donjon', $saved->getPotItems(), 'le texte suit la liste, doublons additionnés');

        $member = $this->member('Mirelune');
        $page = $this->requestAs($member, 'GET', '/events/' . $e->getSlug());
        $list = $page['pot']['itemList'];
        $this->assertSame([[1, 'Coiffe du Bouftou Royal', 3, 'Chapeau'], [null, 'Un tour en donjon', 1, null]], array_map(fn ($i) => [$i['id'], $i['name'], $i['quantity'], $i['type']], $list));
        $this->assertNull($list[1]['image']);

        // Une liste vide vide la cagnotte d'objets ; un objet inconnu ou une quantité fausse sont refusés.
        $this->requestAs($host, 'PUT', "/admin/events/$id/pot", ['kamas' => 1_000_000, 'itemList' => [['id' => 999, 'quantity' => 1]]]);
        $this->assertSame(400, $this->status());
        $this->requestAs($host, 'PUT', "/admin/events/$id/pot", ['kamas' => 1_000_000, 'itemList' => [['id' => 3, 'quantity' => 0]]]);
        $this->assertSame(400, $this->status());
        $this->requestAs($host, 'PUT', "/admin/events/$id/pot", ['kamas' => 1_000_000, 'itemList' => []]);
        $this->assertSame(200, $this->status());
        $this->em->clear();
        $this->assertNull($this->em->find($e::class, $id)->getPotItems());
        $this->assertNull($this->em->find($e::class, $id)->getPotItemList());
    }

    public function testAddedItemsCompareNamesAndQuantities(): void
    {
        $this->assertSame(['Fëanor'], PotItems::added(null, 'Fëanor'));
        $this->assertSame(['2 × Coiffe du Bouftou', 'Wabbit'], PotItems::added('Fëanor, Coiffe du Bouftou', '3 × Coiffe du Bouftou, Fëanor, Wabbit'));
        $this->assertSame([], PotItems::added('2 × Wabbit, Fëanor', 'Wabbit'), 'retirer n\'ajoute rien');
        $this->assertSame([], PotItems::added('feanor', 'Fëanor'), 'accents et casse ignorés');
    }

    public function testAFreeTextPotIsShownAsFreeLots(): void
    {
        $view = $this->service(PotItems::class)->view(null, "Familier Wabbit, Coiffe\nUn tour en donjon");
        $this->assertSame(['Familier Wabbit', 'Coiffe', 'Un tour en donjon'], array_column($view, 'name'));
        $this->assertSame([], $this->service(PotItems::class)->view(null, null));
    }
}
