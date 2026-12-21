<?php

namespace App\Service;

use App\Entity\Ticket;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV file that opens directly in a French Excel: UTF-8 BOM and ";" between the columns. */
final class TicketCsvExporter
{
    private const HEADER = ['Référence', 'Titre', 'Priorité', 'Statut', 'Catégorie', 'Service', 'Bureau', 'Créé par', 'Technicien', 'Créé le', 'Échéance', 'Résolu le', 'En retard'];

    /** @param iterable<Ticket> $tickets */
    public function export(iterable $tickets): StreamedResponse
    {
        $response = new StreamedResponse(static function () use ($tickets): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\u{FEFF}");
            fputcsv($output, self::HEADER, ';', escape: '');
            foreach ($tickets as $ticket) {
                fputcsv($output, array_map(self::safe(...), self::row($ticket)), ';', escape: '');
            }
            fclose($output);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            \sprintf('tickets-%s.csv', date('Y-m-d')),
        ));

        return $response;
    }

    /** @return list<string> */
    private static function row(Ticket $ticket): array
    {
        return [
            $ticket->getReference(),
            $ticket->getTitle(),
            $ticket->getPriority()->label(),
            $ticket->getStatus()->label(),
            $ticket->getCategory()->getName(),
            $ticket->getDepartment()->getName(),
            (string) $ticket->getDeskNumber(),
            $ticket->getCreatedBy()->getFullName(),
            $ticket->getAssignedTo()?->getFullName() ?? '',
            $ticket->getCreatedAt()->format('d/m/Y H:i'),
            $ticket->getDueAt()?->format('d/m/Y H:i') ?? '',
            $ticket->getResolvedAt()?->format('d/m/Y H:i') ?? '',
            $ticket->isOverdue() ? 'oui' : 'non',
        ];
    }

    /** A cell starting with = + - @ would be run as a formula by Excel: make it plain text. */
    private static function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}
