<?php

namespace App\Controller;

use App\Service\DraftPositionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Each team's possible positions in the upcoming draft, replacing the
 * legacy per-season seasonposition.php pages. Current draft only.
 */
class DraftPositionController extends AbstractController
{
    public function __construct(
        private readonly DraftPositionService $draftPositions
    ) {
    }

    #[Route('/transactions/draftpositions', name: 'transactions_draft_positions')]
    public function index(): Response
    {
        $season = $this->draftPositions->getDraftSeason();

        return $this->render('transactions/draftpositions.html.twig', [
            'season' => $season,
            'board' => $this->draftPositions->hasOptions($season) ? $this->draftPositions->getBoard($season) : [],
        ]);
    }
}
