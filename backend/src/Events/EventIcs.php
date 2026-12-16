<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le fichier agenda d'un événement (RFC 5545), à l'heure de Paris (spec 12, § 9.2) : un VEVENT
 * avec le fuseau Europe/Paris décrit dans le fichier, un rappel une heure avant, et le statut
 * « annulé » si l'événement l'est. Un concours de skin s'inscrit sur la période du vote.
 */
final class EventIcs
{
    private const VTIMEZONE = [
        'BEGIN:VTIMEZONE',
        'TZID:Europe/Paris',
        'BEGIN:DAYLIGHT',
        'TZOFFSETFROM:+0100',
        'TZOFFSETTO:+0200',
        'TZNAME:CEST',
        'DTSTART:19700329T020000',
        'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
        'END:DAYLIGHT',
        'BEGIN:STANDARD',
        'TZOFFSETFROM:+0200',
        'TZOFFSETTO:+0100',
        'TZNAME:CET',
        'DTSTART:19701025T030000',
        'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
        'END:STANDARD',
        'END:VTIMEZONE',
    ];

    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire('%env(SITE_URL)%')] private readonly string $siteUrl = '',
    ) {
    }

    public function filename(CommunityEvent $e): string
    {
        return $e->getSlug() . '.ics';
    }

    public function render(CommunityEvent $e): string
    {
        [$starts, $ends] = $e->isSkin()
            ? [$e->getSkinVoteStartsAt() ?? $e->getStartsAt(), $e->getSkinVoteEndsAt() ?? $e->getEndsAt()]
            : [$e->getStartsAt(), $e->getEndsAt()];
        if ($starts === null) {
            throw EventError::refused('no_date', 'La date de cet événement n\'est pas encore fixée.');
        }
        $ends ??= $starts->modify('+1 hour');
        $url = rtrim($this->siteUrl, '/') . EventFormat::link($e);
        $description = trim(($e->isSkin() ? "Vote du concours de skin.\n" : '') . ($e->getDescription() ?? '') . "\n\n" . $url);
        $summary = ($e->isCancelled() ? 'Annulé : ' : '') . $e->getTitle();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Erebor//Evenements//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            ...self::VTIMEZONE,
            'BEGIN:VEVENT',
            'UID:community-event-' . $e->getId() . '@erebor-dofus.fr',
            'DTSTAMP:' . $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTSTART;TZID=Europe/Paris:' . self::paris($starts),
            'DTEND;TZID=Europe/Paris:' . self::paris($ends),
            'SUMMARY:' . self::escape($summary),
            'DESCRIPTION:' . self::escape($description),
            'URL:' . $url,
        ];
        if ($e->getLocation() !== null) {
            $lines[] = 'LOCATION:' . self::escape($e->getLocation() . ' (en jeu)');
        }
        $lines[] = 'STATUS:' . ($e->isCancelled() ? 'CANCELLED' : 'CONFIRMED');
        if (!$e->isCancelled()) {
            array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . self::escape($e->getTitle()), 'TRIGGER:-PT1H', 'END:VALARM');
        }
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function paris(\DateTimeInterface $at): string
    {
        return (new \DateTimeImmutable('@' . $at->getTimestamp()))->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Ymd\THis');
    }

    private static function escape(string $text): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $text);
    }

    /** Les lignes de plus de 75 octets sont repliées, sans couper un caractère UTF-8. */
    private static function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ") . $current;
                $current = '';
            }
            $current .= $char;
        }

        return $out === '' ? $current : $out . "\r\n " . $current;
    }
}
