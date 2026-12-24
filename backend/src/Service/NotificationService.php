<?php

namespace App\Service;

use App\Entity\Characters;
use App\Entity\Blacklist;
use App\Entity\Warning;
use App\Entity\Mule;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Envoie les messages aux webhooks n8n (un webhook par salon Discord).
 *
 * Pendant un appel HTTP, rien ne part tout de suite : les messages attendent la fin de la réponse
 * (kernel.terminate, après fastcgi_finish_request) et partent ensemble. Le membre n'attend donc plus
 * n8n, jusqu'à 5 s par message auparavant (audit des lenteurs, docs/audits/performance-etape0.md).
 * Hors d'un appel HTTP (commandes, CronJobs, kernel.terminate lui-même), l'envoi reste immédiat.
 */
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'flush', priority: -1024)]
class NotificationService
{
    private HttpClientInterface $httpClient;
    private LoggerInterface $logger;
    private ?RequestStack $requestStack;
    /** @var list<array{event: string, url: string, payload: array}> */
    private array $pending = [];
    private array $webhookUrls = [
        'character_import' => 'https://n8n.neitosden.fr/webhook/import_character',
        'blacklist_added' => 'https://n8n.neitosden.fr/webhook/blacklist',
        // Lot 16 : même salon, message déjà construit (RecruitmentNotifier::entryRefused).
        'blacklist_message' => 'https://n8n.neitosden.fr/webhook/blacklist',
        'warning_added' => 'https://n8n.neitosden.fr/webhook/warning',
        'archivage_added' => 'https://n8n.neitosden.fr/webhook/archivage',
        'mule_import' => 'https://n8n.neitosden.fr/webhook/mule_import',
        'switch_main' => 'https://n8n.neitosden.fr/webhook/switchMain', // Ajouté
        // Vote fantômes : un seul webhook, le type d'événement est dans le champ "event".
        'ghost' => 'https://n8n.neitosden.fr/webhook/ghost',
        // Messages déjà construits (App\Notification\*), un webhook par salon Discord.
        'au_revoir' => 'https://n8n.neitosden.fr/webhook/au_revoir',
        'site_web' => 'https://n8n.neitosden.fr/webhook/site_web',
        // Lot 08, étape 7 : « Nouveau compte » et « Profil complété » (App\Notification\RecruitmentNotifier).
        'recrutement' => 'https://n8n.neitosden.fr/webhook/recrutement',
        // Lot 09 : salon #entraide (une annonce par demande) et rappel en message privé par le
        // bot Discord, dont le jeton vit dans n8n (App\Notification\EntraideNotifier).
        'entraide' => 'https://n8n.neitosden.fr/webhook/entraide',
        'entraide_dm' => 'https://n8n.neitosden.fr/webhook/entraide_dm',
        // Lot 10 : salon #taverne (ouverture des jeux, récap, récompenses rares, podium du mois),
        // messages construits par App\Notification\TaverneNotifier (docs/discord-taverne.md).
        'taverne' => 'https://n8n.neitosden.fr/webhook/taverne',
        // Lot 12 : salon #évènements (App\Notification\CommunityEventNotifier). Le rappel privé
        // d'un événement passe par entraide_dm (event « community_event_reminder »).
        'evenements' => 'https://n8n.neitosden.fr/webhook/evenements',
    ];

    public function __construct(HttpClientInterface $httpClient, ?LoggerInterface $logger = null, ?RequestStack $requestStack = null)
    {
        $this->httpClient = $httpClient;
        $this->logger = $logger ?? new NullLogger();
        $this->requestStack = $requestStack;
    }

    public function notify(string $eventType, mixed $data): void
    {
        if (!isset($this->webhookUrls[$eventType])) {
            throw new \InvalidArgumentException(sprintf('Unsupported event type: %s', $eventType));
        }

        // Le corps est construit tout de suite : les entités peuvent changer avant la fin de l'appel.
        $message = ['event' => $eventType, 'url' => $this->webhookUrls[$eventType], 'payload' => $this->buildPayload($eventType, $data)];
        if ($this->requestStack?->getMainRequest() !== null) {
            $this->pending[] = $message;

            return;
        }
        $this->send([$message]);
    }

