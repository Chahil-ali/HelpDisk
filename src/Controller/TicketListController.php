<?php

namespace App\Controller;

use App\Dto\TicketFilter;
use App\Entity\User;
use App\Form\TicketFilterType;
use App\Repository\TicketRepository;
use App\Service\TicketCsvExporter;
use Doctrine\ORM\QueryBuilder;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The classic table: filters, sorting, pages, CSV. */
final class TicketListController extends AbstractController
{
    /** Columns that can be sorted, as written in the URL */
    private const SORTABLE = ['t.reference', 't.title', 't.priority', 't.status', 'category.name', 'department.name', 'technician.firstName', 't.createdAt', 't.dueAt'];

    public function __construct(private readonly TicketRepository $tickets)
    {
    }

    #[Route('/tickets', name: 'app_ticket_index', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] User $user, PaginatorInterface $paginator): Response
    {
        $filter = new TicketFilter();
        $form = $this->createForm(TicketFilterType::class, $filter)->handleRequest($request);

        $pagination = $paginator->paginate(
            $this->sorted($this->tickets->filtered($filter, $user), $request),
            max(1, $request->query->getInt('page', 1)),
            15,
        );

        // createView(): an unknown value in the URL is simply ignored, the page stays a normal 200
        return $this->render('ticket/index.html.twig', ['form' => $form->createView(), 'pagination' => $pagination]);
    }

    #[Route('/tickets/export.csv', name: 'app_ticket_export', methods: ['GET'])]
    public function export(Request $request, #[CurrentUser] User $user, TicketCsvExporter $exporter): Response
    {
        $filter = new TicketFilter();
        $this->createForm(TicketFilterType::class, $filter)->handleRequest($request);
        $qb = $this->sorted($this->tickets->filtered($filter, $user), $request);

        return $exporter->export($qb->getQuery()->toIterable());
    }

    /** Same order on the screen and in the CSV file. Unknown columns are ignored. */
    private function sorted(QueryBuilder $qb, Request $request): QueryBuilder
    {
        $sort = $request->query->getString('sort');
        if (!\in_array($sort, self::SORTABLE, true)) {
            $request->query->remove('sort');
            $sort = 't.createdAt';
        }
        $direction = 'asc' === strtolower($request->query->getString('direction')) ? 'ASC' : 'DESC';

        return $qb->orderBy($sort, $direction)->addOrderBy('t.id', $direction);
    }
}
