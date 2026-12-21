<?php

namespace App\Twig;

use App\Entity\Ticket;
use App\Service\QrCodeGenerator;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** French dates and durations, SLA text and QR codes for the templates. */
final class HelpDeskExtension
{
    private const MONTHS = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    public function __construct(private readonly QrCodeGenerator $qrCodes)
    {
    }

    /** 13 déc. 2026 à 14:05 (written by hand: the PHP "intl" extension is off by default in XAMPP) */
    #[AsTwigFilter('date_fr')]
    public function dateFr(\DateTimeInterface $date, bool $withTime = true): string
    {
        $day = \sprintf('%d %s %s', $date->format('j'), self::MONTHS[(int) $date->format('n')], $date->format('Y'));

        return $withTime ? $day.' à '.$date->format('H:i') : $day;
    }

    /** il y a 3 h */
    #[AsTwigFilter('ago')]
    public function ago(\DateTimeInterface $date): string
    {
        $minutes = intdiv(time() - $date->getTimestamp(), 60);

        return $minutes < 1 ? 'à l\'instant' : 'il y a '.$this->duration($minutes);
    }

    /** 45 min, 3 h 20, 2 j 4 h */
    #[AsTwigFilter('duration')]
    public function duration(int|float|null $minutes): string
    {
        if (null === $minutes) {
            return '–';
        }
        $minutes = (int) round($minutes);

        return match (true) {
            $minutes < 60 => $minutes.' min',
            $minutes < 24 * 60 => intdiv($minutes, 60).' h'.($minutes % 60 ? \sprintf(' %02d', $minutes % 60) : ''),
            default => intdiv($minutes, 1440).' j'.(intdiv($minutes % 1440, 60) ? ' '.intdiv($minutes % 1440, 60).' h' : ''),
        };
    }

    /** Same wording as assets/controllers/countdown_controller.js, which then keeps it up to date. */
    #[AsTwigFunction('sla_text')]
    public function slaText(Ticket $ticket): string
    {
        if (null === $ticket->getDueAt()) {
            return '–';
        }
        if (null !== $ticket->getResolvedAt()) {
            return $ticket->isSlaMet() ? 'Délai respecté' : 'Résolu en retard';
        }
        $minutes = intdiv($ticket->getDueAt()->getTimestamp() - time(), 60);

        return $minutes >= 0 ? 'Reste '.$this->duration($minutes) : 'Retard de '.$this->duration(-$minutes);
    }

    #[AsTwigFunction('qr_code', isSafe: ['html'])]
    public function qrCode(string $data): string
    {
        return $this->qrCodes->svg($data);
    }
}