    /** Envoie les messages gardés pendant l'appel HTTP (kernel.terminate). */
    public function flush(): void
    {
        $messages = $this->pending;
        $this->pending = [];
        $this->send($messages);
    }

    /**
     * Les requêtes partent ensemble (le client HTTP est asynchrone), puis on lit les réponses.
     * Une notification ne doit jamais faire échouer l'action de l'utilisateur : si n8n ou Discord
     * ne répond pas, on journalise et on continue.
     *
     * @param list<array{event: string, url: string, payload: array}> $messages
     */
    private function send(array $messages): void
    {
        $responses = [];
        foreach ($messages as $message) {
            try {
                $responses[] = [$message['event'], $this->httpClient->request('POST', $message['url'], [
                    'json' => $message['payload'],
                    'timeout' => 5,
                ])];
            } catch (\Throwable $e) {
                $this->logger->warning('Notification {event} non envoyée : {message}', ['event' => $message['event'], 'message' => $e->getMessage()]);
            }
        }
        foreach ($responses as [$event, $response]) {
            try {
                $status = $response->getStatusCode();
                if ($status >= 300) {
                    $this->logger->warning('Notification {event} refusée par n8n ({status}).', ['event' => $event, 'status' => $status]);
                }
            } catch (\Throwable $e) {
                $this->logger->warning('Notification {event} non envoyée : {message}', ['event' => $event, 'message' => $e->getMessage()]);
            }
        }
    }

    private function buildPayload(string $eventType, mixed $data): array
    {
        return match ($eventType) {
            'character_import' => [
                'embeds' => [$this->buildCharacterImportEmbed($data)],
            ],
            'archivage_added' => [
                'embeds' => [$this->buildArchivedEmbed($data)],
            ],
            'blacklist_added' => [
                'embeds' => [$this->buildBlacklistAddedEmbed($data['blacklist'], $data['by'] ?? null)],
            ],
            'warning_added' => [
                'embeds' => [$this->buildWarningAddedEmbed($data['warning'], $data['count'])],
            ],
            'mule_import' => [
                'embeds' => [$this->buildMuleImportEmbed($data)],
            ],
            'switch_main' => [
                'embeds' => [$this->buildSwitchMainEmbed($data)],
            ],
            // Message déjà construit par App\Ghost\GhostNotifier.
            'ghost', 'au_revoir', 'site_web', 'recrutement', 'entraide', 'entraide_dm', 'taverne', 'evenements', 'blacklist_message' => $data,
            default => throw new \InvalidArgumentException(sprintf('Unsupported event type: %s', $eventType)),
        };
    }
    
