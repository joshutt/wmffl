<?php

namespace App\Controller\Admin;

use App\Service\AuthenticationService;
use App\Service\DraftPositionService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Maintain each team's possible positions for the upcoming draft
 * (shown publicly at /transactions/draftpositions). Always works on
 * DraftPositionService::getDraftSeason().
 */
#[Route('/admin/draftpositions')]
class AdminDraftPositionController extends AbstractAdminController
{
    public const CSRF_TOKEN_ID = 'admin_draftpositions';

    public function __construct(
        private readonly DraftPositionService $draftPositions,
        private readonly AuthenticationService $auth
    ) {
    }

    #[Route('', name: 'admin_draftpositions')]
    public function index(): Response
    {
        if ($redirect = $this->requireCommissioner($this->auth)) {
            return $redirect;
        }

        $season = $this->draftPositions->getDraftSeason();
        $board = $this->draftPositions->getBoard($season);

        return $this->render('admin/draftpositions/index.html.twig', [
            'season' => $season,
            'board' => $board,
            'positions' => range(1, max(1, count($board))),
            'uncovered' => $this->draftPositions->getUncoveredPositions($board),
        ]);
    }

    #[Route('/add', name: 'admin_draftpositions_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        if ($redirect = $this->requireCommissioner($this->auth)) {
            return $redirect;
        }
        $this->assertCsrfToken($request, self::CSRF_TOKEN_ID);

        $season = $this->draftPositions->getDraftSeason();
        $teamId = $request->getPayload()->getInt('teamid');
        $positions = array_map('intval', $request->getPayload()->all('positions'));

        if ($positions === []) {
            $this->addFlash('error', 'Pick at least one position to add');

            return $this->redirectToRoute('admin_draftpositions');
        }

        try {
            $added = 0;
            foreach ($positions as $position) {
                $added += $this->draftPositions->addOption($season, $teamId, $position) ? 1 : 0;
            }
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_draftpositions');
        }

        $this->addFlash('success', sprintf('%d position%s added', $added, $added === 1 ? '' : 's'));

        return $this->redirectToRoute('admin_draftpositions');
    }

    #[Route('/remove', name: 'admin_draftpositions_remove', methods: ['POST'])]
    public function remove(Request $request): Response
    {
        if ($redirect = $this->requireCommissioner($this->auth)) {
            return $redirect;
        }
        $this->assertCsrfToken($request, self::CSRF_TOKEN_ID);

        $this->draftPositions->removeOption(
            $this->draftPositions->getDraftSeason(),
            $request->getPayload()->getInt('teamid'),
            $request->getPayload()->getInt('position')
        );
        $this->addFlash('success', 'Position removed');

        return $this->redirectToRoute('admin_draftpositions');
    }

    #[Route('/clear', name: 'admin_draftpositions_clear', methods: ['POST'])]
    public function clear(Request $request): Response
    {
        if ($redirect = $this->requireCommissioner($this->auth)) {
            return $redirect;
        }
        $this->assertCsrfToken($request, self::CSRF_TOKEN_ID);

        $season = $this->draftPositions->getDraftSeason();
        $removed = $this->draftPositions->clearSeason($season);
        $this->addFlash('success', sprintf('Cleared %d position%s for %d', $removed, $removed === 1 ? '' : 's', $season));

        return $this->redirectToRoute('admin_draftpositions');
    }
}