    private function buildMuleImportEmbed(Mule $mule): array
    {
        $mainCharacter = $mule->getMainCharacter();
        
        return [
            'title' => 'Import d\'une mule 🐴',
            'description' => sprintf(
                "Mule associée à **%s** :\n\n**Pseudo** : %s\n**Pseudo Ankama** : %s\n**Classe** : %s",
                $mainCharacter->getPseudo(),
                $mule->getPseudo(),
                $mule->getAnkamaPseudo(),
                $mule->getClass()
            ),
            'color' => 16776960, // Jaune
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => 'Système Erebor',
            ],
        ];
    }
    private function buildCharacterImportEmbed(Characters $character): array
    {
        $recruiterPseudo = $character->getRecruiter() ? $character->getRecruiter()->getPseudo() : 'Un recruteur inconnu';
        
        // Build mules list
        $mulesText = "";
        $mules = $character->getMules();
        
        // Force initialization of the collection if it's lazy-loaded
        $mules->initialize();
        
        if ($mules->count() > 0) {
            $mulesText = "\n\n**Mules** : ";
            $mulesList = [];
            foreach ($mules as $mule) {
                $mulesList[] = sprintf("%s (%s)", $mule->getPseudo(), $mule->getClass());
            }
            $mulesText .= implode(", ", $mulesList);
        }

        $notesText = '';
        if ($character->getNotes() && trim($character->getNotes()) !== '') {
            $notesText = sprintf("\n\n**Notes** : %s", $character->getNotes());
        }
        return [
            'title' => 'Import de personnage ⚔️',
            'description' => sprintf(
                "**%s** a recruté un nouveau joueur :\n\n**Pseudo** : %s\n**Pseudo Ankama** : %s\n**Classe** : %s%s%s",
                $recruiterPseudo,
                $character->getPseudo(),
                $character->getAnkamaPseudo(),
                $character->getClass(),
                $mulesText,
                $notesText
            ),
            'color' => 3066993, // Vert clair
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => 'Système Erebor',
            ],
        ];
    }

    private function buildBlacklistAddedEmbed(Blacklist $blacklist, ?string $by): array
    {
        $associatedCount = count($blacklist->getAssociatedCharacters());
        $associatedLine = $associatedCount > 0
            ? sprintf("\n**Personnages associés** : %d", $associatedCount)
            : '';

        return [
            'title' => 'Ajout à la blacklist 🚫',
            'description' => sprintf(
                "Le joueur **%s** (%s) a été ajouté à la blacklist par **%s**.\n\n**Raison** : \"%s\"%s",
                $blacklist->getPseudo(),
                $blacklist->getAnkamaPseudo(),
                $by ?? 'un compte inconnu',
                $blacklist->getReason(),
                $associatedLine
            ),
            'color' => 15158332, // Rouge clair
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => 'Système Erebor',
            ],
        ];
    }

    private function buildWarningAddedEmbed(Warning $warning, int $count): array
    {
        $character = $warning->getCharacter();
        $authorCharacter = $warning->getAuthorCharacter();
        $authorName = $authorCharacter ? $authorCharacter->getPseudo() : 'Système';

        $suffix = match ($count) {
            1 => "C'est son **premier avertissement**.",
            2 => "C'est son **deuxième avertissement**.",
            3 => "C'est son **troisième avertissement**.",
            default => "Cela fait **$count avertissements**.",
        };

        return [
            'title' => 'Avertissement ⚠️',
            'description' => sprintf(
                "Le joueur **%s** a reçu un avertissement par **%s**.\n\n**Raison** : \"%s\"\n\n%s",
                $character->getPseudo(),
                $authorName,
                $warning->getDescription(),
                $suffix
            ),
            'color' => 15844367,
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => 'Système Erebor',
            ],
        ];
    }
    /**
     * Archivage unitaire, depuis la fiche du registre ou l'outil des fantômes.
     *
     * @param array{character?: Characters, mules?: int, mule?: Mule, by?: ?string} $data
     */
    private function buildArchivedEmbed(array $data): array
    {
        $by = $data['by'] ?? null;
        $byLine = sprintf("\n**Archivé par** : %s", $by ?? 'un compte inconnu');

        if (isset($data['mule'])) {
            $mule = $data['mule'];
            $title = 'Archivage d\'une mule 🐴';
            $description = sprintf(
                "La mule **%s** (%s) de **%s** a été archivée.\n%s",
                $mule->getPseudo(),
                $mule->getAnkamaPseudo(),
                $mule->getMainCharacter()?->getPseudo() ?? '?',
                $byLine
            );
        } else {
            $character = $data['character'];
            $mules = (int) ($data['mules'] ?? 0);
            $title = 'Archivage de joueur 📦';
            $description = sprintf(
                "Le joueur **%s** (%s) a été archivé%s.\n%s",
                $character->getPseudo(),
                $character->getAnkamaPseudo(),
                $mules > 0 ? sprintf(', avec %s mule%s', $mules, $mules > 1 ? 's' : '') : '',
                $byLine
            );
        }

        return [
            'title' => $title,
            'description' => $description,
            'color' => 9807270, // Bleu-gris
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => $by ? sprintf('Archivé par %s · Système Erebor', $by) : 'Système Erebor',
            ],
        ];
    }

    private function buildSwitchMainEmbed(array $data): array
    {
        $oldMain = $data['oldMain'] ?? '';
        $newMain = $data['newMain'] ?? '';
        $switchedBy = $data['switchedBy'] ?? '';
        return [
            'title' => 'Switch de main effectué 🔄',
            'description' => sprintf(
                "**%s** a effectué un switch de main pour **%s** :\n\nAncien main : **%s**\nNouveau main : **%s**",
                $switchedBy ?: 'Un utilisateur inconnu',
                $oldMain,
                $oldMain,
                $newMain
            ),
            'color' => 3447003, // Bleu
            'timestamp' => (new \DateTime())->format(\DateTime::ATOM),
            'footer' => [
                'text' => 'Système Erebor',
            ],
        ];
    }
}
